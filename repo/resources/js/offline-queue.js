// IndexedDB-backed offline buffer for check-ins.
//
// API:
//   const q = createOfflineQueue({ storeName?: 'lex_checkins', dbName?: 'lexroute' });
//   await q.ready;
//   await q.enqueue({ url, body, idempotency_key });
//   await q.drain(fetchImpl?);      // returns { sent, deduped, failed }
//   q.onChange((size) => { ... });  // size badge in UI
//   await q.size();
//
// Replay order: ascending body.observed_at — the server's unique index on
// (stop_id, type, idempotency_key) handles dedupes, so we don't de-dupe
// client-side.
//
// The module has zero external deps and is safe to import from a Vite bundle.

const DEFAULT_STORE = 'lex_checkins';
const DEFAULT_DB = 'lexroute_offline';
const DB_VERSION = 1;

function openDb(dbName, storeName) {
    return new Promise((resolve, reject) => {
        const req = indexedDB.open(dbName, DB_VERSION);
        req.onupgradeneeded = () => {
            const db = req.result;
            if (!db.objectStoreNames.contains(storeName)) {
                const s = db.createObjectStore(storeName, { keyPath: 'id', autoIncrement: true });
                s.createIndex('observed_at', 'observed_at', { unique: false });
            }
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
}

function tx(db, storeName, mode) {
    return db.transaction(storeName, mode).objectStore(storeName);
}

function promisify(request) {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

export function createOfflineQueue(options = {}) {
    const storeName = options.storeName || DEFAULT_STORE;
    const dbName = options.dbName || DEFAULT_DB;
    const listeners = new Set();

    const ready = openDb(dbName, storeName);

    async function size() {
        const db = await ready;
        return await promisify(tx(db, storeName, 'readonly').count());
    }

    async function notify() {
        const s = await size();
        for (const l of listeners) l(s);
    }

    async function enqueue({ url, body, idempotency_key }) {
        if (!idempotency_key) {
            throw new Error('idempotency_key is required');
        }
        const db = await ready;
        const observed_at = body && body.observed_at ? body.observed_at : new Date().toISOString();
        await promisify(tx(db, storeName, 'readwrite').add({
            url, body, idempotency_key, observed_at, enqueued_at: new Date().toISOString(),
        }));
        await notify();
    }

    async function drain(fetchImpl) {
        const fetcher = fetchImpl || window.fetch.bind(window);
        const db = await ready;
        const rows = await promisify(
            tx(db, storeName, 'readonly').index('observed_at').getAll()
        );
        rows.sort((a, b) => a.observed_at.localeCompare(b.observed_at));

        let sent = 0, deduped = 0, failed = 0;
        for (const row of rows) {
            try {
                const res = await fetcher(row.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ ...row.body, idempotency_key: row.idempotency_key }),
                });
                if (!res.ok) {
                    // 409 or 422 — log and remove; server rejected for good reason.
                    if (res.status >= 500) { failed++; continue; }
                    await promisify(tx(db, storeName, 'readwrite').delete(row.id));
                    continue;
                }
                const data = await res.json().catch(() => ({}));
                if (data && data.deduped) deduped++;
                else sent++;
                await promisify(tx(db, storeName, 'readwrite').delete(row.id));
            } catch (e) {
                failed++;
            }
        }
        await notify();
        return { sent, deduped, failed };
    }

    function onChange(fn) { listeners.add(fn); return () => listeners.delete(fn); }

    // Fire a drain attempt when the browser comes back online.
    if (typeof window !== 'undefined') {
        window.addEventListener('online', () => { drain().catch(() => {}); });
    }

    return { ready, enqueue, drain, onChange, size };
}

export default createOfflineQueue;
