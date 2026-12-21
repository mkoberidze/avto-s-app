import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';

// Kept separate from vite.config.js so the Laravel/Tailwind plugins are not
// loaded for unit tests. Frontend tests live in tests/js.
export default defineConfig({
    plugins: [react()],
    test: {
        environment: 'jsdom',
        environmentOptions: {
            jsdom: { url: 'http://localhost/' },
        },
        include: ['tests/js/**/*.test.{js,jsx}'],
        setupFiles: ['tests/js/support/setup.js'],
        restoreMocks: true,
        testTimeout: 15000,
    },
});
