<div data-testid="admin-roles">
    <h1 class="text-2xl font-semibold mb-4">Roles</h1>

    @if ($flash)
        <div class="mb-3 p-3 bg-green-50 border border-green-200 rounded text-sm" data-testid="roles-flash">{{ $flash }}</div>
    @endif
    @if ($flashError)
        <div class="mb-3 p-3 bg-red-50 border border-red-200 rounded text-sm" data-testid="roles-error">{{ $flashError }}</div>
    @endif

    <form wire:submit="create" class="mb-4 flex gap-2 items-end bg-white border border-gray-200 rounded p-3" data-testid="role-form">
        <label class="block">
            <span class="text-xs text-gray-500">Role name</span>
            <input type="text" wire:model="newRoleName"
                   data-testid="new-role-name"
                   placeholder="Dispatcher"
                   class="w-64 border rounded px-2 py-1 text-sm">
            @error('newRoleName') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
        </label>
        <button type="submit" data-testid="create-role-btn"
                class="px-3 py-1 bg-gray-900 text-white rounded text-sm">Create</button>
    </form>

    <table class="w-full text-sm bg-white border border-gray-200 rounded" data-testid="roles-table">
        <thead class="text-left text-gray-500 border-b">
            <tr>
                <th class="px-3 py-2">Name</th>
                <th class="px-3 py-2">Members</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($roles as $r)
                <tr class="border-b" data-testid="role-row-{{ $r->id }}">
                    <td class="px-3 py-2 font-medium">{{ $r->name }}</td>
                    <td class="px-3 py-2">{{ $r->users_count }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
