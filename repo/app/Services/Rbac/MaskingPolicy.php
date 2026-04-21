<?php

namespace App\Services\Rbac;

use App\Models\User;

/**
 * Per-role field allowlist for serialized resources. Roles with an empty
 * allowlist (default) see everything that's not explicitly sensitive; roles
 * with a non-empty allowlist see only those fields.
 */
class MaskingPolicy
{
    public function filter(User $user, array $payload): array
    {
        $allowlist = $this->merged($user);
        if (empty($allowlist)) return $payload;
        return array_intersect_key($payload, array_flip($allowlist));
    }

    private function merged(User $user): array
    {
        $lists = $user->roles()->pluck('field_view_allowlist')->all();
        $all = [];
        foreach ($lists as $list) {
            if (is_array($list)) $all = array_merge($all, $list);
        }
        return array_values(array_unique(array_filter($all, 'is_string')));
    }
}
