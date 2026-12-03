import http from "node:http";
import fs from "node:fs";
import type { DockerContainerSpec, DockerDriver, DockerNetworkSpec } from "../types.js";
import { validateSafeContainerConfig } from "../sandbox.js";
import { INJECT_DIR } from "../flag-files.js";

function createTarBuffer(filename: string, content: string): Buffer {
  // Simple ustar tar format generator for single text file
  const header = Buffer.alloc(512);
  const data = Buffer.from(content, "utf8");

  header.write(filename, 0, 100, "utf8");
  header.write("0000644\0", 100, 8, "utf8"); // mode
  header.write("0000000\0", 108, 8, "utf8"); // uid
  header.write("0000000\0", 116, 8, "utf8"); // gid
  header.write(data.length.toString(8).padStart(11, "0") + " ", 124, 12, "utf8"); // size
  const mtime =
    Math.floor(Date.now() / 1000)
      .toString(8)
      .padStart(11, "0") + " ";
  header.write(mtime, 136, 12, "utf8");

  header.write("        ", 148, 8, "utf8"); // checksum placeholder
  header.write("0", 156, 1, "utf8"); // normal file
  header.write("ustar\0", 257, 6, "utf8");
  header.write("00", 263, 2, "utf8");

  let checksum = 0;
  for (let i = 0; i < 512; i++) {
    checksum += header[i] ?? 0;
  }
  header.write(checksum.toString(8).padStart(6, "0") + "\0 ", 148, 8, "utf8");

  const paddingSize = (512 - (data.length % 512)) % 512;
  const padding = Buffer.alloc(paddingSize);
  const endBlocks = Buffer.alloc(1024);

  return Buffer.concat([header, data, padding, endBlocks]);
}

export class UnixSocketDockerClient implements DockerDriver {
  constructor(private socketPath = "/var/run/docker.sock") {}

  private request<T>(options: {
    method: string;
    path: string;
    body?: unknown;
    rawBody?: Buffer;
    headers?: Record<string, string>;
  }): Promise<{ status: number; data: T }> {
    return new Promise((resolve, reject) => {
      const headers = { ...options.headers };
      let payload: Buffer | undefined = options.rawBody;

      if (options.body !== undefined && !payload) {
        payload = Buffer.from(JSON.stringify(options.body), "utf8");
        headers["content-type"] = "application/json";
      }

      if (payload) {
        headers["content-length"] = String(payload.length);
      }

      const req = http.request(
        {
          socketPath: this.socketPath,
          path: options.path,
          method: options.method,
          headers,
        },
        (res) => {
          const chunks: Buffer[] = [];
          res.on("data", (chunk) => chunks.push(chunk));
          res.on("end", () => {
            const raw = Buffer.concat(chunks).toString("utf8");
            let parsed: unknown = raw;
            try {
              if (raw.trim().startsWith("{") || raw.trim().startsWith("[")) {
                parsed = JSON.parse(raw);
              }
            } catch {
              // raw string
            }
            resolve({
              status: res.statusCode ?? 500,
              data: parsed as T,
            });
          });
        },
      );

      req.on("error", (err) => reject(err));
      if (payload) {
        req.write(payload);
      }
      req.end();
    });
  }

  async isAvailable(): Promise<boolean> {
    try {
      if (!fs.existsSync(this.socketPath)) return false;
      const res = await this.request<{ status?: string }>({
        method: "GET",
        path: "/_ping",
      });
      return res.status === 200;
    } catch {
      return false;
    }
  }

  async hasGvisorRuntime(): Promise<boolean> {
    try {
      const res = await this.request<{
        Runtimes?: Record<string, unknown>;
      }>({
        method: "GET",
        path: "/info",
      });
      return Boolean(res.data.Runtimes && "runsc" in res.data.Runtimes);
    } catch {
      return false;
    }
  }

