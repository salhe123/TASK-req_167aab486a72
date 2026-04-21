<div data-testid="ops-questions">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-2xl font-semibold">Training Questions</h1>
        <div class="flex gap-2">
            <a href="{{ route('ops.questions.export') }}" data-testid="export-csv-btn"
               class="px-3 py-1 border rounded text-sm">Export CSV</a>
            <a href="{{ route('ops.questions.export') }}?format=xlsx" data-testid="export-xlsx-btn"
               class="px-3 py-1 border rounded text-sm">Export XLSX</a>
            <button wire:click="openCreate" data-testid="create-question-btn"
                    class="px-3 py-1 bg-gray-900 text-white rounded text-sm">
                + New Question
            </button>
        </div>
    </div>

    {{-- Import section --}}
    <div class="mb-4 bg-white border border-gray-200 rounded p-4" data-testid="import-section">
        <h2 class="font-semibold text-sm mb-2">Import Questions (CSV / XLSX)</h2>
        <form wire:submit="importUpload" class="flex gap-2 items-end">
            <label class="block flex-1">
                <input type="file" wire:model="importFile" data-testid="import-file"
                       accept=".csv,.xlsx,.xls" class="text-sm">
                @error('importFile') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
            </label>
            <button type="submit" data-testid="import-upload-btn"
                    class="px-3 py-1 bg-blue-600 text-white rounded text-sm">Upload</button>
        </form>

        @if ($importResult)
            <div class="mt-2 p-2 bg-blue-50 border border-blue-200 rounded text-xs" data-testid="import-result">
                {{ $importResult }}
                <div class="mt-1 flex gap-2">
                    <button wire:click="importConfirm" data-testid="import-confirm"
                            class="px-2 py-0.5 bg-green-600 text-white rounded text-xs">Confirm &amp; Promote</button>
                    <button wire:click="importDiscard" data-testid="import-discard"
                            class="px-2 py-0.5 bg-red-600 text-white rounded text-xs">Discard</button>
                </div>
            </div>

            @if (! empty($importErrorLines))
                <div class="mt-3 border border-red-200 rounded bg-red-50" data-testid="import-errors">
                    <div class="px-3 py-2 text-xs font-semibold text-red-700 border-b border-red-200">
                        Row-level validation errors ({{ count($importErrorLines) }})
                    </div>
                    <table class="w-full text-xs" data-testid="import-errors-table">
                        <thead class="text-left text-red-700 border-b border-red-200">
                            <tr>
                                <th class="px-3 py-1 w-16">Row</th>
                                <th class="px-3 py-1">Error(s)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($importErrorLines as $err)
                                @php $rowNo = $err['rowNo'] ?? $err['row'] ?? $loop->iteration; @endphp
                                <tr class="border-b border-red-100" data-testid="import-error-row-{{ $rowNo }}">
                                    <td class="px-3 py-1 font-mono">{{ $rowNo }}</td>
                                    <td class="px-3 py-1">
                                        @if (isset($err['errors']) && is_array($err['errors']))
                                            <ul class="list-disc list-inside space-y-0.5">
                                                @foreach ($err['errors'] as $e)
                                                    <li>{{ is_string($e) ? $e : json_encode($e) }}</li>
                                                @endforeach
                                            </ul>
                                        @else
                                            {{ json_encode($err, JSON_UNESCAPED_SLASHES) }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </div>

    @if ($flash)
        <div class="mb-3 p-3 bg-green-50 border border-green-200 rounded text-sm" data-testid="questions-flash">{{ $flash }}</div>
    @endif

    {{-- Create / Edit form --}}
    @if ($showForm)
        <form wire:submit="save" class="mb-6 bg-white border border-gray-200 rounded p-4 space-y-3" data-testid="question-form">
            <h2 class="font-semibold text-sm">{{ $editingId ? 'Edit Question' : 'New Question' }}</h2>

            <label class="block">
                <span class="text-xs text-gray-500">Prompt (HTML)</span>
                <textarea wire:model="promptHtml" data-testid="question-prompt"
                          rows="4" class="w-full border rounded px-2 py-1 text-sm font-mono"></textarea>
                @error('promptHtml') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
            </label>

            <label class="block">
                <span class="text-xs text-gray-500">Answer (HTML)</span>
                <textarea wire:model="answerHtml" data-testid="question-answer"
                          rows="4" class="w-full border rounded px-2 py-1 text-sm font-mono"></textarea>
                @error('answerHtml') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
            </label>

            <div class="flex gap-3">
                <label class="block flex-1">
                    <span class="text-xs text-gray-500">Topic</span>
                    <input type="text" wire:model="topic" data-testid="question-topic"
                           class="w-full border rounded px-2 py-1 text-sm">
                </label>
                <label class="block">
                    <span class="text-xs text-gray-500">Difficulty</span>
                    <select wire:model="difficulty" data-testid="question-difficulty"
                            class="border rounded px-2 py-1 text-sm">
                        <option value="EASY">Easy</option>
                        <option value="MEDIUM">Medium</option>
                        <option value="HARD">Hard</option>
                    </select>
                    @error('difficulty') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </label>
            </div>

            <label class="block">
                <span class="text-xs text-gray-500">Tags <span class="text-gray-400">(comma-separated)</span></span>
                <input type="text" wire:model="tagsInput" data-testid="question-tags"
                       placeholder="criminal-law, filings, evidence"
                       class="w-full border rounded px-2 py-1 text-sm">
            </label>

            <div class="flex gap-2">
                <button type="submit" data-testid="question-save"
                        class="px-3 py-1 bg-gray-900 text-white rounded text-sm">Save</button>
                <button type="button" wire:click="cancelForm" data-testid="question-cancel"
                        class="px-3 py-1 border rounded text-sm">Cancel</button>
            </div>
        </form>
    @endif

    {{-- Questions table --}}
    <table class="w-full text-sm bg-white border border-gray-200 rounded" data-testid="questions-table">
        <thead class="text-left text-gray-500 border-b">
            <tr>
                <th class="px-3 py-2">ID</th>
                <th class="px-3 py-2">Topic</th>
                <th class="px-3 py-2">Difficulty</th>
                <th class="px-3 py-2">Status</th>
                <th class="px-3 py-2">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($questions as $q)
                @php $v = $q->versions->last(); @endphp
                <tr class="border-b" data-testid="question-row-{{ $q->id }}">
                    <td class="px-3 py-2 font-mono text-xs">{{ substr($q->id, 0, 8) }}</td>
                    <td class="px-3 py-2">{{ $v?->topic ?? '—' }}</td>
                    <td class="px-3 py-2">{{ $v?->difficulty ?? '—' }}</td>
                    <td class="px-3 py-2">
                        <span class="px-1.5 py-0.5 rounded text-xs
                            {{ $q->status === 'PUBLISHED' ? 'bg-green-100 text-green-700' : ($q->status === 'OFFLINE' ? 'bg-gray-100 text-gray-500' : 'bg-yellow-100 text-yellow-700') }}">
                            {{ $q->status }}
                        </span>
                    </td>
                    <td class="px-3 py-2 flex gap-1 flex-wrap">
                        <button wire:click="openEdit('{{ $q->id }}')" data-testid="edit-{{ $q->id }}"
                                class="text-xs px-2 py-0.5 border rounded">Edit</button>
                        @if ($q->status !== 'PUBLISHED')
                            <button wire:click="publish('{{ $q->id }}')" data-testid="publish-{{ $q->id }}"
                                    class="text-xs px-2 py-0.5 bg-green-600 text-white rounded">Publish</button>
                        @endif
                        @if ($q->status === 'PUBLISHED')
                            <button wire:click="takeOffline('{{ $q->id }}')" data-testid="offline-{{ $q->id }}"
                                    class="text-xs px-2 py-0.5 bg-gray-500 text-white rounded">Take Offline</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-3 py-4 text-center text-gray-400">No questions yet</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
