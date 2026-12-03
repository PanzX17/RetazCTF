import path from "node:path";
import fs from "node:fs/promises";
import os from "node:os";
import {
  loadChallengeDescriptor,
  validatePatchDiff,
  applyUnifiedDiff,
  type PatchVerificationInput,
  type PatchVerificationResult,
  type ChallengeDescriptor,
} from "@kancil/shared";
import type { DockerDriver } from "./types.js";
import {
  ContainerPatchExecutor,
  PatchInfrastructureError,
  type PatchExecutor,
} from "./patch-container.js";

export interface PatchRunnerOptions {
  challengesRootDir?: string;
  docker?: DockerDriver;
  /** Where untrusted patch code runs. Defaults to the hardened container executor. */
  executor?: PatchExecutor;
}

export interface ChallengeTestSpec {
  testName?: string;
  entrypoint?: string;
  request?: {
    method?: string;
    query?: Record<string, unknown>;
    body?: Record<string, unknown>;
    headers?: Record<string, unknown>;
    cookies?: Record<string, unknown>;
  };
  assertions: {
    type: string;
    requiredStatus?: number;
    expectedStatus?: number[];
    disallowedPatterns?: string[];
    requiredPatterns?: string[];
  };
}

export class PatchRunnerService {
  private readonly challengesRootDir: string;
  private readonly docker?: DockerDriver;
  private readonly executor: PatchExecutor;

  constructor(options?: PatchRunnerOptions) {
    this.challengesRootDir =
      options?.challengesRootDir ?? path.resolve(process.cwd(), "../../challenges");
    this.docker = options?.docker;
    this.executor = options?.executor ?? new ContainerPatchExecutor();
  }

  /**
   * Mengambil daftar berkas dan kode sumber yang diizinkan untuk Analisis Kode.
   */
  public async getAnalysisFiles(challengeId: string): Promise<{
    challengeId: string;
    files: Array<{
      path: string;
      language: string;
      content: string;
      vulnerableLines: number[];
    }>;
  }> {
    const challengeDir = path.join(this.challengesRootDir, challengeId);
    const descriptorPath = path.join(challengeDir, "challenge.yaml");
    const descriptor = loadChallengeDescriptor(descriptorPath);

    const resultFiles: Array<{
      path: string;
      language: string;
      content: string;
      vulnerableLines: number[];
    }> = [];

    for (const f of descriptor.codeAnalysis.files) {
      const filePath = path.join(challengeDir, f.path);
      let content = "";
      try {
        content = await fs.readFile(filePath, "utf8");
      } catch {
        content = "// Berkas tidak dapat dimuat.";
      }
      resultFiles.push({
        path: f.path,
        language: f.language,
        content,
        vulnerableLines: f.vulnerableLines,
      });
    }

    return {
      challengeId,
      files: resultFiles,
    };
  }

