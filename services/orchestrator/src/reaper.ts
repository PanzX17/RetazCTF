import type { InstanceRepository, DockerDriver } from "./types.js";
import type { OrchestratorService } from "./orchestrator.js";

export class ReaperService {
  private timer: NodeJS.Timeout | null = null;
  private isRunning = false;

  constructor(
    private readonly repository: InstanceRepository,
    private readonly docker: DockerDriver,
    private readonly orchestrator: OrchestratorService,
  ) {}

  async checkExpiredInstances(): Promise<{ killedCount: number }> {
    const nowIso = new Date().toISOString();
    const expired = await this.repository.listExpiredInstances(nowIso);
    let killedCount = 0;

    for (const inst of expired) {
      try {
        await this.orchestrator.kill({
          instanceId: inst.id,
          reason: "expired",
          correlationId: inst.correlationId,
        });
        killedCount++;
      } catch {
        // Abaikan error pada satu bilik agar proses pembersihan bilik lain tetap lanjut
      }
    }

    return { killedCount };
  }

  /** Stops desktops without an open connection for KOTAK_IDLE_MINUTES (default 15). */
  async checkIdleKotak(): Promise<{ stoppedCount: number }> {
    const idleMs = Number(process.env.KOTAK_IDLE_MINUTES ?? 15) * 60 * 1000;
    let stoppedCount = 0;
    for (const inst of await this.repository.listActiveInstances()) {
      if (!inst.kotakContainerId) continue;
      if (!this.orchestrator.kotakActivity.isIdle(inst.id, idleMs)) continue;
      try {
        await this.orchestrator.stopKotak(inst.id);
        stoppedCount++;
      } catch {
        // Try again on the next cycle.
      }
    }
    return { stoppedCount };
  }

  async cleanupOrphans(): Promise<{
    removedContainersCount: number;
    removedNetworksCount: number;
  }> {
    let removedContainersCount = 0;
    let removedNetworksCount = 0;

    const activeList = await this.repository.listActiveInstances();
    const activeInstanceIds = new Set(activeList.map((i) => i.id));
    // Containers a settled booth is known to own. A booth still provisioning is left alone.
    const settled = new Map(
      activeList
        .filter((i) => i.state === "running" || i.state === "expiring")
        .map((i) => [i.id, new Set([i.containerId, i.kotakContainerId].filter(Boolean))]),
    );

    // 1. Bersihkan kontainer yatim berlabel kancil.service=orchestrator
    const containers = await this.docker.listKancilContainers();
    for (const c of containers) {
      const owned = settled.get(c.instanceId);
      const stray = owned !== undefined && !owned.has(c.id);
      if (!c.instanceId || !activeInstanceIds.has(c.instanceId) || stray) {
        try {
          await this.docker.stopContainer(c.id, 2);
          await this.docker.removeContainer(c.id);
          removedContainersCount++;
        } catch {
          // Kontainer mungkin sudah terhapus
        }
      }
    }

    // 2. Bersihkan jaringan yatim berlabel kancil.network=instance
    const networks = await this.docker.listKancilNetworks();
    for (const n of networks) {
      if (!n.instanceId || !activeInstanceIds.has(n.instanceId)) {
        try {
          await this.docker.removeNetwork(n.id);
          removedNetworksCount++;
        } catch {
          // Jaringan mungkin sudah terhapus
        }
      }
    }

    return { removedContainersCount, removedNetworksCount };
  }

  async runFullCycle(): Promise<{
    killedCount: number;
    removedContainersCount: number;
    removedNetworksCount: number;
  }> {
    if (this.isRunning)
      return { killedCount: 0, removedContainersCount: 0, removedNetworksCount: 0 };
    this.isRunning = true;
    try {
      const exp = await this.checkExpiredInstances();
      await this.checkIdleKotak();
      const orph = await this.cleanupOrphans();
      return {
        killedCount: exp.killedCount,
        removedContainersCount: orph.removedContainersCount,
        removedNetworksCount: orph.removedNetworksCount,
      };
    } finally {
      this.isRunning = false;
    }
  }

  start(intervalMs = 15000): void {
    if (this.timer) return;
    // Jalankan satu siklus pembersihan startup secara langsung
    this.runFullCycle().catch(() => {});
    this.timer = setInterval(() => {
      this.runFullCycle().catch(() => {});
    }, intervalMs);
  }

  stop(): void {
    if (this.timer) {
      clearInterval(this.timer);
      this.timer = null;
    }
  }
}
