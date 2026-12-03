import path from "node:path";
import fs from "node:fs";
import { fileURLToPath } from "node:url";
import { loadAllChallengeDescriptors } from "./descriptor.js";
import { validatePatchDiff, applyUnifiedDiff } from "./diff-validator.js";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

function main(): void {
  const targetDir = process.argv[2]
    ? path.resolve(process.cwd(), process.argv[2])
    : path.resolve(__dirname, "../../../challenges");

  try {
    const loaded = loadAllChallengeDescriptors(targetDir);
    if (loaded.length === 0) {
      console.error(`Tidak ada folder tantangan yang ditemukan di ${targetDir}`);
      process.exit(1);
    }

    console.log(`Memvalidasi ${loaded.length} deskriptor tantangan di ${targetDir}:`);
    for (const item of loaded) {
      const d = item.descriptor;
      const challengeDir = path.dirname(item.filePath);
      let analysisSummary = "tidak ada";

      if (d.codeAnalysis) {
        const allowedFiles = d.codeAnalysis.files.map((f) => f.path);
        for (const fileConfig of d.codeAnalysis.files) {
          const filePath = path.join(challengeDir, fileConfig.path);
          if (!fs.existsSync(filePath)) {
            throw new Error(
              `Berkas analisis kode '${fileConfig.path}' tidak ditemukan di ${challengeDir}`,
            );
          }
        }

        const exploitPath = path.join(challengeDir, d.codeAnalysis.exploitTestPath);
        if (!fs.existsSync(exploitPath)) {
          throw new Error(
            `Berkas uji eksploitasi '${d.codeAnalysis.exploitTestPath}' tidak ditemukan di ${challengeDir}`,
          );
        }
        const isJsonSpec = d.codeAnalysis.exploitTestPath.endsWith(".json");
        if (isJsonSpec) {
          JSON.parse(fs.readFileSync(exploitPath, "utf8"));
        }

        const functionalPath = path.join(challengeDir, d.codeAnalysis.functionalTestPath);
        if (!fs.existsSync(functionalPath)) {
          throw new Error(
            `Berkas uji fungsional '${d.codeAnalysis.functionalTestPath}' tidak ditemukan di ${challengeDir}`,
          );
        }
        if (isJsonSpec) {
          JSON.parse(fs.readFileSync(functionalPath, "utf8"));
        }

        const refPatchPath = path.join(challengeDir, "tests/reference.patch");
        if (fs.existsSync(refPatchPath)) {
          const refPatchContent = fs.readFileSync(refPatchPath, "utf8");
          const diffVal = validatePatchDiff(refPatchContent, allowedFiles);
          if (!diffVal.valid) {
            throw new Error(`Patch referensi ${d.id} tidak valid: ${diffVal.error}`);
          }

          const targetFile = diffVal.targetFile || allowedFiles[0]!;
          const originalContent = fs.readFileSync(path.join(challengeDir, targetFile), "utf8");
          const applyRes = applyUnifiedDiff(originalContent, refPatchContent);
          if (!applyRes.success) {
            throw new Error(`Patch referensi ${d.id} gagal diterapkan: ${applyRes.error}`);
          }
          analysisSummary = `${d.codeAnalysis.files.length} berkas, patch terverifikasi`;
        } else {
          analysisSummary = `${d.codeAnalysis.files.length} berkas (rujukan)`;
        }
      }

      console.log(
        `  [LULUS] ${d.id} (v${d.version}) | Tingkat: ${d.skillLevel} | OWASP: ${d.owaspCategory} | Hint: ${d.hints.length} tingkat | Analisis Kode: ${analysisSummary}`,
      );
    }
    console.log("Semua deskriptor tantangan valid.");
  } catch (err) {
    const message = err instanceof Error ? err.message : String(err);
    console.error(`Validasi deskriptor gagal:\n${message}`);
    process.exit(1);
  }
}

main();
