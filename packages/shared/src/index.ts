import { z } from "zod";
import crypto from "node:crypto";

export const UserRoleSchema = z.enum(["mahasiswa", "dosen", "asisten", "admin"]);
export type UserRole = z.infer<typeof UserRoleSchema>;

export const ClassRoleSchema = z.enum(["mahasiswa", "dosen", "asisten"]);
export type ClassRole = z.infer<typeof ClassRoleSchema>;

export const UserStatusSchema = z.enum(["pending_onboarding", "active", "suspended", "banned"]);
export type UserStatus = z.infer<typeof UserStatusSchema>;

export const SecurityEventSeveritySchema = z.enum(["low", "medium", "high", "critical"]);
export type SecurityEventSeverity = z.infer<typeof SecurityEventSeveritySchema>;

export const CreateClassInputSchema = z.object({
  name: z
    .string()
    .trim()
    .min(3, "Nama kelas minimal 3 karakter.")
    .max(120, "Nama kelas maksimal 120 karakter."),
  period: z
    .string()
    .trim()
    .min(3, "Periode akademik minimal 3 karakter.")
    .max(60, "Periode akademik maksimal 60 karakter."),
});
export type CreateClassInput = z.infer<typeof CreateClassInputSchema>;

export const CreateJoinTokenInputSchema = z.object({
  classId: z.string().uuid("ID kelas tidak valid."),
  expiresInHours: z
    .number()
    .int()
    .min(1, "Masa berlaku minimal 1 jam.")
    .max(336, "Masa berlaku maksimal 14 hari (336 jam)."),
  maxUses: z
    .number()
    .int()
    .min(1, "Batas penggunaan minimal 1 mahasiswa.")
    .max(500, "Batas penggunaan maksimal 500 mahasiswa.")
    .nullable()
    .optional(),
});
export type CreateJoinTokenInput = z.infer<typeof CreateJoinTokenInputSchema>;

export const RegisterWithTokenInputSchema = z.object({
  joinToken: z
    .string()
    .trim()
    .min(8, "Token kelas tidak valid.")
    .max(128, "Token kelas terlalu panjang.")
    .regex(/^[A-Za-z0-9_-]+$/, "Format token kelas tidak valid."),
});
export type RegisterWithTokenInput = z.infer<typeof RegisterWithTokenInputSchema>;

export const OnboardingConsentInputSchema = z.object({
  tosAccepted: z.literal(true, {
    errorMap: () => ({
      message: "Anda wajib menyetujui Aturan Main sebelum menggunakan laboratorium.",
    }),
  }),
  researchConsent: z.boolean(),
});
export type OnboardingConsentInput = z.infer<typeof OnboardingConsentInputSchema>;

export const VerifyMfaInputSchema = z.object({
  code: z
    .string()
    .trim()
    .regex(/^\d{6}$/, "Kode verifikasi MFA harus berupa 6 digit angka."),
});
export type VerifyMfaInput = z.infer<typeof VerifyMfaInputSchema>;

const UUID_REGEX = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

export function ensureCorrelationId(candidate?: string | null): string {
  if (candidate && UUID_REGEX.test(candidate.trim())) {
    return candidate.trim().toLowerCase();
  }
  return crypto.randomUUID();
}

export function isAllowedEmailDomain(email: string, allowedDomains: readonly string[]): boolean {
  const normalized = email.trim().toLowerCase();
  const atIndex = normalized.lastIndexOf("@");
  if (atIndex <= 0 || atIndex === normalized.length - 1) {
    return false;
  }
  const localPart = normalized.slice(0, atIndex);
  const domainPart = normalized.slice(atIndex + 1);
  if (!localPart || !domainPart || domainPart.includes("@")) {
    return false;
  }
  const normalizedAllowed = allowedDomains
    .map((d) => d.trim().toLowerCase())
    .filter((d) => d.length > 0);
  if (normalizedAllowed.length === 0) {
    return false;
  }
  return normalizedAllowed.includes(domainPart);
}

const SENSITIVE_KEY_PATTERN =
  /(secret|token|password|cookie|authorization|apikey|api_key|flag|mfa|private_key)/i;

export function escapeHtmlText(input: string): string {
  return input
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#39;");
}

