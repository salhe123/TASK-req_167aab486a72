<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceEvaluationResource;
use App\Models\DeliveryRequest;
use App\Models\ServiceEvaluation;
use App\Services\Evaluation\EvaluationService;
use Illuminate\Http\Request;

class EvaluationController extends Controller
{
    public function __construct(private readonly EvaluationService $service) {}

    public function submit(Request $request, string $deliveryRequestId)
    {
        $req = DeliveryRequest::query()->find($deliveryRequestId);
        if (! $req) {
            throw DomainException::of('not_found', 'Delivery request not found.', 404);
        }

        // Only the attorney who created the request may evaluate it.
        if ($req->attorney_user_id !== $request->user()->id) {
            throw DomainException::of('forbidden', 'Only the requesting attorney may evaluate this delivery.', 403);
        }

        // Request must be completed before an evaluation can be submitted.
        if ($req->state !== DeliveryRequest::COMPLETED) {
            throw DomainException::of('invalid_state', 'Evaluations can only be submitted for completed deliveries.', 409, [
                'state' => $req->state,
            ]);
        }

        $data = $request->validate([
            'timeliness'      => ['required', 'integer', 'min:1', 'max:5'],
            'professionalism' => ['required', 'integer', 'min:1', 'max:5'],
            'handling'        => ['required', 'integer', 'min:1', 'max:5'],
            'communication'   => ['required', 'integer', 'min:1', 'max:5'],
            'comment'         => ['nullable', 'string', 'max:10000'],
        ]);

        $eval    = $this->service->submit($request->user(), $req, $data);
        $flagged = \App\Models\OpsReviewQueue::query()->where('tenant_id', $eval->tenant_id)
            ->where('status', \App\Models\OpsReviewQueue::OPEN)
            ->where(function ($q) use ($eval) {
                $q->where('submitter_id', $eval->submitted_by_user_id)
                  ->orWhere('courier_id', $eval->deliveryRequest?->assigned_courier_id);
            })->exists();

        // Use toArray() directly rather than ->additional(): Laravel's
        // ResourceResponse forces a `data` wrapper when additional keys are
        // present, even on resources that set `$wrap = null`.
        $payload = (new ServiceEvaluationResource($eval))->toArray($request);
        $payload['flagged'] = $flagged;
        return response()->json($payload, 201);
    }

    public function showMine(Request $request, string $id)
    {
        $eval = ServiceEvaluation::query()->find($id);
        if (! $eval) {
            throw DomainException::of('not_found', 'Evaluation not found.', 404);
        }

        $user = $request->user();
        $isOpsOrAdmin = $user->roles()->whereIn('name', ['Operations', 'Administrator'])->exists();

        // Non-privileged callers may only read evaluations they submitted.
        if (! $isOpsOrAdmin && $eval->submitted_by_user_id !== $user->id) {
            throw DomainException::of('forbidden', 'You do not have access to this evaluation.', 403);
        }

        return new ServiceEvaluationResource($eval);
    }
}
