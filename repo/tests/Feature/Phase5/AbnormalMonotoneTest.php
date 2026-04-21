<?php

use App\Models\DeliveryRequest;
use App\Models\OpsReviewQueue;
use App\Services\Evaluation\EvaluationService;
use Tests\Support\LexSeed;

it('flags REVIEWER_MONOTONE when last 10 evaluations have identical dimensions', function () {
    $tenant = LexSeed::tenant();
    $submitter = LexSeed::user($tenant);
    $courier = LexSeed::user($tenant);

    $svc = app(EvaluationService::class);
    for ($i = 0; $i < 10; $i++) {
        $req = LexSeed::deliveryRequest($tenant, $submitter, $courier, DeliveryRequest::COMPLETED);
        $svc->submit($submitter, $req, [
            'timeliness' => 4, 'professionalism' => 4, 'handling' => 4, 'communication' => 4,
        ]);
    }

    expect(OpsReviewQueue::where('rule_code', 'REVIEWER_MONOTONE')->exists())->toBeTrue();
});
