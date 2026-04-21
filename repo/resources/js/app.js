import './bootstrap';
import Alpine from 'alpinejs';
import { createOfflineQueue } from './offline-queue';

window.Alpine = Alpine;
// Expose the offline-queue factory on window so Blade/Alpine code can build
// the queue without a raw `/resources/js/...` import path (which Vite does
// not serve in production builds).
window.createOfflineQueue = createOfflineQueue;
Alpine.start();
