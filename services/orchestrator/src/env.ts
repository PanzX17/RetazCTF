/**
 * Secrets never have a built-in default. A missing value fails closed, and messages
 * carry variable names only, never values.
 */
export const REQUIRED_ORCHESTRATOR_ENV = [
  "ORCHESTRATOR_API_SECRET",
  "LAB_PROXY_HMAC_SECRET",
  "FLAG_HMAC_SECRET",
  "TELEMETRY_HMAC_SECRET",
] as const;

export function missingEnv(
  names: readonly string[],
  env: NodeJS.ProcessEnv = process.env,
): string[] {
  return names.filter((name) => (env[name] ?? "").trim() === "");
}

export function assertRequiredEnv(
  names: readonly string[] = REQUIRED_ORCHESTRATOR_ENV,
  env: NodeJS.ProcessEnv = process.env,
): void {
  const missing = missingEnv(names, env);
  if (missing.length > 0) {
    throw new Error(`Variabel lingkungan wajib belum diisi: ${missing.join(", ")}`);
  }
}

export function requireEnv(name: string, env: NodeJS.ProcessEnv = process.env): string {
  const value = env[name];
  if (value === undefined || value.trim() === "") {
    throw new Error(`Variabel lingkungan wajib belum diisi: ${name}`);
  }
  return value;
}