  /**
   * Memverifikasi analisis baris rentan atau patch diff dalam lingkungan sandbox tanpa jaringan.
   */
  public async verifySubmission(
    input: PatchVerificationInput,
    correlationId: string,
  ): Promise<PatchVerificationResult> {
    const challengeDir = path.join(this.challengesRootDir, input.challenge_id);
    const descriptorPath = path.join(challengeDir, "challenge.yaml");
    let descriptor: ChallengeDescriptor;
    try {
      descriptor = loadChallengeDescriptor(descriptorPath);
    } catch {
      return {
        ok: false,
        passed: false,
        submissionType: input.submission_type,
        status: "rejected",
        exploitTest: {
          name: "Validasi Tantangan",
          passed: false,
          summary: "Tantangan tidak ditemukan atau deskriptor rusak.",
        },
        functionalTest: {
          name: "Validasi Tantangan",
          passed: false,
          summary: "Tidak dapat memuat deskriptor tantangan.",
        },
        feedback: "Tantangan tidak terdaftar.",
      };
    }
    const allowedFiles = descriptor.codeAnalysis.files.map((f) => f.path);

    // =========================================================================
    // JALUR 1: Tunjuk Baris Rentan & Jelaskan
    // =========================================================================
    if (input.submission_type === "line_explanation") {
      const fileConfig = descriptor.codeAnalysis.files.find((f) => f.path === input.target_file);
      if (!fileConfig) {
        return {
          ok: true,
          passed: false,
          submissionType: "line_explanation",
          status: "rejected",
          exploitTest: {
            name: "Identifikasi Berkas",
            passed: false,
            summary: "Berkas target tidak ada dalam allowlist Analisis Kode.",
          },
          functionalTest: {
            name: "Pemeriksaan Format",
            passed: false,
            summary: "Berkas tidak diizinkan.",
          },
          feedback: `Berkas target '${input.target_file}' tidak valid untuk tantangan ini.`,
        };
      }

      const submittedLine = input.vulnerable_line;
      const explanation = (input.explanation ?? "").trim();

      if (!submittedLine || !fileConfig.vulnerableLines.includes(submittedLine)) {
        return {
          ok: true,
          passed: false,
          submissionType: "line_explanation",
          status: "failed",
          exploitTest: {
            name: "Identifikasi Baris Rentan",
            passed: false,
            summary: `Baris ${submittedLine ?? 0} bukan baris rentan utama pada berkas ${input.target_file}.`,
          },
          functionalTest: {
            name: "Analisis Penjelasan",
            passed: true,
            summary: "Format masukan berhasil diterima.",
          },
          feedback:
            "Baris kode yang Anda tunjuk bukan penyebab utama timbulnya celah keamanan. Periksa kembali aliran data masukan pengguna.",
        };
      }

      if (explanation.length < 20) {
        return {
          ok: true,
          passed: false,
          submissionType: "line_explanation",
          status: "failed",
          exploitTest: {
            name: "Identifikasi Baris Rentan",
            passed: true,
            summary: `Baris ${submittedLine} terkonfirmasi sebagai titik rentan.`,
          },
          functionalTest: {
            name: "Kualitas Penjelasan Mitigasi",
            passed: false,
            summary: "Penjelasan terlalu singkat (minimal 20 karakter).",
          },
          feedback:
            "Nomor baris benar, namun penjelasan Anda terlalu singkat. Uraikan mengapa baris tersebut rentan dan bagaimana cara mitigasinya.",
        };
      }
      return {
        ok: true,
        passed: true,
        submissionType: "line_explanation",
        status: "passed",
        exploitTest: {
          name: "Identifikasi Baris Rentan",
          passed: true,
          summary: `Baris ${submittedLine} berhasil diidentifikasi dengan benar.`,
        },
        functionalTest: {
          name: "Kualitas Penjelasan Mitigasi",
          passed: true,
          summary: "Analisis penyebab celah dan mitigasi valid.",
        },
        feedback:
          "Analisis Anda tepat! Anda berhasil menemukan baris rentan dan menjelaskan mekanisme serangannya dengan benar.",
      };
    }

    // =========================================================================
    // JALUR 2: Kirim Patch Perbaikan (Diff)
    // =========================================================================
    const patchDiff = input.patch_diff ?? "";

    // 1. Validasi Sintaks Diff & Batasan Ukuran
    const diffValidation = validatePatchDiff(patchDiff, allowedFiles);
    if (!diffValidation.valid) {
      return {
        ok: true,
        passed: false,
        submissionType: "patch",
        status: "rejected",
        exploitTest: {
          name: "Validasi Format Patch",
          passed: false,
          summary: "Format unified diff tidak memenuhi syarat keamanan.",
        },
        functionalTest: {
          name: "Penerapan Diff",
          passed: false,
          summary: "Penerapan patch dibatalkan.",
        },
        feedback: diffValidation.error || "Format diff tidak valid.",
      };
    }

    const targetRelPath = diffValidation.targetFile || input.target_file;
    const targetFullPath = path.join(challengeDir, targetRelPath);
    let originalContent = "";
    try {
      originalContent = await fs.readFile(targetFullPath, "utf8");
    } catch {
      return {
        ok: true,
        passed: false,
        submissionType: "patch",
        status: "rejected",
        exploitTest: {
          name: "Pemeriksaan Berkas",
          passed: false,
          summary: "Berkas target tidak dapat dibaca.",
        },
        functionalTest: {
          name: "Pemeriksaan Berkas",
          passed: false,
          summary: "Gagal memuat berkas target.",
        },
        feedback: `Berkas target '${targetRelPath}' tidak ditemukan pada tantangan.`,
      };
    }

    // 2. Terapkan Diff pada Konten Asli
    const applyResult = applyUnifiedDiff(originalContent, patchDiff);
    if (!applyResult.success || typeof applyResult.patchedContent !== "string") {
      return {
        ok: true,
        passed: false,
        submissionType: "patch",
        status: "rejected",
        exploitTest: {
          name: "Aplikasi Patch",
          passed: false,
          summary: "Gagal menerapkan diff pada berkas sumber.",
        },
        functionalTest: {
          name: "Aplikasi Patch",
          passed: false,
          summary: applyResult.error || "Hunk tidak cocok.",
        },
        feedback: `Diff tidak dapat diterapkan: ${applyResult.error || "hunk tidak cocok dengan berkas asli."}`,
      };
    }

    const patchedCode = applyResult.patchedContent;

    // 3. Muat Spesifikasi Uji Eksploitasi dan Uji Fungsional
    const exploitSpecPath = path.join(challengeDir, descriptor.codeAnalysis.exploitTestPath);
    const functionalSpecPath = path.join(challengeDir, descriptor.codeAnalysis.functionalTestPath);

    let exploitSpec: ChallengeTestSpec;
    let functionalSpec: ChallengeTestSpec;
    try {
      exploitSpec = JSON.parse(await fs.readFile(exploitSpecPath, "utf8")) as ChallengeTestSpec;
      functionalSpec = JSON.parse(
        await fs.readFile(functionalSpecPath, "utf8"),
      ) as ChallengeTestSpec;
    } catch {
      return {
        ok: true,
        passed: false,
        submissionType: "patch",
        status: "rejected",
        exploitTest: {
          name: "Spesifikasi Uji",
          passed: false,
          summary: "Berkas spesifikasi uji tantangan tidak ditemukan.",
        },
        functionalTest: {
          name: "Spesifikasi Uji",
          passed: false,
          summary: "Gagal memuat pengujian.",
        },
        feedback: "Konfigurasi uji pada deskriptor tantangan rusak.",
      };
    }

    // 4. Eksekusi Pengujian di Sandbox Tanpa Jaringan
    const testResult = await this.executeSandboxTests({
      challengeDir,
      targetRelPath,
      patchedCode,
      exploitSpec,
      functionalSpec,
      correlationId,
    });

    const exploitPassed = testResult.exploitPassed;
    const functionalPassed = testResult.functionalPassed;
    const allPassed = exploitPassed && functionalPassed;

    let feedback = "";
    if (allPassed) {
      feedback =
        "Patch perbaikan berhasil menutup celah keamanan tanpa merusak fungsi normal aplikasi.";
    } else if (!exploitPassed && !functionalPassed) {
      feedback = "Patch gagal menutup celah keamanan dan sekaligus merusak fungsi normal aplikasi.";
    } else if (!exploitPassed) {
      feedback =
        "Celah keamanan masih terbuka. Serangan eksploitasi masih berhasil dijalankan pada kode yang di-patch.";
    } else {
      feedback =
        "Serangan berhasil dicegah, namun fungsionalitas normal aplikasi rusak atau mengembalikan kesalahan.";
    }
    return {
      ok: true,
      passed: allPassed,
      submissionType: "patch",
      status: allPassed ? "passed" : "failed",
      exploitTest: {
        name: exploitSpec.testName ?? "Uji Mitigasi Eksploitasi",
        passed: exploitPassed,
        summary: exploitPassed
          ? "Serangan eksploitasi berhasil dicegah."
          : "Serangan eksploitasi masih berhasil menembus aplikasi.",
      },
      functionalTest: {
        name: functionalSpec.testName ?? "Uji Fungsionalitas Aplikasi",
        passed: functionalPassed,
        summary: functionalPassed
          ? "Fungsi normal aplikasi berjalan dengan benar."
          : "Fungsionalitas aplikasi terganggu atau mengembalikan galat.",
      },
      feedback,
    };
  }