  async createNetwork(spec: DockerNetworkSpec): Promise<{ id: string; name: string }> {
    const res = await this.request<{ Id: string; Warning?: string }>({
      method: "POST",
      path: "/networks/create",
      body: {
        Name: spec.name,
        Driver: "bridge",
        Internal: spec.internal, // No egress route
        Options: {
          // No inter-container communication, except on a booth network that also holds its
          // Kotak Serang (two containers of one student, still without any route outside).
          "com.docker.network.bridge.enable_icc": spec.allowIntraNetwork ? "true" : "false",
          ...(spec.bridgeName ? { "com.docker.network.bridge.name": spec.bridgeName } : {}),
        },
        Labels: spec.labels,
      },
    });

    if (res.status !== 201 || !res.data.Id) {
      throw new Error(`Gagal membuat jaringan internal bilik Docker: status ${res.status}`);
    }

    return { id: res.data.Id, name: spec.name };
  }

  async removeNetwork(networkId: string): Promise<void> {
    await this.request({
      method: "DELETE",
      path: `/networks/${encodeURIComponent(networkId)}`,
    });
  }

  async createContainer(
    spec: DockerContainerSpec,
  ): Promise<{ id: string; ip: string; port: number }> {
    // Validasi pencegahan pelanggaran isolasi
    validateSafeContainerConfig({
      privileged: false,
      networkMode: spec.networkId,
    });

    const envArray = Object.entries(spec.environment).map(([k, v]) => `${k}=${v}`);

    // Gagal-tertutup: permintaan runsc tidak pernah diturunkan diam-diam menjadi runc.
    // runc hanya dipakai bila orchestrator memintanya secara eksplisit (opt-in pengembangan).
    if (spec.sandbox.runtime === "runsc" && !(await this.hasGvisorRuntime())) {
      throw new Error("Runtime gVisor (runsc) tidak tersedia; kontainer bilik tidak dibuat.");
    }
    const runtime = spec.sandbox.runtime === "runsc" ? "runsc" : "runc";

    const createBody = {
      Image: spec.image,
      Labels: spec.labels,
      Env: envArray,
      HostConfig: {
        Runtime: runtime,
        CapDrop: spec.sandbox.capDrop,
        SecurityOpt: [
          "no-new-privileges:true",
          ...(spec.sandbox.seccompProfilePath
            ? [`seccomp=${spec.sandbox.seccompProfilePath}`]
            : []),
        ],
        ReadonlyRootfs: spec.sandbox.readOnlyRootfs,
        Tmpfs: spec.sandbox.tmpfsMounts,
        Memory: spec.sandbox.memoryBytes,
        MemorySwap: spec.sandbox.memoryBytes, // Disable swap
        NanoCpus: spec.sandbox.cpuQuota,
        PidsLimit: spec.sandbox.pidsLimit,
        NetworkMode: spec.networkId,
        ...(spec.shmSizeBytes ? { ShmSize: spec.shmSizeBytes } : {}),
        // Injected files live on an anonymous per-container volume so the root filesystem can
        // stay read-only. The volume is deleted together with the container (?v=true).
        ...(spec.injectedFiles && spec.injectedFiles.length > 0
          ? {
              Mounts: [
                {
                  Type: "volume",
                  Target: INJECT_DIR,
                  ReadOnly: false,
                  VolumeOptions: { NoCopy: true },
                },
              ],
            }
          : {}),
      },
    };

    const body =
      spec.networkAliases && spec.networkAliases.length > 0
        ? {
            ...createBody,
            NetworkingConfig: {
              EndpointsConfig: { [spec.networkId]: { Aliases: spec.networkAliases } },
            },
          }
        : createBody;

    const res = await this.request<{ Id: string; Warnings?: string[] }>({
      method: "POST",
      path: `/containers/create?name=${encodeURIComponent(spec.name)}`,
      body,
    });

    if (res.status !== 201 || !res.data.Id) {
      throw new Error(`Gagal membuat kontainer bilik: status ${res.status}`);
    }

    const containerId = res.data.Id;

    // Inject per-booth files (for example the dynamic flag). Any failure removes the half-made
    // container and aborts the spawn: a booth must never run with a stale or missing flag.
    if (spec.injectedFiles && spec.injectedFiles.length > 0) {
      try {
        for (const file of spec.injectedFiles) {
          const lastSlash = file.path.lastIndexOf("/");
          const dir = lastSlash > 0 ? file.path.slice(0, lastSlash) : "/";
          const filename = lastSlash >= 0 ? file.path.slice(lastSlash + 1) : file.path;

          const tarBuf = createTarBuffer(filename, file.content);
          const put = await this.request({
            method: "PUT",
            path: `/containers/${encodeURIComponent(containerId)}/archive?path=${encodeURIComponent(dir)}`,
            rawBody: tarBuf,
            headers: { "content-type": "application/x-tar" },
          });
          if (put.status !== 200) {
            throw new Error(`Gagal menyuntikkan berkas bilik: status ${put.status}`);
          }
        }
      } catch (err) {
        await this.removeContainer(containerId).catch(() => undefined);
        throw err;
      }
    }

    return {
      id: containerId,
      ip: "127.0.0.1",
      port: 8080,
    };
  }

