import { expect, type Page } from "@playwright/test";
import { markEmailVerified, setLoginPassword } from "./db";

export const E2E_PASSWORD = "KancilSiber2026#";
export const DEMO_JOIN_TOKEN = "KCL-CYBER2026";

/** Signs in through the modal that /masuk opens on the public landing. */
export async function signInWithModal(page: Page, email: string, password = E2E_PASSWORD) {
  await page.goto("/masuk");
  await page.fill("#modal-login-email", email);
  await page.fill("#modal-login-password", password);
  await page.click("#modal-login-submit");
}

/** Gives a seeded staff account a known password, then signs in through the modal. */
export async function signInAsStaff(page: Page, email: string) {
  setLoginPassword(email, E2E_PASSWORD);
  await signInWithModal(page, email);
}

/**
 * Registers a student with the public form, verifies the address (registration opens no session,
 * K1 = B), signs in and accepts the house rules. Ends on the signed-in home ("/").
 */
export async function registerStudent(
  page: Page,
  { name, email, joinToken = DEMO_JOIN_TOKEN }: { name: string; email: string; joinToken?: string },
) {
  await page.goto("/daftar");
  await page.fill("#reg-name", name);
  await page.fill("#reg-email", email);
  await page.fill("#reg-password", E2E_PASSWORD);
  await page.fill("#reg-password-confirm", E2E_PASSWORD);
  if (joinToken) await page.fill("#reg-token", joinToken);
  await page.click("#reg-submit-btn");
  await expect(page).toHaveURL(/\/\?masuk=1/);
  markEmailVerified(email);
  await page.fill("#modal-login-email", email);
  await page.fill("#modal-login-password", E2E_PASSWORD);
  await page.click("#modal-login-submit");
  await expect(page).toHaveURL(/\/aturan-main/);
  await page.getByTestId("tos-checkbox").check();
  await page.getByTestId("research-consent-checkbox").check();
  await page.getByTestId("save-consent-btn").click();
  await page.waitForURL((url) => url.pathname === "/");
}
