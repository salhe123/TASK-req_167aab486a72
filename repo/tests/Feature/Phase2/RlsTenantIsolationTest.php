<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Laravel connects as the bootstrap user `lexroute` (SUPERUSER), which
 * bypasses RLS even with FORCE ROW LEVEL SECURITY. Tests that verify the
 * policy actually filters rows temporarily `SET ROLE lexroute_rls` so the
 * queries run as a plain non-superuser role. RESET ROLE restores the
 * original connection role before the test ends.
 */
function withRlsRole(callable $fn): mixed
{
    DB::statement('SET ROLE lexroute_rls');
    try {
        return $fn();
    } finally {
        DB::statement('RESET ROLE');
    }
}

it('RLS is fail-closed: empty tenant_id context returns zero rows', function () {
    $tenant = Tenant::factory()->create(['name' => 'Isolated']);
    User::factory()->forTenant($tenant)->create(['username' => 'charlie']);

    DB::statement("SELECT set_config('app.tenant_id', '', false)");

    $rows = withRlsRole(fn () => DB::table('users')->pluck('username')->all());

    expect($rows)->not->toContain('charlie');
});

it('RLS blocks cross-tenant reads even without the Eloquent scope', function () {
    $tenantA = Tenant::factory()->create(['name' => 'A']);
    $tenantB = Tenant::factory()->create(['name' => 'B']);

    User::factory()->forTenant($tenantA)->create(['username' => 'alice']);
    User::factory()->forTenant($tenantB)->create(['username' => 'bob']);

    DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$tenantA->id]);
    $rowsA = withRlsRole(fn () => DB::table('users')->pluck('username')->all());
    expect($rowsA)->toContain('alice')->not->toContain('bob');

    DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$tenantB->id]);
    $rowsB = withRlsRole(fn () => DB::table('users')->pluck('username')->all());
    expect($rowsB)->toContain('bob')->not->toContain('alice');

    DB::statement("SELECT set_config('app.tenant_id', '', false)");
});
