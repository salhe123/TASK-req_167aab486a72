import { describe, it, expect, beforeEach, vi } from 'vitest';
import { createOfflineQueue } from '../offline-queue.js';

let queueId = 0;
function freshQueue() {
    // Give each test its own database name so IndexedDB state doesn't leak.
    queueId += 1;
    return createOfflineQueue({
        dbName: `lexroute_test_${queueId}`,
        storeName: 'checkins',
    });
}

describe('offline-queue', () => {
    it('enqueue and size work', async () => {
        const q = freshQueue();
        await q.ready;
        expect(await q.size()).toBe(0);
        await q.enqueue({
            url: '/api/stops/s1/checkins',
            body: { type: 'ARRIVED', observed_at: '2026-04-20T10:00:00Z' },
            idempotency_key: 'k1',
        });
        expect(await q.size()).toBe(1);
    });

    it('enqueue rejects when idempotency_key is missing', async () => {
        const q = freshQueue();
        await q.ready;
        await expect(q.enqueue({ url: '/x', body: {} })).rejects.toThrow(/idempotency_key/);
    });

    it('drain replays rows in ascending observed_at order', async () => {
        const q = freshQueue();
        await q.ready;

        await q.enqueue({ url: '/api/stops/s1/checkins', body: { type: 'DELIVERED', observed_at: '2026-04-20T10:15:00Z' }, idempotency_key: 'later' });
        await q.enqueue({ url: '/api/stops/s1/checkins', body: { type: 'ARRIVED',   observed_at: '2026-04-20T10:00:00Z' }, idempotency_key: 'earliest' });
        await q.enqueue({ url: '/api/stops/s1/checkins', body: { type: 'PICKED_UP', observed_at: '2026-04-20T10:05:00Z' }, idempotency_key: 'middle' });

        const calls = [];
        const fakeFetch = vi.fn(async (url, init) => {
            calls.push(JSON.parse(init.body).idempotency_key ?? init.body);
            return { ok: true, status: 200, json: async () => ({ deduped: false }) };
        });

        const result = await q.drain(fakeFetch);
        const seenKeys = calls.map((b) => (typeof b === 'string' ? b : b.idempotency_key));
        // Server receives them in observed_at order.
        const orderedKeys = fakeFetch.mock.calls.map((c) => JSON.parse(c[1].body).idempotency_key);
        expect(orderedKeys).toEqual(['earliest', 'middle', 'later']);
        expect(result.sent).toBe(3);
        expect(result.deduped).toBe(0);
        expect(result.failed).toBe(0);
        expect(await q.size()).toBe(0);
    });

    it('counts deduped replies separately from fresh sends', async () => {
        const q = freshQueue();
        await q.ready;
        await q.enqueue({ url: '/x', body: { observed_at: '2026-04-20T10:00:00Z' }, idempotency_key: 'a' });
        await q.enqueue({ url: '/x', body: { observed_at: '2026-04-20T10:01:00Z' }, idempotency_key: 'b' });

        const fakeFetch = vi.fn()
            .mockResolvedValueOnce({ ok: true, status: 200, json: async () => ({ deduped: false }) })
            .mockResolvedValueOnce({ ok: true, status: 200, json: async () => ({ deduped: true }) });

        const result = await q.drain(fakeFetch);
        expect(result.sent).toBe(1);
        expect(result.deduped).toBe(1);
    });

    it('removes rows that the server rejects with a 4xx (client-side errors are final)', async () => {
        const q = freshQueue();
        await q.ready;
        await q.enqueue({ url: '/x', body: { observed_at: '2026-04-20T10:00:00Z' }, idempotency_key: 'bad' });

        const fakeFetch = vi.fn().mockResolvedValue({ ok: false, status: 422, json: async () => ({}) });
        const result = await q.drain(fakeFetch);
        expect(result.failed).toBe(0);
        expect(await q.size()).toBe(0);
    });

    it('retains rows that hit a 5xx so the next drain can try again', async () => {
        const q = freshQueue();
        await q.ready;
        await q.enqueue({ url: '/x', body: { observed_at: '2026-04-20T10:00:00Z' }, idempotency_key: 'retry' });

        const fakeFetch = vi.fn().mockResolvedValue({ ok: false, status: 503, json: async () => ({}) });
        const result = await q.drain(fakeFetch);
        expect(result.failed).toBe(1);
        expect(await q.size()).toBe(1);
    });

    it('notifies change listeners with the new size', async () => {
        const q = freshQueue();
        await q.ready;
        const sizes = [];
        q.onChange((n) => sizes.push(n));
        await q.enqueue({ url: '/x', body: {}, idempotency_key: 'k' });
        expect(sizes.at(-1)).toBe(1);
    });
});
