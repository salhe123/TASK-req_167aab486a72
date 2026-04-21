<?php

namespace App\Livewire\Attorney;

use App\Exceptions\DomainException;
use App\Models\Location;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Validate;
use Livewire\Component;

class RequestCreate extends Component
{
    #[Validate('required|in:STANDARD,RUSH_2H,AFTER_HOURS')]
    public string $tier = 'STANDARD';

    // Saved-location mode
    #[Validate('required_unless:newPickupMode,true|nullable|uuid')]
    public string $pickup = '';

    #[Validate('required_unless:newDropoffMode,true|nullable|uuid')]
    public string $dropoff = '';

    // Pin-drop mode — pickup
    public bool $newPickupMode = false;
    public ?float $pickupLat = null;
    public ?float $pickupLng = null;
    public string $pickupAddressFull = '';
    public string $pickupLabel = '';

    // Pin-drop mode — dropoff
    public bool $newDropoffMode = false;
    public ?float $dropoffLat = null;
    public ?float $dropoffLng = null;
    public string $dropoffAddressFull = '';
    public string $dropoffLabel = '';

    #[Validate('nullable|string|max:2000')]
    public string $notes = '';

    public ?string $createdId   = null;
    public ?string $errorCode   = null;
    public ?string $errorMessage = null;

    public function save(\App\Support\InternalApiClient $api, TenantContext $tenants): void
    {
        $this->errorCode    = null;
        $this->errorMessage = null;

        $this->validate();

        $user = Auth::user();
        if (! $user) {
            $this->errorCode    = 'unauthenticated';
            $this->errorMessage = 'You must be logged in to submit a request.';
            return;
        }

        $tenants->set($user->tenant_id);

        try {
            $pickupId  = $this->resolveLocationIdViaApi($api, 'pickup');
            $dropoffId = $this->resolveLocationIdViaApi($api, 'dropoff');
        } catch (DomainException $e) {
            $this->errorCode    = $e->code();
            $this->errorMessage = $e->getMessage();
            return;
        }

        // Create the delivery request through the REST API boundary.
        $res = $api->post('/api/delivery-requests', [
            'service_tier'        => $this->tier,
            'pickup_location_id'  => $pickupId,
            'dropoff_location_id' => $dropoffId,
            'notes'               => $this->notes ?: null,
        ]);

        if (! $res['ok']) {
            $body = is_array($res['body']) ? $res['body'] : [];
            $this->errorCode    = $body['error']   ?? 'api_error';
            $this->errorMessage = $body['message'] ?? 'Request creation failed.';
            return;
        }

        $this->createdId = $res['body']['id'] ?? null;
        $this->reset(['pickup', 'dropoff', 'notes', 'pickupLat', 'pickupLng', 'pickupAddressFull',
            'pickupLabel', 'dropoffLat', 'dropoffLng', 'dropoffAddressFull', 'dropoffLabel',
            'newPickupMode', 'newDropoffMode']);
    }

    private function resolveLocationIdViaApi(\App\Support\InternalApiClient $api, string $side): string
    {
        $newMode = $side === 'pickup' ? $this->newPickupMode : $this->newDropoffMode;
        $savedId = $side === 'pickup' ? $this->pickup : $this->dropoff;
        $lat     = $side === 'pickup' ? $this->pickupLat : $this->dropoffLat;
        $lng     = $side === 'pickup' ? $this->pickupLng : $this->dropoffLng;
        $address = $side === 'pickup' ? $this->pickupAddressFull : $this->dropoffAddressFull;
        $label   = $side === 'pickup' ? $this->pickupLabel : $this->dropoffLabel;

        if (! $newMode) {
            if (empty($savedId)) {
                throw DomainException::of('validation_failed', ucfirst($side) . ' location is required.', 422);
            }
            return $savedId;
        }

        if (empty($address)) {
            throw DomainException::of('validation_failed', 'Please enter a full address for the ' . $side . ' location.', 422);
        }

        $payload = [
            'label'       => $label ?: ($side === 'pickup' ? 'Pickup' : 'Dropoff'),
            'addressFull' => $address,
        ];
        if ($lat !== null && $lng !== null) {
            $payload['latFull'] = $lat;
            $payload['lngFull'] = $lng;
        }

        $res = $api->post('/api/locations', $payload);

        if (! $res['ok']) {
            $body = is_array($res['body']) ? $res['body'] : [];
            throw DomainException::of(
                $body['error']   ?? 'api_error',
                $body['message'] ?? 'Location creation failed.',
                $res['status'] ?: 422,
            );
        }

        return $res['body']['data']['id'] ?? $res['body']['id'] ?? '';
    }

    public function render()
    {
        $locations = [];
        if ($user = Auth::user()) {
            app(TenantContext::class)->set($user->tenant_id);
            $locations = Location::query()->orderBy('label')->limit(50)->get(['id', 'label']);
        }
        return view('livewire.attorney.request-create', compact('locations'))->layout('layouts.app');
    }
}
