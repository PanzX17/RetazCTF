export interface DiffValidationResult {
  valid: boolean;
  error?: string;
  targetFile?: string;
  lineCount?: number;
  byteSize?: number;
}

export interface PatchApplyResult {
  success: boolean;
  patchedContent?: string;
  error?: string;
}

/**
 * Answer-key annotation lines ("// Baris 49: ..."). The platform blanks them before a student sees the
 * source (ChallengeScoringService::sanitizeAnalysisFiles, same pattern), but the runner patches the real
 * file that still has them. A blank context line in a student's diff therefore stands for such a line.
 */
export const ANNOTATION_LINE_PATTERN = /\bBaris\s+\d+(\s*-\s*\d+)?\s*:/i;

export function isAnnotationLine(line: string): boolean {
  return ANNOTATION_LINE_PATTERN.test(line);
}

/** Same line after trimming, or a blank line of the student's view standing for an annotation line. */
function sameSourceLine(expected: string, actual: string): boolean {
  const e = expected.trim();
  const a = actual.trim();
  return e === a || (e === "" && isAnnotationLine(actual));
}

const MAX_DIFF_BYTES = 10 * 1024; // 10 KB
const MAX_DIFF_LINES = 100;

/**
 * Memvalidasi apakah string unified diff memenuhi batasan keamanan RetazCTF:
 * - Ukuran maksimal 10 KB dan maksimal 100 baris.
 * - Berkas target harus ada dalam allowlist berkas tantangan.
 * - Dilarang memodifikasi lebih dari satu berkas.
 * - Dilarang memuat path traversal (../) atau path absolut.
 */
