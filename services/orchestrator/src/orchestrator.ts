import path from "node:path";
import crypto from "node:crypto";
import {
  loadAllChallengeDescriptors,
  type ChallengeDescriptor,
  type KillReason,
} from "@kancil/shared";
import type { DockerDriver, InstanceRecord, InstanceRepository } from "./types.js";
import { buildKotakSandboxConfig, buildSandboxConfig, isRuncOptInAllowed } from "./sandbox.js";
import { KotakActivity } from "./kotak-activity.js";
import { signLabTicket } from "./auth.js";
import { requireEnv } from "./env.js";
import { buildInjectedFiles } from "./flag-files.js";

/** The required sandbox runtime (gVisor) is missing and runc was not explicitly allowed. */
export class SandboxUnavailableError extends Error {
  constructor() {
    super("Runtime gVisor (runsc) tidak tersedia di node lab; bilik tidak dibuka demi keamanan.");
    this.name = "SandboxUnavailableError";
  }
}

/** A Kotak Serang could not be started; the booth itself was not created either. */
export class KotakUnavailableError extends Error {
  constructor(
    public readonly code: "KOTAK_PENUH" | "KOTAK_SUDAH_ADA" | "KOTAK_TIDAK_TERSEDIA",
    message: string,
  ) {
    super(message);
    this.name = "KotakUnavailableError";
  }
}

const KOTAK_TICKET_SECONDS = 60;

export class OrchestratorService {
  private allowedChallengeIds = new Set<string>();
  private descriptorMap = new Map<string, ChallengeDescriptor>();
  /** Spawns with a desktop that are still provisioning, counted against the capacity. */
  private pendingKotak = new Set<string>();

  constructor(
    public readonly repository: InstanceRepository,
    public readonly docker: DockerDriver,
    private readonly challengesRootDir?: string,
    public readonly kotakActivity: KotakActivity = new KotakActivity(),
  ) {}

  /** Short-lived link to the desktop of an active booth, or null when it has none. */
  kotakUrlFor(instance: InstanceRecord): string | null {
    if (!instance.kotakContainerId) return null;
    if (instance.state !== "running" && instance.state !== "expiring") return null;
    const base = (process.env.KOTAK_PROXY_URL ?? "http://127.0.0.1:4300").replace(/\/$/, "");
    const exp = Math.min(
      Math.floor(Date.now() / 1000) + KOTAK_TICKET_SECONDS,
      Math.floor(new Date(instance.expiresAt).getTime() / 1000),
    );
    const ticket = signLabTicket({
      userId: instance.userId,
      instanceId: instance.id,
      exp,
      scope: "kotak",
    });
    return `${base}/kotak/${instance.id}/?ticket=${encodeURIComponent(ticket)}`;
  }

  /** Refuses a desktop that is not offered, already held by the user, or over capacity. */
  private async assertKotakAllowed(challengeId: string, userId: string): Promise<void> {
    if (!this.getDescriptor(challengeId)?.kotakSerang?.tersedia) {
      throw new KotakUnavailableError(
        "KOTAK_TIDAK_TERSEDIA",
        "Kotak Serang tidak ditawarkan untuk tantangan ini.",
      );
    }
    const active = (await this.repository.listActiveInstances()).filter((i) => i.kotakContainerId);
    if (active.some((i) => i.userId === userId)) {
      throw new KotakUnavailableError(
        "KOTAK_SUDAH_ADA",
        "Anda masih punya Kotak Serang aktif di bilik lain. Akhiri bilik itu dulu.",
      );
    }
    const max = parseInt(process.env.KOTAK_MAX_ACTIVE ?? "3", 10);
    if (active.length + this.pendingKotak.size >= max) {
      throw new KotakUnavailableError(
        "KOTAK_PENUH",
        "Kotak Serang sedang penuh. Coba lagi beberapa menit lagi, atau kerjakan tantangan ini lewat peramban biasa.",
      );
    }
  }

