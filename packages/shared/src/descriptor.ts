import { z } from "zod";
import { load as parseYaml } from "js-yaml";
import fs from "node:fs";
import path from "node:path";
import crypto from "node:crypto";

export const SkillLevelSchema = z.enum(["Pemula", "Dasar", "Menengah", "Mahir", "Ahli"]);
export type SkillLevel = z.infer<typeof SkillLevelSchema>;

export const Owasp2021CategorySchema = z.enum([
  "N/A (Pengenalan)",
  "A01:2021 - Broken Access Control",
  "A02:2021 - Cryptographic Failures",
  "A03:2021 - Injection",
  "A04:2021 - Insecure Design",
  "A05:2021 - Security Misconfiguration",
  "A06:2021 - Vulnerable and Outdated Components",
  "A07:2021 - Identification and Authentication Failures",
  "A08:2021 - Software and Data Integrity Failures",
  "A09:2021 - Security Logging and Monitoring Failures",
  "A10:2021 - Server-Side Request Forgery",
]);
export type Owasp2021Category = z.infer<typeof Owasp2021CategorySchema>;

export const LearningObjectiveSchema = z.object({
  code: z
    .string()
    .trim()
    .regex(/^CPL-[A-Z0-9-]+$/, "Kode tujuan belajar harus berformat CPL-XX (contoh: CPL-KK01)."),
  description: z
    .string()
    .trim()
    .min(10, "Deskripsi tujuan belajar minimal 10 karakter.")
    .max(300, "Deskripsi tujuan belajar maksimal 300 karakter."),
});

export const PrerequisiteModuleSchema = z.object({
  slug: z
    .string()
    .trim()
    .regex(/^[a-z0-9-]+$/, "Slug modul prasyarat harus huruf kecil dan tanda hubung."),
  title: z.string().trim().min(3, "Judul modul prasyarat minimal 3 karakter."),
  summary: z.string().trim().min(10, "Ringkasan modul prasyarat minimal 10 karakter."),
});

export const ContainerImageSchema = z.object({
  repository: z
    .string()
    .trim()
    .min(3, "Nama repository image wajib diisi.")
    .regex(/^[a-z0-9./_-]+$/, "Format repository image tidak valid."),
  tag: z.string().trim().min(1, "Tag image wajib diisi."),
  digest: z
    .string()
    .trim()
    .regex(
      /^sha256:[a-f0-9]{64}$/,
      "Digest image wajib terkunci dengan format sha256:<64 karakter hex>.",
    ),
});

export const ResourceLimitsSchema = z.object({
  memoryMb: z
    .number()
    .int()
    .min(64, "Batas memori minimal 64 MB.")
    .max(512, "Batas memori maksimal 512 MB."),
  cpuCores: z
    .number()
    .min(0.1, "Batas CPU minimal 0.1 core.")
    .max(2.0, "Batas CPU maksimal 2.0 core."),
  pidsLimit: z
    .number()
    .int()
    .min(16, "Batas PIDs minimal 16.")
    .max(256, "Batas PIDs maksimal 256."),
  ttlMinutes: z
    .number()
    .int()
    .min(15, "Masa aktif bilik minimal 15 menit.")
    .max(180, "Masa aktif bilik maksimal 180 menit."),
  readOnlyRootfs: z.boolean(),
});

/**
 * Berkas yang disuntikkan orchestrator ke bilik. Hanya langsung di dalam /var/www/kancil (volume per bilik,
 * karena root filesystem bilik read-only), tanpa subfolder, isi paling banyak 2000 karakter.
 * Isi boleh memuat {{flag}} yang diganti flag bilik itu. Tantangan tanpa daftar ini tidak menerima berkas apa pun.
 */
export const InjectedFileSchema = z.object({
  path: z
    .string()
    .regex(
      /^\/var\/www\/kancil\/[A-Za-z0-9_-][A-Za-z0-9_.-]{0,99}$/,
      "Jalur berkas harus langsung di dalam /var/www/kancil dan hanya memuat huruf, angka, titik, garis, dan garis bawah.",
    )
    .refine((p) => !p.split("/").includes(".."), "Jalur berkas tidak boleh memuat '..'."),
  content: z.string().max(2000, "Isi berkas injeksi maksimal 2000 karakter."),
});

