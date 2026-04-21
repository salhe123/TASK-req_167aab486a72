<?php

namespace App\Http\Resources;

use App\Models\ServiceEvaluation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Plan §5.5 — anonymization at read time:
 *   - non-Admin, non-Operations callers never see `submitted_by_user_id`
 *   - when the courier has < 3 evaluations in the same ISO week, overall_score
 *     and dimensions are nulled out for those callers
 *
 * Admin/Operations always see the full record.
 */
class ServiceEvaluationResource extends JsonResource
{
    // Evaluation responses are consumed by the mobile app directly as a flat
    // object (`res.id`, `res.flagged`), not wrapped in a `data` envelope.
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        /** @var ServiceEvaluation $e */
        $e = $this->resource;
        $user = $request->user();
        $isOps = $user && $user->roles()->whereIn('name', ['Administrator', 'Operations'])->exists();

        $base = [
            'id'                 => $e->id,
            'delivery_request_id'=> $e->delivery_request_id,
            'created_at'         => $e->created_at?->toIso8601String(),
            'dimensions' => [
                'timeliness'      => $e->timeliness,
                'professionalism' => $e->professionalism,
                'handling'        => $e->handling,
                'communication'   => $e->communication,
            ],
            'overall_score' => $e->overall_score,
        ];

        if ($isOps) {
            $base['submitted_by_user_id'] = $e->submitted_by_user_id;
            return $base;
        }

        // Non-Ops: small-sample suppression by ISO week on the courier.
        $courierId = $e->deliveryRequest?->assigned_courier_id;
        $weekCount = 0;
        if ($courierId && $e->created_at) {
            $start = Carbon::parse($e->created_at)->startOfWeek();
            $end = Carbon::parse($e->created_at)->endOfWeek();
            $weekCount = \App\Models\ServiceEvaluation::query()
                ->whereHas('deliveryRequest', fn ($q) => $q->where('assigned_courier_id', $courierId))
                ->whereBetween('created_at', [$start, $end])
                ->count();
        }

        if ($weekCount < 3) {
            $base['overall_score'] = null;
            $base['dimensions'] = null;
        }

        return $base;
    }
}
