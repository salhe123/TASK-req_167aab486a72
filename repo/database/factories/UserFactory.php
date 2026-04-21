<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Security\Argon2Hasher;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'id'                   => (string) Str::uuid(),
            'tenant_id'            => Tenant::factory(),
            'username'             => fake()->unique()->userName(),
            'password_hash'        => app(Argon2Hasher::class)->hash('P4ssw0rd!TestTest'),
            'failed_attempts'      => 0,
            'locked_until'         => null,
            'must_change_password' => false,
            'is_active'            => true,
            'display_name'         => fake()->name(),
        ];
    }

    public function withPassword(string $password): self
    {
        return $this->state(fn () => [
            'password_hash' => app(Argon2Hasher::class)->hash($password),
        ]);
    }

    public function lockedOut(): self
    {
        return $this->state(fn () => [
            'failed_attempts' => 5,
            'locked_until'    => now()->addMinutes(15),
        ]);
    }

    public function forTenant(Tenant $tenant): self
    {
        return $this->state(fn () => ['tenant_id' => $tenant->id]);
    }
}
