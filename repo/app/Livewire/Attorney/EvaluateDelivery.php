<?php

namespace App\Livewire\Attorney;

use App\Models\DeliveryRequest;
use App\Support\InternalApiClient;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class EvaluateDelivery extends Component
{
    public string $requestId = '';
    public int $timeliness = 3;
    public int $professionalism = 3;
    public int $handling = 3;
    public int $communication = 3;
    public string $comment = '';
    public ?string $flash = null;
    public ?string $flashError = null;
    public bool $submitted = false;

    public function mount(string $requestId): void
    {
        $this->requestId = $requestId;
    }

    public function submit(InternalApiClient $api): void
    {
        $this->validate([
            'timeliness'      => 'required|integer|min:1|max:5',
            'professionalism' => 'required|integer|min:1|max:5',
            'handling'        => 'required|integer|min:1|max:5',
            'communication'   => 'required|integer|min:1|max:5',
            'comment'         => 'nullable|string|max:10000',
        ]);

        $res = $api->post("/api/delivery-requests/{$this->requestId}/evaluations", [
            'timeliness'      => $this->timeliness,
            'professionalism' => $this->professionalism,
            'handling'        => $this->handling,
            'communication'   => $this->communication,
            'comment'         => $this->comment ?: null,
        ]);

        if (! $res['ok']) {
            $body = is_array($res['body']) ? $res['body'] : [];
            $this->flashError = $body['message'] ?? 'Submit failed.';
            $this->flash      = null;
            return;
        }

        $this->submitted  = true;
        $this->flash      = 'Evaluation submitted successfully.';
        $this->flashError = null;
    }

    public function render()
    {
        if (! Auth::check()) return $this->redirectRoute('login');

        $req = DeliveryRequest::query()->find($this->requestId);

        return view('livewire.attorney.evaluate-delivery', compact('req'))->layout('layouts.app');
    }
}
