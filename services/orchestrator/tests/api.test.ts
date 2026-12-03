import { describe, it, expect, beforeEach, afterEach } from "vitest";
import type { AddressInfo } from "node:net";
import { createOrchestratorApp, type OrchestratorApp } from "../src/server.js";
import { MemoryInstanceRepository } from "../src/db/repository.js";
import { MockDockerClient } from "../src/docker/docker-client.js";
import { generateServiceSignature } from "../src/auth.js";

describe("Orchestrator Narrow API and Service Authentication", () => {
  let app: OrchestratorApp;
  let baseUrl: string;
  const testSecret = "test-secret-key-12345678901234567890123456789012";

  beforeEach(async () => {
    process.env.ORCHESTRATOR_API_SECRET = testSecret;
    process.env.FLAG_HMAC_SECRET = "test-flag-hmac-secret-abcdef123456";
    process.env.LAB_PROXY_URL = "http://127.0.0.1:4200";

    const repo = new MemoryInstanceRepository();
    const docker = new MockDockerClient();

    app = await createOrchestratorApp({
      repository: repo,
      docker,
      challengesRootDir: "/home/sevenpunk/Documents/Kuliah/Project Akhir/challenges",
    });

    await new Promise<void>((resolve) => app.server.listen(0, "127.0.0.1", resolve));
    const addr = app.server.address() as AddressInfo;
    baseUrl = `http://127.0.0.1:${addr.port}`;
  });

  afterEach(async () => {
    await app.close();
  });

  function makeSignedHeaders(params: {
    method: string;
    path: string;
    bodyString?: string;
    correlationId?: string;
    timestamp?: string;
    secret?: string;
  }): Record<string, string> {
    const correlationId = params.correlationId ?? "11111111-2222-4333-8444-555555555555";
    const timestamp = params.timestamp ?? Math.floor(Date.now() / 1000).toString();
    const sig = generateServiceSignature({
      method: params.method,
      path: params.path,
      timestamp,
      correlationId,
      bodyString: params.bodyString,
      secret: params.secret ?? testSecret,
    });

    return {
      "content-type": "application/json",
      "x-correlation-id": correlationId,
      "x-kancil-timestamp": timestamp,
      "x-kancil-signature": sig,
    };
  }

  it("rejects unsigned requests with 401 Unauthorized", async () => {
    const res = await fetch(`${baseUrl}/api/v1/instances/spawn`, {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({
        challenge_id: "01-berkas-cadangan-terlupa",
        user_id: "mhs-1",
      }),
    });
    expect(res.status).toBe(401);
  });

  it("rejects requests with invalid signature or expired timestamp (> 60s)", async () => {
    // 1. Signature salah
    const badSigHeaders = makeSignedHeaders({
      method: "POST",
      path: "/api/v1/instances/spawn",
      bodyString: "{}",
      secret: "wrong-secret-key",
    });
    const resBadSig = await fetch(`${baseUrl}/api/v1/instances/spawn`, {
      method: "POST",
      headers: badSigHeaders,
      body: "{}",
    });
    expect(resBadSig.status).toBe(401);

    // 2. Timestamp kedaluwarsa (> 60 detik)
    const oldTimestamp = (Math.floor(Date.now() / 1000) - 120).toString();
    const expiredHeaders = makeSignedHeaders({
      method: "POST",
      path: "/api/v1/instances/spawn",
      bodyString: "{}",
      timestamp: oldTimestamp,
    });
    const resExpired = await fetch(`${baseUrl}/api/v1/instances/spawn`, {
      method: "POST",
      headers: expiredHeaders,
      body: "{}",
    });
    expect(resExpired.status).toBe(401);
  });

  it("rejects challenge_id outside allowlist with 400 Bad Request", async () => {
    const bodyStr = JSON.stringify({
      challenge_id: "99-hacker-challenge-unknown",
      user_id: "mhs-1",
    });
    const headers = makeSignedHeaders({
      method: "POST",
      path: "/api/v1/instances/spawn",
      bodyString: bodyStr,
    });

    const res = await fetch(`${baseUrl}/api/v1/instances/spawn`, {
      method: "POST",
      headers,
      body: bodyStr,
    });

    const data = (await res.json()) as { error: string };
    expect(res.status).toBe(400);
    expect(data.error).toContain("tidak terdaftar di allowlist resmi");
  });

  it("successfully spawns instance, injects flag, and handles double-click idempotently", async () => {
    const bodyStr = JSON.stringify({
      challenge_id: "01-berkas-cadangan-terlupa",
      user_id: "mhs-alpha",
    });
    const headers = makeSignedHeaders({
      method: "POST",
      path: "/api/v1/instances/spawn",
      bodyString: bodyStr,
    });

    // Panggilan pertama
    const res1 = await fetch(`${baseUrl}/api/v1/instances/spawn`, {
      method: "POST",
      headers,
      body: bodyStr,
    });

    expect(res1.status).toBe(201);
    const data1 = (await res1.json()) as {
      ok: boolean;
      instance: { id: string; state: string; flagHash: string };
      labUrl: string;
      remainingMinutes: number;
    };
    expect(data1.ok).toBe(true);
    expect(data1.instance.state).toBe("running");
    expect(data1.instance.flagHash).toHaveLength(64);
    expect(data1.labUrl).toContain(`/lab/${data1.instance.id}`);
    expect(data1.labUrl).toContain("ticket=");

    // T-01: flag mentah tidak boleh ada di respons spawn dalam bentuk apa pun
    const raw1 = JSON.stringify(data1);
    expect(raw1).not.toContain("dynamicFlagForTesting");
    expect(raw1).not.toMatch(/[A-Z]+\{[0-9a-f]{32}\}/);

    // Panggilan kedua (simulasi double-click tombol) -> wajib mengembalikan bilik yang sama persis
    const res2 = await fetch(`${baseUrl}/api/v1/instances/spawn`, {
      method: "POST",
      headers,
      body: bodyStr,
    });

    expect(res2.status).toBe(201);
    const data2 = (await res2.json()) as typeof data1;
    expect(data2.instance.id).toBe(data1.instance.id);
    expect(data2.instance.state).toBe("running");
  });

  it("allows extending active instance and checks status", async () => {
    // 1. Spawn
    const bodyStr = JSON.stringify({
      challenge_id: "01-berkas-cadangan-terlupa",
      user_id: "mhs-beta",
    });
    const spawnHeaders = makeSignedHeaders({
      method: "POST",
      path: "/api/v1/instances/spawn",
      bodyString: bodyStr,
    });
    const spawnRes = await fetch(`${baseUrl}/api/v1/instances/spawn`, {
      method: "POST",
      headers: spawnHeaders,
      body: bodyStr,
    });
    const spawnData = (await spawnRes.json()) as { instance: { id: string } };
    const instanceId = spawnData.instance.id;

    // 2. Extend
    const extendPath = `/api/v1/instances/${instanceId}/extend`;
    const extendHeaders = makeSignedHeaders({
      method: "POST",
      path: extendPath,
    });
    const extendRes = await fetch(`${baseUrl}${extendPath}`, {
      method: "POST",
      headers: extendHeaders,
    });
    expect(extendRes.status).toBe(200);
    const extendData = (await extendRes.json()) as {
      ok: boolean;
      remainingMinutes: number;
      instance: { extensionsCount: number };
    };
    expect(extendData.ok).toBe(true);
    expect(extendData.instance.extensionsCount).toBe(1);

    // 3. Status
    const statusPath = `/api/v1/instances/${instanceId}/status`;
    const statusHeaders = makeSignedHeaders({
      method: "GET",
      path: statusPath,
    });
    const statusRes = await fetch(`${baseUrl}${statusPath}`, {
      method: "GET",
      headers: statusHeaders,
    });
    expect(statusRes.status).toBe(200);
    const statusData = (await statusRes.json()) as {
      ok: boolean;
      instance: { id: string; state: string };
      remainingSeconds: number;
      containerHealthy: boolean;
    };
    expect(statusData.instance.id).toBe(instanceId);
    expect(statusData.instance.state).toBe("running");
    expect(statusData.containerHealthy).toBe(true);

    // 4. Kill
    const killPath = `/api/v1/instances/${instanceId}/kill`;
    const killBody = JSON.stringify({ reason: "user_requested" });
    const killHeaders = makeSignedHeaders({
      method: "POST",
      path: killPath,
      bodyString: killBody,
    });
    const killRes = await fetch(`${baseUrl}${killPath}`, {
      method: "POST",
      headers: killHeaders,
      body: killBody,
    });
    expect(killRes.status).toBe(200);
    const killData = (await killRes.json()) as {
      ok: boolean;
      instance: { state: string; killReason: string };
    };
    expect(killData.instance.state).toBe("killed");
    expect(killData.instance.killReason).toBe("user_requested");
  });
});
