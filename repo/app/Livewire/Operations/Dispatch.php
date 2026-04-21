<?php

namespace App\Livewire\Operations;

use App\Models\DeliveryRequest;
use App\Models\Location;
use App\Models\User;
use App\Support\InternalApiClient;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Dispatch extends Component
{
    public string $selectedId = '';
    public string $courierId = '';
    public string $pickupId = '';
    public string $dropoffId = '';
    public ?string $flash = null;
    public ?string $flashError = null;

    public function assign(InternalApiClient $api): void
    {
        $this->validate([
            'selectedId' => 'required|uuid',
            'courierId'  => 'required|uuid',
            'pickupId'   => 'required|uuid',
            'dropoffId'  => 'required|uuid',
        ]);

        // Route the assignment through the REST API surface.
        $res = $api->post("/api/delivery-requests/{$this->selectedId}:assign", [
            'courier_user_id' => $this->courierId,
            'stops' => [
                ['location_id' => $this->pickupId,  'stop_type' => 'PICKUP', 'mile_estimate' => null],
                ['location_id' => $this->dropoffId, 'stop_type' => 'DROP',   'mile_estimate' => null],
            ],
        ]);

        if (! $res['ok']) {
            $body = is_array($res['body']) ? $res['body'] : [];
            $this->flashError = $body['message'] ?? 'Assignment failed.';
            $this->flash      = null;
            return;
        }

        $this->flash      = 'Request assigned successfully.';
        $this->flashError = null;
        $this->reset(['selectedId', 'courierId', 'pickupId', 'dropoffId']);
    }

    public function render()
    {
        if (! Auth::check()) {
            return $this->redirectRoute('login');
        }

        $user = Auth::user();
        if (! $user->roles()->whereIn('name', ['Operations', 'Administrator'])->exists()) {
            abort(403);
        }

        $pending   = DeliveryRequest::query()->where('state', DeliveryRequest::SUBMITTED)->limit(100)->get();
        $couriers  = User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'Courier'))
            ->orderBy('display_name')
            ->get();
        $locations = Location::query()->orderBy('label')->limit(500)->get();

        return view('livewire.operations.dispatch', compact('pending', 'couriers', 'locations'))
            ->layout('layouts.app');
    }
}
