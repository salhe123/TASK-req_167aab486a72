<?php

use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

it('rejects a cross-tenant user_roles link at the DB layer', function () {
    $tA   = LexSeed::tenant();
    $userA = LexSeed::user($tA, 'Password!2345');

    $tB   = LexSeed::tenant();
    $roleB = Role::firstOrCreate(
        ['tenant_id' => $tB->id, 'name' => 'Dispatcher'],
        ['id' => (string) Str::uuid(), 'field_view_allowlist' => []],
    );

    // Attempt to directly link userA (tenantA) to roleB (tenantB) via SQL —
    // the integrity trigger should raise a tenant-mismatch exception.
    expect(function () use ($userA, $roleB) {
        DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$userA->tenant_id]);
        DB::table('user_roles')->insert([
            'user_id' => $userA->id,
            'role_id' => $roleB->id,
        ]);
    })->toThrow(\Illuminate\Database\QueryException::class);
});

it('accepts a same-tenant user_roles link', function () {
    $tenant = LexSeed::tenant();
    $user   = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($user, 'Attorney');

    // If the trigger fires on same-tenant links, LexSeed::give() would have thrown.
    expect($user->roles()->where('name', 'Attorney')->exists())->toBeTrue();
});
