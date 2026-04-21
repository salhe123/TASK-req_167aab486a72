<?php

namespace App\Livewire\Courier;

use App\Models\DeliveryRequest;
use App\Services\Auth\AuthService;
use App\Services\Security\DeviceFingerprint;
use App\Support\InternalApiClient;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request as FacadeRequest;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Courier route UI. Per prompt, Livewire mutations go through the decoupled
 * REST API surface (via InternalApiClient) rather than calling domain services
 * directly — preserving the same validation/authorization/audit boundaries
 * external API clients use.
 *
 * For offline resilience, the check-in button flow is also wired to a
 * browser-side enqueue-first path (see the <script> block in the blade):
 * the courier's click enqueues the check-in into an IndexedDB queue and
 * attempts an immediate drain. If the network is up the drain succeeds and
 * the UI refreshes; if offline the entry stays queued and drains automatically
 * when connectivity returns.
 */
class MyRoutes extends Component
{
    use WithFileUploads;

    public ?string $errorCode    = null;
    public ?string $errorMessage = null;

    /** @var array<string, mixed>  stop_id => uploaded file */
    public array $photos = [];

    /**
     * Server-side fallback used by the `wire:click` path on browsers where
     * JS/IndexedDB is unavailable. The primary online+offline path is the
     * enqueue-first JS handler in the blade.
     */
    public function checkin(string $stopId, string $type, InternalApiClient $api): void
    {
        $this->errorCode    = null;
        $this->errorMessage = null;

        if (! Auth::check()) {
            return;
        }

        $photoId = null;
        if (! empty($this->photos[$stopId])) {
            $photoRes = $api->post('/api/checkins/photos', [], ['photo' => $this->photos[$stopId]]);
            if (! $photoRes['ok']) {
                $this->errorCode    = 'photo_upload_failed';
                $this->errorMessage = is_array($photoRes['body']) ? ($photoRes['body']['message'] ?? 'Photo upload failed.') : 'Photo upload failed.';
                return;
            }
            $photoId = $photoRes['body']['photoId'] ?? null;
        }

        $payload = array_filter([
            'type'            => $type,
            'idempotency_key' => (string) Str::uuid(),
            'observed_at'     => now()->toIso8601String(),
            'photo_id'        => $photoId,
        ], fn ($v) => $v !== null);

        $res = $api->post("/api/stops/{$stopId}/checkins", $payload);

        if (! $res['ok']) {
            $body = is_array($res['body']) ? $res['body'] : [];
            $this->errorCode    = $body['error']   ?? 'api_error';
            $this->errorMessage = $body['message'] ?? 'Check-in failed.';
            return;
        }

        if (isset($this->photos[$stopId])) {
            unset($this->photos[$stopId]);
        }
    }

    public function render()
    {
        if (! Auth::check()) {
            return $this->redirectRoute('login');
        }

        $user = Auth::user();
        $courierId = $user->id;
        app(TenantContext::class)->set($user->tenant_id);

        // Short-lived Sanctum token for the browser's offline drain path.
        // Goes through AuthService::issueScopedToken so SessionCapService
        // observes it: every bearer token is bound to an active_sessions row
        // and the 2-session cap applies. EnforceActiveSession middleware
        // rejects any token not matching a live session.
        $fingerprint = DeviceFingerprint::compute(
            userAgent: (string) FacadeRequest::userAgent(),
            ip: (string) FacadeRequest::ip(),
            cookieNonce: (string) FacadeRequest::cookie('lex_fp', ''),
        );
        $apiToken = app(AuthService::class)->issueScopedToken(
            $user,
            $fingerprint,
            'courier-offline',
            now()->addHours(8),
        )['token'];

        $routes = DeliveryRequest::query()
            ->whereIn('state', [DeliveryRequest::ASSIGNED, DeliveryRequest::IN_PROGRESS])
            ->where('assigned_courier_id', $courierId)
            ->with(['stops' => fn ($q) => $q->orderBy('sequence'), 'stops.location', 'stops.checkins'])
            ->orderBy('sla_due_at')
            ->limit(50)->get();

        return view('livewire.courier.my-routes', compact('routes', 'apiToken'))->layout('layouts.app');
    }
}
