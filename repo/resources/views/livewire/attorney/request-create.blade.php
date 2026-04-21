<div data-testid="request-create">
    <h1 class="text-2xl font-semibold mb-4">New Delivery Request</h1>

    @if ($createdId)
        <div class="mb-3 p-3 bg-green-50 border border-green-200 rounded text-sm" data-testid="request-created">
            Request created: {{ $createdId }}
        </div>
    @endif

    @if ($errorCode)
        <div class="mb-3 p-3 bg-red-50 border border-red-200 rounded text-sm" data-testid="request-error" data-error-code="{{ $errorCode }}">
            <strong>{{ $errorCode }}</strong>: {{ $errorMessage }}
        </div>
    @endif

    <form wire:submit="save" class="space-y-4 bg-white p-4 rounded border border-gray-200">
        <label class="block">
            <span class="text-sm text-gray-500">Service tier</span>
            <select wire:model="tier" data-testid="tier-select" class="w-full border rounded px-2 py-1">
                <option value="STANDARD">Standard</option>
                <option value="RUSH_2H">Rush (2h)</option>
                <option value="AFTER_HOURS">After hours</option>
            </select>
        </label>

        {{-- ── Pickup location ── --}}
        <div class="space-y-2">
            <div class="flex items-center gap-3">
                <span class="text-sm font-medium text-gray-700">Pickup location</span>
                <label class="flex items-center gap-1 text-xs text-gray-500 cursor-pointer">
                    <input type="checkbox" wire:model.live="newPickupMode" data-testid="new-pickup-toggle"> Drop a pin
                </label>
            </div>

            @if ($newPickupMode)
                {{-- Pin-drop canvas for pickup --}}
                <div x-data="pinDrop('pickup')" class="space-y-2">
                    <canvas
                        id="canvas-pickup"
                        width="320" height="200"
                        class="border border-gray-300 rounded cursor-crosshair bg-gray-100 block"
                        data-testid="pickup-canvas"
                        @click="onCanvasClick($event)"
                    ></canvas>
                    <p class="text-xs text-gray-400">Click the canvas to drop a pin, or enter coordinates manually.</p>
                    <div class="flex gap-2">
                        <label class="block flex-1">
                            <span class="text-xs text-gray-500">Latitude</span>
                            <input type="number" step="any" wire:model.lazy="pickupLat" data-testid="pickup-lat"
                                   @change="syncFromInputs()" class="w-full border rounded px-2 py-1 text-sm">
                        </label>
                        <label class="block flex-1">
                            <span class="text-xs text-gray-500">Longitude</span>
                            <input type="number" step="any" wire:model.lazy="pickupLng" data-testid="pickup-lng"
                                   @change="syncFromInputs()" class="w-full border rounded px-2 py-1 text-sm">
                        </label>
                    </div>
                    <label class="block">
                        <span class="text-xs text-gray-500">Full address</span>
                        <input type="text" wire:model="pickupAddressFull" data-testid="pickup-address"
                               class="w-full border rounded px-2 py-1 text-sm" placeholder="123 Main St">
                    </label>
                    <label class="block">
                        <span class="text-xs text-gray-500">Label</span>
                        <input type="text" wire:model="pickupLabel" data-testid="pickup-label"
                               class="w-full border rounded px-2 py-1 text-sm" placeholder="e.g. Client office">
                    </label>
                </div>
            @else
                <select wire:model="pickup" data-testid="pickup-input" class="w-full border rounded px-2 py-1">
                    <option value="">—</option>
                    @foreach ($locations as $loc)
                        <option value="{{ $loc->id }}">{{ $loc->label }}</option>
                    @endforeach
                </select>
                @error('pickup') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
            @endif
        </div>

        {{-- ── Dropoff location ── --}}
        <div class="space-y-2">
            <div class="flex items-center gap-3">
                <span class="text-sm font-medium text-gray-700">Dropoff location</span>
                <label class="flex items-center gap-1 text-xs text-gray-500 cursor-pointer">
                    <input type="checkbox" wire:model.live="newDropoffMode" data-testid="new-dropoff-toggle"> Drop a pin
                </label>
            </div>

            @if ($newDropoffMode)
                <div x-data="pinDrop('dropoff')" class="space-y-2">
                    <canvas
                        id="canvas-dropoff"
                        width="320" height="200"
                        class="border border-gray-300 rounded cursor-crosshair bg-gray-100 block"
                        data-testid="dropoff-canvas"
                        @click="onCanvasClick($event)"
                    ></canvas>
                    <p class="text-xs text-gray-400">Click the canvas to drop a pin, or enter coordinates manually.</p>
                    <div class="flex gap-2">
                        <label class="block flex-1">
                            <span class="text-xs text-gray-500">Latitude</span>
                            <input type="number" step="any" wire:model.lazy="dropoffLat" data-testid="dropoff-lat"
                                   @change="syncFromInputs()" class="w-full border rounded px-2 py-1 text-sm">
                        </label>
                        <label class="block flex-1">
                            <span class="text-xs text-gray-500">Longitude</span>
                            <input type="number" step="any" wire:model.lazy="dropoffLng" data-testid="dropoff-lng"
                                   @change="syncFromInputs()" class="w-full border rounded px-2 py-1 text-sm">
                        </label>
                    </div>
                    <label class="block">
                        <span class="text-xs text-gray-500">Full address</span>
                        <input type="text" wire:model="dropoffAddressFull" data-testid="dropoff-address"
                               class="w-full border rounded px-2 py-1 text-sm" placeholder="456 Court St">
                    </label>
                    <label class="block">
                        <span class="text-xs text-gray-500">Label</span>
                        <input type="text" wire:model="dropoffLabel" data-testid="dropoff-label"
                               class="w-full border rounded px-2 py-1 text-sm" placeholder="e.g. Courthouse">
                    </label>
                </div>
            @else
                <select wire:model="dropoff" data-testid="dropoff-input" class="w-full border rounded px-2 py-1">
                    <option value="">—</option>
                    @foreach ($locations as $loc)
                        <option value="{{ $loc->id }}">{{ $loc->label }}</option>
                    @endforeach
                </select>
                @error('dropoff') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
            @endif
        </div>

        <label class="block">
            <span class="text-sm text-gray-500">Notes</span>
            <textarea wire:model="notes" data-testid="notes-input" class="w-full border rounded px-2 py-1" rows="2"></textarea>
        </label>

        <button type="submit" data-testid="submit-request" class="px-3 py-1 bg-gray-900 text-white rounded">Submit</button>
    </form>
