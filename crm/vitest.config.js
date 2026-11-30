import { defineConfig } from 'vitest/config';

// Unit tests for the in-app page transforms (resources/js/**/*.test.js), run in a simulated browser DOM.
export default defineConfig({
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/*.test.js'],
    },
});
