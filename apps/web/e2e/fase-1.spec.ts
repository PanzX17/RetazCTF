import { test, expect } from "@playwright/test";
import path from "node:path";
import fs from "node:fs/promises";
import crypto from "node:crypto";
import {
  clearRateLimits,
  deleteClassesByPrefix,
  markEmailVerified,
  setLoginPassword,
} from "./support/db";

const BUKTI_DIR = path.resolve(__dirname, "../../../docs/bukti/fase-1");

test.describe("Fase 1 End-to-End Verification and Screenshots", () => {
  test.beforeAll(async () => {
    await fs.mkdir(BUKTI_DIR, { recursive: true });
    // Fixtures go through artisan and are pinned to a *_test database (see e2e/support/db.ts).
    clearRateLimits();
    deleteClassesByPrefix("Pengujian Penetrasi Terapan");
  });

  test("verifies all 6 pages, interactive controls, auth flows, split pane, themes, and mobile layout", async ({
    page,
  }) => {
    // Alur ini panjang dan halaman dosen berat pada basis data uji yang besar.
    test.setTimeout(90_000);
    const consoleErrors: string[] = [];
    page.on("pageerror", (err) => {
      consoleErrors.push(err.message);
    });
    page.on("console", (msg) => {
      if (msg.type() === "error") {
        const text = msg.text();
        // Abaikan log 401/403 dari skenario uji negatif otentikasi (kredensial salah)
        if (
          text.includes("status of 401 (Unauthorized)") ||
          text.includes("status of 403 (Forbidden)")
        ) {
          return;
        }
        consoleErrors.push(text);
      }
    });

    await page.setViewportSize({ width: 1280, height: 820 });

    // 1. Halaman Masuk: /masuk mengalihkan ke beranda publik dan membuka modal masuk
    await page.goto("/masuk");
    await expect(page).toHaveURL(/\/\?masuk=1/);
    await expect(page.getByRole("heading", { name: "Masuk ke Laboratorium" })).toBeVisible();
    await page.screenshot({ path: path.join(BUKTI_DIR, "01-masuk-terang.png"), fullPage: true });

    // Hanya ada satu tema gelap: tidak ada saklar tema.
    await page.click("#auth-modal-close-btn");
    await expect(page.getByTestId("theme-toggle")).toHaveCount(0);

    // Uji penolakan kredensial yang salah (jawaban sama untuk semua alamat)
    await page.goto("/masuk");
    await page.fill("#modal-login-email", "tidak.terdaftar@example.com");
    await page.fill("#modal-login-password", "SandiSalah123!");
    await page.click("#modal-login-submit");
    await expect(page.locator("#modal-auth-error-notice")).toBeVisible();

    // 2. Halaman Daftar (/daftar): akun publik, token kelas opsional
    const randomSuffix = crypto.randomBytes(3).toString("hex");
    const newStudentEmail = `andi.pratama.${randomSuffix}@mhs.kampus.ac.id`;
    const studentPassword = "KancilSiber2026#";
    await page.goto("/daftar");
    await page.screenshot({
      path: path.join(BUKTI_DIR, "02-daftar-token-kelas.png"),
      fullPage: true,
    });
    await page.fill("#reg-name", "Andi Pratama");
    await page.fill("#reg-email", newStudentEmail);
    await page.fill("#reg-password", studentPassword);
    await page.fill("#reg-password-confirm", studentPassword);
    await page.click("#reg-submit-btn");

    // Pendaftaran tidak membuka sesi: alamat harus diverifikasi lebih dulu (K1 = B)
    await expect(page).toHaveURL(/\/\?masuk=1/);
    markEmailVerified(newStudentEmail);
    await page.fill("#modal-login-email", newStudentEmail);
    await page.fill("#modal-login-password", studentPassword);
    await page.click("#modal-login-submit");

    // 3. Halaman Persetujuan Aturan Main & Consent Riset (/aturan-main)
    await expect(page).toHaveURL(/\/aturan-main/);
    await expect(
      page.getByRole("heading", { name: "Aturan Main dan Persetujuan Penelitian" }),
    ).toBeVisible();
    await page.screenshot({
      path: path.join(BUKTI_DIR, "03-aturan-main-consent.png"),
      fullPage: true,
    });

    // Uji klik simpan tanpa mencentang Aturan Main -> harus menampilkan galat validasi
    await page.getByTestId("save-consent-btn").click();
    await expect(page.getByTestId("consent-error-notice")).toContainText(
      "wajib menyetujui Aturan Main",
    );

    // Centang Aturan Main (wajib), biarkan consent riset opsional dicentang, lalu simpan
    await page.getByTestId("tos-checkbox").check();
    await page.getByTestId("research-consent-checkbox").check();
    await page.getByTestId("save-consent-btn").click();

    // 4. Beranda mahasiswa: /beranda kini mengalihkan ke "/" yang menampilkan beranda sesudah masuk
    await page.waitForURL((url) => url.pathname === "/");
    await page.goto("/beranda");
    await expect(page).toHaveURL((url) => url.pathname === "/");
    await expect(
      page.getByRole("heading", { level: 1, name: /Selamat Datang Kembali/ }),
    ).toBeVisible();
    await page.screenshot({
      path: path.join(BUKTI_DIR, "04-beranda-mahasiswa.png"),
      fullPage: true,
    });

    // 5. Kerangka Layar Terbagi (/bilik)
    await page.goto("/bilik");
    await expect(page.getByRole("heading", { name: "Pemandu" })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Bilik" })).toBeVisible();
    await expect(page.getByTestId("instance-status-indicator")).toContainText(
      "belum ada bilik aktif",
    );

    // Uji geser pembagi dengan papan ketik (ArrowRight 2x -> 38% menjadi 44%)
    const divider = page.getByTestId("split-divider");
    await divider.focus();
    await page.keyboard.press("ArrowRight");
    await page.keyboard.press("ArrowRight");
    await expect(divider).toHaveAttribute("aria-valuenow", "44");
    await page.screenshot({
      path: path.join(BUKTI_DIR, "06-layar-terbagi-desktop.png"),
      fullPage: true,
    });

    // Uji mode layar sempit (mobile 375x812) dengan penukar satu panel
    await page.setViewportSize({ width: 375, height: 812 });
    await expect(page.getByTestId("mobile-tab-pemandu")).toBeVisible();
    await page.getByTestId("mobile-tab-bilik").click();
    await expect(page.getByTestId("pane-bilik")).toBeVisible();
    await page.screenshot({
      path: path.join(BUKTI_DIR, "07-layar-terbagi-sempit.png"),
      fullPage: true,
    });

    // Kembalikan ukuran desktop dan keluar dari sesi mahasiswa
    await page.setViewportSize({ width: 1280, height: 820 });
    await page.goto("/profil");
    await page.getByRole("button", { name: "Keluar dari Sesi" }).click();
    // Keluar kini mendarat di beranda publik (T-38).
    await expect(page).toHaveURL(/\/$/);

    // 6. Masuk sebagai Dosen Pengampu & Uji Beranda Dosen (/dosen)
    setLoginPassword("dosen.pengampu@kampus.ac.id", "KancilDosen2026#");
    await page.goto("/?masuk=dosen");
    await page.fill("#modal-login-email", "dosen.pengampu@kampus.ac.id");
    await page.fill("#modal-login-password", "KancilDosen2026#");
    await page.click("#modal-login-submit");
    await expect(page).toHaveURL(/\/dosen/);
    await page.waitForLoadState("networkidle");
    await expect(page.getByRole("heading", { name: "Beranda Dosen" })).toBeVisible();

    // Buat kelas baru dan terbitkan token gabung
    const newClassName = `Pengujian Penetrasi Terapan ${randomSuffix.toUpperCase()}`;
    await page.getByLabel("Nama Kelas Mata Kuliah").fill(newClassName);
    await page.getByTestId("create-class-submit").click();
    // Pembuatan kelas memuat ulang daftar kelas beserta ringkasannya, yang lambat pada basis data uji besar.
    await expect(page.getByRole("heading", { name: newClassName })).toBeVisible({
      timeout: 20_000,
    });

    // Klik Terbitkan Token Gabung pada kelas pertama
    const firstGenBtn = page.locator('[data-testid^="generate-token-btn-"]').first();
    await firstGenBtn.click();
    await expect(page.getByTestId("newly-created-token-banner")).toBeVisible();
    await expect(page.getByTestId("newly-created-token-value")).toContainText("KCL-");

    await page.screenshot({
      path: path.join(BUKTI_DIR, "05-beranda-dosen.png"),
      fullPage: true,
    });

    expect(consoleErrors).toEqual([]);
  });
});
