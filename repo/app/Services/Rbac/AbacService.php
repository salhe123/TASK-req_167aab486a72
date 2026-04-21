<?php

namespace App\Services\Rbac;

use App\Models\DeliveryRequest;
use App\Models\User;

/**
 * Attribute-based access rules (plan §6.6). Keep each rule explicit rather
 * than declarative — the surface area is small and the cost of one bug here
 * is large.
 */
class AbacService
{
    public function can(User $user, string $action, mixed $record): bool
    {
        return match ($action) {
            'delivery_request:update' => $this->canUpdateDeliveryRequest($user, $record),
            'delivery_request:read'   => $this->canReadDeliveryRequest($user, $record),
            'evaluation:read:full'    => $this->isOpsOrAdmin($user),
            default => false,
        };
    }

    private function canUpdateDeliveryRequest(User $user, DeliveryRequest $r): bool
    {
        return $r->assigned_courier_id === $user->id
            && in_array($r->state, [DeliveryRequest::ASSIGNED, DeliveryRequest::IN_PROGRESS], true);
    }

    private function canReadDeliveryRequest(User $user, DeliveryRequest $r): bool
    {
        if ($this->isOpsOrAdmin($user)) return true;
        if ($r->attorney_user_id === $user->id) return true;
        if ($r->assigned_courier_id === $user->id) return true;
        return false;
    }

    private function isOpsOrAdmin(User $user): bool
    {
        return $user->roles()->whereIn('name', ['Operations', 'Administrator'])->exists();
    }
}
