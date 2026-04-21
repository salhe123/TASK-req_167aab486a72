<?php

use App\Models\ServiceTier;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('seeds the demo tenant, roles, three users, and default service tiers', function () {
    (new DatabaseSeeder())->run();

    $tenant = Tenant::where('name', 'LexRoute Demo Firm')->first();
    expect($tenant)->not->toBeNull();

    $usernames = User::where('tenant_id', $tenant->id)->pluck('username')->all();
    expect($usernames)
        ->toContain('admin@example.com')
        ->toContain('user@example.com')
        ->toContain('guest@example.com');

    $admin = User::where('username', 'admin@example.com')->first();
    expect($admin->roles->pluck('name')->all())->toContain('Administrator');

    expect(ServiceTier::where('tenant_id', $tenant->id)->pluck('code')->sort()->values()->all())
        ->toBe(['AFTER_HOURS', 'RUSH_2H', 'STANDARD']);

    // Running the seeder again is idempotent.
    (new DatabaseSeeder())->run();
    expect(User::where('tenant_id', $tenant->id)->count())->toBe(3);
});
