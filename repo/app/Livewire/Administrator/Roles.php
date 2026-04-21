<?php

namespace App\Livewire\Administrator;

use App\Models\Role;
use App\Support\InternalApiClient;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Roles extends Component
{
    public string $newRoleName = '';
    public ?string $flash      = null;
    public ?string $flashError = null;

    public function create(InternalApiClient $api): void
    {
        $this->validate([
            'newRoleName' => 'required|string|max:50|regex:/^[A-Za-z][A-Za-z0-9_-]*$/',
        ]);

        $res = $api->post('/api/admin/roles', ['name' => $this->newRoleName]);
        if (! $res['ok']) {
            $body = is_array($res['body']) ? $res['body'] : [];
            $this->flashError = $body['message'] ?? 'Create failed.';
            return;
        }
        $this->flash       = "Role '{$this->newRoleName}' created.";
        $this->newRoleName = '';
    }

    public function render()
    {
        if (! Auth::check()) return $this->redirectRoute('login');
        $user = Auth::user();
        if (! $user->roles()->where('name', 'Administrator')->exists()) {
            abort(403);
        }

        $roles = Role::query()
            ->where('tenant_id', $user->tenant_id)
            ->withCount('users')
            ->orderBy('name')
            ->get();

        return view('livewire.administrator.roles', compact('roles'))->layout('layouts.app');
    }
}
