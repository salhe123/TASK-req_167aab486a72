<?php

use App\Models\Role;
use App\Services\Rbac\MaskingPolicy;
use Tests\Support\LexSeed;

it('returns the original payload when the user has no allowlist', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant);
    LexSeed::give($user, 'Courier');
    $policy = app(MaskingPolicy::class);
    $out = $policy->filter($user, ['a' => 1, 'b' => 2]);
    expect($out)->toBe(['a' => 1, 'b' => 2]);
});

it('filters to the union of allowlists when any role has one', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant);
    $role = Role::firstOrCreate(
        ['tenant_id' => $tenant->id, 'name' => 'LimitedViewer'],
        ['id' => (string) \Illuminate\Support\Str::uuid(), 'field_view_allowlist' => ['a', 'c']],
    );
    $user->roles()->attach($role->id);

    $policy = app(MaskingPolicy::class);
    $out = $policy->filter($user, ['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4]);
    expect($out)->toBe(['a' => 1, 'c' => 3]);
});
