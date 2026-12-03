import { describe, it, expect } from "vitest";
import path from "node:path";
import { readFileSync } from "node:fs";
import { OrchestratorService } from "../src/orchestrator.js";
import { MemoryInstanceRepository } from "../src/db/repository.js";
import { MockDockerClient } from "../src/docker/docker-client.js";

const ROOT = path.resolve(__dirname, "../../..");

// The host firewall recognises booth traffic by interface name, so the name is a contract.
describe("booth bridge interface name", () => {
  it("gives every booth network a unique kz* interface that fits the Linux limit", async () => {
    const docker = new MockDockerClient();
    const repo = new MemoryInstanceRepository();
    await repo.init();
    const svc = new OrchestratorService(repo, docker, path.join(ROOT, "challenges"));
    await svc.init();
    for (const userId of ["mhs-satu", "mhs-dua"]) {
      await svc.spawn({
        challengeId: "00-pengenalan-http",
        userId,
        correlationId: "11111111-2222-4333-8444-555555555555",
      });
    }

    const names = [...docker.networks.values()].map((n) => n.bridgeName ?? "");
    expect(names).toHaveLength(2);
    for (const name of names) expect(name).toMatch(/^kz[0-9a-f]{12}$/);
    expect(new Set(names).size).toBe(2);
  });

  it("is passed to Docker and matched by both firewall scripts", () => {
    const read = (file: string) => readFileSync(path.join(ROOT, file), "utf8");

    expect(read("services/orchestrator/src/docker/docker-client.ts")).toContain(
      '"com.docker.network.bridge.name"',
    );
    expect(read("infra/firewall/block-booth-to-host.sh")).toContain("kz+");
    expect(read("infra/firewall/setup-firewall.sh")).toContain("-i kz+ ! -o kz+ -j DROP");
    expect(read("infra/firewall/setup-firewall.sh")).toContain("block-booth-to-host.sh");
  });
});
