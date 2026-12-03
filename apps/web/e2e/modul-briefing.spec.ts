import { test, expect } from "@playwright/test";

/*
 * Layar Briefing dan jalur Pahami ke Briefing di peramban sungguhan. Sama seperti modul-pahami.spec.ts:
 * memakai token sesi mahasiswa uji dari basis data *_test lewat KANCIL_E2E_SESSION_TOKEN, dan dilewati
 * bila token tidak diisi.
 */
const token = process.env.KANCIL_E2E_SESSION_TOKEN ?? "";
const challengeId = process.env.KANCIL_E2E_CHALLENGE_ID ?? "02-pencarian-pantul-xss";

test.describe("Layar Briefing", () => {
  test.skip(token === "", "KANCIL_E2E_SESSION_TOKEN tidak diisi");

  test.beforeEach(async ({ context, baseURL }) => {
    await context.addCookies([
      { name: "kancil_session", value: token, url: baseURL ?? "http://127.0.0.1:3000" },
    ]);
  });

  test("tampil dengan tiga blok, tabel tugas yang dapat dibaca, dan tanpa sumber luar", async ({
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

    await page.goto(`/tantangan/${challengeId}/briefing`);

    await expect(page.locator("[data-blok]")).toHaveCount(3);
    await expect(page.locator("[data-aksi-utama]")).toHaveCount(1);
    await expect(page.locator('nav[aria-label="Tahap modul"] [aria-current="step"]')).toHaveText(
      "Briefing",
    );
    await expect(page.locator("table caption")).toHaveCount(1);
    await expect(page.locator("[data-tugas]")).toHaveCount(1);
    await expect(page.locator("[data-tugas]")).toContainText("Flag dari bilik");
    await expect(page.locator('[data-blok="aturan"]')).toContainText("10%");
    await expect(page.locator('[data-blok="aturan"]')).toContainText("40%");

    expect(errors, errors.join("\n")).toEqual([]);
    expect(external, external.join("\n")).toEqual([]);
  });

  test("tombol utama dapat dipakai dengan keyboard dan membuka Lab", async ({ page }) => {
    await page.goto(`/tantangan/${challengeId}/briefing`);
    await page.locator("[data-aksi-utama]").focus();
    await page.keyboard.press("Enter");
    await expect(page).toHaveURL(new RegExp(`/tantangan/${challengeId}/lab$`));
  });

  test("dari Pahami, tombol utama membawa ke Briefing", async ({ page }) => {
    await page.goto(`/tantangan/${challengeId}/pahami`);
    await page.locator("[data-aksi-utama]").click();
    await expect(page).toHaveURL(new RegExp(`/tantangan/${challengeId}/briefing$`));
    await expect(page.locator("h1")).toBeVisible();
  });

  test("tidak ada gulir mendatar di ponsel dan target sentuh cukup besar", async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/tantangan/${challengeId}/briefing`);

    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(0);

    const box = await page.locator("[data-aksi-utama]").boundingBox();
    expect(box?.height ?? 0).toBeGreaterThanOrEqual(40);
  });
});
