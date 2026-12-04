import { expect, test, type Page } from "@playwright/test";

// Runs against the Playwright test server (kancil_test). The admin dev login needs
// ALLOW_DEV_OAUTH_MOCK, a local/testing environment, a loopback client and ADMIN_OWNER_EMAIL.
const pintu = process.env.ADMIN_LOGIN_PATH ?? "pintu-e2e-lokal";

test.use({ viewport: { width: 1366, height: 850 }, reducedMotion: "reduce" });

test("public login does not reveal the admin entry point", async ({ page }) => {
  await page.goto("/masuk");
  await expect(page).toHaveURL(/\/\?masuk=1/);
  await expect(page.locator("#modal-login-email")).toBeVisible();

  const adminLinks = page.locator(
    'a[href*="/admin"], a[href*="pintu-e2e-lokal"], form[action*="/admin"]',
  );
  await expect(adminLinks).toHaveCount(0);
  await page.screenshot({ path: test.info().outputPath("login-publik.png") });
});

// TOTP codes are single use. When an earlier run already spent this 30 s step, the
// code is rightly rejected, so wait for the next step once and try again.
async function passTotp(page: Page): Promise<void> {
  for (let attempt = 0; attempt < 2; attempt++) {
    await page.click("#btn-fill-totp");
    await expect(page.locator("#admin-totp-input")).toHaveValue(/^\d{6}$/);
    await page.locator('form[action$="/mfa"] button[type="submit"]').click();
    const passed = await page.waitForURL(/\/dasbor$/, { timeout: 5_000 }).then(
      () => true,
      () => false,
    );
    if (passed) return;
    await page.waitForTimeout(30_000 - (Date.now() % 30_000) + 1_000);
    await page.goto(`/${pintu}/mfa`);
  }
  throw new Error("TOTP ditolak di dua langkah waktu berturut-turut");
}

test("admin owner signs in with TOTP and reaches the dashboard and audit log", async ({ page }) => {
  test.setTimeout(75_000);
  await page.goto(`/${pintu}`);
  const devLogin = page.locator('form[action$="/dev-login"] button[type="submit"]');
  await expect(devLogin).toBeVisible();
  await devLogin.click();

  await expect(page).toHaveURL(/\/mfa$/);
  await passTotp(page);

  await expect(page.locator(".admin-app-wrapper")).toBeVisible();
  await page.screenshot({ path: test.info().outputPath("admin-dashboard.png") });

  await page.goto(`/${pintu}/audit`);
  await expect(page.locator(".admin-table")).toBeVisible();
  await expect(page.locator(".admin-table tbody tr").first()).toBeVisible();
  await page.screenshot({ path: test.info().outputPath("admin-audit.png") });
});
