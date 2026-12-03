import { test, expect, type Page } from "@playwright/test";

/*
 * Perjalanan utuh seorang mahasiswa: katalog, Pahami, Briefing, Lab, Jelaskan, lalu kembali ke katalog.
 * Memakai tantangan konten e2e-lab-konten (dua tugas teks, tanpa bilik dan tanpa Docker) yang di-seed ke
 * basis data *_test, token sesi mahasiswa uji dari basis data yang sama, dan peladen yang dipaksa memakai
 * basis data itu. Kemajuan bersifat permanen per pengguna, jadi perjalanan hanya bisa dijalankan sekali per
 * token; selebihnya dilewati dengan pesan jelas. Tidak ada AI yang terlibat.
 */
const token = process.env.KANCIL_E2E_SESSION_TOKEN ?? "";
const content = "e2e-lab-konten";
const lab = "01-berkas-cadangan-terlupa"; // lab-mode, tidak dipakai spec lain sebagai "selesai"

const explanation =
  "Celah ini terjadi karena aplikasi memercayai masukan pengguna. Penyerang dapat memanfaatkannya untuk mengambil data yang bukan haknya. Perbaikannya adalah memeriksa dan membersihkan masukan di server.";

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

const row = (page: Page, id: string) => page.locator(`[data-testid="challenge-row-${id}"]`);

