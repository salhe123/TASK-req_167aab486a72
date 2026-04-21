<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Checkin;
use App\Models\DeliveryRequest;
use App\Models\ServiceEvaluation;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tenant-scoped analytics surface consumed by Ops/Admin dashboards. All
 * aggregates are scoped by the request's tenant context (fail-closed RLS
 * guarantees the counts never cross tenant boundaries even if a query is
 * missing an explicit `tenant_id` predicate).
 */
class AnalyticsController extends Controller
{
    public function __construct(private readonly TenantContext $tenants) {}

    public function summary(Request $request): JsonResponse
    {
        $this->requireAnyRole($request->user(), ['Operations', 'Administrator']);
        $tenantId = $this->tenants->require();

        $requestsByState = DeliveryRequest::query()
            ->where('tenant_id', $tenantId)
            ->selectRaw('state, count(*) as c')
            ->groupBy('state')
            ->pluck('c', 'state');

        $checkinCount = Checkin::query()
            ->where('tenant_id', $tenantId)
            ->count();

        $lateArrivalCount = Checkin::query()
            ->where('tenant_id', $tenantId)
            ->where('late_arrival', true)
            ->count();

        $averageScore = (float) ServiceEvaluation::query()
            ->where('tenant_id', $tenantId)
            ->avg('overall_score');

        return response()->json([
            'tenant_id'       => $tenantId,
            'requests_by_state' => $requestsByState,
            'checkins_total'  => $checkinCount,
            'late_arrivals'   => $lateArrivalCount,
            'avg_evaluation_score' => round($averageScore, 2),
        ]);
    }
}
