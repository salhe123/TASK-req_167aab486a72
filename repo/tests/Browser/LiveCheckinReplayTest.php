<?php

namespace Tests\Browser;

use App\Models\Checkin;
use App\Models\DeliveryRequest;
use App\Models\RouteStop;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\LexSeed;

/**
 * Plan §4.9 — the unmocked browser→backend E2E. No fake fetch, no mocks.
 * The Dusk session loads the courier UI, enqueues check-ins in IndexedDB
 * through the real `offline-queue.js` module, drains against the real
 * `window.fetch` pointing at `/api/stops/{id}/checkins`, and we then assert
 * server-side that the Checkin rows landed, the state machine advanced to
 * COMPLETED, and a replay produces `deduped: true` on the wire.
 */
class LiveCheckinReplayTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_offline_queue_drain_hits_real_backend_and_advances_state(): void
    {
        $tenant = LexSeed::tenant();
        app(TenantContext::class)->set($tenant->id);

        $attorney = LexSeed::user($tenant);
        $courier  = LexSeed::user($tenant, 'Password!2345', ['username' => 'courier-live']);
        LexSeed::give($courier, 'Courier');
        $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::ASSIGNED);
        $stops = RouteStop::query()->where('delivery_request_id', $req->id)->orderBy('sequence')->get();

        $token = $courier->createToken('dusk-live')->plainTextToken;

        $this->browse(function (Browser $browser) use ($courier, $req, $stops, $token) {
            $browser->loginAs($courier->id)->visit('/my-routes');

            $authedFetch = <<<'JS'
            window.__lex_authed_fetch = (url, init) => {
                const merged = Object.assign({}, init || {}, {
                    headers: Object.assign({
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'Authorization': 'Bearer ' + window.__lex_token,
                    }, (init && init.headers) || {}),
                });
                return window.fetch(url, merged);
            };
            JS;

            $stop1 = $stops[0]->id;
            $stop2 = $stops[1]->id;

            $browser->script([
                "window.__lex_token = '{$token}';",
                $authedFetch,
                "(async () => {",
                "  // Use the Vite-bundled factory exposed on window (same path production uses).",
                "  const factory = window.createOfflineQueue;",
                "  window.__lex_queue = factory({ dbName: 'dusk_live_' + Date.now(), storeName: 'ck' });",
                "  await window.__lex_queue.ready;",
                "  await window.__lex_queue.enqueue({ url: '/api/stops/{$stop1}/checkins', body: { type: 'ARRIVED',   observed_at: '2026-04-20T10:00:00Z', idempotency_key: 'live-a1' }, idempotency_key: 'live-a1' });",
                "  await window.__lex_queue.enqueue({ url: '/api/stops/{$stop1}/checkins', body: { type: 'PICKED_UP', observed_at: '2026-04-20T10:05:00Z', idempotency_key: 'live-a2' }, idempotency_key: 'live-a2' });",
                "  await window.__lex_queue.enqueue({ url: '/api/stops/{$stop1}/checkins', body: { type: 'DELIVERED', observed_at: '2026-04-20T10:10:00Z', idempotency_key: 'live-a3' }, idempotency_key: 'live-a3' });",
                "  await window.__lex_queue.enqueue({ url: '/api/stops/{$stop2}/checkins', body: { type: 'ARRIVED',   observed_at: '2026-04-20T10:20:00Z', idempotency_key: 'live-b1' }, idempotency_key: 'live-b1' });",
                "  await window.__lex_queue.enqueue({ url: '/api/stops/{$stop2}/checkins', body: { type: 'DELIVERED', observed_at: '2026-04-20T10:30:00Z', idempotency_key: 'live-b2' }, idempotency_key: 'live-b2' });",
                "  window.__lex_drain1 = await window.__lex_queue.drain(window.__lex_authed_fetch);",
                "  // Enqueue the same idempotency keys again and replay — every one must dedupe.",
                "  await window.__lex_queue.enqueue({ url: '/api/stops/{$stop1}/checkins', body: { type: 'ARRIVED', observed_at: '2026-04-20T10:00:00Z', idempotency_key: 'live-a1' }, idempotency_key: 'live-a1' });",
                "  window.__lex_drain2 = await window.__lex_queue.drain(window.__lex_authed_fetch);",
                "})();",
            ]);

            $browser->waitUsing(10, 100, fn () => $browser->script('return !!window.__lex_drain2')[0]);

            $drain1 = $browser->script('return window.__lex_drain1')[0];
            $drain2 = $browser->script('return window.__lex_drain2')[0];

            $this->assertSame(5, $drain1['sent']);
            $this->assertSame(0, $drain1['deduped']);
            $this->assertSame(0, $drain1['failed']);
            $this->assertSame(0, $drain2['sent']);
            $this->assertSame(1, $drain2['deduped']);
        });

        // Server-side assertions — real rows, real state transition.
        $this->assertSame(5, Checkin::query()->whereIn('stop_id', [$stops[0]->id, $stops[1]->id])->count());
        $this->assertSame(DeliveryRequest::COMPLETED, DeliveryRequest::find($req->id)->state);
    }
}
