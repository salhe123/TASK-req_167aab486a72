<div data-testid="ops-review-queue">
    <h1 class="text-2xl font-semibold mb-4">Review Queue</h1>

    @if ($errorCode)
        <div class="mb-3 p-3 bg-red-50 border border-red-200 rounded text-sm" data-testid="queue-error" data-error-code="{{ $errorCode }}">
            <strong>{{ $errorCode }}</strong>: {{ $errorMessage }}
        </div>
    @endif
    @if ($flash)
        <div class="mb-3 p-3 bg-green-50 border border-green-200 rounded text-sm" data-testid="queue-flash">{{ $flash }}</div>
    @endif

    <select wire:model.live="statusFilter" class="border rounded px-2 py-1 mb-3" data-testid="status-filter">
        <option value="OPEN">Open</option>
        <option value="IN_REVIEW">In review</option>
        <option value="DISMISSED">Dismissed</option>
        <option value="ACTIONED">Actioned</option>
    </select>

    <ul class="space-y-2" data-testid="queue-list">
        @foreach ($items as $item)
            <li class="bg-white border border-gray-200 rounded p-3 text-sm" data-testid="queue-row" data-row-id="{{ $item->id }}">
                <div class="font-medium">{{ $item->rule_code }}</div>
                <div class="text-gray-500">Status: {{ $item->status }}</div>

                <div class="mt-2 flex gap-2 flex-wrap">
                    @if ($item->status === 'OPEN')
                        <button wire:click="claim('{{ $item->id }}')"
                                class="text-xs px-2 py-1 bg-gray-900 text-white rounded"
                                data-testid="claim-btn-{{ $item->id }}">Claim</button>
                    @endif
                    @if (in_array($item->status, ['OPEN', 'IN_REVIEW'], true))
                        <button wire:click="openDismiss('{{ $item->id }}')"
                                class="text-xs px-2 py-1 border rounded"
                                data-testid="open-dismiss-btn-{{ $item->id }}">Dismiss…</button>
                        <button wire:click="openDismiss('{{ $item->id }}')"
                                class="text-xs px-2 py-1 bg-blue-600 text-white rounded"
                                data-testid="open-action-btn-{{ $item->id }}">Action…</button>
                    @endif
                </div>

                {{-- Dismiss / Action form for the selected row --}}
                @if ($activeId === $item->id)
                    <div class="mt-3 border-t pt-3 space-y-2" data-testid="queue-form-{{ $item->id }}">
                        <label class="block">
                            <span class="text-xs text-gray-500">Resolution note</span>
                            <textarea wire:model="resolutionNote"
                                      data-testid="resolution-note"
                                      rows="2"
                                      class="w-full border rounded px-2 py-1 text-sm"></textarea>
                            @error('resolutionNote') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                        </label>

                        <label class="flex items-center gap-2 text-xs text-gray-700">
                            <input type="checkbox" wire:model="abEnabled" data-testid="ab-enabled-{{ $item->id }}">
                            <span>Also create allow/block list entry</span>
                        </label>

                        @if ($abEnabled)
                            <div class="flex gap-2 flex-wrap">
                                <label class="block">
                                    <span class="text-xs text-gray-500">Type</span>
                                    <select wire:model="abTargetType" class="border rounded px-2 py-1 text-xs" data-testid="ab-type">
                                        <option value="COURIER">COURIER</option>
                                        <option value="LOCATION">LOCATION</option>
                                    </select>
                                </label>
                                <label class="block">
                                    <span class="text-xs text-gray-500">Mode</span>
                                    <select wire:model="abMode" class="border rounded px-2 py-1 text-xs" data-testid="ab-mode">
                                        <option value="BLOCK">BLOCK</option>
                                        <option value="ALLOW">ALLOW</option>
                                    </select>
                                </label>
                                <label class="block flex-1">
                                    <span class="text-xs text-gray-500">Target UUID</span>
                                    <input type="text" wire:model="abTargetId"
                                           class="w-full border rounded px-2 py-1 text-xs font-mono"
                                           data-testid="ab-target-id">
                                    @error('abTargetId') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                                </label>
                            </div>
                        @endif

                        <div class="flex gap-2">
                            <button wire:click="dismiss"
                                    class="text-xs px-2 py-1 bg-gray-700 text-white rounded"
                                    data-testid="submit-dismiss-{{ $item->id }}">Submit Dismiss</button>
                            <button wire:click="action"
                                    class="text-xs px-2 py-1 bg-blue-600 text-white rounded"
                                    data-testid="submit-action-{{ $item->id }}">Submit Action</button>
                            <button wire:click="cancelForm"
                                    class="text-xs px-2 py-1 border rounded"
                                    data-testid="cancel-form-{{ $item->id }}">Cancel</button>
                        </div>
                    </div>
                @endif

                @if ($item->resolution_note)
                    <div class="mt-2 text-xs text-gray-500">
                        Resolution: {{ $item->resolution_note }}
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
</div>
