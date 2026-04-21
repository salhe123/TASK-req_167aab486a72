<?php

namespace App\Livewire\Operations;

use App\Models\AllowBlockListEntry;
use App\Support\InternalApiClient;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class AllowBlock extends Component
{
    public string $targetType = 'COURIER';
    public string $targetId = '';
    public string $mode = 'BLOCK';
    public string $reason = '';
    public ?string $flash = null;
    public ?string $flashError = null;

    public function add(InternalApiClient $api): void
    {
        $this->validate([
            // Keep UI options aligned with the API contract.
            'targetType' => 'required|in:COURIER,LOCATION',
            'targetId'   => 'required|uuid',
            'mode'       => 'required|in:BLOCK,ALLOW',
            'reason'     => 'required|string|max:500',
        ]);

        $res = $api->post('/api/allow-block', [
            'target_type' => $this->targetType,
            'target_id'   => $this->targetId,
            'mode'        => $this->mode,
            'reason'      => $this->reason,
        ]);

        if (! $res['ok']) {
            $body = is_array($res['body']) ? $res['body'] : [];
            $this->flashError = $body['message'] ?? 'Add failed.';
            $this->flash      = null;
            return;
        }

        $this->flash      = 'Entry added.';
        $this->flashError = null;
        $this->reset(['targetId', 'reason']);
    }

    public function remove(string $id, InternalApiClient $api): void
    {
        $res = $api->delete("/api/allow-block/{$id}");
        if (! $res['ok']) {
            $body = is_array($res['body']) ? $res['body'] : [];
            $this->flashError = $body['message'] ?? 'Remove failed.';
            return;
        }
        $this->flash = 'Entry removed.';
    }

    public function render()
    {
        if (! Auth::check()) return $this->redirectRoute('login');

        $user = Auth::user();
        if (! $user->roles()->whereIn('name', ['Operations', 'Administrator'])->exists()) {
            abort(403);
        }

        $entries = AllowBlockListEntry::query()
            ->orderByDesc('created_at')
            ->limit(200)
            ->get();

        return view('livewire.operations.allow-block', compact('entries'))->layout('layouts.app');
    }
}
