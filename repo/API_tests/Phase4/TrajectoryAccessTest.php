<?php

use App\Models\DeliveryRequest;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

function trajSetup(): array {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    $courier  = LexSeed::user($tenant, 'Password!2345');
    $ops      = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    LexSeed::give($courier, 'Courier');
    LexSeed::give($ops, 'Operations');
    LexSeed::serviceTier($tenant, 'STANDARD', 240);
    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::IN_PROGRESS);
    return compact('tenant', 'attorney', 'courier', 'ops', 'req');
}

it('courier can read their own trajectory (reduced precision by default)', function () {
    ['courier' => $co, 'req' => $req] = trajSetup();
    \Laravel\Sanctum\Sanctum::actingAs($co);

    $res = $this->getJson("/api/delivery-requests/{$req->id}/trajectory")->assertOk()->json();
    expect($res['full_precision'])->toBeFalse()
        ->and($res['data'])->toBeArray();
});

it('ops can read trajectory without elevation grant', function () {
    ['ops' => $ops, 'req' => $req] = trajSetup();
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $this->getJson("/api/delivery-requests/{$req->id}/trajectory")->assertOk();
});

it('attorney cannot read trajectory (403)', function () {
    ['attorney' => $at, 'req' => $req] = trajSetup();
    \Laravel\Sanctum\Sanctum::actingAs($at);

    $this->getJson("/api/delivery-requests/{$req->id}/trajectory")->assertStatus(403);
});

it('full-precision returned when user holds sensitive_location grant', function () {
    ['courier' => $co, 'req' => $req, 'tenant' => $t] = trajSetup();

    // Create a broad sensitive_location grant (null resource_id covers all locations).
    \App\Models\PermissionGrant::create([
        'id'            => (string) \Illuminate\Support\Str::uuid(),
        'tenant_id'     => $t->id,
        'user_id'       => $co->id,
        'resource_type' => 'sensitive_location',
        'resource_id'   => null,
        'reason'        => 'test elevation',
        'granted_by'    => $co->id,
    ]);

    \Laravel\Sanctum\Sanctum::actingAs($co);
    $res = $this->getJson("/api/delivery-requests/{$req->id}/trajectory")->assertOk()->json();
    expect($res['full_precision'])->toBeTrue();
});

it('trajectory access is audit-logged', function () {
    ['ops' => $ops, 'req' => $req] = trajSetup();
    \Laravel\Sanctum\Sanctum::actingAs($ops);
    $this->getJson("/api/delivery-requests/{$req->id}/trajectory")->assertOk();

    expect(\App\Models\AuditLog::where('action', 'TRAJECTORY_ACCESSED')
        ->where('resource_id', $req->id)->exists())->toBeTrue();
});

it('sensitive_location grant scoped to a different request does not unlock full precision', function () {
    ['courier' => $co, 'req' => $req, 'tenant' => $t, 'attorney' => $at] = trajSetup();

    // Create a second request so we can scope the grant to it specifically.
    $otherReq = LexSeed::deliveryRequest($t, $at, $co, DeliveryRequest::IN_PROGRESS);

    // Grant is scoped to the OTHER request, not $req.
    \App\Models\PermissionGrant::create([
        'id'            => (string) \Illuminate\Support\Str::uuid(),
        'tenant_id'     => $t->id,
        'user_id'       => $co->id,
        'resource_type' => 'sensitive_location',
        'resource_id'   => $otherReq->id,
        'reason'        => 'scoped to other request',
        'granted_by'    => $co->id,
    ]);

    \Laravel\Sanctum\Sanctum::actingAs($co);
    $res = $this->getJson("/api/delivery-requests/{$req->id}/trajectory")->assertOk()->json();
    expect($res['full_precision'])->toBeFalse();
});

it('sensitive_location grant scoped to this request unlocks full precision', function () {
    ['courier' => $co, 'req' => $req, 'tenant' => $t] = trajSetup();

    \App\Models\PermissionGrant::create([
        'id'            => (string) \Illuminate\Support\Str::uuid(),
        'tenant_id'     => $t->id,
        'user_id'       => $co->id,
        'resource_type' => 'sensitive_location',
        'resource_id'   => $req->id,
        'reason'        => 'scoped to this request',
        'granted_by'    => $co->id,
    ]);

    \Laravel\Sanctum\Sanctum::actingAs($co);
    $res = $this->getJson("/api/delivery-requests/{$req->id}/trajectory")->assertOk()->json();
    expect($res['full_precision'])->toBeTrue();
});
