<?php

namespace App\Services\Rbac;

use App\Models\User;

/**
 * Static resource/action catalog check. The actual role-permission binding
 * lives in the DB (role_permissions). This service is stateless and cached
 * per-request through a small array.
 */
class RbacService
{
    private array $cache = [];

    public function allows(User $user, string $resource, string $action): bool
    {
        $key = "{$user->id}:{$resource}:{$action}";
        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }
        $allowed = $user->roles()
            ->whereHas('permissions', function ($q) use ($resource, $action) {
                $q->where('resource', $resource)->where('action', $action);
            })->exists();
        return $this->cache[$key] = $allowed;
    }

    public function assert(User $user, string $resource, string $action): void
    {
        if (! $this->allows($user, $resource, $action)) {
            throw \App\Exceptions\DomainException::of('forbidden', 'Missing capability.', 403, [
                'resource' => $resource, 'action' => $action,
            ]);
        }
    }
}
