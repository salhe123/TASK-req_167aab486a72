// fake-indexeddb gives us IndexedDB APIs in a Node environment. The offline
// queue imports the global `indexedDB`, so we wire it up before any test file
// loads the module under test.
import 'fake-indexeddb/auto';

// Provide a minimal window shim with addEventListener so the queue's
// `window.addEventListener('online', …)` branch doesn't throw when imported.
globalThis.window = globalThis.window || {
    _listeners: {},
    addEventListener(event, fn) {
        (this._listeners[event] ||= []).push(fn);
    },
    dispatchEvent(event, kind) {
        (this._listeners[kind || event] || []).forEach((fn) => fn(event));
    },
};
