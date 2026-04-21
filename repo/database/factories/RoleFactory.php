<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    public function definition(): array
    {
        return [
            'id'                   => (string) Str::uuid(),
            'tenant_id'            => Tenant::factory(),
            'name'                 => fake()->randomElement(['Attorney', 'Courier', 'Operations', 'Administrator']),
            'field_view_allowlist' => [],
        ];
    }

    public function administrator(): self
    {
        return $this->state(fn () => ['name' => 'Administrator']);
    }

    public function courier(): self
    {
        return $this->state(fn () => ['name' => 'Courier']);
    }
}
