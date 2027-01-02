import { preview } from '@vitest/browser-preview';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite-plus';

export default defineConfig({
    plugins: [vue()],
    test: {
        include: ['tests/Unit/ChatAnswer.browser.js'],
        browser: {
            enabled: true,
            provider: preview(),
            instances: [{ browser: 'chromium' }],
        },
    },
});