  /**
   * Menjalankan pengujian PHP dalam direktori sementara terisolasi tanpa akses jaringan.
   */
  private async executeSandboxTests(params: {
    challengeDir: string;
    targetRelPath: string;
    patchedCode: string;
    exploitSpec: ChallengeTestSpec;
    functionalSpec: ChallengeTestSpec;
    correlationId: string;
  }): Promise<{ exploitPassed: boolean; functionalPassed: boolean }> {
    const tmpDir = await fs.mkdtemp(path.join(os.tmpdir(), "kancil-patch-runner-"));

    try {
      // Salin struktur tantangan ke direktori sandbox sementara
      await fs.cp(params.challengeDir, tmpDir, { recursive: true });
      // Pengguna non-root di kontainer harus bisa membaca direktori kerja (dipasang baca-saja).
      await fs.chmod(tmpDir, 0o755);

      // Timpa berkas target dengan kode yang telah di-patch
      const patchedFilePath = path.join(tmpDir, params.targetRelPath);
      await fs.writeFile(patchedFilePath, params.patchedCode, "utf8");

      // 1. Jalankan Uji Eksploitasi
      const exploitResult = await this.runSingleSpec({
        sandboxDir: tmpDir,
        spec: params.exploitSpec,
        correlationId: params.correlationId,
      });

      // Uji eksploitasi:
      // Kode rentan akan membuat eksploit BERHASIL (artinya mitigasi GAGAL).
      // Kode yang aman membuat eksploit GAGAL (artinya mitigasi LULUS).
      const exploitMitigated = this.evaluateAssertions(
        exploitResult.statusCode,
        exploitResult.body,
        params.exploitSpec.assertions,
      );

      // 2. Jalankan Uji Fungsional
      const functionalResult = await this.runSingleSpec({
        sandboxDir: tmpDir,
        spec: params.functionalSpec,
        correlationId: params.correlationId,
      });

      // Uji fungsional:
      // Kode yang aman wajib MEMPERTAHANKAN fungsionalitas normal aplikasi.
      const functionalPreserved = this.evaluateAssertions(
        functionalResult.statusCode,
        functionalResult.body,
        params.functionalSpec.assertions,
      );

      return {
        exploitPassed: exploitMitigated,
        functionalPassed: functionalPreserved,
      };
    } finally {
      // Hapus direktori sementara (ephemeral sandbox cleanup)
      await fs.rm(tmpDir, { recursive: true, force: true }).catch(() => {});
    }
  }

