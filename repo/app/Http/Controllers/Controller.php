<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Services\Rbac\RbacService;

abstract class Controller
{
    /**
     * Centralized role check. Replaces scattered `requireRole`/`requireAdmin`
     * /`requireOpsOrAdmin` private methods across individual controllers so
     * authorization is consistent in one place.
     *
     * @param object      $user  Authenticated user (typed loosely for convenience)
     * @param list<string> $roles One of these role names must be present
     */
    protected function requireAnyRole($user, array $roles): void
    {
        if (! $user || ! method_exists($user, 'roles')) {
            throw DomainException::of('forbidden', 'Authentication required.', 401);
        }
        if (! $user->roles()->whereIn('name', $roles)->exists()) {
            throw DomainException::of('forbidden', 'Insufficient role for this action.', 403, [
                'required_any_of' => array_values($roles),
            ]);
        }
    }

    /**
     * Capability-level check via RbacService. Use when a permission grant
     * (resource/action) is the right unit rather than a role name.
     */
    protected function requireCapability($user, string $resource, string $action): void
    {
        if (! $user) {
            throw DomainException::of('forbidden', 'Authentication required.', 401);
        }
        app(RbacService::class)->assert($user, $resource, $action);
    }
}
