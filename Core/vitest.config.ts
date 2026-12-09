import path from 'path';
import { defineConfig } from 'vitest/config';

export default defineConfig({
    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'resources/js'),
        },
    },
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/*.test.ts', 'resources/js/**/*.test.tsx'],
        setupFiles: ['resources/js/test/setup.ts'],
    },
});
