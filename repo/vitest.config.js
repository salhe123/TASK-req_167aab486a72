import { defineConfig } from 'vitest/config';

export default defineConfig({
    test: {
        include: ['resources/js/__tests__/**/*.test.js'],
        environment: 'node',
        setupFiles: ['resources/js/__tests__/setup.js'],
        coverage: {
            provider: 'v8',
            reporter: ['text', 'lcov'],
            include: ['resources/js/offline-queue.js'],
            thresholds: {
                lines: 90,
                statements: 90,
                functions: 90,
                branches: 85,
            },
        },
    },
});
