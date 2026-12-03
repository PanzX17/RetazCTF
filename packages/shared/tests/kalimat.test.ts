import { describe, it, expect } from "vitest";
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

/*
 * The sentence counter exists twice: in the browser (public/js/kalimat.js, for the live hint) and on the
 * server (App\Support\SentenceCounter, which decides). Both read the SAME fixture so they cannot drift.
 */
const require = createRequire(import.meta.url);
const root = path.resolve(__dirname, "../../..");
const { count, LIMITS } = require(path.join(root, "apps/web/public/js/kalimat.js")) as {
  count: (text: string) => number;
  LIMITS: { minSentences: number; warnAbove: number; minChars: number; maxChars: number };
};
const cases = JSON.parse(
  fs.readFileSync(path.join(root, "apps/web/tests/fixtures/kalimat.json"), "utf8"),
) as Array<{ nama: string; teks: string; kalimat: number }>;

describe("browser sentence counter (public/js/kalimat.js)", () => {
  it("has the shared fixture", () => {
    expect(cases.length).toBeGreaterThanOrEqual(12);
  });

  for (const c of cases) {
    it(`${c.nama}: ${c.kalimat}`, () => {
      expect(count(c.teks)).toBe(c.kalimat);
    });
  }

  it("exposes the same limits the server enforces", () => {
    expect(LIMITS).toEqual({ minSentences: 3, warnAbove: 5, minChars: 60, maxChars: 1200 });
  });
});
