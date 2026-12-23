// Browser (end-to-end) tests. Run: npx playwright test
// Uses its OWN database (hellosquare_e2e, created once: see docs/TESTING.md) that is
// wiped and re-seeded with demo data on every run, on port 8001, so your dev data
// is never touched and earlier runs cannot change the results.
import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: './tests/Browser',
    timeout: 60_000,
    retries: process.env.CI ? 1 : 0,
    workers: 2, // one small PHP server answers every test
    reporter: process.env.CI ? 'github' : 'list',
    use: {
        baseURL: process.env.E2E_URL || 'http://127.0.0.1:8001',
        trace: 'retain-on-failure',
        locale: 'bn-BD',
    },
    projects: [
        { name: 'mobile', use: { ...devices['Pixel 7'] } },
        { name: 'desktop', use: { ...devices['Desktop Chrome'], viewport: { width: 1366, height: 860 } } },
    ],
    // With E2E_URL the tests run against that site instead of starting a local one (tests/Browser/env.js).
    webServer: process.env.E2E_URL ? undefined : {
        // Every test orders from one address, more often than a shop allows in an hour: raise that limit here.
        // Real environment variables win over .env (Laravel never overwrites them).
        command: 'php artisan migrate:fresh --seed --force && php artisan tinker --execute="settings()->set(\'order_limits.per_ip_hour\', 200); settings()->set(\'order_limits.per_ip_day\', 200);" && cd public && php -S 127.0.0.1:8001 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
        url: 'http://127.0.0.1:8001/up',
        reuseExistingServer: false,
        timeout: 180_000,
        env: {
            APP_MODE: 'demo',
            APP_LOCALE: 'bn', // the tests look for the Bangla labels
            HS_TEST_MENU: 'true', // second fold-out menu group for tests/Browser/sidebar.spec.js
            APP_URL: 'http://127.0.0.1:8001',
            DB_DATABASE: process.env.E2E_DB_DATABASE || 'hellosquare_e2e',
        },
    },
});
