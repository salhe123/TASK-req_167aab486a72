<?php

namespace App\Services\Rbac;

use App\Models\PermissionGrant;
use App\Models\User;

/**
 * Thin helper that answers "does this user currently hold an active grant for
 * this (resource_type [, resource_id]) ?"
 *
 * Grants are re-checked on every request (plan §3.6) — never cache the answer
 * in the session token.
 */
class PermissionGrantChecker
{
    public function userHasGrant(User $user, string $resourceType, ?string $resourceId = null): bool
    {
        $q = PermissionGrant::query()
            ->where('user_id', $user->id)
            ->where('resource_type', $resourceType)
            ->active();

        if ($resourceId !== null) {
            $q->where(function ($q) use ($resourceId) {
                $q->whereNull('resource_id')->orWhere('resource_id', $resourceId);
            });
        }

        return $q->exists();
    }
}
