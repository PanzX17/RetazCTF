import { describe, it, expect, beforeEach, afterEach, vi } from "vitest";
import type { AddressInfo } from "node:net";
import { createOrchestratorApp, type OrchestratorApp } from "../src/server.js";
import { MemoryInstanceRepository } from "../src/db/repository.js";
import { MockDockerClient } from "../src/docker/docker-client.js";
import { generateServiceSignature } from "../src/auth.js";

const PATH = "/api/v1/telemetry/anomalies";

describe("T-05: anomaly telemetry endpoint requires an HMAC signature and a trusted source", () => {
  let app: OrchestratorApp;
  let baseUrl: string;
  let instanceId: string;
  const savedAllowed = process.env.TELEMETRY_ALLOWED_IPS;

  function signed(body: string, over?: { secret?: string; timestamp?: string }): Record<string, string> {
    const correlationId = "11111111-2222-4333-8444-555555555555";
    const timestamp = over?.timestamp ?? Math.floor(Date.now() / 1000).toString();
    return {
      "content-type": "application/json",
      "x-correlation-id": correlationId,
      "x-kancil-timestamp": timestamp,
      "x-kancil-signature": generateServiceSignature({
        method: "POST",
        path: PATH,
        timestamp,
        correlationId,
        bodyString: body,
        secret: over?.secret ?? process.env.TELEMETRY_HMAC_SECRET!,
      }),
    };
  }

  function anomaly(): string {
    return JSON.stringify({
      source: "falco",
      containerId: "cnt-x",
      instanceId,
      ruleName: "Outbound connection from lab container",
      severity: "critical",
      details: {},
    });
  }

  beforeEach(async () => {
    delete process.env.TELEMETRY_ALLOWED_IPS; // default: loopback only
    app = await createOrchestratorApp({
      repository: new MemoryInstanceRepository(),
      docker: new MockDockerClient(),
      challengesRootDir: "/home/sevenpunk/Documents/Kuliah/Project Akhir/challenges",
    });
    await new Promise<void>((resolve) => app.server.listen(0, "127.0.0.1", resolve));
    baseUrl = `http://127.0.0.1:${(app.server.address() as AddressInfo).port}`;

    const spawnBody = JSON.stringify({ challenge_id: "01-berkas-cadangan-terlupa", user_id: "mhs-korban" });
    const spawnPath = "/api/v1/instances/spawn";
    const ts = Math.floor(Date.now() / 1000).toString();
    const res = await fetch(`${baseUrl}${spawnPath}`, {
      method: "POST",
      headers: {
        "content-type": "application/json",
        "x-correlation-id": "11111111-2222-4333-8444-555555555555",
        "x-kancil-timestamp": ts,
        "x-kancil-signature": generateServiceSignature({
          method: "POST",
          path: spawnPath,
          timestamp: ts,
          correlationId: "11111111-2222-4333-8444-555555555555",
          bodyString: spawnBody,
        }),
      },
      body: spawnBody,
    });
    instanceId = ((await res.json()) as { instance: { id: string } }).instance.id;
  });

  afterEach(async () => {
    if (savedAllowed === undefined) delete process.env.TELEMETRY_ALLOWED_IPS;
    else process.env.TELEMETRY_ALLOWED_IPS = savedAllowed;
    vi.restoreAllMocks();
    await app.close();
  });

  async function post(headers: Record<string, string>, body = anomaly()): Promise<Response> {
    return fetch(`${baseUrl}${PATH}`, { method: "POST", headers, body });
  }

  it("rejects a request without a signature and does not touch the instance", async () => {
    const spy = vi.spyOn(app.telemetry, "handleAnomalyEvent");

    const res = await post({ "content-type": "application/json" });

    expect(res.status).toBe(401);
    expect(spy).not.toHaveBeenCalled();
    expect((await app.repository.findById(instanceId))?.state).toBe("running");
  });

  it("rejects a wrong signature, including one made with the platform API secret", async () => {
    const spy = vi.spyOn(app.telemetry, "handleAnomalyEvent");

    const wrong = await post(signed(anomaly(), { secret: "salah-total-0123456789" }));
    const apiSecret = await post(signed(anomaly(), { secret: process.env.ORCHESTRATOR_API_SECRET }));

    expect(wrong.status).toBe(401);
    expect(apiSecret.status).toBe(401);
    expect(spy).not.toHaveBeenCalled();
    expect((await app.repository.findById(instanceId))?.state).toBe("running");
  });

  it("rejects a stale timestamp (replay)", async () => {
    const old = (Math.floor(Date.now() / 1000) - 3600).toString();
    const res = await post(signed(anomaly(), { timestamp: old }));
    expect(res.status).toBe(401);
  });

  it("rejects a valid signature from a source that is not allow-listed", async () => {
    process.env.TELEMETRY_ALLOWED_IPS = "10.9.8.7";
    const spy = vi.spyOn(app.telemetry, "handleAnomalyEvent");

    const res = await post(signed(anomaly()));

    expect(res.status).toBe(403);
    expect(spy).not.toHaveBeenCalled();
  });

  it("accepts a valid signature from the allowed agent and kills the instance on a critical event", async () => {
    const res = await post(signed(anomaly()));

    expect(res.status).toBe(200);
    const data = (await res.json()) as { handled: boolean; autoKilled: boolean };
    expect(data.handled).toBe(true);
    expect(data.autoKilled).toBe(true);
    expect((await app.repository.findById(instanceId))?.state).not.toBe("running");
  });

  it("accepts an explicitly allow-listed agent address", async () => {
    process.env.TELEMETRY_ALLOWED_IPS = "10.9.8.7, 127.0.0.1";
    const res = await post(signed(anomaly()));
    expect(res.status).toBe(200);
  });
});