  async init(): Promise<void> {
    await this.repository.init();
    await this.refreshChallengeAllowlist();
  }

  async refreshChallengeAllowlist(): Promise<void> {
    const root = this.challengesRootDir ?? path.resolve(process.cwd(), "../../challenges");
    try {
      const loaded = loadAllChallengeDescriptors(root);
      this.allowedChallengeIds.clear();
      this.descriptorMap.clear();
      for (const item of loaded) {
        this.allowedChallengeIds.add(item.descriptor.id);
        this.descriptorMap.set(item.descriptor.id, item.descriptor);
      }
    } catch {
      // Fallback allowlist bila direktori tidak dapat dibaca di runner tertentu
      const fallback = [
        "00-pengenalan-http",
        "01-berkas-cadangan-terlupa",
        "02-pencarian-pantul-xss",
        "03-dokumen-idor",
      ];
      for (const id of fallback) {
        this.allowedChallengeIds.add(id);
      }
    }
  }

  isChallengeAllowed(challengeId: string): boolean {
    return this.allowedChallengeIds.has(challengeId);
  }

  getDescriptor(challengeId: string): ChallengeDescriptor | undefined {
    return this.descriptorMap.get(challengeId);
  }

  private generateDynamicFlag(
    userId: string,
    challengeId: string,
    instanceId: string,
    prefix = "KANCIL",
  ): string {
    const secret = requireEnv("FLAG_HMAC_SECRET");
    const message = `${userId}:${challengeId}:${instanceId}`;
    const hmacHex = crypto
      .createHmac("sha256", secret)
      .update(message, "utf8")
      .digest("hex")
      .slice(0, 32);
    return `${prefix}{${hmacHex}}`;
  }

  private sha256Hex(val: string): string {
    return crypto.createHash("sha256").update(val, "utf8").digest("hex");
  }

