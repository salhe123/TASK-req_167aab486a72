<div data-testid="attorney-requests">
    <h1 class="text-2xl font-semibold mb-4">Delivery Requests</h1>
    <div class="mb-3">
        <select wire:model.live="stateFilter" data-testid="state-filter" class="border rounded px-2 py-1">
            <option value="">All states</option>
            <option value="DRAFT">Draft</option>
            <option value="SUBMITTED">Submitted</option>
            <option value="ASSIGNED">Assigned</option>
            <option value="IN_PROGRESS">In progress</option>
            <option value="COMPLETED">Completed</option>
            <option value="CANCELED">Canceled</option>
        </select>
        <a href="{{ route('attorney.requests.new') }}" class="ml-2 px-3 py-1 bg-gray-900 text-white rounded" data-testid="new-request">New Request</a>
    </div>
    <table class="w-full text-sm bg-white border border-gray-200 rounded" data-testid="requests-table">
        <thead class="text-left text-gray-500 border-b border-gray-200">
            <tr>
                <th class="px-3 py-2">ID</th>
                <th class="px-3 py-2">State</th>
                <th class="px-3 py-2">Tier</th>
                <th class="px-3 py-2">Due</th>
                <th class="px-3 py-2"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($requests as $r)
                <tr class="border-b border-gray-100" data-testid="request-row-{{ $r->id }}">
                    <td class="px-3 py-2 font-mono text-xs">{{ $r->id }}</td>
                    <td class="px-3 py-2">{{ $r->state }}</td>
                    <td class="px-3 py-2">{{ $r->service_tier }}</td>
                    <td class="px-3 py-2">{{ optional($r->sla_due_at)->toDateTimeString() }}</td>
                    <td class="px-3 py-2">
                        @if ($r->state === 'COMPLETED')
                            <a href="{{ route('attorney.requests.evaluate', ['requestId' => $r->id]) }}"
                               data-testid="evaluate-link-{{ $r->id }}"
                               class="text-xs px-2 py-0.5 bg-blue-600 text-white rounded">Evaluate</a>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
