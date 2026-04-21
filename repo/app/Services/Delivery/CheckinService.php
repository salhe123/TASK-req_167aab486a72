<?php

namespace App\Services\Delivery;

use App\Exceptions\DomainException;
use App\Models\Checkin;
use App\Models\DeliveryRequest;
use App\Models\RouteStop;
use App\Models\TrajectoryPoint;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Crypto\PgcryptoCipher;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Plan §4.7: per-stop check-in handler.
 *
 *   pickup stops: ARRIVED → PICKED_UP → DELIVERED
 *   drop   stops: ARRIVED → DELIVERED
 *
 * Idempotency: (stop_id, type, idempotency_key) is unique — a duplicate
 * replay returns the existing row with "deduped": true and never errors.
 *
 * State transitions on the parent delivery_request:
 *   - first ARRIVED on the first stop → IN_PROGRESS
 *   - final DELIVERED on the last stop → COMPLETED
 */
class CheckinService
{
    private const PICKUP_ORDER = [Checkin::ARRIVED, Checkin::PICKED_UP, Checkin::DELIVERED];
    private const DROP_ORDER   = [Checkin::ARRIVED, Checkin::DELIVERED];

    public function __construct(
        private readonly AuditService $audit,
        private readonly PgcryptoCipher $cipher,
        private readonly TenantContext $tenants,
    ) {}

    /**
     * @return array{checkin: Checkin, deduped: bool}
     */
    public function record(User $courier, RouteStop $stop, array $payload): array
    {
        /** @var DeliveryRequest $req */
        $req = $stop->deliveryRequest;
        if ($req->assigned_courier_id !== $courier->id) {
            throw DomainException::of('forbidden', 'This stop is not assigned to you.', 403);
        }

        $type = (string) $payload['type'];
        $idemKey = (string) ($payload['idempotency_key'] ?? Str::uuid());

        // Dedupe first — this is cheap and avoids ordering errors on replay.
        $existing = Checkin::query()
            ->where('stop_id', $stop->id)
            ->where('type', $type)
            ->where('idempotency_key', $idemKey)
            ->first();
        if ($existing) {
            return ['checkin' => $existing, 'deduped' => true];
        }

        $order = $stop->stop_type === RouteStop::PICKUP ? self::PICKUP_ORDER : self::DROP_ORDER;
        if (! in_array($type, $order, true)) {
            throw DomainException::of('checkin_order_violation', "{$type} is not valid for a {$stop->stop_type} stop.", 409, [
                'allowed_types' => $order,
            ]);
        }

        $priorForThisStop = Checkin::query()
            ->where('stop_id', $stop->id)
            ->pluck('type')->unique()->values()->all();

        $index = array_search($type, $order, true);
        for ($i = 0; $i < $index; $i++) {
            if (! in_array($order[$i], $priorForThisStop, true)) {
                throw DomainException::of(
                    'checkin_order_violation',
                    "Missing prerequisite check-in type: {$order[$i]}.",
                    409,
                    ['expected_before' => $order[$i]],
                );
            }
        }

        // Cross-stop sequence enforcement: stop N cannot receive any check-in
        // until every earlier stop (sequence < stop->sequence) has its
        // DELIVERED event recorded. This prevents a courier from completing a
        // later stop before the previous stop's route segment is finalised.
        $priorStopIncomplete = $req->stops()
            ->where('sequence', '<', $stop->sequence)
            ->get()
            ->first(function ($s) {
                return ! Checkin::query()
                    ->where('stop_id', $s->id)
                    ->where('type', Checkin::DELIVERED)
                    ->exists();
            });
        if ($priorStopIncomplete) {
            throw DomainException::of(
                'checkin_order_violation',
                "Stop #{$stop->sequence} cannot accept check-ins until stop #{$priorStopIncomplete->sequence} is completed.",
                409,
                ['prior_stop_id' => $priorStopIncomplete->id, 'prior_sequence' => $priorStopIncomplete->sequence],
            );
        }

        // Late-arrival flag: observed_at later than a later stop's observed_at
        // (i.e., arrived at stop N after the clock reading of stop N+1).
        $observed = isset($payload['observed_at']) ? Carbon::parse($payload['observed_at']) : now();

        $priorObserved = Checkin::query()
            ->whereIn('stop_id', $req->stops()->pluck('id'))
            ->where('stop_id', '!=', $stop->id)
            ->orderByDesc('observed_at')
            ->first();

        $lateArrival = false;
        if ($priorObserved && $observed->greaterThan($priorObserved->observed_at)) {
            // observed a stop's ARRIVED after another's later event — order inverted.
            $lateArrival = true;
        }

        return DB::transaction(function () use ($stop, $type, $idemKey, $observed, $payload, $req, $courier, $lateArrival) {
            $checkin = Checkin::query()->create([
                'id'                 => (string) Str::uuid(),
                'tenant_id'          => $req->tenant_id,
                'stop_id'            => $stop->id,
                'type'               => $type,
                'server_received_at' => now(),
                'observed_at'        => $observed,
                'photo_id'           => $payload['photo_id'] ?? null,
                'idempotency_key'    => $idemKey,
                'late_arrival'       => $lateArrival,
            ]);

            // State transitions on the delivery request.
            $firstStopId = $req->stops()->orderBy('sequence')->value('id');
            $lastStopId  = $req->stops()->orderByDesc('sequence')->value('id');

            if ($type === Checkin::ARRIVED && $stop->id === $firstStopId && $req->state === DeliveryRequest::ASSIGNED) {
                $req->state = DeliveryRequest::IN_PROGRESS;
                $req->save();
            }
            if ($type === Checkin::DELIVERED && $stop->id === $lastStopId) {
                $req->state = DeliveryRequest::COMPLETED;
                $req->save();
            }

            // Persist trajectory point when the courier provides GPS coordinates.
            $lat = isset($payload['lat']) ? (float) $payload['lat'] : null;
            $lng = isset($payload['lng']) ? (float) $payload['lng'] : null;

            if ($lat !== null && $lng !== null) {
                $latReduced = round($lat, 3);
                $lngReduced = round($lng, 3);
                TrajectoryPoint::query()->create([
                    'id'                  => (string) Str::uuid(),
                    'tenant_id'           => $this->tenants->require(),
                    'delivery_request_id' => $req->id,
                    'courier_user_id'     => $courier->id,
                    'captured_at'         => $observed,
                    'lat_reduced'         => $latReduced,
                    'lng_reduced'         => $lngReduced,
                    'lat_full_encrypted'  => $this->cipher->encrypt((string) $lat),
                    'lng_full_encrypted'  => $this->cipher->encrypt((string) $lng),
                ]);
            }

            $this->audit->record('CHECKIN_RECORDED', 'checkin', $checkin->id, [
                'stop_id'  => $stop->id,
                'type'     => $type,
                'late'     => $lateArrival,
                'has_gps'  => ($lat !== null),
            ], actorUserId: $courier->id);

            return ['checkin' => $checkin, 'deduped' => false];
        });
    }
}
