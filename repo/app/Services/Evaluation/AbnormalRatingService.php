<?php

namespace App\Services\Evaluation;

use App\Models\DeliveryRequest;
use App\Models\OpsReviewQueue;
use App\Models\ServiceEvaluation;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Plan §5.4 — three rules, each single-query-able. We evaluate all three
 * synchronously against the just-inserted evaluation and record a queue row
 * per match. Evidence is the set of evaluation ids that triggered the match.
 */
class AbnormalRatingService
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly AuditService $audit,
    ) {}

    public function evaluate(ServiceEvaluation $eval): array
    {
        $tenantId = $this->tenants->require();
        $req = $eval->deliveryRequest;
        $courierId = $req?->assigned_courier_id;
        $matches = [];

        // 1) COURIER_LOW_STAR_CLUSTER — 3+ evaluations in last 7 days for this
        //    courier where min(dims) = 1. Only fires if the current evaluation
        //    is tied to a known courier.
        if ($courierId) {
            $clusterIds = ServiceEvaluation::query()
                ->whereHas('deliveryRequest', fn ($q) => $q->where('assigned_courier_id', $courierId))
                ->where('created_at', '>=', now()->subDays(7))
                ->get()
                ->filter(fn ($e) => min($e->dimensions()) === 1)
                ->pluck('id')->all();

            if (count($clusterIds) >= 3) {
                $matches[] = $this->queue($tenantId, 'COURIER_LOW_STAR_CLUSTER', $courierId, null, $clusterIds);
            }
        }

        // 2) REVIEWER_BURST — submitter has 5+ evaluations in last 24h.
        $burstCount = ServiceEvaluation::query()
            ->where('submitted_by_user_id', $eval->submitted_by_user_id)
            ->where('created_at', '>=', now()->subDay())
            ->count();
        if ($burstCount >= 5) {
            $matches[] = $this->queue($tenantId, 'REVIEWER_BURST', null, $eval->submitted_by_user_id, [$eval->id]);
        }

        // 3) REVIEWER_MONOTONE — last 10 evaluations by submitter have identical
        //    dimension vectors.
        $last10 = ServiceEvaluation::query()
            ->where('submitted_by_user_id', $eval->submitted_by_user_id)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
        if ($last10->count() === 10) {
            $ref = $last10->first()->dimensions();
            $allSame = $last10->every(fn ($e) => $e->dimensions() === $ref);
            if ($allSame) {
                $matches[] = $this->queue($tenantId, 'REVIEWER_MONOTONE', null, $eval->submitted_by_user_id, $last10->pluck('id')->all());
            }
        }

        return $matches;
    }

    private function queue(string $tenantId, string $ruleCode, ?string $courierId, ?string $submitterId, array $evidence): OpsReviewQueue
    {
        $row = OpsReviewQueue::query()->create([
            'id'            => (string) Str::uuid(),
            'tenant_id'     => $tenantId,
            'rule_code'     => $ruleCode,
            'courier_id'    => $courierId,
            'submitter_id'  => $submitterId,
            'evidence_ref'  => array_values($evidence),
            'status'        => OpsReviewQueue::OPEN,
        ]);
        $this->audit->record('ABNORMAL_RECHECK_MATCH', 'ops_review_queue', $row->id, [
            'rule_code' => $ruleCode,
            'evidence_count' => count($evidence),
        ]);
        return $row;
    }
}
