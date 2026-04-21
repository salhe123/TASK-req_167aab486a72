<?php

namespace App\Livewire\Attorney;

use App\Models\DeliveryRequest;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class RequestsIndex extends Component
{
    public string $stateFilter = '';

    public function render()
    {
        if (! Auth::check()) {
            return $this->redirectRoute('login');
        }

        $user     = Auth::user();
        $isOpsAdmin = $user->roles()->whereIn('name', ['Operations', 'Administrator'])->exists();

        $q = DeliveryRequest::query()->orderByDesc('created_at');

        // Attorneys may only see their own requests; ops/admin see all.
        if (! $isOpsAdmin) {
            $q->where('attorney_user_id', $user->id);
        }

        if ($this->stateFilter !== '') {
            $q->where('state', $this->stateFilter);
        }

        return view('livewire.attorney.requests-index', [
            'requests' => $q->limit(100)->get(),
        ])->layout('layouts.app');
    }
}
