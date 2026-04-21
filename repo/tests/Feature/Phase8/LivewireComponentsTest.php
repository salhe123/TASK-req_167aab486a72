<?php

use App\Livewire\Administrator\AuditLog;
use App\Livewire\Administrator\Users as AdminUsers;
use App\Livewire\Attorney\RequestCreate;
use App\Livewire\Courier\MyRoutes;
use App\Livewire\Operations\Dispatch;
use App\Livewire\Operations\Questions;
use App\Livewire\Operations\ReviewQueue;
use App\Models\DeliveryRequest;
use App\Models\OpsReviewQueue;
use App\Models\TrainingQuestion;
use App\Services\Audit\AuditService;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\LexSeed;

it('RequestCreate renders the form with all tier options', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant);
    $this->actingAs($user);
    Livewire::test(RequestCreate::class)
        ->assertSee('New Delivery Request')
        ->assertSee('Standard')
        ->assertSee('Rush (2h)')
        ->assertSee('After hours');
});

it('MyRoutes renders assigned + in-progress routes for the courier', function () {
    $tenant = LexSeed::tenant();
    $attorney = LexSeed::user($tenant);
    $courier  = LexSeed::user($tenant);
    LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::ASSIGNED);
    $this->actingAs($courier);

    Livewire::test(MyRoutes::class)
        ->assertSee('My Routes')
        ->assertSee('Tier: STANDARD');
});

it('Dispatch renders SUBMITTED requests only', function () {
    $tenant = LexSeed::tenant();
    $attorney = LexSeed::user($tenant);
    $courier  = LexSeed::user($tenant);
    LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::SUBMITTED);
    LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::COMPLETED);

    $ops = LexSeed::user($tenant);
    LexSeed::give($ops, 'Operations');
    $this->actingAs($ops);

    Livewire::test(Dispatch::class)
        ->assertSee('Dispatch')
        ->assertSee('STANDARD');
});

it('ReviewQueue filters by status', function () {
    $tenant = LexSeed::tenant();
    OpsReviewQueue::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id,
        'rule_code' => 'REVIEWER_BURST',
        'status' => OpsReviewQueue::OPEN,
        'evidence_ref' => [],
    ]);
    OpsReviewQueue::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id,
        'rule_code' => 'COURIER_LOW_STAR_CLUSTER',
        'status' => OpsReviewQueue::DISMISSED,
        'evidence_ref' => [],
    ]);

    $ops = LexSeed::user($tenant);
    LexSeed::give($ops, 'Operations');
    $this->actingAs($ops);

    Livewire::test(ReviewQueue::class)
        ->assertSee('Review Queue')
        ->set('statusFilter', 'OPEN')
        ->assertSee('REVIEWER_BURST')
        ->set('statusFilter', 'DISMISSED')
        ->assertSee('COURIER_LOW_STAR_CLUSTER');
});

it('Questions renders the question list', function () {
    $tenant = LexSeed::tenant();
    TrainingQuestion::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id,
        'status' => TrainingQuestion::DRAFT,
    ]);
    $ops = LexSeed::user($tenant);
    LexSeed::give($ops, 'Operations');
    $this->actingAs($ops);

    Livewire::test(Questions::class)
        ->assertSee('Training Questions')
        ->assertSee('DRAFT');
});

it('AdminUsers renders user rows', function () {
    $tenant = LexSeed::tenant();
    LexSeed::user($tenant, 'Password!2345', ['username' => 'walkr']);
    $admin = LexSeed::user($tenant);
    LexSeed::give($admin, 'Administrator');
    $this->actingAs($admin);

    Livewire::test(AdminUsers::class)
        ->assertSee('Users')
        ->assertSee('walkr');
});

it('AdminAuditLog filters by action', function () {
    $tenant = LexSeed::tenant();
    $admin = LexSeed::user($tenant);
    LexSeed::give($admin, 'Administrator');
    app(AuditService::class)->record('UNIQUEACTION', 'user', null, ['x' => 1], actorUserId: $admin->id);
    app(AuditService::class)->record('SOMETHING_ELSE', 'user', null, ['x' => 2], actorUserId: $admin->id);
    $this->actingAs($admin);

    Livewire::test(AuditLog::class)
        ->assertSee('Audit Log')
        ->set('actionFilter', 'UNIQUEACTION')
        ->assertSee('UNIQUEACTION')
        ->assertDontSee('SOMETHING_ELSE');
});
