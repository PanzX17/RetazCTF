import { describe, it, expect, beforeAll } from "vitest";
import path from "node:path";
import fs from "node:fs/promises";
import { PatchRunnerService } from "../src/patch-runner.js";
import { HostPhpTestExecutor } from "./support/host-php-executor.js";

describe("PatchRunnerService: Dual UX paths, Sandboxed Diff Verification, and 4 Challenges", () => {
  const challengesRoot = path.resolve(__dirname, "../../../challenges");
  let runner: PatchRunnerService;

  beforeAll(() => {
    // Test-only: eksekusi PHP host agar logika verifikasi teruji tanpa Docker.
    runner = new PatchRunnerService({
      challengesRootDir: challengesRoot,
      executor: new HostPhpTestExecutor(),
    });
  });

  it("loads allowed code analysis files with syntax and vulnerable lines", async () => {
    const analysis = await runner.getAnalysisFiles("02-pencarian-pantul-xss");
    expect(analysis.challengeId).toBe("02-pencarian-pantul-xss");
    expect(analysis.files.length).toBeGreaterThanOrEqual(1);
    expect(analysis.files[0]!.path).toBe("src/cari.php");
    expect(analysis.files[0]!.vulnerableLines).toContain(19);
    expect(analysis.files[0]!.content).toContain("$query");
  });

  describe("Jalur 1: Tunjuk Baris Rentan dan Penjelasan", () => {
    it("accepts correct vulnerable line and detailed explanation", async () => {
      const res = await runner.verifySubmission(
        {
          challenge_id: "02-pencarian-pantul-xss",
          user_id: "mhs-test-01",
          submission_type: "line_explanation",
          target_file: "src/cari.php",
          vulnerable_line: 19,
          explanation:
            "Variabel query dicetak langsung ke dalam dokumen HTML tanpa sanitasi atau htmlspecialchars sehingga penyerang dapat menyuntikkan skrip jahat.",
        },
        "corr-test-01",
      );

      expect(res.ok).toBe(true);
      expect(res.passed).toBe(true);
      expect(res.status).toBe("passed");
      // The runner only verifies. Points and badges are decided by the platform (T-22).
      expect(res).not.toHaveProperty("pointsAwarded");
      expect(res).not.toHaveProperty("badgeAwarded");
    });

    it("rejects incorrect line number", async () => {
      const res = await runner.verifySubmission(
        {
          challenge_id: "02-pencarian-pantul-xss",
          user_id: "mhs-test-01",
          submission_type: "line_explanation",
          target_file: "src/cari.php",
          vulnerable_line: 7, // Baris deklarasi array pengumuman
          explanation:
            "Array pengumuman tidak terenkripsi di dalam memori peladen web sehingga berbahaya.",
        },
        "corr-test-02",
      );

      expect(res.passed).toBe(false);
      expect(res.status).toBe("failed");
      expect(res).not.toHaveProperty("pointsAwarded");
      expect(res.feedback).toContain("bukan penyebab utama");
    });

    it("rejects explanation that is too short (< 20 chars)", async () => {
      const res = await runner.verifySubmission(
        {
          challenge_id: "02-pencarian-pantul-xss",
          user_id: "mhs-test-01",
          submission_type: "line_explanation",
          target_file: "src/cari.php",
          vulnerable_line: 19,
          explanation: "kurang htmlspecial", // Hanya 18 karakter
        },
        "corr-test-03",
      );

      expect(res.passed).toBe(false);
      expect(res.status).toBe("failed");
      expect(res.feedback).toContain("terlalu singkat");
    });
  });

  describe("Jalur 2: Verifikasi 4 Tantangan Utama (Reference, Empty, Broken, Symptom-Hiding)", () => {
    const testCases = [
      {
        id: "02-pencarian-pantul-xss",
        name: "Reflected XSS",
        file: "src/cari.php",
        basePoints: 100,
      },
      {
        id: "03-dokumen-idor",
        name: "IDOR",
        file: "src/dokumen.php",
        basePoints: 100,
      },
      {
        id: "04-masuk-tanpa-sandi-sqli",
        name: "SQL Injection",
        file: "src/login.php",
        basePoints: 200,
      },
      {
        id: "07-kata-sandi-tersimpan-lemah",
        name: "Penyimpanan Kata Sandi Lemah",
        file: "src/auth.php",
        basePoints: 200,
      },
    ];

    for (const tc of testCases) {
      describe(`Tantangan ${tc.id} (${tc.name})`, () => {
        it("LULUS: Patch referensi berhasil menutup celah dan mempertahankan fungsi", async () => {
          const patchPath = path.join(challengesRoot, tc.id, "tests/reference.patch");
          const patchDiff = await fs.readFile(patchPath, "utf8");

          const res = await runner.verifySubmission(
            {
              challenge_id: tc.id,
              user_id: "mhs-test-01",
              submission_type: "patch",
              target_file: tc.file,
              patch_diff: patchDiff,
            },
            `corr-${tc.id}-ref`,
          );

          expect(res.ok).toBe(true);
          expect(res.passed).toBe(true);
          expect(res.status).toBe("passed");
          expect(res.exploitTest.passed).toBe(true);
          expect(res.functionalTest.passed).toBe(true);
          expect(res).not.toHaveProperty("pointsAwarded");
          expect(res).not.toHaveProperty("badgeAwarded");
        });

        it("GAGAL: Patch kosong ditolak karena celah eksploitasi masih tembus", async () => {
          const res = await runner.verifySubmission(
            {
              challenge_id: tc.id,
              user_id: "mhs-test-01",
              submission_type: "patch",
              target_file: tc.file,
              patch_diff: "",
            },
            `corr-${tc.id}-empty`,
          );

          expect(res.passed).toBe(false);
          expect(res.status).toBe("failed");
          expect(res.exploitTest.passed).toBe(false);
        });

        it("GAGAL: Patch yang merusak fungsionalitas ditolak", async () => {
          const brokenPath = path.join(challengesRoot, tc.id, "tests/broken_functional.patch");
          const brokenDiff = await fs.readFile(brokenPath, "utf8");

          const res = await runner.verifySubmission(
            {
              challenge_id: tc.id,
              user_id: "mhs-test-01",
              submission_type: "patch",
              target_file: tc.file,
              patch_diff: brokenDiff,
            },
            `corr-${tc.id}-broken`,
          );

          expect(res.passed).toBe(false);
          expect(res.status).toBe("failed");
          expect(res.functionalTest.passed).toBe(false);
        });

        it("GAGAL: Patch yang hanya menyembunyikan gejala ditolak", async () => {
          const hidingPath = path.join(challengesRoot, tc.id, "tests/symptom_hiding.patch");
          const hidingDiff = await fs.readFile(hidingPath, "utf8");

          const res = await runner.verifySubmission(
            {
              challenge_id: tc.id,
              user_id: "mhs-test-01",
              submission_type: "patch",
              target_file: tc.file,
              patch_diff: hidingDiff,
            },
            `corr-${tc.id}-hiding`,
          );

          expect(res.passed).toBe(false);
          expect(res.status).toBe("failed");
        });
      });
    }
  });

  describe("Keamanan & Validasi Input Diff", () => {
    it("rejects diff larger than 10 KB", async () => {
      const hugeDiff =
        "--- a/src/cari.php\n+++ b/src/cari.php\n@@ -1,1 +1,1 @@\n" + "+ // line\n".repeat(1000);
      const res = await runner.verifySubmission(
        {
          challenge_id: "02-pencarian-pantul-xss",
          user_id: "mhs-test-01",
          submission_type: "patch",
          target_file: "src/cari.php",
          patch_diff: hugeDiff,
        },
        "corr-huge",
      );

      expect(res.passed).toBe(false);
      expect(res.status).toBe("rejected");
      expect(res.feedback).toContain("melebihi batas maksimal");
    });

    it("rejects diff targeting files outside allowlist", async () => {
      const illegalDiff = `--- a/config/database.php\n+++ b/config/database.php\n@@ -1,1 +1,1 @@\n+<?php // hack`;
      const res = await runner.verifySubmission(
        {
          challenge_id: "02-pencarian-pantul-xss",
          user_id: "mhs-test-01",
          submission_type: "patch",
          target_file: "config/database.php",
          patch_diff: illegalDiff,
        },
        "corr-illegal",
      );

      expect(res.passed).toBe(false);
      expect(res.status).toBe("rejected");
      expect(res.feedback).toContain("tidak terdaftar");
    });

    it("rejects path traversal in patch diff", async () => {
      const traversalDiff = `--- a/../../etc/passwd\n+++ b/../../etc/passwd\n@@ -1,1 +1,1 @@\n+root:x:0:0`;
      const res = await runner.verifySubmission(
        {
          challenge_id: "02-pencarian-pantul-xss",
          user_id: "mhs-test-01",
          submission_type: "patch",
          target_file: "src/cari.php",
          patch_diff: traversalDiff,
        },
        "corr-traversal",
      );

      expect(res.passed).toBe(false);
      expect(res.status).toBe("rejected");
      expect(res.feedback).toContain("terlarang atau path traversal");
    });
  });
});