  async startContainer(containerId: string): Promise<void> {
    const res = await this.request({
      method: "POST",
      path: `/containers/${encodeURIComponent(containerId)}/start`,
    });
    if (res.status !== 204 && res.status !== 304) {
      throw new Error(`Gagal menyalakan kontainer ${containerId}: status ${res.status}`);
    }
  }

  async stopContainer(containerId: string, timeoutSeconds = 3): Promise<void> {
    await this.request({
      method: "POST",
      path: `/containers/${encodeURIComponent(containerId)}/stop?t=${timeoutSeconds}`,
    });
  }

  async removeContainer(containerId: string): Promise<void> {
    await this.request({
      method: "DELETE",
      path: `/containers/${encodeURIComponent(containerId)}?force=true&v=true`,
    });
  }

  async inspectContainer(containerId: string): Promise<{
    running: boolean;
    ip: string;
    exitCode: number | null;
    runtime?: string;
  } | null> {
    try {
      const res = await this.request<{
        State?: { Running?: boolean; ExitCode?: number };
        HostConfig?: { Runtime?: string };
        NetworkSettings?: {
          IPAddress?: string;
          Networks?: Record<string, { IPAddress?: string }>;
        };
      }>({
        method: "GET",
        path: `/containers/${encodeURIComponent(containerId)}/json`,
      });

      if (res.status !== 200 || !res.data.State) return null;

      let ip = res.data.NetworkSettings?.IPAddress ?? "";
      if (!ip && res.data.NetworkSettings?.Networks) {
        for (const net of Object.values(res.data.NetworkSettings.Networks)) {
          if (net?.IPAddress) {
            ip = net.IPAddress;
            break;
          }
        }
      }

      return {
        running: Boolean(res.data.State.Running),
        ip: ip || "127.0.0.1",
        exitCode: res.data.State.ExitCode ?? null,
        runtime: res.data.HostConfig?.Runtime || "runc",
      };
    } catch {
      return null;
    }
  }

  async listKancilContainers(): Promise<
    Array<{ id: string; name: string; instanceId: string; state: string }>
  > {
    try {
      const filters = JSON.stringify({
        label: ["kancil.service=orchestrator"],
      });
      const res = await this.request<
        Array<{
          Id: string;
          Names?: string[];
          State?: string;
          Labels?: Record<string, string>;
        }>
      >({
        method: "GET",
        path: `/containers/json?all=true&filters=${encodeURIComponent(filters)}`,
      });

      if (res.status !== 200 || !Array.isArray(res.data)) return [];

      return res.data.map((c) => ({
        id: c.Id,
        name: c.Names?.[0] ?? c.Id.slice(0, 12),
        instanceId: c.Labels?.["kancil.instance_id"] ?? "",
        state: c.State ?? "unknown",
      }));
    } catch {
      return [];
    }
  }

  async listKancilNetworks(): Promise<Array<{ id: string; name: string; instanceId: string }>> {
    try {
      const filters = JSON.stringify({
        label: ["kancil.network=instance"],
      });
      const res = await this.request<
        Array<{
          Id: string;
          Name: string;
          Labels?: Record<string, string>;
        }>
      >({
        method: "GET",
        path: `/networks?filters=${encodeURIComponent(filters)}`,
      });

      if (res.status !== 200 || !Array.isArray(res.data)) return [];

      return res.data.map((n) => ({
        id: n.Id,
        name: n.Name,
        instanceId: n.Labels?.["kancil.instance_id"] ?? "",
      }));
    } catch {
      return [];
    }
  }
}