  /**
   * Mengeksekusi satu berkas PHP entrypoint dengan superglobals yang disimulasikan.
   */
  private async runSingleSpec(params: {
    sandboxDir: string;
    spec: ChallengeTestSpec;
    correlationId: string;
  }): Promise<{ statusCode: number; body: string }> {
    const entryRel = params.spec.entrypoint ?? "src/cari.php";

    const reqMethod = (params.spec.request?.method ?? "GET").toUpperCase();
    const queryData = params.spec.request?.query ?? {};
    const postData = params.spec.request?.body ?? {};
    const headers = params.spec.request?.headers ?? {};
    const cookies = params.spec.request?.cookies ?? {};

    // Buat harness runner PHP sementara
    const harnessCode = `<?php
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
ini_set('display_errors', '0');

$_SERVER['REQUEST_METHOD'] = ${JSON.stringify(reqMethod)};
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['SERVER_NAME'] = 'kancil.lab';
$_SERVER['HTTP_HOST'] = 'kancil.lab';

$_GET = json_decode(${JSON.stringify(JSON.stringify(queryData))}, true) ?: [];
$_POST = json_decode(${JSON.stringify(JSON.stringify(postData))}, true) ?: [];
$_COOKIE = json_decode(${JSON.stringify(JSON.stringify(cookies))}, true) ?: [];

$customHeaders = json_decode(${JSON.stringify(JSON.stringify(headers))}, true) ?: [];
foreach ($customHeaders as $hKey => $hVal) {
    $normKey = 'HTTP_' . strtoupper(str_replace('-', '_', (string) $hKey));
    $_SERVER[$normKey] = (string) $hVal;
}

register_shutdown_function(function() {
    $outputBody = ob_get_contents();
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    $status = http_response_code();
    if ($status === false || $status === 0) {
        $status = 200;
    }
    echo "===KANCIL_SPLIT===";
    echo $status;
    echo "===KANCIL_SPLIT===";
    echo $outputBody;
});

ob_start();
try {
    require __DIR__ . ${JSON.stringify("/" + entryRel)};
} catch (Throwable $e) {
    http_response_code(500);
    echo "Fatal exception: " . $e->getMessage();
}
`;

    const harnessPath = path.join(params.sandboxDir, "__kancil_harness.php");
    await fs.writeFile(harnessPath, harnessCode, { encoding: "utf8", mode: 0o644 });

    try {
      // Kode tak tepercaya hanya berjalan di kontainer sementara (tanpa jaringan, env bersih).
      const { stdout } = await this.executor.run({
        sandboxDir: params.sandboxDir,
        correlationId: params.correlationId,
      });

      const parts = stdout.split("===KANCIL_SPLIT===");
      if (parts.length >= 3) {
        const statusCode = parseInt(parts[1]!.trim(), 10) || 200;
        const body = parts[2] ?? "";
        return { statusCode, body };
      }

      return { statusCode: 200, body: stdout };
    } catch (err: unknown) {
      // Galat infrastruktur bukan putusan atas patch: teruskan, jangan dinilai.
      if (err instanceof PatchInfrastructureError) throw err;
      const msg = err instanceof Error ? err.message : String(err);
      return {
        statusCode: 500,
        body: msg || "Eksekusi kode menghasilkan kesalahan internal.",
      };
    }
  }

