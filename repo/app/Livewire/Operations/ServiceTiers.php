<?php

namespace App\Livewire\Operations;

use App\Models\ServiceTier;
use App\Support\InternalApiClient;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class ServiceTiers extends Component
{
    public bool $showForm = false;
    public string $editingId = '';
    public string $code = '';
    public int $slaMins = 240;
    public bool $isActive = true;
    public ?string $flash = null;
    public ?string $flashError = null;

    public function openCreate(): void
    {
        $this->reset(['editingId', 'code', 'slaMins', 'isActive']);
        $this->slaMins  = 240;
        $this->isActive = true;
        $this->showForm = true;
    }

    public function openEdit(string $id): void
    {
        $t = ServiceTier::query()->find($id);
        if (! $t) return;
        $this->editingId = $id;
        $this->code      = $t->code;
        $this->slaMins   = $t->sla_minutes;
        $this->isActive  = (bool) $t->is_active;
        $this->showForm  = true;
    }

    public function save(InternalApiClient $api): void
    {
        $this->validate([
            'code'    => 'required|string|max:50|alpha_dash',
            'slaMins' => 'required|integer|min:1',
        ]);

        if ($this->editingId) {
            $res = $api->put("/api/service-tiers/{$this->editingId}", [
                'sla_minutes' => $this->slaMins,
                'is_active'   => $this->isActive,
            ]);
        } else {
            $res = $api->post('/api/service-tiers', [
                'code'        => strtoupper($this->code),
                'sla_minutes' => $this->slaMins,
                'is_active'   => $this->isActive,
            ]);
        }

        if (! $res['ok']) {
            $body = is_array($res['body']) ? $res['body'] : [];
            $this->flashError = $body['message'] ?? 'Save failed.';
            $this->flash      = null;
            return;
        }

        $this->flash    = 'Service tier saved.';
        $this->flashError = null;
        $this->showForm = false;
        $this->reset(['editingId', 'code', 'slaMins', 'isActive']);
    }

    public function cancelForm(): void
    {
        $this->showForm = false;
    }

    public function render()
    {
        if (! Auth::check()) return $this->redirectRoute('login');

        $user = Auth::user();
        if (! $user->roles()->whereIn('name', ['Operations', 'Administrator'])->exists()) {
            abort(403);
        }

        $tiers = ServiceTier::query()->orderBy('code')->get();
        return view('livewire.operations.service-tiers', compact('tiers'))->layout('layouts.app');
    }
}
