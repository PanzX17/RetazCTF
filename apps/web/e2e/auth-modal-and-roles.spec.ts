import { test, expect } from "@playwright/test";
import { clearRateLimits, markEmailVerified } from "./support/db";

// Screenshots go to Playwright's per-test output folder, and the base URL comes
// from playwright.config.ts, so the spec no longer depends on a developer's machine.
test("verify auth modal interceptor, public registration, and kahoot join pin", async ({
  browser,
  baseURL,
}, testInfo) => {
  clearRateLimits();
  const BASE_URL = baseURL ?? "http://127.0.0.1:3000";
  const shot = (name: string) => testInfo.outputPath(name);
  const context = await browser.newContext({
    viewport: { width: 1366, height: 850 },
  });
  const page = await context.newPage();

  // 1. Visit landing page
  await page.goto(`${BASE_URL}/`);
  await page.waitForSelector(".v2-nav");

  const modal = page.locator("#auth-modal");
  await expect(modal).not.toHaveClass(/is-open/);

  // 2. Open the "Tantangan" menu and choose "Lihat semua tantangan" -> should open the pop-up modal directly
  await page.locator("[data-mega-toggle]").click();
  await page.locator(".v2-mega__all").click();

  await expect(modal).toHaveClass(/is-open/);
  await expect(page.locator("#modal-tab-mahasiswa")).toHaveClass(/active/);
  await page.waitForTimeout(300);

  // Capture Screenshot 1: Clicking navigation link triggers pop-up modal with blurred background
  await page.screenshot({ path: shot("01-popup-login-blur.png") });

  // Close modal via close button
  await page.click("#auth-modal-close-btn");
  await expect(modal).not.toHaveClass(/is-open/);

  // 3. The navbar no longer has a Mentor link; the lecturer tab opens via /?masuk=dosen
  await page.goto(`${BASE_URL}/?masuk=dosen`);

  await expect(modal).toHaveClass(/is-open/);
  await expect(page.locator("#modal-tab-dosen")).toHaveClass(/active/);
  await expect(page.locator("#modal-email-label")).toContainText("Pengajar atau Mentor");
  await page.waitForTimeout(300);

  // Capture Screenshot 2: Modal opened via Mentor link
  await page.screenshot({ path: shot("02-popup-login-dosen.png") });

  // Close context to start public registration test
  await context.close();

  // 4. Open fresh context to test public registration (/daftar)
  const regContext = await browser.newContext({
    viewport: { width: 1366, height: 850 },
  });
  const regPage = await regContext.newPage();
  await regPage.goto(`${BASE_URL}/daftar`);
  await regPage.waitForSelector("#public-register-form");
  await regPage.waitForTimeout(300);

  // Capture Screenshot 3: Public registration page without mandatory class token
  await regPage.screenshot({ path: shot("04-halaman-buat-akun.png") });

  // Fill public registration
  const uniqueEmail = `andi.peserta.${Date.now()}@cybercommunity.id`;
  await regPage.fill("#reg-name", "Andi Pratama (Penggiat CTF)");
  await regPage.fill("#reg-email", uniqueEmail);
  await regPage.selectOption("#reg-profession", "Praktisi Keamanan Siber");
  await regPage.fill("#reg-password", "KancilSiber2026#");
  await regPage.fill("#reg-password-confirm", "KancilSiber2026#");

  // Submit registration form
  await regPage.click("#reg-submit-btn");

  // Registration no longer opens a session: the address must be verified first (K1 = B)
  await regPage.waitForURL(/\/\?masuk=1/);
  markEmailVerified(uniqueEmail);

  // Sign in through the modal with the password just chosen, then accept the house rules
  await regPage.fill("#modal-login-email", uniqueEmail);
  await regPage.fill("#modal-login-password", "KancilSiber2026#");
  await regPage.click("#modal-login-submit");
  await regPage.waitForURL("**/aturan-main");
  await regPage.getByTestId("tos-checkbox").check();
  await regPage.getByTestId("save-consent-btn").click();

  // Saving consent lands on the signed-in home, where the navbar offers the class-token modal
  await regPage.waitForURL((url) => url.pathname === "/");
  await regPage.waitForLoadState("load");
  await regPage.getByRole("button", { name: "Masuk Token Kelas" }).click();

  // Class join through the token modal
  await regPage.fill("#modal-join-token-input", "KCL-CYBER2026");
  await regPage.click("#modal-join-submit-btn");

  const joinMsg = regPage.locator("#modal-join-feedback");
  await expect(joinMsg).toBeVisible();
  await expect(joinMsg).toContainText("Berhasil bergabung ke kelas");

  await regPage.waitForTimeout(300);
  // Capture Screenshot 4: Kahoot-style widget in dashboard
  await regPage.screenshot({ path: shot("05-modal-gabung-token-kelas.png") });

  await regContext.close();
});
