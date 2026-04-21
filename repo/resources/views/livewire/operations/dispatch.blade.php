<div data-testid="ops-dispatch">
    <h1 class="text-2xl font-semibold mb-4">Dispatch</h1>

    @if ($flash)
        <div class="mb-3 p-3 bg-green-50 border border-green-200 rounded text-sm" data-testid="dispatch-flash">{{ $flash }}</div>
    @endif
    @if ($flashError)
        <div class="mb-3 p-3 bg-red-50 border border-red-200 rounded text-sm" data-testid="dispatch-error">{{ $flashError }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Pending requests list --}}
        <div>
            <h2 class="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-2">Pending Requests</h2>
            <table class="w-full text-sm bg-white border border-gray-200 rounded" data-testid="pending-table">
                <thead class="text-left text-gray-500 border-b">
                    <tr>
                        <th class="px-3 py-2">Request</th>
                        <th class="px-3 py-2">Tier</th>
                        <th class="px-3 py-2">Due</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pending as $p)
                        <tr class="border-b {{ $selectedId === $p->id ? 'bg-blue-50' : '' }}">
                            <td class="px-3 py-2 font-mono text-xs">{{ substr($p->id, 0, 8) }}</td>
                            <td class="px-3 py-2">{{ $p->service_tier }}</td>
                            <td class="px-3 py-2 text-xs">{{ optional($p->sla_due_at)->toDateTimeString() }}</td>
                            <td class="px-3 py-2">
                                <button wire:click="$set('selectedId', '{{ $p->id }}')"
                                        class="text-xs px-2 py-1 bg-gray-900 text-white rounded"
                                        data-testid="select-request-{{ $p->id }}">
                                    Assign
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-4 text-center text-gray-400">No pending requests</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Assignment form --}}
        <div>
            <h2 class="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-2">Assign Request</h2>
            <form wire:submit="assign" class="space-y-3 bg-white p-4 rounded border border-gray-200" data-testid="assign-form">
                <label class="block">
                    <span class="text-xs text-gray-500">Request ID</span>
                    <input type="text" wire:model="selectedId" data-testid="assign-request-id"
                           class="w-full border rounded px-2 py-1 text-sm font-mono"
                           placeholder="Select from list or paste UUID">
                    @error('selectedId') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </label>

                <label class="block">
                    <span class="text-xs text-gray-500">Courier</span>
                    <select wire:model="courierId" data-testid="assign-courier" class="w-full border rounded px-2 py-1 text-sm">
                        <option value="">— select courier —</option>
                        @foreach ($couriers as $c)
                            <option value="{{ $c->id }}">{{ $c->display_name }} ({{ $c->username }})</option>
                        @endforeach
                    </select>
                    @error('courierId') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </label>

                <label class="block">
                    <span class="text-xs text-gray-500">Pickup Location</span>
                    <select wire:model="pickupId" data-testid="assign-pickup" class="w-full border rounded px-2 py-1 text-sm">
                        <option value="">— select pickup —</option>
                        @foreach ($locations as $loc)
                            <option value="{{ $loc->id }}">{{ $loc->label }}</option>
                        @endforeach
                    </select>
                    @error('pickupId') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </label>

                <label class="block">
                    <span class="text-xs text-gray-500">Drop-off Location</span>
                    <select wire:model="dropoffId" data-testid="assign-dropoff" class="w-full border rounded px-2 py-1 text-sm">
                        <option value="">— select drop-off —</option>
                        @foreach ($locations as $loc)
                            <option value="{{ $loc->id }}">{{ $loc->label }}</option>
                        @endforeach
                    </select>
                    @error('dropoffId') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </label>

                <button type="submit" data-testid="assign-submit"
                        class="px-3 py-1 bg-gray-900 text-white rounded text-sm">
                    Assign Courier
                </button>
            </form>
        </div>
    </div>
</div>