  /**
   * Mengevaluasi asersi spesifikasi uji terhadap status dan body keluaran.
   */
  private evaluateAssertions(
    statusCode: number,
    body: string,
    assertions: {
      type: string;
      requiredStatus?: number;
      expectedStatus?: number[];
      disallowedPatterns?: string[];
      requiredPatterns?: string[];
    },
  ): boolean {
    if (!assertions) return true;

    // Evaluasi status kode
    if (assertions.requiredStatus !== undefined && statusCode !== assertions.requiredStatus) {
      return false;
    }
    if (
      assertions.expectedStatus !== undefined &&
      !assertions.expectedStatus.includes(statusCode)
    ) {
      return false;
    }

    // Evaluasi pola yang dilarang muncul (misal: payload skrip XSS, flag IDOR, atau bypass admin)
    if (assertions.disallowedPatterns) {
      for (const pattern of assertions.disallowedPatterns) {
        if (body.includes(pattern)) {
          return false;
        }
        // Coba evaluasi sebagai regex bila memuat pola ekspresi reguler
        try {
          if (pattern.startsWith("^") || pattern.includes("[a-z")) {
            const re = new RegExp(pattern, "i");
            if (re.test(body)) {
              return false;
            }
          }
        } catch {
          // Abaikan kesalahan sintaks regex dan lanjutkan ke pemeriksaan berikutnya
        }
      }
    }

    // Evaluasi pola yang wajib ada
    if (assertions.requiredPatterns) {
      for (const pattern of assertions.requiredPatterns) {
        if (!body.includes(pattern)) {
          // Bila pattern berupa prefix Bcrypt ($2y$)
          if (
            pattern === "$2y$" &&
            !body.includes("$2y$") &&
            !body.includes("$2a$") &&
            !body.includes("$2b$")
          ) {
            return false;
          }
          if (pattern !== "$2y$") {
            return false;
          }
        }
      }
    }

    return true;
  }
}
