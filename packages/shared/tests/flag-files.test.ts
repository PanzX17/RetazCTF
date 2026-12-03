import { describe, expect, it } from "vitest";
import { FlagConfigSchema } from "../src/descriptor";

describe("FlagConfigSchema.files", () => {
  const base = { type: "dynamic_hmac", prefix: "KANCIL" } as const;

  it("opsional dan bernilai kosong bila tidak diisi", () => {
    expect(FlagConfigSchema.parse(base).files).toEqual([]);
  });

  it("menerima berkas langsung di dalam /var/www/kancil", () => {
    const r = FlagConfigSchema.parse({
      ...base,
      files: [{ path: "/var/www/kancil/flag.txt", content: "{{flag}}\n" }],
    });
    expect(r.files).toHaveLength(1);
  });

  it("menolak jalur berbahaya, isi terlalu panjang, dan daftar terlalu banyak", () => {
    for (const path of [
      "/etc/passwd",
      "/var/www/../x",
      "flag.txt",
      "/var/www/",
      "/var/www/flag.txt",
      "/var/www/kancil/",
      "/var/www/kancil/..",
      "/var/www/kancil/sub/flag.txt",
      "/var/www/kancil/.hidden",
    ]) {
      expect(FlagConfigSchema.safeParse({ ...base, files: [{ path, content: "x" }] }).success).toBe(
        false,
      );
    }
    expect(
      FlagConfigSchema.safeParse({
        ...base,
        files: [{ path: "/var/www/kancil/a", content: "x".repeat(2001) }],
      }).success,
    ).toBe(false);
    const many = Array.from({ length: 6 }, (_, i) => ({
      path: `/var/www/kancil/f${i}`,
      content: "x",
    }));
    expect(FlagConfigSchema.safeParse({ ...base, files: many }).success).toBe(false);
  });
});