export class MockDockerClient implements DockerDriver {
  public networks = new Map<string, DockerNetworkSpec>();
  public containers = new Map<
    string,
    {
      spec: DockerContainerSpec;
      running: boolean;
      ip: string;
      port: number;
    }
  >();
  public injectedFilesMap = new Map<string, Array<{ path: string; content: string }>>();
  /** Test switch: make file injection fail, as the real daemon does on a bad target path. */
  public failInjection = false;
  private ipCounter = 2;

  async isAvailable(): Promise<boolean> {
    return true;
  }

  /** Test seam: simulate a host without gVisor. */
  public gvisorAvailable = true;

  async hasGvisorRuntime(): Promise<boolean> {
    return this.gvisorAvailable;
  }

  async createNetwork(spec: DockerNetworkSpec): Promise<{ id: string; name: string }> {
    const id = `net-${Math.random().toString(36).slice(2, 10)}`;
    this.networks.set(id, spec);
    return { id, name: spec.name };
  }

  async removeNetwork(networkId: string): Promise<void> {
    this.networks.delete(networkId);
  }

  async createContainer(
    spec: DockerContainerSpec,
  ): Promise<{ id: string; ip: string; port: number }> {
    validateSafeContainerConfig({
      privileged: false,
      networkMode: spec.networkId,
    });

    const id = `cnt-${Math.random().toString(36).slice(2, 10)}`;
    const ip = `172.28.0.${this.ipCounter++}`;
    const port = 8080;

    this.containers.set(id, {
      spec,
      running: false,
      ip,
      port,
    });

    if (spec.injectedFiles && spec.injectedFiles.length > 0) {
      if (this.failInjection) {
        this.containers.delete(id);
        throw new Error("Gagal menyuntikkan berkas bilik: status 500");
      }
      this.injectedFilesMap.set(id, spec.injectedFiles);
    }

    return { id, ip, port };
  }

  async startContainer(containerId: string): Promise<void> {
    const c = this.containers.get(containerId);
    if (!c) throw new Error(`Kontainer ${containerId} tidak ditemukan.`);
    c.running = true;
  }

  async stopContainer(containerId: string): Promise<void> {
    const c = this.containers.get(containerId);
    if (c) c.running = false;
  }

  async removeContainer(containerId: string): Promise<void> {
    this.containers.delete(containerId);
    this.injectedFilesMap.delete(containerId);
  }

  async inspectContainer(containerId: string): Promise<{
    running: boolean;
    ip: string;
    exitCode: number | null;
    runtime?: string;
  } | null> {
    const c = this.containers.get(containerId);
    if (!c) return null;
    return {
      running: c.running,
      ip: c.ip,
      exitCode: c.running ? 0 : 137,
      runtime: c.spec.sandbox.runtime,
    };
  }

  async listKancilContainers(): Promise<
    Array<{ id: string; name: string; instanceId: string; state: string }>
  > {
    const list: Array<{ id: string; name: string; instanceId: string; state: string }> = [];
    for (const [id, c] of this.containers.entries()) {
      list.push({
        id,
        name: c.spec.name,
        instanceId: c.spec.labels["kancil.instance_id"] ?? "",
        state: c.running ? "running" : "exited",
      });
    }
    return list;
  }

  async listKancilNetworks(): Promise<Array<{ id: string; name: string; instanceId: string }>> {
    const list: Array<{ id: string; name: string; instanceId: string }> = [];
    for (const [id, spec] of this.networks.entries()) {
      list.push({
        id,
        name: spec.name,
        instanceId: spec.labels["kancil.instance_id"] ?? "",
      });
    }
    return list;
  }
}

export function createDockerDriver(options?: {
  preferMock?: boolean;
  socketPath?: string;
}): DockerDriver {
  if (options?.preferMock || process.env.MOCK_DOCKER === "true") {
    return new MockDockerClient();
  }
  const socket = options?.socketPath ?? "/var/run/docker.sock";
  if (!fs.existsSync(socket)) {
    return new MockDockerClient();
  }
  return new UnixSocketDockerClient(socket);
}
