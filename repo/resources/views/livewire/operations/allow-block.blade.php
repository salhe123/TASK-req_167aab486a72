<div data-testid="ops-allow-block">
    <h1 class="text-2xl font-semibold mb-4">Allow / Block List</h1>

    @if ($flash)
        <div class="mb-3 p-3 bg-green-50 border border-green-200 rounded text-sm" data-testid="allowblock-flash">{{ $flash }}</div>
    @endif
    @if ($flashError)
        <div class="mb-3 p-3 bg-red-50 border border-red-200 rounded text-sm" data-testid="allowblock-error">{{ $flashError }}</div>
    @endif

    {{-- Add entry form --}}
    <form wire:submit="add" class="mb-6 bg-white border border-gray-200 rounded p-4 space-y-3" data-testid="allowblock-form">
        <h2 class="font-semibold text-sm">Add Entry</h2>
        <div class="flex gap-3 flex-wrap">
            <label class="block">
                <span class="text-xs text-gray-500">Type</span>
                <select wire:model="targetType" data-testid="ab-type" class="border rounded px-2 py-1 text-sm">
                    <option value="COURIER">Courier</option>
                    <option value="LOCATION">Location</option>
                </select>
                @error('targetType') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
            </label>
            <label class="block">
                <span class="text-xs text-gray-500">Mode</span>
                <select wire:model="mode" data-testid="ab-mode" class="border rounded px-2 py-1 text-sm">
                    <option value="BLOCK">Block</option>
                    <option value="ALLOW">Allow</option>
                </select>
                @error('mode') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
            </label>
            <label class="block flex-1">
                <span class="text-xs text-gray-500">Target UUID</span>
                <input type="text" wire:model="targetId" data-testid="ab-target-id"
                       placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
                       class="w-full border rounded px-2 py-1 text-sm font-mono">
                @error('targetId') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
            </label>
        </div>
        <label class="block">
            <span class="text-xs text-gray-500">Reason</span>
            <input type="text" wire:model="reason" data-testid="ab-reason"
                   class="w-full border rounded px-2 py-1 text-sm">
            @error('reason') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
        </label>
        <button type="submit" data-testid="ab-add"
                class="px-3 py-1 bg-gray-900 text-white rounded text-sm">Add Entry</button>
    </form>

    {{-- Entries table --}}
    <table class="w-full text-sm bg-white border border-gray-200 rounded" data-testid="allowblock-table">
        <thead class="text-left text-gray-500 border-b">
            <tr>
                <th class="px-3 py-2">Type</th>
                <th class="px-3 py-2">Mode</th>
                <th class="px-3 py-2">Target</th>
                <th class="px-3 py-2">Reason</th>
                <th class="px-3 py-2">Added</th>
                <th class="px-3 py-2"></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($entries as $e)
                <tr class="border-b">
                    <td class="px-3 py-2">{{ $e->target_type }}</td>
                    <td class="px-3 py-2">
                        <span class="px-1.5 py-0.5 rounded text-xs {{ $e->mode === 'BLOCK' ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700' }}">
                            {{ $e->mode }}
                        </span>
                    </td>
                    <td class="px-3 py-2 font-mono text-xs">{{ substr($e->target_id, 0, 8) }}…</td>
                    <td class="px-3 py-2">{{ $e->reason }}</td>
                    <td class="px-3 py-2 text-xs text-gray-400">{{ optional($e->created_at)->toDateString() }}</td>
                    <td class="px-3 py-2">
                        <button wire:click="remove('{{ $e->id }}')" data-testid="ab-remove-{{ $e->id }}"
                                class="text-xs px-2 py-0.5 bg-red-600 text-white rounded">Remove</button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-3 py-4 text-center text-gray-400">No entries</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
