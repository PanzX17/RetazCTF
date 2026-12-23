import { test, expect, type Page } from "@playwright/test";

/*
 * Simulasi mahasiswa terhadap situs yang sungguh berjalan: jalankan bilik dari layar Lab, eksploitasi lewat
 * alamat Lab Proxy publik, kirim flag yang ditemukan, lalu matikan bilik. Dipakai bersama akun uji khusus.
 *
 *   PLAYWRIGHT_BASE_URL=https://retaz.my.id KANCIL_E2E_SESSION_TOKEN=<token akun uji> \
 *     npx playwright test e2e/bilik-produksi.spec.ts
 *
 * Flag dan token tidak pernah dicetak atau disimpan; flag hanya hidup di memori selama satu tes.
 */
const token = process.env.KANCIL_E2E_SESSION_TOKEN ?? "";
const base = process.env.PLAYWRIGHT_BASE_URL ?? "";
const challenge = process.env.BILIK_UJI_TANTANGAN ?? "01-berkas-cadangan-terlupa";
const FLAG = /KANCIL\{[^}\s]+\}/;

async function watch(page: Page, allowedHosts: string[]) {
  const errors: string[] = [];
  const external: string[] = [];
  page.on("pageerror", (e) => errors.push(e.message));
  page.on("console", (m) => {
    if (m.type() === "error" && !m.text().includes("Failed to load resource"))
      errors.push(m.text());
  });
  page.on("request", (r) => {
    const url = new URL(r.url());
    if (!allowedHosts.includes(url.hostname) && !r.url().startsWith("data:"))
      external.push(r.url());
  });
  return { errors, external };
}

test.describe("Bilik di situs sungguhan", () => {
  test.skip(
    token === "" || base === "",
    "PLAYWRIGHT_BASE_URL dan KANCIL_E2E_SESSION_TOKEN wajib diisi",
  );

  test.beforeEach(async ({ context }) => {
    await context.addCookies([{ name: "kancil_session", value: token, url: base }]);
  });

  test("jalankan bilik, eksploitasi lewat Lab Proxy publik, kirim flag, matikan", async ({
    page,
    context,
  }) => {
    const host = new URL(base).hostname;
    const seen = await watch(page, [host]);

    await page.goto("/tantangan");
    await expect(page.locator(`[data-testid="challenge-row-${challenge}"]`)).toBeVisible();

    await page.goto(`/tantangan/${challenge}/lab`);
    if ((await page.locator("[data-status-teks]").textContent())?.includes("berjalan")) {
      await page.locator("[data-matikan]").click();
      await page.locator("[data-matikan]").click();
      await expect(page.locator("[data-status-teks]")).toHaveText("belum ada bilik aktif");
    }

    const primary = page.locator("[data-aksi-utama]");
    await expect(primary).toHaveText("Jalankan bilik");
    const started = Date.now();
    await primary.click();
    await expect(primary).toHaveText("Kirim flag", { timeout: 60_000 });
    console.log(`bilik siap dalam ${((Date.now() - started) / 1000).toFixed(1)} detik`);
    await expect(page.locator("[data-status-teks]")).toContainText("berjalan, sisa");

    // Alamat bilik harus di origin lain daripada platform, lewat HTTPS.
    const labHref = await page.locator("[data-buka-bilik]").getAttribute("href");
    expect(labHref).toBeTruthy();
    const lab = new URL(labHref as string);
    expect(lab.protocol).toBe("https:");
    expect(lab.hostname).not.toBe(host);
    expect(lab.hostname.endsWith(`.${host}`)).toBe(true);

    // Mahasiswa membuka bilik di tab baru dan mencari berkas cadangan.
    const labPage = await context.newPage();
    const labSeen = await watch(labPage, [lab.hostname]);
    // Kontainer bisa belum mendengarkan tepat setelah layar menyatakan siap; mahasiswa akan memuat ulang.
    // Jumlah 502 dicatat supaya keterlambatan ini tidak tersembunyi.
    let first = await labPage.goto(lab.href);
    let bad502 = 0;
    for (let i = 0; i < 10 && first?.status() === 502; i++) {
      bad502++;
      await labPage.waitForTimeout(500);
      first = await labPage.goto(lab.href);
    }
    console.log(`502 sebelum bilik menjawab: ${bad502}`);
    expect(first?.status(), "halaman bilik").toBe(200);
    const probe = await labPage.goto(`${lab.origin}${lab.pathname}/config.php.bak`);
    expect(probe?.status(), "berkas cadangan").toBe(200);
    const found = (await probe?.text())?.match(FLAG)?.[0];
    expect(found, "flag ditemukan lewat eksploitasi").toBeTruthy();

    // Isolasi origin: header Cookie yang benar-benar dikirim ke origin bilik tidak boleh memuat sesi platform.
    const sentCookies: string[] = [];
    labPage.on("request", async (r) => {
      sentCookies.push((await r.allHeaders())["cookie"] ?? "");
    });
    const labDoc = await labPage.goto(lab.href);
    expect(labDoc?.status()).toBe(200);
    await labPage.waitForTimeout(500);
    expect(sentCookies.length).toBeGreaterThan(0);
    for (const header of sentCookies) expect(header).not.toContain("kancil_session");
    expect(await labPage.evaluate(() => document.cookie)).not.toContain("kancil_session");
    await labPage.close();

    // Flag salah ditolak, flag yang ditemukan diterima.
    await page.locator("[data-isian]").fill("KANCIL{salah}");
    await page.keyboard.press("Enter");
    await expect(page.locator("[data-umpan]")).toHaveAttribute("data-jenis", "galat");
    await page.locator("[data-isian]").fill(found as string);
    await page.keyboard.press("Enter");
    await expect(page.locator("[data-umpan]")).toHaveAttribute("data-jenis", "ok", {
      timeout: 30_000,
    });

    // Matikan bilik lewat layar (dua klik), supaya uji tidak meninggalkan kontainer.
    await page.locator("[data-matikan]").click();
    await page.locator("[data-matikan]").click();
    await expect(page.locator("[data-status-teks]")).toHaveText("belum ada bilik aktif");

    expect(seen.errors, seen.errors.join("\n")).toEqual([]);
    expect(seen.external, seen.external.join("\n")).toEqual([]);
    expect(labSeen.external, labSeen.external.join("\n")).toEqual([]);
  });

  test("Kotak Serang: perilaku bila image belum tersedia", async ({ page }) => {
    await page.goto(`/tantangan/${challenge}/lab`);
    const pick = page.locator("[data-pakai-kotak]");
    if ((await pick.count()) === 0 || !(await pick.isVisible())) {
      console.log("pilihan Kotak Serang tidak tampil untuk tantangan ini");
      return;
    }
    console.log("pilihan Kotak Serang tampil; mencoba menyalakannya");
    await pick.check();
    await page.locator("[data-aksi-utama]").click();
    await page.waitForTimeout(5000);
    console.log(`status: ${await page.locator("[data-status-teks]").textContent()}`);
    console.log(`umpan: ${await page.locator("[data-umpan]").textContent()}`);
    // Apa pun hasilnya, antarmuka tidak boleh macet: tombol utama tetap satu dan bisa diklik.
    await expect(page.locator("[data-aksi-utama]")).toHaveCount(1);
    if ((await page.locator("[data-status-teks]").textContent())?.includes("berjalan")) {
      await page.locator("[data-matikan]").click();
      await page.locator("[data-matikan]").click();
    }
  });
});
