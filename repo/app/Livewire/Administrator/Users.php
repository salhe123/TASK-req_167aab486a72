<?php

namespace App\Livewire\Administrator;

use App\Models\Role;
use App\Models\User;
use App\Support\InternalApiClient;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Users extends Component
{
    public ?string $flash      = null;
    public ?string $flashError = null;

    /** Most recent admin-reset temporary password, shown once to the admin. */
    public ?string $lastTempPassword = null;

    public string $assignUserId = '';
    public string $assignRoleId = '';

    public function reset_(string $userId, InternalApiClient $api): void
    {
        $this->clearFlash();
        $res = $api->post("/api/auth/admin-reset/{$userId}");
        if (! $res['ok']) {
            $this->flashError = $this->extractMessage($res, 'Reset failed.');
            return;
        }
        $this->lastTempPassword = $res['body']['temporary_password'] ?? null;
        $this->flash = 'Password reset. Share the temporary password with the user securely.';
    }

    public function unlock(string $userId, InternalApiClient $api): void
    {
        $this->clearFlash();
        $res = $api->post("/api/auth/admin-unlock/{$userId}");
        if (! $res['ok']) {
            $this->flashError = $this->extractMessage($res, 'Unlock failed.');
            return;
        }
        $this->flash = 'User unlocked.';
    }

    public function openAssign(string $userId): void
    {
        $this->clearFlash();
        $this->assignUserId = $userId;
        $this->assignRoleId = '';
    }

    public function cancelAssign(): void
    {
        $this->assignUserId = '';
        $this->assignRoleId = '';
    }

    public function assignRole(InternalApiClient $api): void
    {
        $this->validate([
            'assignUserId' => 'required|uuid',
            'assignRoleId' => 'required|uuid',
        ]);
        $res = $api->post("/api/admin/users/{$this->assignUserId}/roles", [
            'role_id' => $this->assignRoleId,
        ]);
        if (! $res['ok']) {
            $this->flashError = $this->extractMessage($res, 'Role assignment failed.');
            return;
        }
        $this->flash = 'Role assigned.';
        $this->cancelAssign();
    }

    public function unassignRole(string $userId, string $roleId, InternalApiClient $api): void
    {
        $this->clearFlash();
        $res = $api->delete("/api/admin/users/{$userId}/roles/{$roleId}");
        if (! $res['ok']) {
            $this->flashError = $this->extractMessage($res, 'Role removal failed.');
            return;
        }
        $this->flash = 'Role removed.';
    }

    private function clearFlash(): void
    {
        $this->flash            = null;
        $this->flashError       = null;
        $this->lastTempPassword = null;
    }

    private function extractMessage(array $res, string $fallback): string
    {
        $body = is_array($res['body']) ? $res['body'] : [];
        return $body['message'] ?? $fallback;
    }

    public function render()
    {
        if (! Auth::check()) return $this->redirectRoute('login');

        $authUser = Auth::user();
        $this->requireAdmin($authUser);

        $tenantId = $authUser->tenant_id;
        $users    = User::query()
            ->where('tenant_id', $tenantId)
            ->with('roles')
            ->orderBy('username')
            ->limit(200)->get();
        $roles = Role::query()->where('tenant_id', $tenantId)->orderBy('name')->get();

        return view('livewire.administrator.users', compact('users', 'roles'))->layout('layouts.app');
    }

    private function requireAdmin($user): void
    {
        if (! $user->roles()->where('name', 'Administrator')->exists()) {
            abort(403);
        }
    }
}