test.describe("Alur belajar dari katalog", () => {
  test.skip(token === "", "KANCIL_E2E_SESSION_TOKEN tidak diisi");

  test.beforeEach(async ({ context, baseURL }) => {
    await context.addCookies([
      { name: "kancil_session", value: token, url: baseURL ?? "http://127.0.0.1:3000" },
    ]);
  });

  test("satu modul dijalani dari Pahami sampai Jelaskan lalu tampil Selesai di katalog", async ({
    page,
  }) => {
    const seen = await watch(page);
    await page.goto("/tantangan");
    test.skip(
      (await row(page, content).getAttribute("data-status")) !== "belum",
      "Token ini sudah menjalani modul ini. Buat sesi uji baru dengan skrip seed_e2e.",
    );

    // Katalog: belum dikerjakan, tahap pertama Pahami.
    await expect(row(page, content)).toContainText("Belum dikerjakan");
    await expect(row(page, content).locator("[data-tahap]")).toContainText("Pahami");
    await row(page, content).getByRole("link", { name: "Mulai" }).click();
    await expect(page).toHaveURL(new RegExp(`/tantangan/${content}/pahami$`));

    // Pahami: ketiga langkah animasi dengan keyboard, lalu lanjut.
    const next = page.locator("[data-langkah-berikutnya]");
    await next.focus();
    await page.keyboard.press("Enter");
    await page.keyboard.press("Enter");
    await expect(next).toBeDisabled();
    await page.locator("[data-aksi-utama]").click();
    await expect(page).toHaveURL(new RegExp(`/tantangan/${content}/briefing$`));

    // Briefing: dua tugas, lalu mulai.
    await expect(page.locator("[data-tugas]")).toHaveCount(2);
    await page.locator("[data-aksi-utama]").click();
    await expect(page).toHaveURL(new RegExp(`/tantangan/${content}/lab$`));

    // Lab: dua tugas berurutan; tantangan konten langsung ke Jelaskan.
    await page.locator("[data-isian]").fill("jawab-satu");
    await page.keyboard.press("Enter");
    await expect(page.locator("[data-tugas-posisi]")).toContainText("Tugas 2 dari 2");
    await page.locator("[data-isian]").fill("jawab-dua");
    await page.keyboard.press("Enter");
    await expect(page.locator("[data-aksi-utama]")).toHaveText("Lanjut ke Jelaskan");
    await page.locator("[data-aksi-utama]").click();
    await expect(page).toHaveURL(new RegExp(`/tantangan/${content}/jelaskan$`));

    // Jelaskan: tulis, simpan, selesai.
    await page.locator("[data-penjelasan]").fill(explanation);
    await page.locator("[data-aksi-utama]").click();
    await expect(page.locator("[data-umpan]")).toHaveText("Penjelasan tersimpan.");
    await page.locator("[data-aksi-utama]").click();
    await expect(page).toHaveURL(/\/tantangan$/);

    // Katalog: Selesai, dengan tautan untuk meninjau.
    await expect(row(page, content)).toHaveAttribute("data-status", "selesai");
    await expect(row(page, content).locator("[data-tahap]")).toContainText("Selesai");
    await expect(row(page, content).getByRole("link", { name: "Tinjau" })).toBeVisible();

    expect(seen.errors, seen.errors.join("\n")).toEqual([]);
    expect(seen.external, seen.external.join("\n")).toEqual([]);
  });

  test("lanjut di tengah jalan membawa ke tahap terakhir, dan alamat lama masuk ke alur", async ({
    page,
  }) => {
    await page.goto("/tantangan");
    test.skip(
      (await row(page, lab).getAttribute("data-status")) !== "belum",
      "Token ini sudah mengerjakan tantangan ini. Buat sesi uji baru dengan skrip seed_e2e.",
    );

    await row(page, lab).getByRole("link", { name: "Mulai" }).click();
    await expect(page).toHaveURL(new RegExp(`/tantangan/${lab}/pahami$`));

    // Keluar di tengah Pahami: katalog menawarkan Lanjutkan dan kembali ke Pahami.
    await page.goto("/tantangan");
    await expect(row(page, lab)).toHaveAttribute("data-status", "sedang");
    await expect(row(page, lab).locator("[data-tahap]")).toContainText("Pahami");
    await row(page, lab).getByRole("link", { name: "Lanjutkan" }).click();
    await expect(page).toHaveURL(new RegExp(`/tantangan/${lab}/pahami$`));

    // Setelah membuka Briefing dan Lab, lanjut ke tahap terjauh.
    await page.goto(`/tantangan/${lab}/briefing`);
    await page.goto("/tantangan");
    await row(page, lab).getByRole("link", { name: "Lanjutkan" }).click();
    await expect(page).toHaveURL(new RegExp(`/tantangan/${lab}/briefing$`));

    await page.goto(`/tantangan/${lab}/lab`);
    await page.goto(`/tantangan/${lab}`); // alamat lama
    await expect(page).toHaveURL(new RegExp(`/tantangan/${lab}/lab$`));

    // Halaman lama masih ada di alamat barunya.
    const old = await page.goto(`/tantangan/${lab}/lama`);
    expect(old?.status()).toBe(200);
  });

  test("saringan tingkat dan status bekerja bersama dan menampilkan pesan kosong", async ({
    page,
  }) => {
    await page.goto("/tantangan");
    const level = page.locator("#filter-skill-level");
    const status = page.locator("#filter-status");

    await status.selectOption("selesai");
    const states = await page.evaluate(() =>
      Array.from(document.querySelectorAll("[data-challenge-row]")).map((r) => ({
        done: r.getAttribute("data-status") === "selesai",
        visible: getComputedStyle(r).display !== "none",
      })),
    );
    expect(states.length).toBeGreaterThanOrEqual(6);
    expect(states.some((s) => s.done)).toBe(true);
    for (const s of states) expect(s.visible).toBe(s.done);

    await status.selectOption("ALL");
    await level.selectOption("Ahli");
    await expect(page.locator("#filtered-empty-state")).toBeVisible();
    await expect(page.locator("#filtered-empty-state")).toContainText("Belum ada tantangan");

    await level.selectOption("ALL");
    await expect(page.locator("#filtered-empty-state")).toBeHidden();
    expect(await page.locator("[data-challenge-row]:visible").count()).toBeGreaterThanOrEqual(6);
  });

  test("ponsel: katalog tanpa gulir mendatar pada halaman dan tombol cukup besar", async ({
    page,
  }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto("/tantangan");
    const horizontal = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(horizontal).toBeLessThanOrEqual(0);
    const box = await page.locator('[data-testid^="open-challenge-"]').first().boundingBox();
    expect(box?.height ?? 0).toBeGreaterThanOrEqual(40);
  });
});
