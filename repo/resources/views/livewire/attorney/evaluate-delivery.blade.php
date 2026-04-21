<div data-testid="evaluate-delivery">
    <h1 class="text-2xl font-semibold mb-4">Evaluate Delivery</h1>

    @if ($flash)
        <div class="mb-3 p-3 bg-green-50 border border-green-200 rounded text-sm" data-testid="eval-flash">{{ $flash }}</div>
    @endif
    @if ($flashError)
        <div class="mb-3 p-3 bg-red-50 border border-red-200 rounded text-sm" data-testid="eval-error">{{ $flashError }}</div>
    @endif

    @if ($req)
        <p class="mb-4 text-sm text-gray-600">
            Request <span class="font-mono">{{ substr($req->id, 0, 8) }}</span>
            — Tier: {{ $req->service_tier }}
            — State: {{ $req->state }}
        </p>
    @endif

    @if ($submitted)
        <div class="p-4 bg-green-50 border border-green-200 rounded">
            Your evaluation has been recorded. Thank you.
        </div>
    @else
        <form wire:submit="submit" class="bg-white border border-gray-200 rounded p-4 space-y-4 max-w-lg" data-testid="eval-form">

            @foreach ([
                ['timeliness',      'Timeliness'],
                ['professionalism', 'Professionalism'],
                ['handling',        'Document Handling'],
                ['communication',   'Communication'],
            ] as [$field, $label])
                <label class="block">
                    <span class="text-sm text-gray-700">{{ $label }}</span>
                    <div class="flex gap-2 mt-1">
                        @for ($i = 1; $i <= 5; $i++)
                            <button type="button"
                                    wire:click="$set('{{ $field }}', {{ $i }})"
                                    data-testid="{{ $field }}-{{ $i }}"
                                    class="w-8 h-8 rounded text-sm border {{ $this->$field === $i ? 'bg-gray-900 text-white border-gray-900' : 'border-gray-300' }}">
                                {{ $i }}
                            </button>
                        @endfor
                    </div>
                    @error($field) <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </label>
            @endforeach

            <label class="block">
                <span class="text-sm text-gray-700">Comment <span class="text-gray-400">(optional)</span></span>
                <textarea wire:model="comment" data-testid="eval-comment"
                          rows="3" class="w-full border rounded px-2 py-1 text-sm mt-1"></textarea>
                @error('comment') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
            </label>

            <button type="submit" data-testid="eval-submit"
                    class="px-4 py-2 bg-gray-900 text-white rounded text-sm">
                Submit Evaluation
            </button>
        </form>
    @endif
</div>
