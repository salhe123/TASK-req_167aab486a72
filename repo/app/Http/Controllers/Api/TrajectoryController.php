<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\DeliveryRequest;
use App\Models\TrajectoryPoint;
use App\Services\Audit\AuditService;
use App\Services\Crypto\PgcryptoCipher;
use App\Services\Rbac\PermissionGrantChecker;
use Illuminate\Http\Request;

class TrajectoryController extends Controller
{
    public function __construct(
        private readonly PermissionGrantChecker $grants,
        private readonly PgcryptoCipher $cipher,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /api/delivery-requests/{id}/trajectory
     *
     * Reduced-precision trail: visible to the assigned courier + Ops/Admin.
     * Full-precision (decrypted): requires an active `sensitive_location` grant.
     * Every access is audit-logged.
     */
    public function index(Request $request, string $id)
    {
        $user = $request->user();
        $req  = DeliveryRequest::query()->findOrFail($id);

        $isOpsOrAdmin = $user->roles()->whereIn('name', ['Operations', 'Administrator'])->exists();
        $isCourier    = $req->assigned_courier_id === $user->id;

        if (! $isOpsOrAdmin && ! $isCourier) {
            throw DomainException::of('forbidden', 'Access to trajectory data is restricted.', 403);
        }

        // Resource-scoped check: global grant (resource_id = null) OR grant for this specific request.
        $hasFullGrant = $this->grants->userHasGrant($user, 'sensitive_location', $req->id);

        $points = TrajectoryPoint::query()
            ->where('delivery_request_id', $req->id)
            ->orderBy('captured_at')
            ->get();

        $this->audit->record('TRAJECTORY_ACCESSED', 'delivery_request', $req->id, [
            'full_precision' => $hasFullGrant,
            'point_count'    => $points->count(),
        ], actorUserId: $user->id);

        $result = $points->map(function (TrajectoryPoint $p) use ($hasFullGrant) {
            $row = [
                'captured_at' => $p->captured_at?->toIso8601String(),
                'lat'         => $p->lat_reduced,
                'lng'         => $p->lng_reduced,
            ];

            if ($hasFullGrant) {
                $row['lat_full'] = (float) $this->cipher->decrypt($p->lat_full_encrypted);
                $row['lng_full'] = (float) $this->cipher->decrypt($p->lng_full_encrypted);
            }

            return $row;
        });

        return response()->json(['data' => $result, 'full_precision' => $hasFullGrant]);
    }
}
