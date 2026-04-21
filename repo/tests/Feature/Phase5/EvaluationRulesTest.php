<?php

use App\Exceptions\DomainException;
use App\Models\DeliveryRequest;
use App\Models\Location;
use App\Models\OpsReviewQueue;
use App\Models\ServiceEvaluation;
use App\Models\ServiceTier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Evaluation\EvaluationService;
use App\Support\TenantContext;
use Illuminate\Support\Str;

function evSeed(): array {
    $tenant = Tenant::factory()->create();
    app(TenantContext::class)->set($tenant->id);
    $courier = User::factory()->forTenant($tenant)->create();
    $submitter = User::factory()->forTenant($tenant)->create();
    return compact('tenant', 'courier', 'submitter');
}

function makeReq(string $tenantId, string $submitterId, string $courierId): DeliveryRequest {
    $p = Location::create([
        'id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'label' => 'P',
        'address_masked' => 'm', 'address_full_encrypted' => 'x',
        'lat_reduced' => 1, 'lng_reduced' => 1, 'lat_full_encrypted' => 'x', 'lng_full_encrypted' => 'x',
    ]);
    $d = Location::create([
        'id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'label' => 'D',
        'address_masked' => 'm', 'address_full_encrypted' => 'x',
        'lat_reduced' => 2, 'lng_reduced' => 2, 'lat_full_encrypted' => 'x', 'lng_full_encrypted' => 'x',
    ]);
    return DeliveryRequest::create([
        'id' => (string) Str::uuid(), 'tenant_id' => $tenantId,
        'attorney_user_id' => $submitterId,
        'service_tier' => 'STANDARD',
        'pickup_location_id' => $p->id, 'dropoff_location_id' => $d->id,
        'assigned_courier_id' => $courierId,
        'state' => DeliveryRequest::COMPLETED,
        'sla_due_at' => now(),
    ]);
}

it('requires a comment when any dimension is 2 or below', function () {
    ['submitter' => $s, 'courier' => $c, 'tenant' => $t] = evSeed();
    $req = makeReq($t->id, $s->id, $c->id);
    $svc = app(EvaluationService::class);

    try {
        $svc->submit($s, $req, ['timeliness' => 2, 'professionalism' => 5, 'handling' => 5, 'communication' => 5]);
        test()->fail('Expected comment_required');
    } catch (DomainException $e) {
        expect($e->code())->toBe('comment_required');
        expect($e->details())->toMatchArray(['missing' => ['comment']]);
    }
});

it('accepts 3-star minimum without a comment', function () {
    ['submitter' => $s, 'courier' => $c, 'tenant' => $t] = evSeed();
    $req = makeReq($t->id, $s->id, $c->id);
    $svc = app(EvaluationService::class);
    $eval = $svc->submit($s, $req, ['timeliness' => 3, 'professionalism' => 5, 'handling' => 5, 'communication' => 5]);
    expect($eval->overall_score)->toBeGreaterThan(0);
});

it('flags COURIER_LOW_STAR_CLUSTER after 3 min-star-1 evaluations in 7 days', function () {
    ['submitter' => $s, 'courier' => $c, 'tenant' => $t] = evSeed();
    $svc = app(EvaluationService::class);

    for ($i = 0; $i < 3; $i++) {
        $req = makeReq($t->id, $s->id, $c->id);
        $svc->submit($s, $req, ['timeliness' => 1, 'professionalism' => 3, 'handling' => 3, 'communication' => 3, 'comment' => 'bad']);
    }

    $hit = OpsReviewQueue::where('rule_code', 'COURIER_LOW_STAR_CLUSTER')->first();
    expect($hit)->not->toBeNull();
});

it('flags REVIEWER_BURST on the 5th submission in 24h', function () {
    ['submitter' => $s, 'courier' => $c, 'tenant' => $t] = evSeed();
    $svc = app(EvaluationService::class);

    for ($i = 0; $i < 5; $i++) {
        $req = makeReq($t->id, $s->id, $c->id);
        $svc->submit($s, $req, ['timeliness' => 5, 'professionalism' => 5, 'handling' => 5, 'communication' => 5]);
    }

    $hit = OpsReviewQueue::where('rule_code', 'REVIEWER_BURST')->first();
    expect($hit)->not->toBeNull();
});
