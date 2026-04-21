<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\DeliveryRequest;
use App\Models\RouteStop;
use App\Services\Delivery\CheckinService;
use App\Services\Delivery\DeliveryRequestService;
use App\Services\Delivery\PhotoService;
use Illuminate\Http\Request;

class DeliveryController extends Controller
{
    public function __construct(
        private readonly DeliveryRequestService $requests,
        private readonly CheckinService $checkins,
        private readonly PhotoService $photos,
    ) {}

    public function store(Request $request)
    {
        $this->requireRole($request->user(), ['Attorney', 'Operations', 'Administrator']);

        $data = $request->validate([
            'service_tier'        => ['required', 'string'],
            'pickup_location_id'  => ['required', 'uuid'],
            'dropoff_location_id' => ['required', 'uuid'],
            'notes'               => ['nullable', 'string'],
        ]);
        $req = $this->requests->create($request->user(), $data);
        return response()->json($this->requestPayload($req), 201);
    }

    public function assign(Request $request, string $id)
    {
        $this->requireRole($request->user(), ['Operations', 'Administrator']);

        $req = DeliveryRequest::query()->find($id);
        if (! $req) {
            throw DomainException::of('not_found', 'Delivery request not found.', 404);
        }
        $data = $request->validate([
            'courier_user_id'            => ['required', 'uuid'],
            'stops'                      => ['required', 'array', 'min:1'],
            'stops.*.location_id'        => ['required', 'uuid'],
            'stops.*.stop_type'          => ['required', 'in:PICKUP,DROP'],
            'stops.*.mile_estimate'      => ['nullable', 'numeric'],
        ]);
        $req = $this->requests->assign($request->user(), $req, $data['courier_user_id'], $data['stops']);
        return response()->json($this->requestPayload($req->fresh('stops')));
    }

    public function cancel(Request $request, string $id)
    {
        $req = DeliveryRequest::query()->find($id);
        if (! $req) {
            throw DomainException::of('not_found', 'Delivery request not found.', 404);
        }

        $user   = $request->user();
        $isOps  = $user->roles()->whereIn('name', ['Operations', 'Administrator'])->exists();
        $isOwner = $req->attorney_user_id === $user->id;

        if (! $isOps && ! $isOwner) {
            throw DomainException::of('forbidden', 'Only the requesting attorney or Operations staff may cancel a delivery.', 403);
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $req  = $this->requests->cancel($user, $req, $data['reason']);
        return response()->json($this->requestPayload($req));
    }

    public function checkin(Request $request, string $stopId)
    {
        $stop = RouteStop::query()->find($stopId);
        if (! $stop) {
            throw DomainException::of('not_found', 'Stop not found.', 404);
        }
        $data = $request->validate([
            'type'            => ['required', 'in:ARRIVED,PICKED_UP,DELIVERED'],
            'observed_at'     => ['nullable', 'date'],
            'idempotency_key' => ['required', 'uuid'],
            'photo_id'        => ['nullable', 'uuid'],
            'lat'             => ['nullable', 'numeric', 'between:-90,90'],
            'lng'             => ['nullable', 'numeric', 'between:-180,180'],
        ]);
        $result = $this->checkins->record($request->user(), $stop, $data);
        return response()->json([
            'id'          => $result['checkin']->id,
            'stop_id'     => $result['checkin']->stop_id,
            'type'        => $result['checkin']->type,
            'observed_at' => optional($result['checkin']->observed_at)->toIso8601String(),
            'late_arrival' => (bool) $result['checkin']->late_arrival,
            'deduped'     => $result['deduped'],
        ]);
    }

    public function uploadPhoto(Request $request)
    {
        // Any authenticated tenant user may upload a photo. The actual check-in
        // linkage (photo_id on the check-in payload) is still role-gated via
        // the /api/stops/{id}/checkins endpoint, so an orphaned upload is
        // harmless — it never binds to a delivery unless a courier does.
        $request->validate([
            'photo' => ['required', 'file', 'image', 'mimetypes:image/jpeg,image/png', 'max:10240'],
        ]);
        $photo = $this->photos->store($request->file('photo'));
        return response()->json([
            'photoId' => $photo->id,
            'sha256'  => $photo->sha256,
            'bytes'   => (int) $photo->bytes,
        ]);
    }

    // Delegate to the base Controller::requireAnyRole() so the role-check
    // implementation is centralized. Kept as a thin alias to avoid touching
    // every existing call site.
    private function requireRole($user, array $roles): void
    {
        $this->requireAnyRole($user, $roles);
    }

    private function requestPayload(DeliveryRequest $req): array
    {
        return [
            'id'                  => $req->id,
            'state'               => $req->state,
            'tier'                => $req->service_tier,
            'attorney_user_id'    => $req->attorney_user_id,
            'assigned_courier_id' => $req->assigned_courier_id,
            'pickup_location_id'  => $req->pickup_location_id,
            'dropoff_location_id' => $req->dropoff_location_id,
            'sla_due_at'          => optional($req->sla_due_at)->toIso8601String(),
            'stops' => $req->stops->map(fn ($s) => [
                'id' => $s->id, 'sequence' => $s->sequence,
                'stop_type' => $s->stop_type, 'location_id' => $s->location_id,
            ])->values(),
        ];
    }
}
