import { test, expect, type Page } from "@playwright/test";

/*
 * Layar Jelaskan di peramban sungguhan. Memakai token sesi mahasiswa uji yang flag 03-dokumen-idor-nya sudah
 * dianggap benar di basis data *_test (skrip seed_solved) dan peladen yang dipaksa memakai basis data uji.
 * Tidak ada AI yang terlibat. Penjelasan bersifat permanen per pengguna (hanya bertambah), jadi uji
 * penyimpanan hanya bisa dijalankan sekali per token; selebihnya dilewati dengan pesan jelas.
 */
const token = process.env.KANCIL_E2E_SESSION_TOKEN ?? "";
const challenge = "03-dokumen-idor";

const good =
  "Celah ini terjadi karena kueri hanya memeriksa nomor dokumen. Penyerang dapat membaca dokumen milik orang lain. Perbaikannya adalah memeriksa pemilik dokumen di server.";

async function watch(page: Page) {
  const errors: string[] = [];
  const external: string[] = [];
  page.on("pageerror", (e) => errors.push(e.message));
  page.on("console", (m) => {
    if (m.type() === "error" && !m.text().includes("Failed to load resource"))
      errors.push(m.text());
  });
  page.on("request", (r) => {
    const url = new URL(r.url());
    if (!["127.0.0.1", "localhost"].includes(url.hostname) && !r.url().startsWith("data:"))
      external.push(r.url());
  });
  return { errors, external };
}

