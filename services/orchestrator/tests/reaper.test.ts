import { describe, it, expect, beforeEach } from "vitest";
import { MemoryInstanceRepository } from "../src/db/repository.js";
import { MockDockerClient } from "../src/docker/docker-client.js";
import { OrchestratorService } from "../src/orchestrator.js";
import { ReaperService } from "../src/reaper.js";

describe("Reaper Service: TTL Cleanup and Orphan Recovery", () => {
  let repo: MemoryInstanceRepository;
  let docker: MockDockerClient;
  let orchestrator: OrchestratorService;
  let reaper: ReaperService;

  beforeEach(async () => {
    repo = new MemoryInstanceRepository();
    docker = new MockDockerClient();
    orchestrator = new OrchestratorService(repo, docker);
    await orchestrator.init();
    reaper = new ReaperService(repo, docker, orchestrator);
  });

  it("automatically cleans up expired instances based on TTL", async () => {
    // 1. Buat bilik aktif
    const spawned = await orchestrator.spawn({
      challengeId: "01-berkas-cadangan-terlupa",
      userId: "mhs-expired-test",
      correlationId: "corr-exp-1",
    });

    expect(spawned.instance.state).toBe("running");

    // 2. Mundurkan expiresAt ke masa lalu (sudah kedaluwarsa)
    const pastDate = new Date(Date.now() - 60000).toISOString();
    await repo.updateState(spawned.instance.id, "running", {
      expiresAt: pastDate,
    });

    // 3. Jalankan reaper
    const result = await reaper.checkExpiredInstances();
    expect(result.killedCount).toBe(1);

    // 4. Verifikasi bilik berstatus killed dengan reason expired
    const after = await repo.findById(spawned.instance.id);
    expect(after?.state).toBe("killed");
    expect(after?.killReason).toBe("expired");

    // 5. Menjalankan reaper lagi bersifat idempoten (0 bilik dimatikan)
    const secondRun = await reaper.checkExpiredInstances();
    expect(secondRun.killedCount).toBe(0);
  });

  it("cleans up orphan containers and networks during startup recovery", async () => {
    // Buat kontainer dan jaringan buatan di Docker driver yang tidak terdaftar di DB
    const orphanNetwork = await docker.createNetwork({
      name: "kancil-net-orphan999",
      internal: true,
      labels: {
        "kancil.service": "orchestrator",
        "kancil.network": "instance",
        "kancil.instance_id": "non-existent-instance-id",
      },
    });

    const orphanContainer = await docker.createContainer({
      name: "kancil-bilik-orphan999",
      image: "test-image",
      sandbox: {
        useGvisor: false,
        runtime: "runc",
        capDrop: ["ALL"],
        noNewPrivileges: true,
        readOnlyRootfs: true,
        tmpfsMounts: {},
        memoryBytes: 256 * 1024 * 1024,
        cpuQuota: 500000000,
        pidsLimit: 64,
        isolatedNetwork: true,
      },
      networkId: orphanNetwork.id,
      environment: {},
      labels: {
        "kancil.service": "orchestrator",
        "kancil.instance_id": "non-existent-instance-id",
      },
    });

    // Verifikasi kontainer dan jaringan ada di Docker
    expect(docker.containers.has(orphanContainer.id)).toBe(true);
    expect(docker.networks.has(orphanNetwork.id)).toBe(true);

    // Jalankan pembersihan yatim
    const cleanup = await reaper.cleanupOrphans();
    expect(cleanup.removedContainersCount).toBe(1);
    expect(cleanup.removedNetworksCount).toBe(1);

    // Verifikasi keduanya sudah terhapus
    expect(docker.containers.has(orphanContainer.id)).toBe(false);
    expect(docker.networks.has(orphanNetwork.id)).toBe(false);
  });
});
