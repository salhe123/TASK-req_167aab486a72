<?php

namespace App\Livewire\Operations;

use App\Models\OpsReviewQueue;
use App\Support\InternalApiClient;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class ReviewQueue extends Component
{
    public string $statusFilter = 'OPEN';
    public ?string $errorCode = null;
    public ?string $errorMessage = null;
    public ?string $flash = null;

    // Dismiss/action form state.
    public string $activeId = '';
    public string $resolutionNote = '';
    public string $abTargetType = 'COURIER';
    public string $abTargetId = '';
    public string $abMode = 'BLOCK';
    public bool $abEnabled = false;

    public function claim(string $id, InternalApiClient $api): void
    {
        $this->clearMessages();
        $res = $api->post("/api/ops/review-queue/{$id}:claim");
        $this->handle($res, 'Row claimed.');
    }

    public function openDismiss(string $id): void
    {
        $this->clearMessages();
        $this->activeId       = $id;
        $this->resolutionNote = '';
    }

    public function cancelForm(): void
    {
        $this->activeId       = '';
        $this->resolutionNote = '';
        $this->abEnabled      = false;
        $this->abTargetId     = '';
    }

    public function dismiss(InternalApiClient $api): void
    {
        $this->validate([
            'activeId'       => 'required|uuid',
            'resolutionNote' => 'required|string|max:2000',
        ]);
        // API contract uses camelCase `resolutionNote`.
        $res = $api->post("/api/ops/review-queue/{$this->activeId}:dismiss", [
            'resolutionNote' => $this->resolutionNote,
        ]);
        if ($this->handle($res, 'Row dismissed.')) {
            $this->cancelForm();
        }
    }

    public function action(InternalApiClient $api): void
    {
        $this->validate([
            'activeId'       => 'required|uuid',
            'resolutionNote' => 'required|string|max:2000',
            'abTargetType'   => 'required_if:abEnabled,true|in:COURIER,LOCATION',
            'abTargetId'     => 'required_if:abEnabled,true|uuid',
            'abMode'         => 'required_if:abEnabled,true|in:ALLOW,BLOCK',
        ]);

        $payload = ['resolutionNote' => $this->resolutionNote];
        if ($this->abEnabled) {
            $payload['allowBlockChange'] = [
                'target_type' => $this->abTargetType,
                'target_id'   => $this->abTargetId,
                'mode'        => $this->abMode,
            ];
        }
        $res = $api->post("/api/ops/review-queue/{$this->activeId}:action", $payload);
        if ($this->handle($res, 'Row actioned.')) {
            $this->cancelForm();
        }
    }

    private function clearMessages(): void
    {
        $this->errorCode    = null;
        $this->errorMessage = null;
        $this->flash        = null;
    }

    private function handle(array $res, string $successMessage): bool
    {
        if (! $res['ok']) {
            $body = is_array($res['body']) ? $res['body'] : [];
            $this->errorCode    = $body['error']   ?? 'api_error';
            $this->errorMessage = $body['message'] ?? 'Request failed.';
            return false;
        }
        $this->flash = $successMessage;
        return true;
    }

    public function render()
    {
        $tenantId = Auth::user()?->tenant_id;
        if ($tenantId) {
            app(TenantContext::class)->set($tenantId);
        }
        $items = OpsReviewQueue::query()
            ->when($this->statusFilter !== '', fn ($q) => $q->where('status', $this->statusFilter))
            ->orderByDesc('created_at')->limit(100)->get();
        return view('livewire.operations.review-queue', compact('items'))->layout('layouts.app');
    }
}