export function sanitizeAuditMetadata(value: unknown, depth = 0): Record<string, unknown> {
  if (depth > 4 || value === null || typeof value !== "object" || Array.isArray(value)) {
    return {};
  }
  const result: Record<string, unknown> = {};
  for (const [key, rawVal] of Object.entries(value as Record<string, unknown>)) {
    if (SENSITIVE_KEY_PATTERN.test(key)) {
      result[key] = "[REDACTED]";
      continue;
    }
    if (typeof rawVal === "string") {
      result[key] = escapeHtmlText(rawVal.slice(0, 500));
    } else if (typeof rawVal === "number" || typeof rawVal === "boolean" || rawVal === null) {
      result[key] = rawVal;
    } else if (Array.isArray(rawVal)) {
      result[key] = rawVal
        .slice(0, 20)
        .map((item) =>
          typeof item === "string"
            ? escapeHtmlText(item.slice(0, 200))
            : typeof item === "number" || typeof item === "boolean"
              ? item
              : "[COMPLEX]",
        );
    } else if (typeof rawVal === "object") {
      result[key] = sanitizeAuditMetadata(rawVal, depth + 1);
    }
  }
  return result;
}

export const InstanceLifecycleStateSchema = z.enum([
  "requested",
  "provisioning",
  "running",
  "expiring",
  "killed",
  "failed",
]);
export type InstanceLifecycleState = z.infer<typeof InstanceLifecycleStateSchema>;

export const KillReasonSchema = z.enum([
  "user_requested",
  "expired",
  "security_anomaly",
  "admin_kill",
]);
export type KillReason = z.infer<typeof KillReasonSchema>;

export const SpawnInstanceInputSchema = z.object({
  challenge_id: z
    .string()
    .trim()
    .min(3, "ID tantangan minimal 3 karakter.")
    .max(64, "ID tantangan maksimal 64 karakter.")
    .regex(/^[a-z0-9-]+$/, "ID tantangan tidak valid."),
  user_id: z
    .string()
    .trim()
    .min(3, "ID pengguna minimal 3 karakter.")
    .max(64, "ID pengguna maksimal 64 karakter."),
  /** Also start a Kotak Serang desktop next to the booth. */
  kotak: z.boolean().optional().default(false),
});
export type SpawnInstanceInput = z.infer<typeof SpawnInstanceInputSchema>;

export const ExtendInstanceInputSchema = z.object({
  instance_id: z.string().trim().min(3).max(64),
});
export type ExtendInstanceInput = z.infer<typeof ExtendInstanceInputSchema>;

export const KillInstanceInputSchema = z.object({
  instance_id: z.string().trim().min(3).max(64),
  reason: KillReasonSchema,
});
export type KillInstanceInput = z.infer<typeof KillInstanceInputSchema>;

export const RuntimeAnomalyEventSchema = z.object({
  source: z.enum(["falco", "tetragon", "seccomp", "reaper"]),
  containerId: z.string().trim().min(1),
  instanceId: z.string().trim().min(1),
  ruleName: z.string().trim().min(1),
  severity: SecurityEventSeveritySchema,
  details: z.record(z.unknown()).default({}),
  timestamp: z.string().optional(),
});
export type RuntimeAnomalyEvent = z.infer<typeof RuntimeAnomalyEventSchema>;

export const SubmissionTypeSchema = z.enum(["patch", "line_explanation"]);
export type SubmissionType = z.infer<typeof SubmissionTypeSchema>;

export const PatchVerificationInputSchema = z.object({
  challenge_id: z.string().trim().min(3).max(64),
  user_id: z.string().trim().min(3).max(64),
  submission_type: SubmissionTypeSchema.default("patch"),
  target_file: z.string().trim().min(1).max(255),
  vulnerable_line: z.number().int().positive().optional().nullable(),
  explanation: z.string().trim().max(2000).optional().nullable(),
  patch_diff: z.string().max(10240, "Ukuran diff maksimal 10 KB.").optional().nullable(),
});
export type PatchVerificationInput = z.infer<typeof PatchVerificationInputSchema>;

export const TestResultItemSchema = z.object({
  name: z.string(),
  passed: z.boolean(),
  summary: z.string(),
});
export type TestResultItem = z.infer<typeof TestResultItemSchema>;

export const PatchVerificationResultSchema = z.object({
  ok: z.boolean(),
  passed: z.boolean(),
  submissionType: SubmissionTypeSchema,
  status: z.enum(["passed", "failed", "rejected"]),
  exploitTest: TestResultItemSchema,
  functionalTest: TestResultItemSchema,
  feedback: z.string(),
});
export type PatchVerificationResult = z.infer<typeof PatchVerificationResultSchema>;

export * from "./diff-validator.js";
export * from "./descriptor.js";