</div>

<script>
/**
 * Alpine.js component for the offline pin-drop canvas.
 * Maps a click on the canvas grid to relative lat/lng coordinates and
 * updates the corresponding Livewire properties via window.Livewire.
 * No external map tiles — purely a local coordinate grid.
 */
function pinDrop(prefix) {
    return {
        canvasId: 'canvas-' + prefix,
        pinX: null,
        pinY: null,
        centerLat: 0,
        centerLng: 0,
        init() {
            // Capture device coordinates as the canvas center reference.
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    (pos) => {
                        this.centerLat = pos.coords.latitude;
                        this.centerLng = pos.coords.longitude;
                        // Pre-populate Livewire fields with the device location.
                        @this.set(prefix + 'Lat', parseFloat(pos.coords.latitude.toFixed(6)));
                        @this.set(prefix + 'Lng', parseFloat(pos.coords.longitude.toFixed(6)));
                        this.redraw();
                    },
                    () => { /* Permission denied — canvas falls back to 0,0 center */ }
                );
            }
            this.$nextTick(() => this.redraw());
        },
        onCanvasClick(event) {
            const canvas = document.getElementById(this.canvasId);
            if (!canvas) return;
            const rect = canvas.getBoundingClientRect();
            const x = event.clientX - rect.left;
            const y = event.clientY - rect.top;
            this.pinX = x;
            this.pinY = y;

            // Map canvas pixels to ±0.05° offset around the device-captured center.
            const lat = this.centerLat + (0.5 - y / canvas.height) * 0.1;
            const lng = this.centerLng + (x / canvas.width - 0.5) * 0.1;

            @this.set(prefix + 'Lat', parseFloat(lat.toFixed(6)));
            @this.set(prefix + 'Lng', parseFloat(lng.toFixed(6)));

            this.redraw();
        },
        syncFromInputs() {
            this.redraw();
        },
        redraw() {
            const canvas = document.getElementById(this.canvasId);
            if (!canvas) return;
            const ctx = canvas.getContext('2d');
            const w = canvas.width, h = canvas.height;

            ctx.clearRect(0, 0, w, h);

            // Draw grid.
            ctx.strokeStyle = '#d1d5db';
            ctx.lineWidth = 1;
            const step = 40;
            for (let x = 0; x <= w; x += step) {
                ctx.beginPath(); ctx.moveTo(x, 0); ctx.lineTo(x, h); ctx.stroke();
            }
            for (let y = 0; y <= h; y += step) {
                ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(w, y); ctx.stroke();
            }

            // Draw pin if set.
            if (this.pinX !== null && this.pinY !== null) {
                ctx.fillStyle = '#ef4444';
                ctx.beginPath();
                ctx.arc(this.pinX, this.pinY, 6, 0, 2 * Math.PI);
                ctx.fill();
                ctx.strokeStyle = '#b91c1c';
                ctx.lineWidth = 2;
                ctx.stroke();
            }
        },
    };
}
</script>
