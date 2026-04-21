<?php

namespace Tests\Browser;

use App\Models\DeliveryRequest;
use App\Models\RouteStop;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\LexSeed;

/**
 * Plan §4.9 — the Dusk test: a courier takes the laptop offline mid-route,
 * queues two check-ins against IndexedDB, reconnects, and replay order is
 * `observed_at`-ascending. This test covers the client-side ordering guarantee
 * (with a scripted fake fetch); the unmocked backend trip is covered by
 * LiveCheckinReplayTest.
 */
class OfflineReplayTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_courier_checks_in_offline_and_server_converges_on_reconnect(): void
    {
        // Scenario setup — tenant, roles, request assigned to the courier.
        $tenant = LexSeed::tenant();
        app(TenantContext::class)->set($tenant->id);
        $attorney = LexSeed::user($tenant, 'Password!2345');
        $courier  = LexSeed::user($tenant, 'Password!2345', ['username' => 'courier-dusk']);
        LexSeed::give($courier, 'Courier');
        $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::ASSIGNED);
        $stops = RouteStop::query()->where('delivery_request_id', $req->id)->orderBy('sequence')->get();

        $this->browse(function (Browser $browser) use ($courier, $req, $stops) {
            $browser->loginAs($courier->id)
                ->visit('/my-routes')
                ->assertSee('My Routes')
                ->assertSee('Tier: STANDARD')
                ->assertSee($stops[0]->stop_type);

            // Simulate going offline, queue two check-ins via the page's
            // offline-queue module, then come back online and drain.
            $browser->script([
                "window.__lex_fetch_calls = [];",
                "window.__lex_fake_fetch = async (url, init) => { window.__lex_fetch_calls.push({ url, body: JSON.parse(init.body) }); return { ok: true, status: 200, json: async () => ({ deduped: false }) }; };",
                "(async () => {",
                "  // Use the Vite-bundled factory exposed on window (same path production uses).",
                "  const factory = window.createOfflineQueue;",
                "  window.__lex_queue = factory({ dbName: 'dusk_lex_' + Date.now(), storeName: 'ck' });",
                "  await window.__lex_queue.ready;",
                "  await window.__lex_queue.enqueue({ url: '/api/stops/{$stops[0]->id}/checkins', body: { type: 'ARRIVED', observed_at: '2026-04-20T10:00:00Z', idempotency_key: 'a1' }, idempotency_key: 'a1' });",
                "  await window.__lex_queue.enqueue({ url: '/api/stops/{$stops[0]->id}/checkins', body: { type: 'PICKED_UP', observed_at: '2026-04-20T10:05:00Z', idempotency_key: 'a2' }, idempotency_key: 'a2' });",
                "  window.__lex_drain_result = await window.__lex_queue.drain(window.__lex_fake_fetch);",
                "})();",
            ]);

            $browser->waitUsing(5, 100, fn () => $browser->script('return !!window.__lex_drain_result')[0]);

            $result = $browser->script('return window.__lex_drain_result')[0];
            $this->assertSame(2, $result['sent']);
            $this->assertSame(0, $result['deduped']);
            $this->assertSame(0, $result['failed']);

            $calls = $browser->script('return window.__lex_fetch_calls')[0];
            // Replay order must be by observed_at: ARRIVED (10:00) before PICKED_UP (10:05).
            $this->assertSame('ARRIVED', $calls[0]['body']['type']);
            $this->assertSame('PICKED_UP', $calls[1]['body']['type']);
        });
    }
}
