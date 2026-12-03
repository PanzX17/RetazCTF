import { describe, it, expect } from "vitest";
import type { AddressInfo } from "node:net";
import { createOrchestratorApp } from "../src/server";
import { MemoryInstanceRepository } from "../src/db/repository";
import { MockDockerClient } from "../src/docker/docker-client";

describe("orchestrator /health endpoint", () => {
  it("returns 200 OK with status ok and correlationId on GET /health", async () => {
    const app = await createOrchestratorApp({
      repository: new MemoryInstanceRepository(),
      docker: new MockDockerClient(),
    });
    await new Promise<void>((resolve) => app.server.listen(0, "127.0.0.1", resolve));
    const { port } = app.server.address() as AddressInfo;

    try {
      const response = await fetch(`http://127.0.0.1:${port}/health`, {
        headers: {
          "x-correlation-id": "11111111-2222-4333-8444-555555555555",
        },
      });
      expect(response.status).toBe(200);
      const body = (await response.json()) as {
        status: string;
        service: string;
        correlationId: string;
      };
      expect(body.status).toBe("ok");
      expect(body.service).toBe("orchestrator");
      expect(body.correlationId).toBe("11111111-2222-4333-8444-555555555555");
    } finally {
      await app.close();
    }
  });
});
