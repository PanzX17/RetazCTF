import { describe, it, expect, beforeEach, afterEach, vi } from "vitest";
import path from "node:path";
import type { AddressInfo } from "node:net";
import { OrchestratorService } from "../src/orchestrator.js";
import { createOrchestratorApp, type OrchestratorApp } from "../src/server.js";
import { MemoryInstanceRepository } from "../src/db/repository.js";
import { MockDockerClient, UnixSocketDockerClient } from "../src/docker/docker-client.js";
import { generateServiceSignature } from "../src/auth.js";
import { buildSandboxConfig } from "../src/sandbox.js";

const CHALLENGES = path.resolve(__dirname, "../../../challenges");
const SPAWN = {
  challengeId: "01-berkas-cadangan-terlupa",
  userId: "mhs-alpha",
  correlationId: "11111111-2222-4333-8444-555555555555",
};

describe("T-07: gVisor is mandatory; runc needs an explicit local-development opt-in", () => {
  const saved: Record<string, string | undefined> = {};

  beforeEach(() => {
    for (const n of ["NODE_ENV", "ORCHESTRATOR_ALLOW_RUNC"]) saved[n] = process.env[n];
    delete process.env.ORCHESTRATOR_ALLOW_RUNC;
  });

  afterEach(() => {
    for (const [k, v] of Object.entries(saved)) {
      if (v === undefined) delete process.env[k];
      else process.env[k] = v;
    }
    vi.restoreAllMocks();
  });

  async function makeService(docker: MockDockerClient) {
    const repo = new MemoryInstanceRepository();
    await repo.init();
    const svc = new OrchestratorService(repo, docker, CHALLENGES);
    await svc.init();
    return { svc, repo };
  }

  it("rejects spawn without runsc and without opt-in, creating nothing", async () => {
    const docker = new MockDockerClient();
    docker.gvisorAvailable = false;
    const { svc, repo } = await makeService(docker);

    await expect(svc.spawn(SPAWN)).rejects.toThrow(/gVisor/);

    expect(docker.containers.size).toBe(0);
    expect(docker.networks.size).toBe(0);
    expect(await repo.countActiveByUser("mhs-alpha")).toBe(0);
  });

  it("runs on runsc when available and reports it without a warning", async () => {
    const docker = new MockDockerClient();
    const { svc } = await makeService(docker);

    const res = await svc.spawn(SPAWN);
    const status = await svc.status(res.instance.id);

    expect(status.sandboxRuntime).toBe("runsc");
    expect(status.sandboxWarning).toBeUndefined();
  });

  it("allows runc only with ORCHESTRATOR_ALLOW_RUNC=1 in development, and labels it in status", async () => {
    process.env.NODE_ENV = "development";
    process.env.ORCHESTRATOR_ALLOW_RUNC = "1";
    const docker = new MockDockerClient();
    docker.gvisorAvailable = false;
    const { svc } = await makeService(docker);

    const res = await svc.spawn(SPAWN);
    const status = await svc.status(res.instance.id);

    expect(status.sandboxRuntime).toBe("runc");
    expect(status.sandboxWarning).toMatch(/runc/);
  });

  it("ignores the runc opt-in outside development", async () => {
    process.env.NODE_ENV = "production";
    process.env.ORCHESTRATOR_ALLOW_RUNC = "1";
    const docker = new MockDockerClient();
    docker.gvisorAvailable = false;
    const { svc } = await makeService(docker);

    await expect(svc.spawn(SPAWN)).rejects.toThrow(/gVisor/);
    expect(docker.containers.size).toBe(0);
  });

  it("answers 503 over HTTP when the sandbox runtime is unavailable", async () => {
    const docker = new MockDockerClient();
    docker.gvisorAvailable = false;
    const app: OrchestratorApp = await createOrchestratorApp({
      repository: new MemoryInstanceRepository(),
      docker,
      challengesRootDir: CHALLENGES,
    });
    await new Promise<void>((resolve) => app.server.listen(0, "127.0.0.1", resolve));
    const baseUrl = `http://127.0.0.1:${(app.server.address() as AddressInfo).port}`;

    const body = JSON.stringify({ challenge_id: SPAWN.challengeId, user_id: SPAWN.userId });
    const ts = Math.floor(Date.now() / 1000).toString();
    const res = await fetch(`${baseUrl}/api/v1/instances/spawn`, {
      method: "POST",
      headers: {
        "content-type": "application/json",
        "x-correlation-id": SPAWN.correlationId,
        "x-kancil-timestamp": ts,
        "x-kancil-signature": generateServiceSignature({
          method: "POST",
          path: "/api/v1/instances/spawn",
          timestamp: ts,
          correlationId: SPAWN.correlationId,
          bodyString: body,
        }),
      },
      body,
    });
    await app.close();

    expect(res.status).toBe(503);
  });

  it("the real docker client never silently downgrades a runsc request to runc", async () => {
    const client = new UnixSocketDockerClient("/nonexistent.sock");
    const requests: Array<{ path: string; body?: unknown }> = [];
    vi.spyOn(client as unknown as { request: (o: unknown) => Promise<unknown> }, "request").mockImplementation(
      async (o: unknown) => {
        const opt = o as { method: string; path: string; body?: unknown };
        requests.push({ path: opt.path, body: opt.body });
        if (opt.path === "/info") return { status: 200, data: { Runtimes: { runc: {} } } }; // no runsc
        return { status: 201, data: { Id: "cnt-x" } };
      },
    );

    const sandbox = buildSandboxConfig({ hasGvisor: true });
    await expect(
      client.createContainer({
        name: "kancil-bilik-x",
        image: "img",
        sandbox,
        networkId: "net-x",
        environment: {},
        labels: {},
      }),
    ).rejects.toThrow(/gVisor/);
    expect(requests.some((r) => r.path.startsWith("/containers/create"))).toBe(false);
  });
});