  async spawn(params: {
    challengeId: string;
    userId: string;
    correlationId: string;
    kotak?: boolean;
  }): Promise<{
    instance: InstanceRecord;
    labUrl: string;
    kotakUrl: string | null;
    remainingMinutes: number;
    estimatedSpawnSeconds: number;
  }> {
    const wantKotak = params.kotak === true;
    const cleanChallengeId = params.challengeId.trim();
    const cleanUserId = params.userId.trim();

    // 1. Validasi allowlist
    if (!this.isChallengeAllowed(cleanChallengeId)) {
      throw new Error(
        `Tantangan '${cleanChallengeId}' tidak terdaftar di allowlist resmi orchestrator.`,
      );
    }

    // 2. Idempotensi: periksa apakah sudah ada bilik aktif untuk user & tantangan ini
    const existing = await this.repository.findActiveByUserAndChallenge(
      cleanUserId,
      cleanChallengeId,
    );

    const labProxyBase = (process.env.LAB_PROXY_URL ?? "http://127.0.0.1:4200").replace(/\/$/, "");
    const estimatedSpawnSeconds = parseInt(process.env.SPAWN_ESTIMATED_SECONDS ?? "4", 10);

    if (existing) {
      const expSec = Math.floor(new Date(existing.expiresAt).getTime() / 1000);
      const ticket = signLabTicket({
        userId: cleanUserId,
        instanceId: existing.id,
        exp: expSec,
      });
      const remainingMinutes = Math.max(
        1,
        Math.ceil((expSec - Math.floor(Date.now() / 1000)) / 60),
      );

      return {
        instance: existing,
        labUrl: `${labProxyBase}/lab/${existing.id}?ticket=${encodeURIComponent(ticket)}`,
        kotakUrl: this.kotakUrlFor(existing),
        remainingMinutes,
        estimatedSpawnSeconds: 0,
      };
    }

    // 3. Batas bilik bersamaan per pengguna
    const maxConcurrent = parseInt(process.env.CONCURRENT_INSTANCES_PER_USER ?? "2", 10);
    const activeCount = await this.repository.countActiveByUser(cleanUserId);
    if (activeCount >= maxConcurrent) {
      throw new Error(
        `Batas bilik bersamaan terlampaui (maksimal ${maxConcurrent} bilik aktif per pengguna). Tutup bilik yang sedang berjalan sebelum membuka bilik baru.`,
      );
    }

    // 3b. Kotak Serang: offered, one per user, and within the node capacity.
    if (wantKotak) {
      await this.assertKotakAllowed(cleanChallengeId, cleanUserId);
    }

    // 4. Inisialisasi bilik dan flag dinamis
    const instanceId = crypto.randomUUID();
    const descriptor = this.getDescriptor(cleanChallengeId);
    const ttlMinutes = descriptor?.resources.ttlMinutes ?? 60;
    const expiresAt = new Date(Date.now() + ttlMinutes * 60 * 1000).toISOString();

    const rawFlag = this.generateDynamicFlag(
      cleanUserId,
      cleanChallengeId,
      instanceId,
      descriptor?.flag.prefix ?? "KANCIL",
    );
    const flagHash = this.sha256Hex(rawFlag);

    // Gagal-tertutup: tanpa gVisor, bilik hanya boleh berjalan di runc bila pemilik memilihnya
    // secara eksplisit untuk pengembangan lokal. Diperiksa sebelum ada rekaman atau sumber daya.
    const hasGvisor = await this.docker.hasGvisorRuntime();
    if (!hasGvisor && !isRuncOptInAllowed()) {
      throw new SandboxUnavailableError();
    }

    // Simpan ke state requested
    let record = await this.repository.createInstance({
      id: instanceId,
      userId: cleanUserId,
      challengeId: cleanChallengeId,
      state: "requested",
      flagHash,
      ttlMinutes,
      expiresAt,
      correlationId: params.correlationId,
    });

    // Resources created so far, removed again if the spawn fails halfway.
    let createdNetworkId: string | undefined;
    let createdContainerId: string | undefined;
    let createdKotakId: string | undefined;
    if (wantKotak) this.pendingKotak.add(instanceId);

    try {
      // Transisi ke provisioning
      record = await this.repository.updateState(instanceId, "provisioning");

      // 5. Siapkan konfigurasi Sandbox
      const sandbox = buildSandboxConfig({ descriptor, hasGvisor });

      // 6. Buat Jaringan Internal Terisolasi (No Egress, No ICC)
      const networkSpec = {
        name: `kancil-net-${instanceId.slice(0, 12)}`,
        // "kz" + 12 hex digits: within the 15 character interface limit, matched by "kz+".
        bridgeName: `kz${instanceId.replaceAll("-", "").slice(0, 12)}`,
        internal: true,
        allowIntraNetwork: wantKotak,
        labels: {
          "kancil.service": "orchestrator",
          "kancil.network": "instance",
          "kancil.instance_id": instanceId,
        },
      };
      const network = await this.docker.createNetwork(networkSpec);
      createdNetworkId = network.id;

      // 7. Berkas injeksi mengikuti deskriptor tantangan (flag.files); tanpa deklarasi, tidak ada berkas.
      const injectedFiles = buildInjectedFiles(descriptor, rawFlag);

      // 8. Buat kontainer bilik
      const imageName =
        descriptor?.image.repository && descriptor?.image.tag
          ? `${descriptor.image.repository}:${descriptor.image.tag}`
          : "kancil/challenges/01-berkas-cadangan-terlupa:1.0.0";

      const container = await this.docker.createContainer({
        name: `kancil-bilik-${instanceId.slice(0, 12)}`,
        image: imageName,
        sandbox,
        networkId: network.id,
        environment: {
          KANCIL_INSTANCE_ID: instanceId,
          KANCIL_CHALLENGE_ID: cleanChallengeId,
        },
        labels: {
          "kancil.service": "orchestrator",
          "kancil.instance_id": instanceId,
          "kancil.challenge_id": cleanChallengeId,
          "kancil.user_id": cleanUserId,
        },
        injectedFiles,
        ...(wantKotak ? { networkAliases: ["sasaran"] } : {}),
      });
      createdContainerId = container.id;

      // 9. Nyalakan kontainer
      await this.docker.startContainer(container.id);

      // 10. Ambil IP internal kontainer
      const inspect = await this.docker.inspectContainer(container.id);
      const containerIp = inspect?.ip || container.ip || "127.0.0.1";

      // 10b. Kotak Serang on the same network, as the only other container on it.
      let kotakContainerId: string | null = null;
      let kotakIp: string | null = null;
      if (wantKotak) {
        const onNetwork = (await this.docker.listKancilContainers()).filter(
          (c) => c.instanceId === instanceId,
        );
        if (onNetwork.length !== 1) {
          throw new Error(
            "Jaringan bilik tidak dalam keadaan yang diharapkan; Kotak Serang tidak dibuat.",
          );
        }
        const kotak = await this.docker.createContainer({
          name: `kancil-kotak-${instanceId.slice(0, 12)}`,
          image: process.env.KOTAK_IMAGE ?? "kancil/kotak-serang:1.0.0",
          sandbox: buildKotakSandboxConfig({ hasGvisor }),
          networkId: network.id,
          environment: { KOTAK_GEOMETRY: "1366x768" },
          labels: {
            "kancil.service": "orchestrator",
            "kancil.instance_id": instanceId,
            "kancil.challenge_id": cleanChallengeId,
            "kancil.user_id": cleanUserId,
            "kancil.role": "kotak",
          },
          shmSizeBytes: 256 * 1024 * 1024,
        });
        createdKotakId = kotak.id;
        await this.docker.startContainer(kotak.id);
        const kotakInspect = await this.docker.inspectContainer(kotak.id);
        kotakContainerId = kotak.id;
        kotakIp = kotakInspect?.ip || kotak.ip;
        this.kotakActivity.started(instanceId);
      }

      // 11. Transisi ke running
      record = await this.repository.updateState(instanceId, "running", {
        containerId: container.id,
        networkId: network.id,
        containerIp,
        containerPort: 8080,
        kotakContainerId,
        kotakIp,
      });

      const expSec = Math.floor(new Date(record.expiresAt).getTime() / 1000);
      const ticket = signLabTicket({
        userId: cleanUserId,
        instanceId: record.id,
        exp: expSec,
      });

      return {
        instance: record,
        labUrl: `${labProxyBase}/lab/${record.id}?ticket=${encodeURIComponent(ticket)}`,
        kotakUrl: this.kotakUrlFor(record),
        remainingMinutes: ttlMinutes,
        estimatedSpawnSeconds,
      };
    } catch (err) {
      if (createdKotakId) {
        await this.docker.removeContainer(createdKotakId).catch(() => undefined);
      }
      this.kotakActivity.forget(instanceId);
      if (createdContainerId) {
        await this.docker.removeContainer(createdContainerId).catch(() => undefined);
      }
      if (createdNetworkId) {
        await this.docker.removeNetwork(createdNetworkId).catch(() => undefined);
      }
      await this.repository.updateState(instanceId, "failed", {
        killReason: "security_anomaly",
      });
      throw err;
    } finally {
      this.pendingKotak.delete(instanceId);
    }
  }

