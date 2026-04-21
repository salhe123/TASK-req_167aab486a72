<div data-testid="admin-users">
    <h1 class="text-2xl font-semibold mb-4">Users</h1>

    @if ($flash)
        <div class="mb-3 p-3 bg-green-50 border border-green-200 rounded text-sm" data-testid="users-flash">{{ $flash }}</div>
    @endif
    @if ($flashError)
        <div class="mb-3 p-3 bg-red-50 border border-red-200 rounded text-sm" data-testid="users-error">{{ $flashError }}</div>
    @endif
    @if ($lastTempPassword)
        <div class="mb-3 p-3 bg-yellow-50 border border-yellow-200 rounded text-sm" data-testid="temp-password">
            Temporary password: <code class="font-mono font-semibold">{{ $lastTempPassword }}</code>
            <span class="text-gray-500">(share securely, user must change on next login)</span>
        </div>
    @endif

    <table class="w-full text-sm bg-white border border-gray-200 rounded" data-testid="users-table">
        <thead class="text-left text-gray-500 border-b">
            <tr>
                <th class="px-3 py-2">Username</th>
                <th class="px-3 py-2">Roles</th>
                <th class="px-3 py-2">Active</th>
                <th class="px-3 py-2">Locked</th>
                <th class="px-3 py-2">Must change pw</th>
                <th class="px-3 py-2">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($users as $u)
                <tr class="border-b" data-testid="user-row-{{ $u->id }}">
                    <td class="px-3 py-2">{{ $u->username }}</td>
                    <td class="px-3 py-2">
                        <div class="flex flex-wrap gap-1">
                            @foreach ($u->roles as $r)
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-gray-100 rounded text-xs" data-testid="user-{{ $u->id }}-role-{{ $r->id }}">
                                    {{ $r->name }}
                                    <button wire:click="unassignRole('{{ $u->id }}', '{{ $r->id }}')"
                                            class="text-red-500 hover:text-red-700"
                                            title="Remove role"
                                            data-testid="remove-role-{{ $u->id }}-{{ $r->id }}">×</button>
                                </span>
                            @endforeach
                        </div>
                    </td>
                    <td class="px-3 py-2">{{ $u->is_active ? 'yes' : 'no' }}</td>
                    <td class="px-3 py-2">
                        @if ($u->locked_until && \Carbon\Carbon::parse($u->locked_until)->isFuture())
                            <span class="text-red-600">until {{ $u->locked_until->toDateTimeString() }}</span>
                        @else
                            <span class="text-gray-400">—</span>
                        @endif
                    </td>
                    <td class="px-3 py-2">{{ $u->must_change_password ? 'yes' : 'no' }}</td>
                    <td class="px-3 py-2">
                        <div class="flex gap-1 flex-wrap">
                            <button wire:click="reset_('{{ $u->id }}')"
                                    class="text-xs px-2 py-0.5 bg-yellow-600 text-white rounded"
                                    data-testid="reset-btn-{{ $u->id }}">Reset password</button>
                            <button wire:click="unlock('{{ $u->id }}')"
                                    class="text-xs px-2 py-0.5 bg-gray-700 text-white rounded"
                                    data-testid="unlock-btn-{{ $u->id }}">Unlock</button>
                            <button wire:click="openAssign('{{ $u->id }}')"
                                    class="text-xs px-2 py-0.5 bg-blue-600 text-white rounded"
                                    data-testid="assign-role-btn-{{ $u->id }}">Add role…</button>
                        </div>

                        @if ($assignUserId === $u->id)
                            <div class="mt-2 flex gap-2 items-center" data-testid="assign-form-{{ $u->id }}">
                                <select wire:model="assignRoleId" class="border rounded px-2 py-0.5 text-xs" data-testid="assign-role-select">
                                    <option value="">— pick role —</option>
                                    @foreach ($roles as $r)
                                        <option value="{{ $r->id }}">{{ $r->name }}</option>
                                    @endforeach
                                </select>
                                @error('assignRoleId') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                                <button wire:click="assignRole"
                                        class="text-xs px-2 py-0.5 bg-green-600 text-white rounded"
                                        data-testid="confirm-assign-{{ $u->id }}">Assign</button>
                                <button wire:click="cancelAssign"
                                        class="text-xs px-2 py-0.5 border rounded">Cancel</button>
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
