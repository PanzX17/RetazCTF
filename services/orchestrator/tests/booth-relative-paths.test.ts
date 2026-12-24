import { describe, it, expect } from "vitest";
import { readdirSync, readFileSync } from "node:fs";
import { join } from "node:path";
import { fileURLToPath } from "node:url";

// A booth is served under /lab/<instanceId>/, so a path that starts at the domain root leaves it.
const ROOT_PATH =
  /(?:\b(?:action|formaction|href|src)\s*=\s*\\?["']|\bfetch\(\s*["'`]|\burl\(\s*["']?|\.open\(\s*["'][A-Z]+["']\s*,\s*["']|\blocation(?:\.href)?\s*=\s*["']|Location:\s*)\/(?!\/)/;

const challenges = fileURLToPath(new URL("../../../challenges/", import.meta.url));

describe("booth runtimes use relative paths", () => {
  const files = readdirSync(challenges, { withFileTypes: true })
    .filter((d) => d.isDirectory())
    .flatMap((d) =>
      ["runtime", "src"].flatMap((folder) => {
        try {
          return readdirSync(join(challenges, d.name, folder), {
            recursive: true,
            withFileTypes: true,
          })
            .filter((f) => f.isFile() && /\.(php|js|html|css)$/.test(f.name))
            .map((f) => join(f.parentPath, f.name));
        } catch {
          return [];
        }
      }),
    );

  it("finds the booth sources", () => {
    expect(files.length).toBeGreaterThan(8);
  });

  it.each(files.map((f) => [f.slice(challenges.length), f]))("%s", (_name, file) => {
    const offending = readFileSync(file, "utf8")
      .split("\n")
      .filter((line) => ROOT_PATH.test(line));
    expect(offending).toEqual([]);
  });
});
