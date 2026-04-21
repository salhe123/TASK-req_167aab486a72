<div data-testid="ops-service-tiers">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-2xl font-semibold">Service Tiers</h1>
        <button wire:click="openCreate" data-testid="create-tier-btn"
                class="px-3 py-1 bg-gray-900 text-white rounded text-sm">+ New Tier</button>
    </div>

    @if ($flash)
        <div class="mb-3 p-3 bg-green-50 border border-green-200 rounded text-sm" data-testid="tier-flash">{{ $flash }}</div>
    @endif

    @if ($showForm)
        <form wire:submit="save" class="mb-6 bg-white border border-gray-200 rounded p-4 space-y-3" data-testid="tier-form">
            <h2 class="font-semibold text-sm">{{ $editingId ? 'Edit Tier' : 'New Tier' }}</h2>

            <label class="block">
                <span class="text-xs text-gray-500">Code</span>
                <input type="text" wire:model="code" data-testid="tier-code"
                       class="w-full border rounded px-2 py-1 text-sm uppercase"
                       {{ $editingId ? 'readonly' : '' }}>
                @error('code') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
            </label>

            <label class="block">
                <span class="text-xs text-gray-500">SLA (minutes)</span>
                <input type="number" wire:model="slaMins" data-testid="tier-sla"
                       class="w-full border rounded px-2 py-1 text-sm" min="1">
                @error('slaMins') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
            </label>

            <label class="flex items-center gap-2">
                <input type="checkbox" wire:model="isActive" data-testid="tier-active">
                <span class="text-sm text-gray-700">Active</span>
            </label>

            <div class="flex gap-2">
                <button type="submit" data-testid="tier-save"
                        class="px-3 py-1 bg-gray-900 text-white rounded text-sm">Save</button>
                <button type="button" wire:click="cancelForm" data-testid="tier-cancel"
                        class="px-3 py-1 border rounded text-sm">Cancel</button>
            </div>
        </form>
    @endif

    <table class="w-full text-sm bg-white border border-gray-200 rounded" data-testid="tiers-table">
        <thead class="text-left text-gray-500 border-b">
            <tr>
                <th class="px-3 py-2">Code</th>
                <th class="px-3 py-2">SLA (min)</th>
                <th class="px-3 py-2">Status</th>
                <th class="px-3 py-2"></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tiers as $t)
                <tr class="border-b">
                    <td class="px-3 py-2 font-mono font-semibold">{{ $t->code }}</td>
                    <td class="px-3 py-2">{{ $t->sla_minutes }}</td>
                    <td class="px-3 py-2">
                        <span class="px-1.5 py-0.5 rounded text-xs {{ $t->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">
                            {{ $t->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </td>
                    <td class="px-3 py-2">
                        <button wire:click="openEdit('{{ $t->id }}')" data-testid="edit-tier-{{ $t->id }}"
                                class="text-xs px-2 py-0.5 border rounded">Edit</button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-3 py-4 text-center text-gray-400">No service tiers</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