export const FlagConfigSchema = z.object({
  type: z.enum(["dynamic_hmac", "static"]),
  prefix: z
    .string()
    .trim()
    .regex(/^[A-Z0-9_]{3,16}$/, "Prefix flag harus huruf besar alfanumerik (contoh: KANCIL)."),
  files: z.array(InjectedFileSchema).max(5, "Paling banyak 5 berkas injeksi.").default([]),
});

export const HintTierSchema = z.enum(["konsep", "arah", "langkah"]);

export const HintItemSchema = z.object({
  level: z.union([z.literal(1), z.literal(2), z.literal(3)]),
  tier: HintTierSchema,
  text: z
    .string()
    .trim()
    .min(15, "Teks petunjuk (hint) minimal 15 karakter.")
    .max(600, "Teks petunjuk (hint) maksimal 600 karakter."),
});

export const CodeAnalysisFileSchema = z.object({
  path: z
    .string()
    .trim()
    .min(3, "Path berkas kode untuk Analisis Kode wajib diisi.")
    .refine((p) => !p.startsWith("/") && !p.includes(".."), {
      message: "Path berkas Analisis Kode harus relatif di dalam direktori tantangan.",
    }),
  language: z.enum(["php", "javascript", "typescript", "python", "sql", "html", "nginx", "ini"]),
  vulnerableLines: z
    .array(z.number().int().positive())
    .min(1, "Minimal satu nomor baris rentan harus dirujuk."),
});

export const CodeAnalysisConfigSchema = z.object({
  files: z
    .array(CodeAnalysisFileSchema)
    .min(1, "Deskriptor wajib menyertakan minimal satu berkas untuk Analisis Kode."),
  exploitTestPath: z
    .string()
    .trim()
    .min(3, "Rujukan berkas uji eksploit wajib diisi.")
    .refine((p) => !p.startsWith("/") && !p.includes(".."), {
      message: "Path uji eksploit harus relatif di dalam direktori tantangan.",
    }),
  functionalTestPath: z
    .string()
    .trim()
    .min(3, "Rujukan berkas uji fungsional wajib diisi.")
    .refine((p) => !p.startsWith("/") && !p.includes(".."), {
      message: "Path uji fungsional harus relatif di dalam direktori tantangan.",
    }),
});

export const ReferenceSolutionSchema = z.object(
  {
    summary: z
      .string({
        required_error: "Solusi referensi wajib menyertakan ringkasan eksploitasi.",
      })
      .trim()
      .min(20, "Ringkasan solusi referensi minimal 20 karakter."),
    reproductionSteps: z
      .array(z.string().trim().min(5, "Setiap langkah reproduksi minimal 5 karakter."), {
        required_error: "Langkah-langkah reproduksi solusi referensi wajib diisi.",
      })
      .min(2, "Solusi referensi wajib memuat minimal 2 langkah reproduksi."),
    patchSummary: z
      .string({
        required_error: "Solusi referensi wajib menyertakan penjelasan perbaikan (patch).",
      })
      .trim()
      .min(15, "Penjelasan perbaikan pada solusi referensi minimal 15 karakter."),
  },
  {
    required_error: "Deskriptor tantangan wajib memiliki bagian referenceSolution.",
    invalid_type_error: "Bagian referenceSolution pada deskriptor tidak valid.",
  },
);

/**
 * Kotak Serang offer of a challenge (KEPUTUSAN butir 30). Without this block, or with
 * tersedia false, the orchestrator refuses to start a desktop for the challenge.
 */
export const KotakSerangConfigSchema = z.object({
  tersedia: z.boolean().default(false),
  alatDisarankan: z
    .array(z.string().trim().min(2).max(40))
    .max(10, "Maksimal 10 alat yang disarankan.")
    .default([]),
});
export type KotakSerangConfig = z.infer<typeof KotakSerangConfigSchema>;

