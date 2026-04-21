<?php

namespace App\Livewire\Operations;

use App\Models\TrainingQuestion;
use App\Support\InternalApiClient;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithFileUploads;

class Questions extends Component
{
    use WithFileUploads;

    public bool $showForm = false;
    public string $editingId = '';
    public string $promptHtml = '';
    public string $answerHtml = '';
    public string $topic = '';
    public string $difficulty = 'MEDIUM';
    /** Comma-separated tags input bound to the form. */
    public string $tagsInput = '';

    public $importFile = null;
    public ?string $importResult = null;
    public string $importBatchId = '';
    /** @var array<int, array{rowNo: int, errors: array}> */
    public array $importErrorLines = [];
    public ?string $flash = null;
    public ?string $flashError = null;

    public function openCreate(): void
    {
        $this->reset(['editingId', 'promptHtml', 'answerHtml', 'topic', 'difficulty', 'tagsInput']);
        $this->difficulty = 'MEDIUM';
        $this->showForm   = true;
    }

    public function openEdit(string $id): void
    {
        $q = TrainingQuestion::query()->with('versions')->find($id);
        if (! $q) return;

        $v = $q->versions->last();
        $existingTags = is_array($v?->tags) ? $v->tags : [];
        $this->editingId  = $id;
        $this->promptHtml = $v?->prompt_html ?? '';
        $this->answerHtml = $v?->answer_html ?? '';
        $this->topic      = $v?->topic ?? '';
        $this->difficulty = $v?->difficulty ?? 'MEDIUM';
        $this->tagsInput  = implode(', ', $existingTags);
        $this->showForm   = true;
    }

    public function save(InternalApiClient $api): void
    {
        $this->validate([
            'promptHtml' => 'required|string',
            'answerHtml' => 'required|string',
            'difficulty' => 'required|in:EASY,MEDIUM,HARD',
        ]);

        // Parse the comma/pipe-separated tags input into a clean array.
        $tags = [];
        if ($this->tagsInput !== '') {
            foreach (preg_split('/[,|]/', $this->tagsInput) as $t) {
                $t = trim($t);
                if ($t !== '') $tags[] = $t;
            }
            $tags = array_values(array_unique($tags));
        }

        $payload = [
            'prompt_html' => $this->promptHtml,
            'answer_html' => $this->answerHtml,
            'topic'       => $this->topic ?: null,
            'difficulty'  => $this->difficulty,
            'tags'        => $tags,
        ];

        $res = $this->editingId
            ? $api->put("/api/questions/{$this->editingId}", $payload)
            : $api->post('/api/questions', $payload);

        if (! $res['ok']) {
            $body = is_array($res['body']) ? $res['body'] : [];
            $this->flashError = $body['message'] ?? 'Save failed.';
            $this->flash      = null;
            return;
        }

        $this->flash    = 'Question saved.';
        $this->flashError = null;
        $this->showForm = false;
        $this->reset(['editingId', 'promptHtml', 'answerHtml', 'topic', 'difficulty', 'tagsInput']);
    }

    public function publish(string $id, InternalApiClient $api): void
    {
        $res = $api->post("/api/questions/{$id}:publish");
        if (! $res['ok']) {
            $this->flashError = is_array($res['body']) ? ($res['body']['message'] ?? 'Publish failed.') : 'Publish failed.';
            return;
        }
        $this->flash = 'Question published.';
    }

    public function takeOffline(string $id, InternalApiClient $api): void
    {
        $res = $api->post("/api/questions/{$id}:offline");
        if (! $res['ok']) {
            $this->flashError = is_array($res['body']) ? ($res['body']['message'] ?? 'Take-offline failed.') : 'Take-offline failed.';
            return;
        }
        $this->flash = 'Question taken offline.';
    }

    public function cancelForm(): void
    {
        $this->showForm = false;
        $this->reset(['editingId', 'promptHtml', 'answerHtml', 'topic', 'difficulty', 'tagsInput']);
    }

    public function importUpload(InternalApiClient $api): void
    {
        $this->validate(['importFile' => 'required|file|mimes:csv,txt,xlsx,xls|max:5120']);

        // Upload via the REST API surface (/api/questions/imports). The endpoint
        // returns NDJSON — one line per error row, plus a final summary line.
        $res = $api->post('/api/questions/imports', [], ['file' => $this->importFile]);

        if (! $res['ok']) {
            $body = is_array($res['body']) ? $res['body'] : [];
            $this->flashError = $body['message'] ?? 'Import upload failed.';
            return;
        }

        $lines = is_string($res['body'])
            ? array_filter(array_map('trim', preg_split('/\r?\n/', $res['body'])))
            : [];

        $errors  = [];
        $summary = null;
        foreach ($lines as $line) {
            $decoded = json_decode($line, true);
            if (! is_array($decoded)) continue;
            if (isset($decoded['importBatchId'])) {
                $summary = $decoded;
            } else {
                $errors[] = $decoded;
            }
        }

        if (! $summary) {
            $this->flashError = 'Import returned no summary.';
            return;
        }

        $this->importBatchId    = (string) $summary['importBatchId'];
        $this->importResult     = "Batch {$this->importBatchId}: {$summary['validRows']}/{$summary['totalRows']} valid rows.";
        $this->importErrorLines = $errors;
        $this->flash            = 'Import staged. Review row-level errors below, then confirm or discard.';
        $this->importFile       = null;
    }

    public function importConfirm(InternalApiClient $api): void
    {
        if (! $this->importBatchId) return;
        $res = $api->post("/api/questions/imports/{$this->importBatchId}:confirm");
        if (! $res['ok']) {
            $this->flashError = is_array($res['body']) ? ($res['body']['message'] ?? 'Import confirm failed.') : 'Import confirm failed.';
            return;
        }
        $n = $res['body']['promoted'] ?? 0;
        $this->flash            = "{$n} questions promoted from import.";
        $this->importResult     = null;
        $this->importBatchId    = '';
        $this->importErrorLines = [];
    }

    public function importDiscard(InternalApiClient $api): void
    {
        if (! $this->importBatchId) return;
        $res = $api->post("/api/questions/imports/{$this->importBatchId}:discard");
        if (! $res['ok']) {
            $this->flashError = is_array($res['body']) ? ($res['body']['message'] ?? 'Import discard failed.') : 'Import discard failed.';
            return;
        }
        $this->flash            = 'Import discarded.';
        $this->importResult     = null;
        $this->importBatchId    = '';
        $this->importErrorLines = [];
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

        $questions = TrainingQuestion::query()->with('versions')->orderByDesc('created_at')->limit(100)->get();
        return view('livewire.operations.questions', compact('questions'))->layout('layouts.app');
    }
}
