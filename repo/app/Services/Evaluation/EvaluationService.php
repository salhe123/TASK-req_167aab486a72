<?php

namespace App\Services\Evaluation;

use App\Exceptions\DomainException;
use App\Models\DeliveryRequest;
use App\Models\ServiceEvaluation;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Crypto\PgcryptoCipher;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EvaluationService
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly PgcryptoCipher $cipher,
        private readonly AbnormalRatingService $abnormal,
        private readonly AuditService $audit,
    ) {}

    public function submit(User $submitter, DeliveryRequest $req, array $input): ServiceEvaluation
    {
        // One evaluation per (request, submitter). A DB unique constraint is the
        // authoritative guard; this pre-check gives a deterministic 409 error.
        $existing = ServiceEvaluation::query()
            ->where('delivery_request_id', $req->id)
            ->where('submitted_by_user_id', $submitter->id)
            ->exists();
        if ($existing) {
            throw DomainException::of(
                'evaluation_already_submitted',
                'You have already submitted an evaluation for this delivery.',
                409,
                ['delivery_request_id' => $req->id],
            );
        }

        $dims = [
            'timeliness'      => (int) $input['timeliness'],
            'professionalism' => (int) $input['professionalism'],
            'handling'        => (int) $input['handling'],
            'communication'   => (int) $input['communication'],
        ];
        foreach ($dims as $k => $v) {
            if ($v < 1 || $v > 5) {
                throw DomainException::of('validation_failed', "Dimension {$k} must be between 1 and 5.", 422, [
                    'errors' => [$k => ['between 1 and 5']],
                ]);
            }
        }

        $min = min($dims);
        $comment = $input['comment'] ?? null;
        if ($min <= 2 && empty($comment)) {
            throw DomainException::of('comment_required', 'A comment is required when any dimension is 2 or lower.', 422, [
                'missing' => ['comment'],
            ]);
        }

        $mean = array_sum($dims) / count($dims);
        // Half-away-from-zero rounding via bcmath to avoid float-final-step drift (plan §5.3).
        $overall = (float) bcdiv((string) (int) round($mean * 10, 0, PHP_ROUND_HALF_UP), '10', 1);

        $cipherBlob = $comment !== null ? $this->cipher->encrypt((string) $comment) : null;

        return DB::transaction(function () use ($submitter, $req, $dims, $overall, $cipherBlob) {
            $eval = ServiceEvaluation::query()->create([
                'id'                   => (string) Str::uuid(),
                'tenant_id'            => $this->tenants->require(),
                'delivery_request_id'  => $req->id,
                'submitted_by_user_id' => $submitter->id,
                'timeliness'           => $dims['timeliness'],
                'professionalism'      => $dims['professionalism'],
                'handling'             => $dims['handling'],
                'communication'        => $dims['communication'],
                'overall_score'        => $overall,
                'comment_encrypted'    => $cipherBlob,
                'created_at'           => now(),
            ]);

            $this->audit->record('EVALUATION_SUBMITTED', 'service_evaluation', $eval->id, [
                'dims' => $dims,
                'overall' => $overall,
            ], actorUserId: $submitter->id);

            $this->abnormal->evaluate($eval);

            return $eval;
        });
    }
}