export const ChallengeDescriptorSchema = z
  .object({
    id: z
      .string()
      .trim()
      .min(3, "ID tantangan minimal 3 karakter.")
      .max(64, "ID tantangan maksimal 64 karakter.")
      .regex(
        /^[a-z0-9-]+$/,
        "ID tantangan hanya boleh berisi huruf kecil, angka, dan tanda hubung.",
      ),
    version: z
      .string()
      .trim()
      .regex(/^\d+\.\d+\.\d+$/, "Versi deskriptor wajib berformat semver (contoh: 1.0.0)."),
    title: z
      .string()
      .trim()
      .min(5, "Judul tantangan minimal 5 karakter.")
      .max(140, "Judul tantangan maksimal 140 karakter."),
    summary: z
      .string()
      .trim()
      .min(15, "Ringkasan tantangan minimal 15 karakter.")
      .max(240, "Ringkasan tantangan maksimal 240 karakter."),
    description: z
      .string()
      .trim()
      .min(30, "Deskripsi skenario tantangan minimal 30 karakter.")
      .max(4000, "Deskripsi skenario tantangan maksimal 4000 karakter."),
    owaspCategory: Owasp2021CategorySchema,
    skillLevel: SkillLevelSchema,
    learningObjectives: z
      .array(LearningObjectiveSchema)
      .min(1, "Tantangan wajib memiliki minimal satu tujuan belajar (CPL)."),
    prerequisites: z
      .array(PrerequisiteModuleSchema)
      .min(1, "Tantangan wajib mencantumkan minimal satu modul prasyarat."),
    image: ContainerImageSchema,
    resources: ResourceLimitsSchema,
    flag: FlagConfigSchema,
    hints: z
      .array(HintItemSchema)
      .length(3, "Deskriptor wajib memiliki tepat 3 tingkat petunjuk (hint)."),
    codeAnalysis: CodeAnalysisConfigSchema,
    referenceSolution: ReferenceSolutionSchema,
    kotakSerang: KotakSerangConfigSchema.optional(),
  })
  .superRefine((val, ctx) => {
    const expectedOrder: Array<{ level: 1 | 2 | 3; tier: "konsep" | "arah" | "langkah" }> = [
      { level: 1, tier: "konsep" },
      { level: 2, tier: "arah" },
      { level: 3, tier: "langkah" },
    ];
    if (val.hints.length === 3) {
      for (let i = 0; i < 3; i++) {
        const h = val.hints[i];
        const exp = expectedOrder[i];
        if (!h || !exp) continue;
        if (h.level !== exp.level || h.tier !== exp.tier) {
          ctx.addIssue({
            code: z.ZodIssueCode.custom,
            path: ["hints", i],
            message: `Petunjuk urutan ke-${i + 1} wajib memiliki level=${exp.level} dan tier="${exp.tier}".`,
          });
        }
      }
    }
  });

export type ChallengeDescriptor = z.infer<typeof ChallengeDescriptorSchema>;

export interface LoadedChallengeDescriptor {
  descriptor: ChallengeDescriptor;
  filePath: string;
  sha256Hash: string;
}

export interface DescriptorValidationResult {
  ok: boolean;
  descriptor?: ChallengeDescriptor;
  sha256Hash?: string;
  errors: string[];
}

