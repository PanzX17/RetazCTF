import { defineConfig, devices } from "@playwright/test";

export default defineConfig({
  testDir: "./e2e",
  globalSetup: "./e2e/support/global-setup.ts",
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: 0,
  workers: 1,
  reporter: "list",
  use: {
    baseURL: process.env.PLAYWRIGHT_BASE_URL ?? "http://127.0.0.1:3000",
    trace: "on-first-retry",
  },
  // With PLAYWRIGHT_BASE_URL set the specs run against a site that is already up; no local server then.
  webServer: process.env.PLAYWRIGHT_BASE_URL
    ? undefined
    : {
        // AUDIT_HMAC_KEY must match phpunit.xml: both write the same admin_audit chain in the test database.
        command: `DB_DATABASE=${process.env.DB_DATABASE ?? "kancil_test"} AUDIT_HMAC_KEY=test-audit-hmac-key-0123456789abcdef0123456789abcdef ADMIN_LOGIN_PATH=${process.env.ADMIN_LOGIN_PATH ?? "pintu-e2e-lokal"} ALLOW_DEV_OAUTH_MOCK=true COOKIE_SECURE=false /usr/bin/php8.4 artisan serve --host=127.0.0.1 --port=3000`,
        url: "http://127.0.0.1:3000/masuk",
        reuseExistingServer: !process.env.CI,
        timeout: 60000,
      },
  projects: [
    {
      name: "chromium",
      use: { ...devices["Desktop Chrome"] },
    },
  ],
});
