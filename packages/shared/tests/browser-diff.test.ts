import { describe, it, expect } from "vitest";
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";
import { validatePatchDiff, applyUnifiedDiff, isAnnotationLine } from "../src/diff-validator.js";

/*
 * The browser makes the unified diff from the student's edit (public/js/diff.js). Every diff must pass
 * the same validator and apply cleanly to the REAL challenge file, while the student edited the redacted
 * view (annotation lines blanked). This is the whole chain except the sandbox.
 */
const require = createRequire(import.meta.url);
const root = path.resolve(__dirname, "../../..");
const { unifiedDiff, summarize } = require(path.join(root, "apps/web/public/js/diff.js")) as {
  unifiedDiff: (file: string, original: string, edited: string) => string;
  summarize: (diff: string) => { added: number; removed: number; lines: number; bytes: number };
};

interface Sample {
  id: string;
  file: string;
  real: string[];
}

const ids = fs
  .readdirSync(path.join(root, "challenges"))
  .filter((d) => fs.existsSync(path.join(root, "challenges", d, "challenge.yaml")));

function samples(): Sample[] {
  const out: Sample[] = [];
  for (const id of ids) {
    const yaml = fs.readFileSync(path.join(root, "challenges", id, "challenge.yaml"), "utf8");
    const m = yaml.match(/codeAnalysis:\s*\n\s*files:\s*\n\s*-\s*path:\s*"([^"]+)"/);
    if (!m) continue;
    const real = fs.readFileSync(path.join(root, "challenges", id, m[1]!), "utf8").split("\n");
    out.push({ id, file: m[1]!, real });
  }
  return out;
}

const redact = (lines: string[]) => lines.map((l) => (isAnnotationLine(l) ? "" : l));

/** Index of the first code line right after the first annotation line (the vulnerable line). */
function vulnerableIndex(real: string[]): number {
  const a = real.findIndex(isAnnotationLine);
  return a >= 0 ? Math.min(a + 1, real.length - 1) : Math.floor(real.length / 2);
}

describe("browser diff (public/js/diff.js)", () => {
  it("has the six bundled challenges to work with", () => {
    expect(samples().length).toBeGreaterThanOrEqual(6);
  });

  it("returns an empty diff when nothing changed", () => {
    const text = "a\nb\nc\n";
    expect(unifiedDiff("src/x.php", text, text)).toBe("");
  });

  it("counts lines correctly and keeps hunk headers consistent", () => {
    const diff = unifiedDiff("src/x.php", "a\nb\nc\nd\ne\n", "a\nb\nX\nd\ne\n");
    expect(summarize(diff)).toMatchObject({ added: 1, removed: 1 });
    const header = diff.split("\n").find((l) => l.startsWith("@@"))!;
    // "a..e\n" splits into six lines (the empty last one counts), exactly as applyUnifiedDiff splits it.
    expect(header).toMatch(/^@@ -1,6 \+1,6 @@$/);
  });

  it("copes with Windows line endings", () => {
    const diff = unifiedDiff("src/x.php", "a\r\nb\r\nc\r\n", "a\r\nB\r\nc\r\n");
    expect(diff).not.toContain("\r");
    expect(summarize(diff)).toMatchObject({ added: 1, removed: 1 });
  });

  for (const s of samples()) {
    describe(`${s.id} (${s.file})`, () => {
      const shown = redact(s.real);
      const at = vulnerableIndex(s.real);

      const cases: Array<[string, (lines: string[]) => string[]]> = [
        ["replace the vulnerable line", (l) => l.map((x, i) => (i === at ? x + " /* fix */" : x))],
        [
          "insert a line after it",
          (l) => [...l.slice(0, at + 1), "// pemeriksaan baru", ...l.slice(at + 1)],
        ],
        ["delete the vulnerable line", (l) => l.filter((_, i) => i !== at)],
        [
          "edit two far apart places",
          (l) => l.map((x, i) => (i === 0 || i === l.length - 2 ? x + " /* a */" : x)),
        ],
        ["replace the first code line", (l) => l.map((x, i) => (i === 0 ? x + " /* awal */" : x))],
      ];

      for (const [name, edit] of cases) {
        it(`${name}: valid, small, and applies to the real file`, () => {
          const editedShown = edit(shown);
          const diff = unifiedDiff(s.file, shown.join("\n"), editedShown.join("\n"));
          expect(diff).not.toBe("");

          const verdict = validatePatchDiff(diff, [s.file]);
          expect(verdict.valid, verdict.error).toBe(true);
          expect(summarize(diff).lines).toBeLessThanOrEqual(100);

          // The same edit made on the real lines is what the runner must end up with.
          const expected = edit(s.real).join("\n");
          const applied = applyUnifiedDiff(s.real.join("\n"), diff);
          expect(applied.success, applied.error).toBe(true);
          expect(applied.patchedContent).toBe(expected);
        });
      }
    });
  }
});
