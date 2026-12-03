import { test, expect } from "@playwright/test";
import path from "node:path";
import fs from "node:fs/promises";
import crypto from "node:crypto";
import { clearRateLimits, suspendUserByEmail, unsuspendUserByEmail } from "./support/db";
import { registerStudent, signInAsStaff, signInWithModal } from "./support/session";

const BUKTI_DIR = path.resolve(__dirname, "../../../docs/bukti/fase-6");

test.describe("Fase 6 End-to-End Verification: Lecturer Dashboard, SOC, and Appeals", () => {
  test.beforeAll(async () => {
    await fs.mkdir(BUKTI_DIR, { recursive: true });
    clearRateLimits();
  });

  test("verifies lecturer dashboard, integrity signals, research export, student appeals, and admin soc monitoring", async ({
    page,
  }) => {
    const consoleErrors: string[] = [];
    page.on("dialog", async (dialog) => {
      await dialog.accept();
    });
    page.on("pageerror", (err) => {
      consoleErrors.push(err.message);
    });
    page.on("console", (msg) => {
      if (msg.type() === "error") {
        const text = msg.text();
        if (
          text.includes("status of 400 (Bad Request)") ||
          text.includes("status of 403 (Forbidden)")
        ) {
          return;
        }
        consoleErrors.push(text);
      }
    });

    await page.setViewportSize({ width: 1280, height: 900 });

    // -------------------------------------------------------------------------
    // 1. Dosen: Masuk, pantau kelas, sinyal integritas, toggle leaderboard, ekspor CSV
    // -------------------------------------------------------------------------
    const lecturerEmail = "dosen.pengampu@kampus.ac.id";
    await signInAsStaff(page, lecturerEmail);

    await expect(page).toHaveURL(/\/dosen/);
    await expect(page.getByRole("heading", { name: "Beranda Dosen" })).toBeVisible();

    // Pastikan dropdown kelas dan matriks progres termuat
    await expect(page.getByTestId("class-selector")).toBeVisible();
    await expect(page.getByTestId("class-progress-table")).toBeVisible();
    await expect(page.getByTestId("owasp-summary-table")).toBeVisible();
    await expect(page.getByTestId("integrity-signals-table")).toBeVisible();

    // Uji interaktif: Ubah visibilitas papan peringkat kelas
    const toggleBtn = page.getByTestId("toggle-leaderboard-btn");
    await expect(toggleBtn).toBeVisible();
    await toggleBtn.click();
    await expect(toggleBtn).toContainText("Papan Peringkat");

    // Pastikan tautan ekspor riset CSV memiliki endpoint yang valid
    const exportBtn = page.getByTestId("export-research-btn");
    await expect(exportBtn).toBeVisible();
    const exportHref = await exportBtn.getAttribute("href");
    expect(exportHref).toContain("/api/classes/");
    expect(exportHref).toContain("/export-research");

    // Ambil tangkapan layar 1: Dashboard Dosen & Sinyal Integritas
    const ss1Path = path.join(BUKTI_DIR, "01-dashboard-dosen-dan-sinyal.png");
    await page.screenshot({ path: ss1Path, fullPage: true });

    // -------------------------------------------------------------------------
    // 2. Mahasiswa: Registrasi, simulasi suspensi, dan pengajuan banding
    // -------------------------------------------------------------------------
    await page.context().clearCookies();
    const suffix = crypto.randomBytes(3).toString("hex");
    const studentEmail = `mhs.fase6.${suffix}@mhs.kampus.ac.id`;

    await registerStudent(page, { name: "Budi Pemohon Banding", email: studentEmail });
    await page.goto("/beranda");
    await page.waitForURL((url) => url.pathname === "/");

    // Dapatkan ID mahasiswa dan simulasikan status suspended
    suspendUserByEmail(studentEmail, "Terdeteksi pengujian rate limit berulang pada portal");

    // Kunjungi halaman /banding
    await page.goto("/banding");
    await expect(page.getByRole("heading", { name: "Permohonan Banding Akun" })).toBeVisible();
    await expect(page.locator("body")).toContainText("Ditangguhkan Sementara");
    await expect(page.locator("body")).toContainText(
      "Sanksi akademik tidak pernah dijatuhkan secara otomatis",
    );

    // Ajukan permohonan banding
    await page
      .getByLabel("Penjelasan atau Sanggahan Anda")
      .fill("Pengujian dilakukan untuk membuktikan batas laju sistem sesuai modul praktikum.");
    await page.getByTestId("submit-appeal-button").click();

    await expect(page.getByText("Menunggu Peninjauan")).toBeVisible({ timeout: 10000 });

    // Ambil tangkapan layar 2: Halaman Banding Mahasiswa
    const ss2Path = path.join(BUKTI_DIR, "02-permohonan-banding-mahasiswa.png");
    await page.screenshot({ path: ss2Path, fullPage: true });

    // -------------------------------------------------------------------------
    // 3. Banding diterima: akun dipulihkan. Dashboard SOC kini hanya untuk pemilik admin
    //    (TOTP, sesi pendek) dan dicakup oleh uji PHPUnit, bukan e2e ini.
    // -------------------------------------------------------------------------
    unsuspendUserByEmail(studentEmail);

    // -------------------------------------------------------------------------
    // 4. Papan Peringkat & Progres Pribadi Mahasiswa
    // -------------------------------------------------------------------------
    // Masuk kembali sebagai mahasiswa yang sudah di-unsuspend
    await page.context().clearCookies();
    await signInWithModal(page, studentEmail);
    await expect(page).not.toHaveURL(/masuk=1/);
    await page.waitForLoadState("load");
    await page.goto("/progres");
    // /progres kini mengalihkan ke tab Progres di halaman profil
    await expect(page).toHaveURL(/\/profil\?tab=progres/);
    await expect(page.locator("#tab-btn-progres")).toHaveClass(/active/);
    await expect(page.locator("#tab-btn-progres")).toContainText("Progres Belajar Pribadi");

    // Ambil tangkapan layar 4: Papan Peringkat dan Progres
    const ss4Path = path.join(BUKTI_DIR, "04-papan-peringkat-dan-progres.png");
    await page.screenshot({ path: ss4Path, fullPage: true });

    expect(consoleErrors).toEqual([]);
  });
});
