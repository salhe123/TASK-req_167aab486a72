<?php

namespace App\Services\Rbac;

use App\Exceptions\DomainException;
use App\Models\User;

/**
 * Maps service-tier codes to the required RBAC capability string (plan §6.4).
 * STANDARD is always allowed; RUSH_2H and AFTER_HOURS require a capability.
 */
class TierEntitlementService
{
    private const REQUIREMENTS = [
        'STANDARD'    => null,
        'RUSH_2H'     => 'tier:create:rush',
        'AFTER_HOURS' => 'tier:create:after_hours',
    ];

    public function assertCanCreate(User $user, string $tierCode): void
    {
        $capability = self::REQUIREMENTS[$tierCode] ?? null;
        if ($capability === null) {
            return;
        }
        // Capability strings are "resource:action" where action itself can
        // contain ':' (e.g. "create:rush"). Split on the first ':' only.
        [$resource, $action] = explode(':', $capability, 2) + [null, null];

        $has = $user->roles()
            ->whereHas('permissions', function ($q) use ($resource, $action) {
                $q->where('resource', $resource)->where('action', $action);
            })->exists();

        if (! $has) {
            throw DomainException::of('tier_not_entitled', 'You are not entitled to create this service tier.', 403, [
                'tier' => $tierCode,
                'required_capability' => $capability,
            ]);
        }
    }
}
