import { test, expect, type Page } from "@playwright/test";

/*
 * Layar Perbaiki di peramban sungguhan, dengan stub verifikasi di peladen uji (ORCHESTRATOR_FALLBACK=1,
 * hanya APP_ENV=testing). Sandbox asli tidak diuji di sini. Memakai token sesi mahasiswa uji yang flag
 * 02-pencarian-pantul-xss dan 04-masuk-tanpa-sandi-sqli-nya sudah dianggap benar di basis data *_test
 * (skrip seed_solved). Tanpa token, spec dilewati.
 */
const token = process.env.KANCIL_E2E_SESSION_TOKEN ?? "";
const passing = "02-pencarian-pantul-xss";
const failing = "04-masuk-tanpa-sandi-sqli";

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

test.describe("Layar Perbaiki", () => {
  test.skip(token === "", "KANCIL_E2E_SESSION_TOKEN tidak diisi");

  test.beforeEach(async ({ context, baseURL }) => {
    await context.addCookies([
      { name: "kancil_session", value: token, url: baseURL ?? "http://127.0.0.1:3000" },
    ]);
  });

  test("kode tampil bernomor tanpa anotasi jawaban, dengan tiga blok dan satu tombol utama", async ({
    page,
  }) => {
    const seen = await watch(page);
    await page.goto(`/tantangan/${passing}/perbaiki`);

    await expect(page.locator("[data-blok]")).toHaveCount(3);
    await expect(page.locator("[data-aksi-utama]")).toHaveCount(1);
    await expect(page.locator('nav[aria-label="Tahap modul"] [aria-current="step"]')).toHaveText(
      "Perbaiki",
    );

    const code = await page.locator("[data-kode]").inputValue();
    expect(code).toContain("<?= $query ?>");
    expect(code).not.toMatch(/Baris\s+\d+\s*:/i);
    const numbers = (await page.locator("[data-nomor]").textContent())!.split("\n");
    expect(numbers.length).toBe(code.split("\n").length);
    expect(numbers[0]).toBe("1");

    await expect(page.locator("[data-statistik]")).toHaveText("Belum ada perubahan.");
    await expect(page.locator('[data-uji="eksploit"]')).toHaveAttribute("data-hasil", "belum");
    expect(seen.errors, seen.errors.join("\n")).toEqual([]);
    expect(seen.external, seen.external.join("\n")).toEqual([]);
  });

  test("tanpa perubahan tidak ada yang dikirim; mengedit membuat diff hidup yang bisa dikembalikan", async ({
    page,
  }) => {
    let submits = 0;
    page.on("request", (r) => {
      if (r.url().endsWith("/analysis/submit")) submits++;
    });
    await page.goto(`/tantangan/${passing}/perbaiki`);

    await page.locator("[data-aksi-utama]").click();
    await expect(page.locator("[data-umpan]")).toContainText("Ubah kodenya dulu");
    expect(submits).toBe(0);

    const editor = page.locator("[data-kode]");
    const original = await editor.inputValue();
    await editor.fill(
      original.replace("<?= $query ?>", "<?= htmlspecialchars($query, ENT_QUOTES, 'UTF-8') ?>"),
    );

    await expect(page.locator("[data-statistik]")).toContainText(
      "1 baris dihapus, 1 baris ditambah",
    );
    await expect(page.locator("[data-diff] .pb-hapus")).toContainText("<?= $query ?>");
    await expect(page.locator("[data-diff] .pb-tambah")).toContainText("htmlspecialchars");
    await expect(page.locator("[data-diff] .pb-hunk")).toHaveCount(1);

    // Menambah baris memperbarui nomor baris.
    await editor.fill(original + "\n// satu\n// dua");
    const numbers = (await page.locator("[data-nomor]").textContent())!.split("\n");
    expect(numbers.length).toBe((original + "\n// satu\n// dua").split("\n").length);

    await page.locator("[data-kembalikan]").click();
    expect(await editor.inputValue()).toBe(original);
    await expect(page.locator("[data-statistik]")).toHaveText("Belum ada perubahan.");
    await expect(page.locator("[data-diff]")).toHaveText("");
  });

  test("perbaikan yang benar: diff dikirim, hasil tampil berurutan, lalu lanjut ke Jelaskan", async ({
    page,
  }) => {
    const seen = await watch(page);
    let body = "";
    page.on("request", (r) => {
      if (r.url().endsWith("/analysis/submit")) body = r.postData() ?? "";
    });
    await page.goto(`/tantangan/${passing}/perbaiki`);

    const editor = page.locator("[data-kode]");
    const original = await editor.inputValue();
    await editor.fill(
      original.replace("<?= $query ?>", "<?= htmlspecialchars($query, ENT_QUOTES, 'UTF-8') ?>"),
    );

    await page.locator("[data-aksi-utama]").focus();
    await page.keyboard.press("Enter");

    await expect(page.locator('[data-uji="eksploit"]')).toHaveAttribute("data-hasil", "lulus");
    await expect(page.locator('[data-uji="fungsi"]')).toHaveAttribute("data-hasil", "lulus");
    await expect(page.locator("[data-umpan]")).toHaveText("Perbaikan lulus verifikasi.");
    await expect(page.locator("[data-umpan-hasil]")).not.toBeEmpty();
    await expect(page.locator("[data-poin]")).toBeVisible();
    await expect(page.locator("[data-aksi-utama]")).toHaveText("Lanjut ke Jelaskan");

    const sent = JSON.parse(body) as Record<string, string>;
    expect(sent.submission_type).toBe("patch");
    expect(sent.target_file).toBe("src/cari.php");
    expect(sent.patch_diff.startsWith("--- a/src/cari.php\n+++ b/src/cari.php\n@@ ")).toBe(true);
    expect(sent.explanation).toBeUndefined();

    // Setelah dimuat ulang, hasil terakhir dan tombol lanjut tetap ada.
    await page.reload();
    await expect(page.locator('[data-uji="eksploit"]')).toHaveAttribute("data-hasil", "lulus");
    await expect(page.locator("[data-aksi-utama]")).toHaveText("Lanjut ke Jelaskan");

    expect(seen.errors, seen.errors.join("\n")).toEqual([]);
    expect(seen.external, seen.external.join("\n")).toEqual([]);
  });

  test("perbaikan yang belum benar: hasil gagal tampil dan tombol tetap Verifikasi", async ({
    page,
  }) => {
    await page.goto(`/tantangan/${failing}/perbaiki`);
    const editor = page.locator("[data-kode]");
    const original = await editor.inputValue();
    await editor.fill(
      original.replace("$stmt = $pdo->query($sql);", "$stmt = $pdo->query($sql); // belum aman"),
    );

    await page.locator("[data-aksi-utama]").click();
    await expect(page.locator('[data-uji="eksploit"]')).toHaveAttribute("data-hasil", "gagal");
    await expect(page.locator("[data-umpan]")).toContainText("belum lulus");
    await expect(page.locator("[data-umpan-hasil]")).not.toBeEmpty();
    await expect(page.locator("[data-aksi-utama]")).toHaveText("Verifikasi perbaikan");
    await expect(page.locator("[data-aksi-utama]")).toBeEnabled();
  });

  test("gerbang: tanpa flag kembali ke Lab, dan tantangan yang tidak bisa diverifikasi 404", async ({
    page,
  }) => {
    // 07 dapat diperbaiki dan tidak pernah dianggap selesai oleh skrip seed, jadi gerbangnya yang diuji.
    await page.goto("/tantangan/07-kata-sandi-tersimpan-lemah/perbaiki");
    await expect(page).toHaveURL(/\/tantangan\/07-kata-sandi-tersimpan-lemah\/lab$/);

    const response = await page.goto("/tantangan/00-pengenalan-http/perbaiki");
    expect(response?.status()).toBe(404);
  });

  test("layar 1366 x 768 tanpa gulir halaman, dan ponsel tanpa gulir mendatar", async ({
    page,
  }) => {
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto(`/tantangan/${passing}/perbaiki`);
    const overflow = await page.evaluate(
      () => document.documentElement.scrollHeight - window.innerHeight,
    );
    expect(overflow).toBeLessThanOrEqual(0);
    const box = await page.locator("[data-aksi-utama]").boundingBox();
    expect(box!.y + box!.height).toBeLessThanOrEqual(768);

    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`/tantangan/${passing}/perbaiki`);
    const horizontal = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(horizontal).toBeLessThanOrEqual(0);
    const action = await page.locator("[data-aksi-utama]").boundingBox();
    expect(action!.height).toBeGreaterThanOrEqual(40);
    expect(action!.y + action!.height).toBeLessThanOrEqual(800);
  });
});
