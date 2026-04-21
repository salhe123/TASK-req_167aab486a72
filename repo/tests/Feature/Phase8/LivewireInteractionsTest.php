<?php

use App\Livewire\Attorney\RequestCreate;
use App\Livewire\Operations\ReviewQueue;
use App\Models\DeliveryRequest;
use App\Models\OpsReviewQueue;
use App\Models\ServiceTier;
use App\Support\TenantContext;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\LexSeed;

// ────────────────────────────────────────────────────────────────────────────
// RequestCreate — actual submit through DeliveryRequestService.
// ────────────────────────────────────────────────────────────────────────────

function requestCreateSetup(): array {
    $tenant = LexSeed::tenant();
    $attorney = LexSeed::user($tenant);
    LexSeed::give($attorney, 'Attorney');
    LexSeed::serviceTier($tenant, 'STANDARD', 240);
    LexSeed::serviceTier($tenant, 'RUSH_2H',  120);
    $pickup  = LexSeed::location($tenant, ['label' => 'Client Office']);
    $dropoff = LexSeed::location($tenant, ['label' => 'Courthouse']);
    return compact('tenant', 'attorney', 'pickup', 'dropoff');
}

it('RequestCreate submits a STANDARD request and stores createdId', function () {
    ['attorney' => $at, 'pickup' => $p, 'dropoff' => $d] = requestCreateSetup();
    $this->actingAs($at);

    Livewire::test(RequestCreate::class)
        ->set('tier', 'STANDARD')
        ->set('pickup', $p->id)
        ->set('dropoff', $d->id)
        ->set('notes', 'hand-delivered')
        ->call('save')
        ->assertSet('errorCode', null)
        ->assertNotSet('createdId', null);

    expect(DeliveryRequest::query()->where('attorney_user_id', $at->id)->count())->toBe(1);
});

it('RequestCreate surfaces validation errors when pickup/dropoff are missing', function () {
    ['attorney' => $at] = requestCreateSetup();
    $this->actingAs($at);

    Livewire::test(RequestCreate::class)
        ->set('tier', 'STANDARD')
        ->set('pickup', '')
        ->set('dropoff', '')
        ->call('save')
        ->assertHasErrors(['pickup', 'dropoff']);
});

it('RequestCreate surfaces tier_not_entitled when an attorney submits RUSH without capability', function () {
    ['attorney' => $at, 'pickup' => $p, 'dropoff' => $d] = requestCreateSetup();
    $this->actingAs($at);

    Livewire::test(RequestCreate::class)
        ->set('tier', 'RUSH_2H')
        ->set('pickup', $p->id)
        ->set('dropoff', $d->id)
        ->call('save')
        ->assertSet('errorCode', 'tier_not_entitled');

    expect(DeliveryRequest::query()->count())->toBe(0);
});

it('RequestCreate surfaces location_blocked before tier_not_entitled (block-list precedes RBAC)', function () {
    ['tenant' => $t, 'attorney' => $at, 'pickup' => $p, 'dropoff' => $d] = requestCreateSetup();
    LexSeed::block($t, 'LOCATION', $p->id, $at);
    $this->actingAs($at);

    Livewire::test(RequestCreate::class)
        ->set('tier', 'RUSH_2H')     // even though RUSH is also not allowed, block wins
        ->set('pickup', $p->id)
        ->set('dropoff', $d->id)
        ->call('save')
        ->assertSet('errorCode', 'location_blocked');
});

// ────────────────────────────────────────────────────────────────────────────
// ReviewQueue — claim action, permission boundary, invalid state.
// ────────────────────────────────────────────────────────────────────────────

function queueRow(string $tenantId): OpsReviewQueue {
    return OpsReviewQueue::create([
        'id'           => (string) Str::uuid(),
        'tenant_id'    => $tenantId,
        'rule_code'    => 'COURIER_LOW_STAR_CLUSTER',
        'status'       => OpsReviewQueue::OPEN,
        'evidence_ref' => [],
    ]);
}

it('ReviewQueue::claim transitions an OPEN row to IN_REVIEW for an Operations user', function () {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant);
    LexSeed::give($ops, 'Operations');
    $row = queueRow($tenant->id);
    $this->actingAs($ops);

    Livewire::test(ReviewQueue::class)
        ->call('claim', $row->id)
        ->assertSet('errorCode', null);

    expect(OpsReviewQueue::find($row->id)->status)->toBe(OpsReviewQueue::IN_REVIEW);
});

it('ReviewQueue::claim refuses a non-Ops user with errorCode=forbidden and makes no mutation', function () {
    $tenant = LexSeed::tenant();
    $attorney = LexSeed::user($tenant);
    LexSeed::give($attorney, 'Attorney');
    $row = queueRow($tenant->id);
    $this->actingAs($attorney);

    Livewire::test(ReviewQueue::class)
        ->call('claim', $row->id)
        ->assertSet('errorCode', 'forbidden');

    expect(OpsReviewQueue::find($row->id)->status)->toBe(OpsReviewQueue::OPEN);
});

it('ReviewQueue::claim returns invalid_state when the row is not OPEN', function () {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant);
    LexSeed::give($ops, 'Operations');
    $row = queueRow($tenant->id);
    $row->update(['status' => OpsReviewQueue::DISMISSED]);
    $this->actingAs($ops);

    Livewire::test(ReviewQueue::class)
        ->call('claim', $row->id)
        ->assertSet('errorCode', 'invalid_state');
});

it('ReviewQueue::claim returns not_found for a missing row id', function () {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant);
    LexSeed::give($ops, 'Operations');
    $this->actingAs($ops);

    Livewire::test(ReviewQueue::class)
        ->call('claim', '00000000-0000-0000-0000-000000000099')
        ->assertSet('errorCode', 'not_found');
});
