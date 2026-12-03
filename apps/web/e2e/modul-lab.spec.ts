import { test, expect, type Page } from "@playwright/test";

/*
 * Layar Lab (zona Misi dan Bilik) di peramban sungguhan. Memakai token sesi mahasiswa uji dari basis data
 * *_test (KANCIL_E2E_SESSION_TOKEN), peladen yang dipaksa memakai basis data uji dengan bilik tiruan
 * (ORCHESTRATOR_FALLBACK=1, hanya APP_ENV=testing), dan tantangan konten e2e-lab-konten yang di-seed ke
 * basis data uji. Tanpa token, spec dilewati.
 */
const token = process.env.KANCIL_E2E_SESSION_TOKEN ?? "";
const bundled = process.env.KANCIL_E2E_CHALLENGE_ID ?? "00-pengenalan-http";
const content = process.env.KANCIL_E2E_CONTENT_CHALLENGE_ID ?? "e2e-lab-konten";

async function watch(page: Page) {
  const errors: string[] = [];
  const external: string[] = [];
  page.on("pageerror", (e) => errors.push(e.message));
  page.on("console", (m) => {
    // Respons 4xx yang disengaja (flag salah) dicatat peramban sebagai galat sumber daya.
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

test.describe("Layar Lab", () => {
  test.skip(token === "", "KANCIL_E2E_SESSION_TOKEN tidak diisi");

  test.beforeEach(async ({ context, baseURL }) => {
    await context.addCookies([
      { name: "kancil_session", value: token, url: baseURL ?? "http://127.0.0.1:3000" },
    ]);
  });

  test("bilik: jalankan, perpanjang, lalu matikan dengan konfirmasi dua klik", async ({ page }) => {
    const seen = await watch(page);
    await page.goto(`/tantangan/${bundled}/lab`);

    // Uji ini mulai dari keadaan tanpa bilik. Bila sesi uji masih punya bilik aktif, matikan dulu lewat layar.
    if ((await page.locator("[data-status-teks]").textContent())?.includes("berjalan")) {
      await page.locator("[data-matikan]").click();
      await page.locator("[data-matikan]").click();
      await expect(page.locator("[data-status-teks]")).toHaveText("belum ada bilik aktif");
    }

    const primary = page.locator("[data-aksi-utama]");
    await expect(page.locator("[data-aksi-utama]")).toHaveCount(1);
    await expect(primary).toHaveText("Jalankan bilik");
    await expect(page.locator("[data-isian]")).toBeDisabled();
    await expect(page.locator("[data-status-teks]")).toHaveText("belum ada bilik aktif");

    await primary.focus();
    await page.keyboard.press("Enter");
    await expect(primary).toHaveText("Kirim flag");
    await expect(page.locator("[data-status-teks]")).toContainText("berjalan, sisa");
    await expect(page.locator("[data-isian]")).toBeEnabled();
    await expect(page.locator("[data-buka-bilik]")).toBeVisible();
    await expect(page.locator("[data-timer]")).toHaveText(/^\d\d:\d\d$/);
    await expect(page.locator("[data-aksi-utama]")).toHaveCount(1);

    // Flag salah: pesan galat, tombol tetap "Kirim flag", dan tidak ada yang bocor.
    await page.locator("[data-isian]").fill("flag-yang-salah");
    await page.keyboard.press("Enter");
    await expect(page.locator("[data-umpan]")).not.toHaveText("");
    await expect(page.locator("[data-umpan]")).toHaveAttribute("data-jenis", "galat");
    await expect(primary).toHaveText("Kirim flag");

    await page.locator("[data-perpanjang]").click();
    await expect(page.locator("[data-umpan]")).toContainText("diperpanjang");

    // Mematikan butuh dua klik; satu klik saja hanya meminta konfirmasi.
    await page.locator("[data-matikan]").click();
    await expect(page.locator("[data-matikan]")).toHaveText("Klik lagi untuk mematikan");
    await expect(page.locator("[data-status-teks]")).toContainText("berjalan");
    await page.locator("[data-matikan]").click();
    await expect(page.locator("[data-status-teks]")).toHaveText("belum ada bilik aktif");
    await expect(primary).toHaveText("Jalankan bilik");

    expect(seen.errors, seen.errors.join("\n")).toEqual([]);
    expect(seen.external, seen.external.join("\n")).toEqual([]);
  });

  test("tantangan konten: jawaban benar membuka tugas berikutnya sampai selesai", async ({
    page,
  }) => {
    const seen = await watch(page);
    await page.goto(`/tantangan/${content}/lab`);

    // Progres tugas tersimpan dan tidak ada tombol reset, jadi uji ini hanya bisa dijalankan sekali per token.
    test.skip(
      (await page.locator("[data-aksi-utama]").textContent())?.trim() === "Lanjut ke Jelaskan",
      "Token ini sudah menyelesaikan tantangan konten. Buat sesi uji baru dengan skrip seed_e2e.",
    );

    await expect(page.locator('[data-zona="bilik"]')).toHaveCount(0);
    await expect(page.locator("[data-tugas-posisi]")).toContainText("Tugas 1 dari 2");
    await expect(page.locator("[data-tugas-pertanyaan]")).toContainText("kata kunci pertama");
    await expect(page.locator("[data-aksi-utama]")).toHaveText("Kirim jawaban");

    await page.locator("[data-isian]").fill("salah");
    await page.keyboard.press("Enter");
    await expect(page.locator("[data-umpan]")).toHaveAttribute("data-jenis", "galat");
    await expect(page.locator("[data-tugas-posisi]")).toContainText("Tugas 1 dari 2");

    await page.locator('[data-tab="bantuan"]').click();
    await expect(page.locator("[data-petunjuk]")).toHaveCount(3);
    await expect(page.locator("[data-petunjuk-teks]")).toHaveCount(0);
    await page.locator("[data-buka-petunjuk]:not([disabled])").click();
    await page.locator("[data-buka-petunjuk]:not([disabled])").click();
    await expect(page.locator("[data-petunjuk-teks]")).toContainText(
      "Petunjuk satu untuk uji peramban",
    );
    await page.locator('[data-tab="misi"]').click();

    await page.locator("[data-isian]").fill("  JAWAB-SATU ");
    await page.keyboard.press("Enter");
    await expect(page.locator("[data-tugas-posisi]")).toContainText("Tugas 2 dari 2");
    await expect(page.locator("[data-tugas-pertanyaan]")).toContainText("kata kunci kedua");
    await expect(page.locator("[data-isian]")).toHaveValue("");
    // Petunjuk tugas 1 tidak ikut: daftar petunjuk kini milik tugas 2 dan semuanya tertutup.
    await page.locator('[data-tab="bantuan"]').click();
    await expect(page.locator("[data-petunjuk]")).toHaveCount(3);
    await expect(page.locator("[data-petunjuk-teks]")).toHaveCount(0);
    await page.locator('[data-tab="misi"]').click();

    await page.locator("[data-isian]").fill("jawab-dua");
    await page.keyboard.press("Enter");
    await expect(page.locator("[data-aksi-utama]")).toHaveText("Lanjut ke Jelaskan");
    await expect(page.locator("[data-form]")).toBeHidden();

    expect(seen.errors, seen.errors.join("\n")).toEqual([]);
    expect(seen.external, seen.external.join("\n")).toEqual([]);
  });

  test("bantuan: petunjuk dibuka dengan dua klik, berurutan, dan skor maksimal ikut turun", async ({
    page,
  }) => {
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto(`/tantangan/${bundled}/lab`);
    await page.locator('[data-tab="bantuan"]').click();

    await expect(page.locator("[data-petunjuk]")).toHaveCount(3);
    const next = page.locator("[data-buka-petunjuk]:not([disabled])");
    // Petunjuk bersifat permanen per pengguna, jadi uji ini mencari petunjuk berikutnya yang masih tertutup.
    test.skip(
      (await next.count()) === 0,
      "Semua petunjuk sudah dibuka untuk token ini. Buat sesi uji baru dengan skrip seed_e2e.",
    );
    await expect(next).toHaveCount(1);
    const level = await next.getAttribute("data-level");
    const pengurang = await next.getAttribute("data-pengurang");

    // Klik pertama hanya meminta konfirmasi dan tidak membuka apa pun.
    await next.click();
    await expect(next).toContainText(`mengurangi ${pengurang}% poin`);
    await expect(page.locator(`[data-petunjuk="${level}"]`)).toHaveAttribute(
      "data-terbuka",
      "false",
    );

    const before = await page.locator("[data-skor-maks]").textContent();
    await next.click();
    await expect(page.locator(`[data-petunjuk="${level}"]`)).toHaveAttribute(
      "data-terbuka",
      "true",
    );
    await expect(page.locator(`[data-petunjuk="${level}"] [data-petunjuk-teks]`)).not.toBeEmpty();
    await expect(page.locator("[data-petunjuk-status]")).toContainText(`Petunjuk ${level} dibuka`);
    const after = await page.locator("[data-skor-maks]").textContent();
    expect(Number(after)).toBeLessThan(Number(before));

    // Petunjuk berikutnya baru bisa dibuka setelah yang ini.
    if (Number(level) < 3) {
      await expect(
        page.locator(`[data-petunjuk="${Number(level) + 1}"] [data-buka-petunjuk]`),
      ).toBeEnabled();
    }
  });

  test("bantuan: Pemandu menjawab dengan label simulasi dan tidak menerima isi bilik", async ({
    page,
  }) => {
    const seen = await watch(page);
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto(`/tantangan/${bundled}/lab`);
    await page.locator('[data-tab="bantuan"]').click();

    const bodies: string[] = [];
    page.on("request", (r) => {
      if (r.url().endsWith("/chat") && r.method() === "POST") bodies.push(r.postData() ?? "");
    });

    const before = await page.locator("[data-pesan] [data-peran]").count();
    await page
      .locator("[data-prompt]")
      .fill("Jelaskan konsep header respons HTTP pada tantangan ini.");
    await page.locator("[data-prompt]").press("Control+Enter");
    await expect(page.locator("[data-pesan] [data-peran]")).toHaveCount(before + 2, {
      timeout: 15000,
    });
    await expect(page.locator('[data-pesan] [data-peran="user"]').last()).toContainText(
      "header respons",
    );
    await expect(page.locator('[data-pesan] [data-peran="assistant"]').last()).not.toBeEmpty();
    await expect(page.locator("[data-prompt]")).toHaveValue("");

    expect(bodies).toHaveLength(1);
    expect(bodies[0]).not.toContain("untrustedBilikContent");
    expect(bodies[0]).not.toContain("ticket");
    expect(seen.errors, seen.errors.join("\n")).toEqual([]);
    expect(seen.external, seen.external.join("\n")).toEqual([]);
  });

  test("desktop: tab Misi dan Bantuan di kiri, Bilik tetap terlihat, tanpa gulir halaman", async ({
    page,
  }) => {
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto(`/tantangan/${bundled}/lab`);

    await expect(page.locator('[data-tab="bilik"]')).toBeHidden();
    for (const tab of ["misi", "bantuan"]) {
      await page.locator(`[data-tab="${tab}"]`).click();
      await expect(page.locator(`[data-zona="${tab}"]`)).toBeVisible();
      await expect(page.locator('[data-zona="bilik"]')).toBeVisible();
      const overflow = await page.evaluate(
        () => document.documentElement.scrollHeight - window.innerHeight,
      );
      expect(overflow, `gulir halaman di tab ${tab}`).toBeLessThanOrEqual(0);
    }

    // Di tab Bantuan, kolom teks dan tombol kirim Pemandu harus terlihat tanpa menggulir apa pun.
    await page.locator('[data-tab="bantuan"]').click();
    const fit = await page.evaluate(() => {
      const zone = document.querySelector('[data-zona="bantuan"]') as HTMLElement;
      const bottom = zone.getBoundingClientRect().bottom;
      return {
        kolom: document.querySelector("[data-prompt]")!.getBoundingClientRect().bottom - bottom,
        kirim:
          document.querySelector("[data-kirim-pemandu]")!.getBoundingClientRect().bottom - bottom,
        gulirZona: zone.scrollHeight - zone.clientHeight,
      };
    });
    expect(fit.kolom).toBeLessThanOrEqual(0);
    expect(fit.kirim).toBeLessThanOrEqual(0);
    expect(fit.gulirZona).toBeLessThanOrEqual(0);

    // Panah kanan melewati tab Bilik yang disembunyikan.
    await page.locator('[data-tab="misi"]').click();
    await page.locator('[data-tab="misi"]').focus();
    await page.keyboard.press("ArrowRight");
    await expect(page.locator('[data-tab="bantuan"]')).toHaveAttribute("aria-selected", "true");
    await expect(page.locator('[data-zona="misi"]')).toBeHidden();
  });

  test("layar 1366 x 768: Misi dan Bilik tampil utuh tanpa menggulir", async ({ page }) => {
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto(`/tantangan/${bundled}/lab`);

    const sizes = await page.evaluate(() => {
      const misi = document.querySelector('[data-zona="misi"]') as HTMLElement;
      const bilik = document.querySelector('[data-zona="bilik"]') as HTMLElement;
      return {
        misi: misi.scrollHeight - misi.clientHeight,
        bilik: bilik.scrollHeight - bilik.clientHeight,
        halaman: document.documentElement.scrollHeight - window.innerHeight,
      };
    });
    expect(sizes.misi).toBeLessThanOrEqual(0);
    expect(sizes.bilik).toBeLessThanOrEqual(0);
    expect(sizes.halaman).toBeLessThanOrEqual(0);
  });

  test("ponsel: satu zona per tab, panah kiri dan kanan, tanpa gulir mendatar", async ({
    page,
  }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/tantangan/${bundled}/lab`);

    await expect(page.locator('[data-zona="misi"]')).toBeVisible();
    await expect(page.locator('[data-zona="bilik"]')).toBeHidden();

    await page.locator('[data-tab="misi"]').focus();
    await page.keyboard.press("ArrowRight");
    await expect(page.locator('[data-tab="bilik"]')).toHaveAttribute("aria-selected", "true");
    await expect(page.locator('[data-zona="bilik"]')).toBeVisible();
    await expect(page.locator('[data-zona="misi"]')).toBeHidden();
    await page.keyboard.press("ArrowRight");
    await expect(page.locator('[data-tab="bantuan"]')).toHaveAttribute("aria-selected", "true");
    await expect(page.locator('[data-zona="bantuan"]')).toBeVisible();
    await expect(page.locator('[data-zona="bilik"]')).toBeHidden();
    await page.keyboard.press("ArrowLeft");
    await page.keyboard.press("ArrowLeft");
    await expect(page.locator('[data-zona="misi"]')).toBeVisible();

    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(0);
    for (const selector of ["[data-aksi-utama]", '[data-tab="misi"]', '[data-tab="bilik"]']) {
      const box = await page.locator(selector).boundingBox();
      expect(box?.height ?? 0).toBeGreaterThanOrEqual(40);
    }
  });
});
