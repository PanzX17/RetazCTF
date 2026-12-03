import crypto from "node:crypto";
import { requireEnv } from "./env.js";

export function getOrchestratorApiSecret(): string {
  return requireEnv("ORCHESTRATOR_API_SECRET");
}

export function getLabProxySecret(): string {
  return requireEnv("LAB_PROXY_HMAC_SECRET");
}

export function getTelemetrySecret(): string {
  return requireEnv("TELEMETRY_HMAC_SECRET");
}

const LOOPBACK_ADDRESSES = ["127.0.0.1", "::1"];

/**
 * Telemetry agents (Falco/Tetragon) may only call from addresses listed in
 * TELEMETRY_ALLOWED_IPS (comma separated, exact match). Unset means loopback only.
 */
export function isTelemetrySourceAllowed(
  remoteAddress: string | undefined,
  env: NodeJS.ProcessEnv = process.env,
): boolean {
  if (!remoteAddress) return false;
  const address = remoteAddress.replace(/^::ffff:/, "");
  const configured = (env.TELEMETRY_ALLOWED_IPS ?? "")
    .split(",")
    .map((item) => item.trim().replace(/^::ffff:/, ""))
    .filter((item) => item !== "");
  const allowed = configured.length > 0 ? configured : LOOPBACK_ADDRESSES;
  return allowed.includes(address);
}

export function timingSafeEquals(a: string, b: string): boolean {
  const bufA = Buffer.from(a, "utf8");
  const bufB = Buffer.from(b, "utf8");
  if (bufA.length !== bufB.length) return false;
  return crypto.timingSafeEqual(bufA, bufB);
}

export function sha256Hex(value: string): string {
  return crypto.createHash("sha256").update(value, "utf8").digest("hex");
}

export function generateServiceSignature(params: {
  method: string;
  path: string;
  timestamp: string;
  correlationId: string;
  bodyString?: string;
  secret?: string;
}): string {
  const secret = params.secret ?? getOrchestratorApiSecret();
  const bodyHash = sha256Hex(params.bodyString ?? "");
  const payload = `${params.method.toUpperCase()}:${params.path}:${params.timestamp}:${params.correlationId}:${bodyHash}`;
  return crypto.createHmac("sha256", secret).update(payload, "utf8").digest("hex");
}

export function verifyServiceSignature(params: {
  signature: string;
  method: string;
  path: string;
  timestamp: string;
  correlationId: string;
  bodyString?: string;
  secret?: string;
  maxSkewSeconds?: number;
}): { ok: boolean; reason?: string } {
  if (!params.signature || !params.timestamp) {
    return { ok: false, reason: "Header tanda tangan atau timestamp tidak ditemukan." };
  }

  const reqTime = parseInt(params.timestamp, 10);
  const now = Math.floor(Date.now() / 1000);
  const maxSkew = params.maxSkewSeconds ?? 60;

  if (isNaN(reqTime) || Math.abs(now - reqTime) > maxSkew) {
    return {
      ok: false,
      reason: `Timestamp permintaan kedaluwarsa atau selisih lebih dari ${maxSkew} detik.`,
    };
  }

  const expected = generateServiceSignature({
    method: params.method,
    path: params.path,
    timestamp: params.timestamp,
    correlationId: params.correlationId,
    bodyString: params.bodyString,
    secret: params.secret,
  });

  if (!timingSafeEquals(params.signature, expected)) {
    return { ok: false, reason: "Tanda tangan permintaan tidak valid." };
  }

  return { ok: true };
}

/**
 * What a ticket opens. Absent or "lab" = the booth target through the Lab Proxy. "kotak" = a
 * short-lived link to the Kotak Serang, exchanged once for a "kotak-session" cookie. A ticket of
 * one scope is never accepted where another scope is expected.
 */
export type TicketScope = "lab" | "kotak" | "kotak-session";

export interface LabTicketPayload {
  userId: string;
  instanceId: string;
  exp: number; // Unix timestamp seconds
  scope?: TicketScope;
}

export function signLabTicket(payload: LabTicketPayload, secret?: string): string {
  const key = secret ?? getLabProxySecret();
  const encoded = Buffer.from(JSON.stringify(payload), "utf8").toString("base64url");
  const sig = crypto.createHmac("sha256", key).update(encoded, "utf8").digest("hex");
  return `${encoded}.${sig}`;
}

/** Verifies a ticket and requires its scope to match (a ticket without scope counts as "lab"). */
export function verifyScopedTicket(
  ticket: string,
  scope: TicketScope,
  secret?: string,
): LabTicketPayload | null {
  const verified = verifyLabTicket(ticket, secret);
  if (!verified) return null;
  return (verified.scope ?? "lab") === scope ? verified : null;
}

export function verifyLabTicket(ticket: string, secret?: string): LabTicketPayload | null {
  const key = secret ?? getLabProxySecret();
  const dotIndex = ticket.lastIndexOf(".");
  if (dotIndex <= 0) return null;

  const encoded = ticket.slice(0, dotIndex);
  const sig = ticket.slice(dotIndex + 1);
  const expectedSig = crypto.createHmac("sha256", key).update(encoded, "utf8").digest("hex");

  if (!timingSafeEquals(sig, expectedSig)) return null;

  try {
    const raw = Buffer.from(encoded, "base64url").toString("utf8");
    const parsed = JSON.parse(raw) as LabTicketPayload;
    if (!parsed.userId || !parsed.instanceId || typeof parsed.exp !== "number") {
      return null;
    }

    const now = Math.floor(Date.now() / 1000);
    if (parsed.exp < now) {
      return null;
    }

    return parsed;
  } catch {
    return null;
  }
}
