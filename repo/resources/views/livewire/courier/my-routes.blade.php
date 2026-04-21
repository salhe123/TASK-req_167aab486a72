<div data-testid="courier-routes"
     x-data="courierRoutes('{{ $apiToken }}')"
     x-init="init()">
    <h1 class="text-2xl font-semibold mb-4">My Routes</h1>

    <div class="mb-3 text-sm text-gray-500" data-testid="offline-badge">
        Queued offline: <span x-text="queued" class="font-semibold">0</span>
        <button x-show="queued > 0" @click="drain()"
            data-testid="offline-drain-btn"
            class="ml-2 text-blue-600 underline text-xs">Sync now</button>
        <span x-show="online" class="ml-3 text-green-600 text-xs">● online</span>
        <span x-show="!online" class="ml-3 text-orange-600 text-xs">● offline</span>
    </div>

    @if ($errorCode)
        <div class="mb-3 p-2 bg-red-50 border border-red-200 rounded text-xs" data-testid="checkin-error">
            <strong>{{ $errorCode }}</strong>: {{ $errorMessage }}
        </div>
    @endif

    @forelse ($routes as $r)
        <section class="bg-white border border-gray-200 rounded p-4 mb-4 shadow-sm" data-testid="route-card">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs text-gray-400">Request {{ $r->id }}</span>
                <span class="text-xs font-medium px-2 py-0.5 rounded
                    {{ $r->state === 'ASSIGNED' ? 'bg-yellow-100 text-yellow-700' : 'bg-blue-100 text-blue-700' }}">
                    {{ $r->state }}
                </span>
            </div>
            <div class="font-medium text-gray-800 mb-1">Tier: {{ $r->service_tier }}</div>
            @if ($r->sla_due_at)
                <div class="text-xs text-gray-500 mb-3">SLA due: {{ $r->sla_due_at->format('H:i') }}</div>
            @endif

            <ol class="space-y-3">
                @foreach ($r->stops as $stop)
                    <li class="border border-gray-100 rounded p-3 bg-gray-50" data-testid="stop-row">
                        <div class="flex items-center justify-between">
                            <div>
                                <span class="text-xs font-semibold uppercase text-gray-600">
                                    {{ $stop->stop_type }} #{{ $stop->sequence }}
                                </span>
                                <div class="text-sm text-gray-800">
                                    {{ $stop->location->label ?? $stop->location_id }}
                                </div>
                                @if ($stop->mile_estimate !== null)
                                    <div class="text-xs text-gray-400">
                                        ~{{ number_format((float) $stop->mile_estimate, 1) }} mi
                                    </div>
                                @endif
                            </div>
                            <div class="flex flex-col gap-1 items-end">
                                @php
                                    $checkedTypes = $stop->checkins->pluck('type')->all();
                                    $stopTypes = $stop->stop_type === 'PICKUP'
                                        ? ['ARRIVED', 'PICKED_UP', 'DELIVERED']
                                        : ['ARRIVED', 'DELIVERED'];
                                @endphp
                                {{-- Optional photo attachment for this stop's next check-in.
                                     Plain input (no wire:model) — JS reads files[0] directly and
                                     uploads via /api/checkins/photos to attach photo_id on the
                                     queued check-in payload. --}}
                                <label class="text-[11px] text-gray-500 mb-1 flex items-center gap-1" data-testid="stop-photo-label-{{ $stop->id }}">
                                    <span>Photo (optional):</span>
                                    <input type="file"
                                           accept="image/jpeg,image/png"
                                           data-testid="stop-photo-{{ $stop->id }}"
                                           class="text-[11px] w-32">
                                </label>
                                @foreach ($stopTypes as $ctype)
                                    @php $done = in_array($ctype, $checkedTypes, true); @endphp
                                    @if ($done)
                                        <span class="text-xs text-green-600 font-medium">✓ {{ $ctype }}</span>
                                    @else
                                        {{-- Enqueue-first click handler: always enqueues to IndexedDB,
                                             then attempts an immediate drain. Works offline (queue persists)
                                             and online (drain fires POST immediately). --}}
                                        <button
                                            x-on:click="submitCheckin('{{ $stop->id }}', '{{ $ctype }}')"
                                            data-testid="checkin-{{ $stop->id }}-{{ $ctype }}"
                                            class="text-xs bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white px-2 py-1 rounded">
                                            {{ $ctype }}
                                        </button>
                                    @endif
                                @endforeach
                            </div>
                        </div>

                        @if ($stop->checkins->isNotEmpty())
                            <div class="mt-2 space-y-0.5">
                                @foreach ($stop->checkins->sortBy('observed_at') as $ci)
                                    <div class="text-xs text-gray-400">
                                        {{ $ci->type }} at {{ $ci->observed_at?->format('H:i:s') }}
                                        @if ($ci->late_arrival) <span class="text-orange-500">(late)</span> @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @empty
        <p class="text-gray-500 text-sm">No active routes assigned to you.</p>
    @endforelse
