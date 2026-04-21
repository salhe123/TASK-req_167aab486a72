<?php

namespace App\Livewire\Administrator;

use App\Models\AuditLog as AuditLogModel;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class AuditLog extends Component
{
    public string $actionFilter = '';

    public function render()
    {
        if (! Auth::check()) {
            return $this->redirectRoute('login');
        }

        $user = Auth::user();
        if (! $user->roles()->where('name', 'Administrator')->exists()) {
            abort(403);
        }

        $q = AuditLogModel::query()->orderByDesc('created_at');
        if ($this->actionFilter !== '') {
            $q->where('action', $this->actionFilter);
        }
        return view('livewire.administrator.audit-log', [
            'logs' => $q->limit(200)->get(),
        ])->layout('layouts.app');
    }
}