test.describe("Layar Jelaskan", () => {
  test.skip(token === "", "KANCIL_E2E_SESSION_TOKEN tidak diisi");

  test.beforeEach(async ({ context, baseURL }) => {
    await context.addCookies([
      { name: "kancil_session", value: token, url: baseURL ?? "http://127.0.0.1:3000" },
    ]);
  });

  test("tiga blok, tiga kartu rangkuman, dan satu tombol utama tanpa sumber luar", async ({
    page,
  }) => {
    const seen = await watch(page);
    await page.goto(`/tantangan/${challenge}/jelaskan`);

    await expect(page.locator("[data-blok]")).toHaveCount(3);
    await expect(page.locator("[data-aksi-utama]")).toHaveCount(1);
    await expect(page.locator('nav[aria-label="Tahap modul"] [aria-current="step"]')).toHaveText(
      "Jelaskan",
    );
    await expect(page.locator("[data-kartu]")).toHaveCount(3);
    await expect(page.locator('[data-kartu="konsep"]')).toContainText("Celah");
    await expect(page.locator('[data-kartu="dampak"]')).toContainText("Keuntungan");
    await expect(page.locator('[data-kartu="mitigasi"]')).toContainText("Pertahanan");
    await expect(page.locator("main")).toContainText("dapat dibaca dosen");

    expect(seen.errors, seen.errors.join("\n")).toEqual([]);
    expect(seen.external, seen.external.join("\n")).toEqual([]);
  });

  test("replay animasi dengan keyboard mencatat tahap jelaskan", async ({ page }) => {
    await page.goto(`/tantangan/${challenge}/jelaskan`);
    const steps = await page.locator("[data-langkah]").count();
    expect(steps).toBeGreaterThanOrEqual(3);

    const next = page.locator("[data-langkah-berikutnya]");
    await next.focus();
    for (let i = 1; i < steps - 1; i++) await page.keyboard.press("Enter");
    const finish = page.waitForResponse(
      (r) => r.url().includes("/modul/jelaskan/animasi-selesai") && r.request().method() === "POST",
    );
    await page.keyboard.press("Enter");
    expect((await finish).status()).toBe(200);
    await expect(next).toBeDisabled();
  });

  test("penghitung hidup, penjelasan terlalu pendek tidak dikirim, dan lebih dari lima kalimat hanya diperingatkan", async ({
    page,
  }) => {
    let submits = 0;
    page.on("request", (r) => {
      if (r.url().endsWith("/jelaskan") && r.method() === "POST") submits++;
    });
    await page.goto(`/tantangan/${challenge}/jelaskan`);
    test.skip(
      (await page.locator("[data-aksi-utama]").textContent())?.trim() !== "Kirim penjelasan",
      "Token ini sudah menyimpan penjelasan. Buat sesi uji baru dengan skrip seed_e2e.",
    );

    const area = page.locator("[data-penjelasan]");
    await expect(page.locator("[data-hitung]")).toHaveText("0 kalimat, 0 karakter");

    await area.fill("Hanya satu kalimat pendek.");
    await expect(page.locator("[data-hitung]")).toHaveText(/^1 kalimat, 26 karakter$/);
    await page.locator("[data-aksi-utama]").click();
    await expect(page.locator("[data-umpan]")).toContainText("Tulis minimal 3 kalimat");
    await expect(page.locator("[data-umpan]")).toHaveAttribute("data-jenis", "galat");
    expect(submits).toBe(0);

    await area.fill(
      "Satu kalimat yang cukup. Dua kalimat yang cukup. Tiga kalimat yang cukup. Empat kalimat yang cukup. Lima kalimat yang cukup. Enam kalimat yang cukup.",
    );
    await expect(page.locator("[data-hitung]")).toContainText("6 kalimat");
    await expect(page.locator("[data-peringatan]")).toBeVisible();

    await area.fill(good);
    await expect(page.locator("[data-hitung]")).toContainText("3 kalimat");
    await expect(page.locator("[data-peringatan]")).toBeHidden();
  });

  test("menyimpan, melihatnya lagi setelah dimuat ulang, lalu mengubahnya menjadi versi baru", async ({
    page,
  }) => {
    const seen = await watch(page);
    let body = "";
    page.on("request", (r) => {
      if (r.url().endsWith("/jelaskan") && r.method() === "POST") body = r.postData() ?? "";
    });
    await page.goto(`/tantangan/${challenge}/jelaskan`);
    test.skip(
      (await page.locator("[data-aksi-utama]").textContent())?.trim() !== "Kirim penjelasan",
      "Token ini sudah menyimpan penjelasan. Buat sesi uji baru dengan skrip seed_e2e.",
    );

    await page.locator("[data-penjelasan]").fill(good);
    await page.locator("[data-aksi-utama]").focus();
    await page.keyboard.press("Enter");

    await expect(page.locator("[data-umpan]")).toHaveText("Penjelasan tersimpan.");
    await expect(page.locator("[data-umpan]")).toHaveAttribute("data-jenis", "ok");
    await expect(page.locator("[data-penjelasan]")).toHaveAttribute("readonly", "");
    await expect(page.locator("[data-versi-angka]")).toHaveText("1");
    await expect(page.locator("[data-aksi-utama]")).toHaveText("Selesai, kembali ke Tantangan");
    expect(JSON.parse(body)).toEqual({ explanation: good });

    await page.reload();
    await expect(page.locator("[data-penjelasan]")).toHaveValue(good);
    await expect(page.locator("[data-aksi-utama]")).toHaveText("Selesai, kembali ke Tantangan");

    await page.locator("[data-ubah]").click();
    await expect(page.locator("[data-aksi-utama]")).toHaveText("Kirim perubahan");
    await page.locator("[data-penjelasan]").fill(good + " Saya menambahkan satu kalimat lagi.");
    await page.locator("[data-aksi-utama]").click();
    await expect(page.locator("[data-versi-angka]")).toHaveText("2");

    await page.locator("[data-aksi-utama]").click();
    await expect(page).toHaveURL(/\/tantangan$/);

    expect(seen.errors, seen.errors.join("\n")).toEqual([]);
    expect(seen.external, seen.external.join("\n")).toEqual([]);
  });

  test("gerbang: tantangan yang belum selesai kembali ke Lab", async ({ page }) => {
    await page.goto("/tantangan/01-berkas-cadangan-terlupa/jelaskan");
    await expect(page).toHaveURL(/\/tantangan\/01-berkas-cadangan-terlupa\/lab$/);
  });

  test("ponsel: tanpa gulir mendatar dan target sentuh cukup besar", async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/tantangan/${challenge}/jelaskan`);
    const horizontal = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(horizontal).toBeLessThanOrEqual(0);
    for (const selector of ["[data-aksi-utama]", "[data-langkah-berikutnya]"]) {
      const box = await page.locator(selector).boundingBox();
      expect(box?.height ?? 0).toBeGreaterThanOrEqual(40);
    }
  });
});
