export interface InjectedFile {
  path: string;
  content: string;
}

/**
 * Directory of the per-booth volume that receives injected files. The booth root filesystem is
 * read-only, so files can only be written here. Challenge apps read their flag from this folder.
 */
export const INJECT_DIR = "/var/www/kancil";

/** Same rule as the descriptor schema; checked again here because the files are written into a container. */
const ALLOWED_PATH = /^\/var\/www\/kancil\/[A-Za-z0-9_-][A-Za-z0-9_.-]{0,99}$/;

/** Bagian deskriptor yang dibaca; ChallengeDescriptor memenuhinya. */
type WithFlagFiles = { flag: { files?: ReadonlyArray<InjectedFile>; [other: string]: unknown } };

/**
 * Berkas injeksi bilik mengikuti deskriptor tantangan: hanya yang dideklarasikan di `flag.files`, dengan {{flag}}
 * diganti flag bilik. Tanpa deskriptor atau tanpa daftar, tidak ada berkas yang disuntikkan.
 */
export function buildInjectedFiles(
  descriptor: WithFlagFiles | undefined,
  rawFlag: string,
): InjectedFile[] {
  const declared = descriptor?.flag.files ?? [];
  return declared.map((f) => {
    if (!ALLOWED_PATH.test(f.path)) {
      throw new Error(`Jalur berkas injeksi tidak diizinkan: ${f.path}`);
    }
    return { path: f.path, content: f.content.split("{{flag}}").join(rawFlag) };
  });
}