</div>

<script>
/**
 * Courier offline-first check-in handler.
 *
 * Every check-in click goes through the IndexedDB queue first. We then
 * attempt an immediate drain using a Sanctum token injected by the server.
 * If the network is up, the drain succeeds and we reload the page to pick up
 * the new state. If offline, the entry stays in the queue and drains
 * automatically on `window.online` or the "Sync now" button.
 */
function courierRoutes(apiToken) {
    return {
        queued: 0,
        online: navigator.onLine,
        queue: null,
        token: apiToken,
        async init() {
            const factory = window.createOfflineQueue;
            if (typeof factory !== 'function') return;
            this.queue = factory();
            await this.queue.ready;
            this.queued = await this.queue.size();
            this.queue.onChange(n => { this.queued = n; });

            window.addEventListener('online',  () => { this.online = true;  this.drain(); });
            window.addEventListener('offline', () => { this.online = false; });

            // On page load, opportunistically drain any entries left from a
            // previous session (e.g. tab was closed while offline).
            if (this.online && this.queued > 0) {
                this.drain();
            }
        },
        async submitCheckin(stopId, type) {
            if (!this.queue) return;

            // 1) Upload a photo first (if the courier attached one for this stop)
            //    so we can include photo_id on the queued check-in payload.
            let photoId = null;
            const fileInput = document.querySelector('[data-testid="stop-photo-' + stopId + '"]');
            const file = fileInput && fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
            if (file && this.online) {
                try {
                    const fd = new FormData();
                    fd.append('photo', file);
                    const resp = await fetch('/api/checkins/photos', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'Authorization': 'Bearer ' + this.token },
                        body: fd,
                    });
                    if (resp.ok) {
                        const json = await resp.json();
                        photoId = json.photoId || null;
                    }
                } catch (e) { /* offline / failure — continue without photo */ }
            }

            // 2) Best-effort device geolocation for trajectory capture. Failure
            //    is non-fatal: we simply enqueue without coords.
            let coords = null;
            if (navigator.geolocation) {
                coords = await new Promise((resolve) => {
                    navigator.geolocation.getCurrentPosition(
                        (pos) => resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude }),
                        () => resolve(null),
                        { timeout: 3000, maximumAge: 60000 },
                    );
                });
            }

            const idem = crypto.randomUUID();
            const body = {
                type: type,
                observed_at: new Date().toISOString(),
                idempotency_key: idem,
            };
            if (photoId) body.photo_id = photoId;
            if (coords)  { body.lat = coords.lat; body.lng = coords.lng; }

            // 3) Enqueue to IndexedDB and attempt immediate drain.
            await this.queue.enqueue({
                url: '/api/stops/' + stopId + '/checkins',
                body: body,
                idempotency_key: idem,
            });
            const result = await this.drain();
            if (result && (result.sent > 0 || result.deduped > 0)) {
                setTimeout(() => window.location.reload(), 200);
            }
        },
        async drain() {
            if (!this.queue) return { sent: 0, deduped: 0, failed: 0 };
            const token = this.token;
            // Wrap fetch to attach the courier's Sanctum token on the replayed
            // check-in requests.
            const authedFetch = (url, init) => fetch(url, {
                ...init,
                headers: {
                    ...(init && init.headers ? init.headers : {}),
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'Authorization': 'Bearer ' + token,
                },
            });
            return await this.queue.drain(authedFetch);
        },
    };
}
</script>