export function validatePatchDiff(
  diffText: string,
  allowedFiles: readonly string[],
): DiffValidationResult {
  const byteSize = Buffer.byteLength(diffText, "utf8");
  if (byteSize > MAX_DIFF_BYTES) {
    return {
      valid: false,
      error: `Ukuran patch (${Math.round(byteSize / 1024)} KB) melebihi batas maksimal 10 KB.`,
      byteSize,
    };
  }

  const lines = diffText.split(/\r?\n/);
  if (lines.length > MAX_DIFF_LINES) {
    return {
      valid: false,
      error: `Jumlah baris diff (${lines.length}) melebihi batas maksimal 100 baris.`,
      lineCount: lines.length,
      byteSize,
    };
  }

  const trimmed = diffText.trim();
  if (trimmed === "") {
    return {
      valid: true,
      targetFile: allowedFiles[0] || "",
      lineCount: 0,
      byteSize: 0,
    };
  }

  // Cari berkas target dari header diff (--- a/... atau +++ b/...)
  let fromFile: string | null = null;
  let toFile: string | null = null;

  for (const line of lines) {
    if (line.startsWith("--- ")) {
      const p = line
        .slice(4)
        .trim()
        .replace(/^[ab]\//, "");
      if (fromFile !== null && fromFile !== p && p !== "/dev/null") {
        return {
          valid: false,
          error: "Patch dilarang memodifikasi lebih dari satu berkas.",
        };
      }
      fromFile = p;
    } else if (line.startsWith("+++ ")) {
      const p = line
        .slice(4)
        .trim()
        .replace(/^[ab]\//, "");
      if (toFile !== null && toFile !== p && p !== "/dev/null") {
        return {
          valid: false,
          error: "Patch dilarang memodifikasi lebih dari satu berkas.",
        };
      }
      toFile = p;
    }
  }

  const target = toFile && toFile !== "/dev/null" ? toFile : fromFile;
  if (!target) {
    return {
      valid: false,
      error:
        "Format unified diff tidak valid: header berkas target (--- a/... +++ b/...) tidak ditemukan.",
    };
  }

  if (target.includes("..") || target.startsWith("/") || target.startsWith("\\")) {
    return {
      valid: false,
      error: "Path berkas pada patch mengandung karakter terlarang atau path traversal.",
    };
  }

  // Normalisasi path perbandingan (misal src/cari.php)
  const normalizedTarget = target.replace(/^\.\//, "");
  const normalizedAllowed = allowedFiles.map((f) => f.replace(/^\.\//, ""));

  if (!normalizedAllowed.includes(normalizedTarget)) {
    return {
      valid: false,
      error: `Berkas target '${normalizedTarget}' tidak terdaftar pada berkas yang diizinkan untuk Analisis Kode (${normalizedAllowed.join(", ")}).`,
    };
  }

  // Pastikan setidaknya terdapat satu hunk @@ ... @@ bila ada baris konten
  const hasHunk = lines.some((l) => /^@@\s+-\d+(?:,\d+)?\s+\+\d+(?:,\d+)?\s+@@/.test(l));
  if (!hasHunk) {
    return {
      valid: false,
      error:
        "Format unified diff tidak valid: tidak ditemukan penanda potongan perubahan (@@ -...,... +...,... @@).",
    };
  }

  return {
    valid: true,
    targetFile: normalizedTarget,
    lineCount: lines.length,
    byteSize,
  };
}

/**
 * Menerapkan unified diff patch ke teks sumber asli.
 * Mendukung format hunk unified diff standar.
 */
export function applyUnifiedDiff(originalText: string, diffText: string): PatchApplyResult {
  const trimmed = diffText.trim();
  if (trimmed === "") {
    return { success: true, patchedContent: originalText };
  }

  const originalLines = originalText.split(/\r?\n/);
  const diffLines = diffText.split(/\r?\n/);

  interface Hunk {
    origStart: number;
    origCount: number;
    newStart: number;
    newCount: number;
    lines: string[];
  }

  const hunks: Hunk[] = [];
  let currentHunk: Hunk | null = null;

  for (const line of diffLines) {
    const hunkMatch = line.match(/^@@\s+-(\d+)(?:,(\d+))?\s+\+(\d+)(?:,(\d+))?\s+@@/);
    if (hunkMatch) {
      if (currentHunk) {
        hunks.push(currentHunk);
      }
      currentHunk = {
        origStart: parseInt(hunkMatch[1]!, 10),
        origCount: hunkMatch[2] !== undefined ? parseInt(hunkMatch[2], 10) : 1,
        newStart: parseInt(hunkMatch[3]!, 10),
        newCount: hunkMatch[4] !== undefined ? parseInt(hunkMatch[4], 10) : 1,
        lines: [],
      };
      continue;
    }

    if (currentHunk) {
      if (
        line.startsWith(" ") ||
        line.startsWith("-") ||
        line.startsWith("+") ||
        line.startsWith("\\")
      ) {
        currentHunk.lines.push(line);
      }
    }
  }

  if (currentHunk) {
    hunks.push(currentHunk);
  }

  if (hunks.length === 0) {
    return {
      success: false,
      error: "Tidak ada potongan perubahan (hunk) yang dapat diproses.",
    };
  }

  const resultLines: string[] = [];
  let originalIndex = 0; // 0-based index into originalLines

  for (let h = 0; h < hunks.length; h++) {
    const hunk = hunks[h]!;
    let hunkStart = Math.max(0, hunk.origStart - 1);

    // Cari posisi kecocokan terbaik di sekitar hunkStart (fuzzy window -15 hingga +15 baris)
    const offsets = [
      0, 1, -1, 2, -2, 3, -3, 4, -4, 5, -5, 6, -6, 7, -7, 8, -8, 9, -9, 10, -10, 12, -12, 15, -15,
    ];
    for (const offset of offsets) {
      const candidateStart = hunkStart + offset;
      if (candidateStart < originalIndex || candidateStart >= originalLines.length) continue;

      let candidateIdx = candidateStart;
      let matches = true;
      for (const hLine of hunk.lines) {
        if (hLine.startsWith(" ") || hLine.startsWith("-") || hLine === "") {
          const expected = hLine.startsWith(" ")
            ? hLine.slice(1).trim()
            : hLine.startsWith("-")
              ? hLine.slice(1).trim()
              : "";
          const actual = originalLines[candidateIdx] ?? "";
          if (!sameSourceLine(expected, actual)) {
            matches = false;
            break;
          }
          candidateIdx++;
        }
      }

      if (matches) {
        hunkStart = candidateStart;
        break;
      }
    }

    // Salin baris-baris sebelum hunk
    while (originalIndex < hunkStart && originalIndex < originalLines.length) {
      resultLines.push(originalLines[originalIndex]!);
      originalIndex++;
    }

    // Proses baris-baris di dalam hunk
    for (const hLine of hunk.lines) {
      if (hLine.startsWith(" ") || hLine === "") {
        // Konteks: harus cocok dengan baris asli (termasuk baris kosong tanpa spasi di diff)
        const expected = hLine.startsWith(" ") ? hLine.slice(1) : "";
        const actual = originalLines[originalIndex];
        if (actual !== undefined && actual !== expected) {
          if (!sameSourceLine(expected, actual)) {
            return {
              success: false,
              error: `Baris konteks tidak cocok pada baris ${originalIndex + 1}. Diharapkan: '${expected}', ditemukan: '${actual}'.`,
            };
          }
        }
        if (actual !== undefined) {
          resultLines.push(actual);
          originalIndex++;
        }
      } else if (hLine.startsWith("-")) {
        // Baris dihapus: pastikan baris asli cocok lalu lewati
        const expected = hLine.slice(1);
        const actual = originalLines[originalIndex];
        if (actual !== undefined && actual !== expected && !sameSourceLine(expected, actual)) {
          return {
            success: false,
            error: `Baris yang akan digantikan tidak cocok pada baris ${originalIndex + 1}. Diharapkan: '${expected}', ditemukan: '${actual}'.`,
          };
        }
        originalIndex++;
      } else if (hLine.startsWith("+")) {
        // Baris baru ditambahkan
        resultLines.push(hLine.slice(1));
      }
    }
  }

  // Salin sisa baris setelah hunk terakhir
  while (originalIndex < originalLines.length) {
    resultLines.push(originalLines[originalIndex]!);
    originalIndex++;
  }

  return {
    success: true,
    patchedContent: resultLines.join("\n"),
  };
}
