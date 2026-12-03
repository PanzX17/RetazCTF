import { test, expect } from "@playwright/test";

/*
 * Layar Pahami di peramban sungguhan. Spec ini TIDAK mendaftarkan akun dan tidak menyentuh basis data
 * pengembangan: ia memakai token sesi mahasiswa uji yang dibuat di basis data *_test, diberikan lewat
 * KANCIL_E2E_SESSION_TOKEN, dan peladen yang dipaksa memakai basis data uji. Tanpa token, spec dilewati.
 */
const token = process.env.KANCIL_E2E_SESSION_TOKEN ?? "";
const challengeId = process.env.KANCIL_E2E_CHALLENGE_ID ?? "02-pencarian-pantul-xss";

test.describe("Layar Pahami", () => {
  test.skip(token === "", "KANCIL_E2E_SESSION_TOKEN tidak diisi");

  test.beforeEach(async ({ context, baseURL }) => {
    await context.addCookies([
      { name: "kancil_session", value: token, url: baseURL ?? "http://127.0.0.1:3000" },
    ]);
  });

  test("animasi berjalan dengan keyboard, mencatat selesai sekali, dan tanpa sumber luar", async ({
    page,
  }) => {
    const errors: string[] = [];
    const external: string[] = [];
    page.on("pageerror", (e) => errors.push(e.message));
    page.on("console", (m) => {
      if (m.type() === "error") errors.push(m.text());
    });
    page.on("request", (r) => {
      const url = new URL(r.url());
      if (!["127.0.0.1", "localhost"].includes(url.hostname) && !r.url().startsWith("data:"))
        external.push(r.url());
    });

    await page.goto(`/tantangan/${challengeId}/pahami`);

    await expect(page.locator("h1")).toContainText("Pencarian Pengumuman");
    await expect(page.locator("[data-blok]")).toHaveCount(3);
    await expect(page.locator("[data-aksi-utama]")).toHaveCount(1);
    await expect(page.locator("[data-slot]")).toHaveCount(5);
    await expect(page.locator('nav[aria-label="Tahap modul"] [aria-current="step"]')).toHaveText(
      "Pahami",
    );

    // Hanya langkah pertama yang tampil sampai mahasiswa meminta langkah berikutnya.
    const steps = page.locator("[data-langkah]");
    await expect(steps).toHaveCount(3);
    await expect(page.locator("[data-langkah].is-tampil")).toHaveCount(1);
    await expect(page.locator("[data-status]")).toHaveText("Langkah 1 dari 3");

    // Seluruhnya dapat dioperasikan dengan keyboard.
    const next = page.locator("[data-langkah-berikutnya]");
    await next.focus();
    await page.keyboard.press("Enter");
    await expect(page.locator("[data-langkah].is-tampil")).toHaveCount(2);
    await expect(page.locator("[data-status]")).toHaveText("Langkah 2 dari 3");

    const finish = page.waitForResponse(
      (r) => r.url().includes("/modul/pahami/animasi-selesai") && r.request().method() === "POST",
    );
    await page.keyboard.press("Enter");
    const response = await finish;
    expect(response.status()).toBe(200);
    await expect(page.locator("[data-langkah].is-tampil")).toHaveCount(3);
    await expect(page.locator("[data-status]")).toContainText("Semua langkah sudah ditampilkan");
    await expect(next).toBeDisabled();

    expect(errors, errors.join("\n")).toEqual([]);
    expect(external, external.join("\n")).toEqual([]);
  });

  test("tidak ada gulir mendatar di layar ponsel dan target sentuh cukup besar", async ({
    page,
  }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/tantangan/${challengeId}/pahami`);

    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(0);

    for (const selector of ["[data-langkah-berikutnya]", "[data-aksi-utama]"]) {
      const box = await page.locator(selector).boundingBox();
      expect(box?.height ?? 0).toBeGreaterThanOrEqual(40);
    }
  });

  test("tantangan yang tidak ada menjawab 404", async ({ page }) => {
    const response = await page.goto("/tantangan/tidak-ada-ini/pahami");
    expect(response?.status()).toBe(404);
  });
});
