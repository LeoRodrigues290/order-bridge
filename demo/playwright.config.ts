import { defineConfig, devices } from '@playwright/test';

const url = process.env.DEMO_URL ?? 'http://localhost:4173/order-bridge/';

export default defineConfig({
    testDir: '../tests/demo',
    forbidOnly: !!process.env.CI,
    use: { baseURL: url },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } }],
    webServer: process.env.DEMO_URL
        ? undefined
        : { command: 'npx vite preview --config demo/vite.config.ts --port 4173 --strictPort', cwd: '..', url, reuseExistingServer: false },
});
