<div data-testid="admin-audit-log">
    <h1 class="text-2xl font-semibold mb-4">Audit Log</h1>
    <input wire:model.live.debounce.300ms="actionFilter" placeholder="action filter" class="border rounded px-2 py-1 mb-3" data-testid="action-filter">
    <table class="w-full text-sm bg-white border border-gray-200 rounded">
        <thead class="text-left text-gray-500 border-b">
            <tr><th class="px-3 py-2">When</th><th class="px-3 py-2">Action</th><th class="px-3 py-2">Actor</th><th class="px-3 py-2">Resource</th></tr>
        </thead>
        <tbody>
            @foreach ($logs as $log)
                <tr class="border-b">
                    <td class="px-3 py-2">{{ optional($log->created_at)->toDateTimeString() }}</td>
                    <td class="px-3 py-2">{{ $log->action }}</td>
                    <td class="px-3 py-2">{{ $log->actor_user_id }}</td>
                    <td class="px-3 py-2">{{ $log->resource_type }}:{{ $log->resource_id }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
