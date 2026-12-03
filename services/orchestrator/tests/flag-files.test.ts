import { describe, expect, it } from "vitest";
import { buildInjectedFiles } from "../src/flag-files.js";

const FLAG = "KANCIL{abcdef1234567890abcdef12}";

describe("buildInjectedFiles: berkas injeksi mengikuti deskriptor", () => {
  it("tanpa deskriptor atau tanpa daftar berkas tidak menyuntikkan apa pun", () => {
    expect(buildInjectedFiles(undefined, FLAG)).toEqual([]);
    expect(
      buildInjectedFiles({ flag: { type: "dynamic_hmac", prefix: "KANCIL", files: [] } }, FLAG),
    ).toEqual([]);
    expect(buildInjectedFiles({ flag: { type: "dynamic_hmac", prefix: "KANCIL" } }, FLAG)).toEqual(
      [],
    );
  });

  it("mengisi {{flag}} pada isi setiap berkas yang dideklarasikan", () => {
    const files = buildInjectedFiles(
      {
        flag: {
          type: "dynamic_hmac",
          prefix: "KANCIL",
          files: [
            {
              path: "/var/www/kancil/config.php.bak",
              content: "<?php define('S', '{{flag}}');\n",
            },
            { path: "/var/www/kancil/flag.txt", content: "{{flag}}\n" },
          ],
        },
      },
      FLAG,
    );

    expect(files).toEqual([
      { path: "/var/www/kancil/config.php.bak", content: `<?php define('S', '${FLAG}');\n` },
      { path: "/var/www/kancil/flag.txt", content: `${FLAG}\n` },
    ]);
  });

  it("menolak jalur di luar /var/www atau dengan .. walau deskriptor lolos validasi", () => {
    for (const path of [
      "/etc/passwd",
      "/var/www/../etc/shadow",
      "relatif.txt",
      "/var/wwwx/a",
      "/var/www/html/public/config.php.bak",
      "/var/www/kancil/../x",
    ]) {
      expect(() =>
        buildInjectedFiles(
          {
            flag: {
              type: "dynamic_hmac",
              prefix: "KANCIL",
              files: [{ path, content: "{{flag}}" }],
            },
          },
          FLAG,
        ),
      ).toThrow(/jalur/i);
    }
  });

  it("tidak menafsirkan karakter khusus pada isi sebagai pola pengganti", () => {
    const [f] = buildInjectedFiles(
      {
        flag: {
          type: "dynamic_hmac",
          prefix: "KANCIL",
          files: [{ path: "/var/www/kancil/a.txt", content: "$& {{flag}} $1" }],
        },
      },
      FLAG,
    );
    expect(f?.content).toBe(`$& ${FLAG} $1`);
  });
});