  /** Stops only the desktop of a booth (idle reaper); the booth keeps running. */
  async stopKotak(instanceId: string): Promise<InstanceRecord | null> {
    const inst = await this.repository.findById(instanceId);
    if (!inst || !inst.kotakContainerId) return inst;
    try {
      await this.docker.removeContainer(inst.kotakContainerId);
    } catch {
      // Already gone.
    }
    this.kotakActivity.forget(instanceId);
    return this.repository.updateState(inst.id, inst.state, {
      kotakContainerId: null,
      kotakIp: null,
    });
  }

  async extend(params: { instanceId: string; correlationId: string }): Promise<{
    instance: InstanceRecord;
    remainingMinutes: number;
    newExpiresAt: string;
  }> {
    const inst = await this.repository.findById(params.instanceId);
    if (!inst) {
      throw new Error(`Bilik '${params.instanceId}' tidak ditemukan.`);
    }

    if (inst.state !== "running" && inst.state !== "expiring") {
      throw new Error(
        `Bilik dalam status '${inst.state}' tidak dapat diperpanjang. Hanya bilik aktif yang dapat diperpanjang.`,
      );
    }

    if (inst.extensionsCount >= inst.maxExtensions) {
      throw new Error(
        `Bilik telah mencapai batas maksimal perpanjangan (${inst.maxExtensions} kali).`,
      );
    }

    // Tambah 30 menit dari waktu kedaluwarsa saat ini
    const currentExp = new Date(inst.expiresAt).getTime();
    const newExp = new Date(currentExp + 30 * 60 * 1000).toISOString();
    const newCount = inst.extensionsCount + 1;

    const updated = await this.repository.updateState(inst.id, "running", {
      expiresAt: newExp,
      extensionsCount: newCount,
    });

    const remainingMinutes = Math.max(
      1,
      Math.ceil((new Date(newExp).getTime() - Date.now()) / (60 * 1000)),
    );

    return {
      instance: updated,
      remainingMinutes,
      newExpiresAt: newExp,
    };
  }

