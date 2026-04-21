<?php

namespace App\Services\Rbac;

use App\Exceptions\DomainException;
use App\Models\AllowBlockListEntry;

/**
 * Plan §0 invariant 2: block-list hits are a hard veto BEFORE RBAC.
 *
 * Precedence semantics:
 *   - ALLOW entries override BLOCK entries for the same (target_type, target_id).
 *     This lets an operator explicitly whitelist a specific location or courier
 *     that would otherwise match a broader block rule.
 *   - In the absence of an ALLOW entry, any BLOCK entry rejects the operation.
 *   - Lack of any entry = permitted (the list is a deny/permit list, not a
 *     closed access control).
 */
class AllowBlockService
{
    public function check(string $targetType, string $targetId, string $mode = 'BLOCK'): ?AllowBlockListEntry
    {
        return AllowBlockListEntry::query()
            ->where('target_type', $targetType)
            ->where('target_id', $targetId)
            ->where('mode', $mode)
            ->first();
    }

    public function assertNotBlocked(string $targetType, string $targetId): void
    {
        // ALLOW overrides BLOCK — if the target has an explicit allow entry,
        // permit the operation regardless of any concurrent block entry.
        if ($this->check($targetType, $targetId, 'ALLOW')) {
            return;
        }

        $hit = $this->check($targetType, $targetId, 'BLOCK');
        if ($hit) {
            $code = $targetType === 'LOCATION' ? 'location_blocked' : 'courier_blocked';
            throw DomainException::of($code, 'Target is on the block list.', 403, [
                'target_type' => $targetType,
                'target_id'   => $targetId,
            ]);
        }
    }
}
