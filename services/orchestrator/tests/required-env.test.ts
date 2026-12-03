import { describe, it, expect, beforeEach, afterEach } from "vitest";
import fs from "node:fs";
import path from "node:path";
import { getOrchestratorApiSecret, getLabProxySecret } from "../src/auth.js";
import { assertRequiredEnv, REQUIRED_ORCHESTRATOR_ENV } from "../src/env.js";
import { createOrchestratorApp } from "../src/server.js";
import { MemoryInstanceRepository } from "../src/db/repository.js";
import { MockDockerClient } from "../src/docker/docker-client.js";
import { OrchestratorService } from "../src/orchestrator.js";

const NAMES = [
  "ORCHESTRATOR_API_SECRET",
  "LAB_PROXY_HMAC_SECRET",
  "FLAG_HMAC_SECRET",
  "TELEMETRY_HMAC_SECRET",
];

describe("T-04: orchestrator has no default secrets and fails closed", () => {
  const saved: Record<string, string | undefined> = {};

  beforeEach(() => {
    for (const n of [...NAMES, "NODE_ENV"]) saved[n] = process.env[n];
    for (const n of NAMES) delete process.env[n];
  });

  afterEach(() => {
    for (const [k, v] of Object.entries(saved)) {
      if (v === undefined) delete process.env[k];
      else process.env[k] = v;
    }
  });

  it("auth secrets throw when unset and name only the variable", () => {
    expect(() => getOrchestratorApiSecret()).toThrow(/ORCHESTRATOR_API_SECRET/);
    expect(() => getLabProxySecret()).toThrow(/LAB_PROXY_HMAC_SECRET/);

    process.env.ORCHESTRATOR_API_SECRET = "   ";
    expect(() => getOrchestratorApiSecret()).toThrow(/ORCHESTRATOR_API_SECRET/);
  });

  it("assertRequiredEnv lists every missing name and never a value", () => {
    process.env.FLAG_HMAC_SECRET = "nilai-rahasia-uji";
    let message = "";
    try {
      assertRequiredEnv(REQUIRED_ORCHESTRATOR_ENV);
    } catch (e) {
      message = (e as Error).message;
    }
    expect(message).toContain("ORCHESTRATOR_API_SECRET");
    expect(message).toContain("LAB_PROXY_HMAC_SECRET");
    expect(message).toContain("TELEMETRY_HMAC_SECRET");
    expect(message).not.toContain("nilai-rahasia-uji");
    expect(message).not.toContain("FLAG_HMAC_SECRET"); // sudah terisi
  });

  it("refuses to boot outside the test environment when required env is empty", async () => {
    process.env.NODE_ENV = "production";
    await expect(
      createOrchestratorApp({
        repository: new MemoryInstanceRepository(),
        docker: new MockDockerClient(),
        challengesRootDir: path.resolve(__dirname, "../../../challenges"),
      }),
    ).rejects.toThrow(
      /ORCHESTRATOR_API_SECRET.*LAB_PROXY_HMAC_SECRET.*FLAG_HMAC_SECRET.*TELEMETRY_HMAC_SECRET/,
    );
  });

  it("spawn refuses to build a flag without FLAG_HMAC_SECRET", async () => {
    process.env.ORCHESTRATOR_API_SECRET = "a".repeat(40);
    process.env.LAB_PROXY_HMAC_SECRET = "b".repeat(40);
    const repo = new MemoryInstanceRepository();
    await repo.init();
    const svc = new OrchestratorService(
      repo,
      new MockDockerClient(),
      path.resolve(__dirname, "../../../challenges"),
    );
    await svc.init();

    await expect(
      svc.spawn({
        challengeId: "01-berkas-cadangan-terlupa",
        userId: "mhs-alpha",
        correlationId: "11111111-2222-4333-8444-555555555555",
      }),
    ).rejects.toThrow(/FLAG_HMAC_SECRET/);
  });

  it("source files contain no hard-coded secret literals", () => {
    for (const f of ["auth.ts", "orchestrator.ts"]) {
      const src = fs.readFileSync(path.resolve(__dirname, "../src", f), "utf8");
      expect(src, f).not.toMatch(/["'][0-9a-f]{64}["']/);
    }
  });
});
