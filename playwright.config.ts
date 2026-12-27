import { defineConfig, devices } from '@playwright/test';

// The app must be running, with the demo data: docker compose exec app php artisan demo:start
export default defineConfig({
    testDir: 'tests/panel',
    // The tests change the same demo orders, in sequence.
    workers: 1,
    forbidOnly: !!process.env.CI,
    use: {
        baseURL: `http://localhost:${process.env.APP_PORT ?? 8000}`,
        trace: 'retain-on-failure',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } }],
});