  async kill(params: {
    instanceId: string;
    reason: KillReason;
    correlationId: string;
  }): Promise<InstanceRecord> {
    const inst = await this.repository.findById(params.instanceId);
    if (!inst) {
      throw new Error(`Bilik '${params.instanceId}' tidak ditemukan.`);
    }

    if (inst.state === "killed" || inst.state === "failed") {
      return inst;
    }

    // The desktop goes first, then the booth it attacks.
    if (inst.kotakContainerId) {
      await this.docker.removeContainer(inst.kotakContainerId).catch(() => undefined);
      this.kotakActivity.forget(inst.id);
    }

    // Hentikan dan hapus kontainer Docker jika ada
    if (inst.containerId) {
      try {
        await this.docker.stopContainer(inst.containerId, 3);
        await this.docker.removeContainer(inst.containerId);
      } catch {
        // Kontainer mungkin sudah mati atau dihapus
      }
    }

    // Hapus jaringan internal
    if (inst.networkId) {
      try {
        await this.docker.removeNetwork(inst.networkId);
      } catch {
        // Jaringan mungkin sudah dibersihkan
      }
    }

    const updated = await this.repository.updateState(inst.id, "killed", {
      killReason: params.reason,
      kotakContainerId: null,
      kotakIp: null,
    });

    return updated;
  }

  async status(instanceId: string): Promise<{
    instance: InstanceRecord;
    remainingSeconds: number;
    containerHealthy: boolean;
    kotakUrl: string | null;
    sandboxRuntime: string;
    sandboxWarning?: string;
  }> {
    const inst = await this.repository.findById(instanceId);
    if (!inst) {
      throw new Error(`Bilik '${instanceId}' tidak ditemukan.`);
    }

    let healthy = false;
    let sandboxRuntime = "unknown";
    if (inst.containerId) {
      const inspect = await this.docker.inspectContainer(inst.containerId);
      if (inspect?.runtime) sandboxRuntime = inspect.runtime;
      if (inst.state === "running" || inst.state === "expiring") {
        healthy = Boolean(inspect?.running);
      }
    }

    const expTime = new Date(inst.expiresAt).getTime();
    const remainingSeconds = Math.max(0, Math.floor((expTime - Date.now()) / 1000));

    return {
      instance: inst,
      remainingSeconds,
      containerHealthy: healthy,
      kotakUrl: this.kotakUrlFor(inst),
      sandboxRuntime,
      ...(sandboxRuntime === "runc"
        ? {
            sandboxWarning:
              "Bilik ini berjalan dengan runc tanpa gVisor. Hanya untuk pengembangan lokal, bukan produksi.",
          }
        : {}),
    };
  }
}
