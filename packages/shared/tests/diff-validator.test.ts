import { describe, it, expect } from "vitest";
import { validatePatchDiff, applyUnifiedDiff, isAnnotationLine } from "../src/diff-validator.js";

describe("@kancil/shared: diff-validator and patch limits", () => {
  const allowed = ["src/cari.php", "src/dokumen.php"];

  it("accepts valid unified diff within 10 KB and 100 lines", () => {
    const diff = [
      "--- a/src/cari.php",
      "+++ b/src/cari.php",
      "@@ -14,3 +14,3 @@",
      "-echo $query;",
      "+echo htmlspecialchars($query, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');",
      "",
    ].join("\n");

    const res = validatePatchDiff(diff, allowed);
    expect(res.valid).toBe(true);
    expect(res.targetFile).toBe("src/cari.php");
  });

  it("rejects diff larger than 10 KB", () => {
    const bigDiff = "--- a/src/cari.php\n+++ b/src/cari.php\n" + "A".repeat(11 * 1024);
    const res = validatePatchDiff(bigDiff, allowed);
    expect(res.valid).toBe(false);
    expect(res.error).toContain("melebihi batas maksimal 10 KB");
  });

  it("rejects diff exceeding 100 lines", () => {
    const lines = ["--- a/src/cari.php", "+++ b/src/cari.php", "@@ -1,5 +1,5 @@"];
    for (let i = 0; i < 110; i++) {
      lines.push(`+line ${i}`);
    }
    const res = validatePatchDiff(lines.join("\n"), allowed);
    expect(res.valid).toBe(false);
    expect(res.error).toContain("melebihi batas maksimal 100 baris");
  });

  it("rejects diff targeting files outside allowlist", () => {
    const diff =
      "--- a/config/database.php\n+++ b/config/database.php\n@@ -1,1 +1,1 @@\n-old\n+new\n";
    const res = validatePatchDiff(diff, allowed);
    expect(res.valid).toBe(false);
    expect(res.error).toContain("tidak terdaftar pada berkas yang diizinkan");
  });

  it("rejects path traversal attempts in patch headers", () => {
    const diff = "--- a/../../etc/passwd\n+++ b/../../etc/passwd\n@@ -1,1 +1,1 @@\n-old\n+new\n";
    const res = validatePatchDiff(diff, allowed);
    expect(res.valid).toBe(false);
    expect(res.error).toContain("path traversal");
  });

  it("applies unified diff cleanly to source text", () => {
    const original = "<?php\n$query = $_GET['q'];\necho $query;\n";
    const diff = [
      "--- a/src/cari.php",
      "+++ b/src/cari.php",
      "@@ -1,3 +1,3 @@",
      " <?php",
      " $query = $_GET['q'];",
      "-echo $query;",
      "+echo htmlspecialchars($query);",
      "",
    ].join("\n");

    const res = applyUnifiedDiff(original, diff);
    expect(res.success).toBe(true);
    expect(res.patchedContent).toContain("echo htmlspecialchars($query);");
  });

  it("rejects patch if context lines do not match", () => {
    const original = "<?php\n$title = 'Test';\n";
    const diff = [
      "--- a/src/cari.php",
      "+++ b/src/cari.php",
      "@@ -1,2 +1,2 @@",
      " <?php",
      "-non_matching_line();",
      "+fixed_line();",
      "",
    ].join("\n");

    const res = applyUnifiedDiff(original, diff);
    expect(res.success).toBe(false);
  });
});

describe("@kancil/shared: applyUnifiedDiff and answer annotation lines", () => {
  // The student sees the source with the "Baris N:" annotation lines blanked (the platform redacts
  // them), but the runner applies the patch to the real file that still has them.
  const real = [
    "<?php",
    "// Baris 4: Celah, kueri tidak memeriksa pemilik",
    '$stmt = $pdo->prepare("SELECT * FROM t WHERE id = :id");',
    "$row = $stmt->fetch();",
    "",
  ].join("\n");
  const shownContext = [
    "--- a/src/x.php",
    "+++ b/src/x.php",
    "@@ -1,4 +1,4 @@",
    " <?php",
    " ", // the blanked annotation line
    '-$stmt = $pdo->prepare("SELECT * FROM t WHERE id = :id");',
    '+$stmt = $pdo->prepare("SELECT * FROM t WHERE id = :id AND owner = :uid");',
    " $row = $stmt->fetch();",
    "",
  ].join("\n");

  it("recognises annotation lines with the same pattern the platform redacts", () => {
    expect(isAnnotationLine("// Baris 49: Celah IDOR")).toBe(true);
    expect(isAnnotationLine("<!-- Baris 18-20: catatan -->")).toBe(true);
    expect(isAnnotationLine("# baris 14 - 15 : x")).toBe(true);
    expect(isAnnotationLine("// baris kode berikut aman")).toBe(false);
    expect(isAnnotationLine("$x = 'Baris 3';")).toBe(false);
    expect(isAnnotationLine("")).toBe(false);
  });

  it("applies a patch made from the redacted view, keeping the real annotation line", () => {
    const res = applyUnifiedDiff(real, shownContext);
    expect(res.success).toBe(true);
    expect(res.patchedContent).toContain("// Baris 4: Celah, kueri tidak memeriksa pemilik");
    expect(res.patchedContent).toContain("AND owner = :uid");
  });

  it("still refuses a blank context line that stands for real code", () => {
    const wrong = shownContext.replace(" $row = $stmt->fetch();", " ");
    const res = applyUnifiedDiff(real, wrong);
    expect(res.success).toBe(false);
    expect(res.error).toContain("tidak cocok");
  });

  it("still refuses a context line whose text differs from the real file", () => {
    const wrong = shownContext.replace(" <?php", " <?html");
    expect(applyUnifiedDiff(real, wrong).success).toBe(false);
  });
});
