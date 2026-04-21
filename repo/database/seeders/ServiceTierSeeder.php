<?php

namespace Database\Seeders;

use App\Models\ServiceTier;
use App\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Idempotently seeds the three default tiers per plan §4.1 for every tenant.
 * Run after a new tenant is created (or manually via `php artisan db:seed`).
 */
class ServiceTierSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = config('lexroute.sla.tiers');

        Tenant::query()->chunk(100, function ($tenants) use ($defaults) {
            foreach ($tenants as $tenant) {
                foreach ($defaults as $code => $sla) {
                    ServiceTier::firstOrCreate(
                        ['tenant_id' => $tenant->id, 'code' => $code],
                        ['id' => (string) Str::uuid(), 'sla_minutes' => $sla, 'is_active' => true],
                    );
                }
            }
        });
    }
}