export function validateChallengeDescriptorYaml(
  yamlContent: string,
  options?: { challengeDir?: string; checkReferencedFiles?: boolean },
): DescriptorValidationResult {
  let rawParsed: unknown;
  try {
    rawParsed = parseYaml(yamlContent);
  } catch (err) {
    const message = err instanceof Error ? err.message : String(err);
    return {
      ok: false,
      errors: [`Gagal membaca sintaks YAML: ${message}`],
    };
  }

  if (!rawParsed || typeof rawParsed !== "object" || Array.isArray(rawParsed)) {
    return {
      ok: false,
      errors: ["Isi berkas deskriptor harus berupa objek YAML yang valid."],
    };
  }

  const parsedObj = rawParsed as Record<string, unknown>;
  if (!("referenceSolution" in parsedObj) || parsedObj.referenceSolution == null) {
    return {
      ok: false,
      errors: [
        "referenceSolution: Deskriptor ditolak karena tidak memiliki solusi referensi (referenceSolution).",
      ],
    };
  }

  const result = ChallengeDescriptorSchema.safeParse(rawParsed);
  if (!result.success) {
    const formatted = result.error.issues.map((issue) => {
      const pathStr = issue.path.length > 0 ? issue.path.join(".") : "root";
      return `${pathStr}: ${issue.message}`;
    });
    return {
      ok: false,
      errors: formatted,
    };
  }

  const descriptor = result.data;
  const errors: string[] = [];

  if (options?.challengeDir && options.checkReferencedFiles !== false) {
    for (const fileRef of descriptor.codeAnalysis.files) {
      const fullPath = path.resolve(options.challengeDir, fileRef.path);
      if (!fs.existsSync(fullPath)) {
        errors.push(
          `codeAnalysis.files: Berkas kode '${fileRef.path}' tidak ditemukan di ${options.challengeDir}.`,
        );
      }
    }
    const exploitFull = path.resolve(options.challengeDir, descriptor.codeAnalysis.exploitTestPath);
    if (!fs.existsSync(exploitFull)) {
      errors.push(
        `codeAnalysis.exploitTestPath: Berkas rujukan uji eksploit '${descriptor.codeAnalysis.exploitTestPath}' tidak ditemukan.`,
      );
    }
    const funcFull = path.resolve(options.challengeDir, descriptor.codeAnalysis.functionalTestPath);
    if (!fs.existsSync(funcFull)) {
      errors.push(
        `codeAnalysis.functionalTestPath: Berkas rujukan uji fungsional '${descriptor.codeAnalysis.functionalTestPath}' tidak ditemukan.`,
      );
    }
  }

  if (errors.length > 0) {
    return { ok: false, errors };
  }

  const sha256Hash = crypto.createHash("sha256").update(yamlContent, "utf8").digest("hex");
  return {
    ok: true,
    descriptor,
    sha256Hash,
    errors: [],
  };
}

export function loadChallengeDescriptor(yamlFilePath: string): ChallengeDescriptor {
  const challengeDir = path.dirname(yamlFilePath);
  if (!fs.existsSync(yamlFilePath)) {
    throw new Error(`Berkas deskriptor tidak ditemukan: ${yamlFilePath}`);
  }
  const raw = fs.readFileSync(yamlFilePath, "utf8");
  const validation = validateChallengeDescriptorYaml(raw, {
    challengeDir,
    checkReferencedFiles: true,
  });
  if (!validation.ok || !validation.descriptor) {
    throw new Error(`Deskriptor tidak valid:\n- ${validation.errors.join("\n- ")}`);
  }
  return validation.descriptor;
}

export function loadAllChallengeDescriptors(
  challengesRootDir: string,
): LoadedChallengeDescriptor[] {
  if (!fs.existsSync(challengesRootDir)) {
    throw new Error(`Direktori tantangan tidak ditemukan: ${challengesRootDir}`);
  }

  const entries = fs
    .readdirSync(challengesRootDir, { withFileTypes: true })
    .filter((entry) => entry.isDirectory() && !entry.name.startsWith("."))
    .sort((a, b) => a.name.localeCompare(b.name));

  const loaded: LoadedChallengeDescriptor[] = [];

  for (const dirEntry of entries) {
    const challengeDir = path.join(challengesRootDir, dirEntry.name);
    const yamlPath = path.join(challengeDir, "challenge.yaml");
    if (!fs.existsSync(yamlPath)) {
      throw new Error(`Berkas challenge.yaml tidak ditemukan di dalam folder '${dirEntry.name}'.`);
    }

    const rawYaml = fs.readFileSync(yamlPath, "utf8");
    const validation = validateChallengeDescriptorYaml(rawYaml, {
      challengeDir,
      checkReferencedFiles: true,
    });

    if (!validation.ok || !validation.descriptor || !validation.sha256Hash) {
      throw new Error(
        `Deskriptor tantangan '${dirEntry.name}/challenge.yaml' tidak valid:\n- ${validation.errors.join("\n- ")}`,
      );
    }

    if (validation.descriptor.id !== dirEntry.name) {
      throw new Error(
        `ID deskriptor '${validation.descriptor.id}' harus sama dengan nama foldernya ('${dirEntry.name}').`,
      );
    }

    loaded.push({
      descriptor: validation.descriptor,
      filePath: yamlPath,
      sha256Hash: validation.sha256Hash,
    });
  }

  return loaded;
}
