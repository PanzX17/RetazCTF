import { afterEach, beforeEach, describe, expect, it } from "vitest";
import http from "node:http";
import net from "node:net";
import path from "node:path";
import type { AddressInfo } from "node:net";
import { MemoryInstanceRepository } from "../src/db/repository.js";
import { MockDockerClient } from "../src/docker/docker-client.js";
import { KotakUnavailableError, OrchestratorService } from "../src/orchestrator.js";
import { ReaperService } from "../src/reaper.js";
import { KotakActivity } from "../src/kotak-activity.js";
import { createKotakProxy } from "../src/kotak-proxy.js";
import { createLabProxyHandler } from "../src/proxy.js";
import { signLabTicket, verifyScopedTicket } from "../src/auth.js";

const CHALLENGES = path.resolve(__dirname, "../../../challenges");
const CORR = "11111111-2222-4333-8444-555555555555";
const WITH_KOTAK = "04-masuk-tanpa-sandi-sqli";
const WITHOUT_KOTAK = "01-berkas-cadangan-terlupa";

async function setup(now?: () => number) {
  const docker = new MockDockerClient();
  const repo = new MemoryInstanceRepository();
  await repo.init();
  const activity = new KotakActivity(now);
  const svc = new OrchestratorService(repo, docker, CHALLENGES, activity);
  await svc.init();
  return { docker, repo, svc, activity };
}

const ticketOf = (url: string) => new URL(url).searchParams.get("ticket") ?? "";

describe("Kotak Serang: spawn, isolation and capacity", () => {
  beforeEach(() => {
    delete process.env.KOTAK_MAX_ACTIVE;
  });

  it("starts the target and the desktop on one internal network, the target as 'sasaran'", async () => {
    const { docker, svc } = await setup();
    const res = await svc.spawn({
      challengeId: WITH_KOTAK,
      userId: "mhs-a",
      correlationId: CORR,
      kotak: true,
    });

    const specs = [...docker.containers.values()].map((c) => c.spec);
    expect(specs).toHaveLength(2);
    const target = specs.find((s) => s.labels["kancil.role"] !== "kotak")!;
    const kotak = specs.find((s) => s.labels["kancil.role"] === "kotak")!;

    const [network] = [...docker.networks.values()];
    expect(network?.internal).toBe(true);
    expect(network?.allowIntraNetwork).toBe(true);
    expect(target.networkAliases).toEqual(["sasaran"]);
    expect(kotak.networkId).toBe(target.networkId);

    // The desktop is sandboxed like a booth and carries nothing secret.
    expect(kotak.sandbox.capDrop).toEqual(["ALL"]);
    expect(kotak.sandbox.readOnlyRootfs).toBe(true);
    expect(kotak.sandbox.memoryBytes).toBe(1536 * 1024 * 1024);
    expect(kotak.sandbox.pidsLimit).toBe(1024);
    expect(kotak.injectedFiles ?? []).toEqual([]);
    expect(JSON.stringify(kotak.environment)).not.toMatch(/KANCIL\{|SECRET|FLAG/i);

    expect(res.instance.kotakContainerId).toBeTruthy();
    const t = verifyScopedTicket(ticketOf(res.kotakUrl!), "kotak");
    expect(t?.instanceId).toBe(res.instance.id);
    expect(t!.exp - Math.floor(Date.now() / 1000)).toBeLessThanOrEqual(60);
  });

  it("keeps a booth without a desktop exactly as before: no ICC, no alias, no kotak link", async () => {
    const { docker, svc } = await setup();
    const res = await svc.spawn({ challengeId: WITH_KOTAK, userId: "mhs-a", correlationId: CORR });
    const [network] = [...docker.networks.values()];
    expect(network?.allowIntraNetwork).toBe(false);
    expect(docker.containers.size).toBe(1);
    expect([...docker.containers.values()][0]?.spec.networkAliases).toBeUndefined();
    expect(res.kotakUrl).toBeNull();
  });

  it("refuses a desktop for a challenge that does not offer one, creating nothing", async () => {
    const { docker, svc } = await setup();
    await expect(
      svc.spawn({ challengeId: WITHOUT_KOTAK, userId: "mhs-a", correlationId: CORR, kotak: true }),
    ).rejects.toMatchObject({ code: "KOTAK_TIDAK_TERSEDIA" });
    expect(docker.containers.size).toBe(0);
    expect(docker.networks.size).toBe(0);
  });

  it("allows one desktop per student and respects KOTAK_MAX_ACTIVE", async () => {
    process.env.KOTAK_MAX_ACTIVE = "2";
    const { docker, svc } = await setup();
    await svc.spawn({ challengeId: WITH_KOTAK, userId: "mhs-a", correlationId: CORR, kotak: true });

    await expect(
      svc.spawn({
        challengeId: "03-dokumen-idor",
        userId: "mhs-a",
        correlationId: CORR,
        kotak: true,
      }),
    ).rejects.toMatchObject({ code: "KOTAK_SUDAH_ADA" });

    await svc.spawn({ challengeId: WITH_KOTAK, userId: "mhs-b", correlationId: CORR, kotak: true });
    const before = docker.containers.size;
    const err = await svc
      .spawn({ challengeId: WITH_KOTAK, userId: "mhs-c", correlationId: CORR, kotak: true })
      .catch((e) => e);
    expect(err).toBeInstanceOf(KotakUnavailableError);
    expect(err.code).toBe("KOTAK_PENUH");
    expect(docker.containers.size).toBe(before);

    // A booth without a desktop is still possible when desktops are full.
    await expect(
      svc.spawn({ challengeId: WITH_KOTAK, userId: "mhs-c", correlationId: CORR }),
    ).resolves.toBeTruthy();
  });

  it("a failed desktop start removes the booth, the desktop and the network", async () => {
    const { docker, svc, repo } = await setup();
    const original = docker.startContainer.bind(docker);
    docker.startContainer = async (id: string) => {
      if (docker.containers.get(id)?.spec.labels["kancil.role"] === "kotak") {
        throw new Error("Gagal menyalakan kontainer");
      }
      return original(id);
    };
    await expect(
      svc.spawn({ challengeId: WITH_KOTAK, userId: "mhs-a", correlationId: CORR, kotak: true }),
    ).rejects.toThrow();
    expect(docker.containers.size).toBe(0);
    expect(docker.networks.size).toBe(0);
    expect(await repo.listActiveInstances()).toEqual([]);
  });

  it("kill removes both containers; stopKotak removes only the desktop", async () => {
    const { docker, svc } = await setup();
    const a = await svc.spawn({
      challengeId: WITH_KOTAK,
      userId: "mhs-a",
      correlationId: CORR,
      kotak: true,
    });
    const stopped = await svc.stopKotak(a.instance.id);
    expect(stopped?.state).toBe("running");
    expect(stopped?.kotakContainerId).toBeNull();
    expect(docker.containers.size).toBe(1);
    expect((await svc.status(a.instance.id)).kotakUrl).toBeNull();

    const b = await svc.spawn({
      challengeId: "03-dokumen-idor",
      userId: "mhs-b",
      correlationId: CORR,
      kotak: true,
    });
    await svc.kill({ instanceId: b.instance.id, reason: "user_requested", correlationId: CORR });
    const left = [...docker.containers.values()].filter(
      (c) => c.spec.labels["kancil.instance_id"] === b.instance.id,
    );
    expect(left).toEqual([]);
  });

  it("the reaper stops an idle desktop and removes a stray container of a running booth", async () => {
    let clock = 1_000_000;
    const { docker, svc, repo, activity } = await setup(() => clock);
    const a = await svc.spawn({
      challengeId: WITH_KOTAK,
      userId: "mhs-a",
      correlationId: CORR,
      kotak: true,
    });
    const reaper = new ReaperService(repo, docker, svc);

    activity.opened(a.instance.id);
    clock += 60 * 60 * 1000;
    expect((await reaper.checkIdleKotak()).stoppedCount).toBe(0); // a connection is open

    activity.closed(a.instance.id);
    clock += 14 * 60 * 1000;
    expect((await reaper.checkIdleKotak()).stoppedCount).toBe(0);
    clock += 2 * 60 * 1000;
    expect((await reaper.checkIdleKotak()).stoppedCount).toBe(1);
    expect(docker.containers.size).toBe(1);

    // A container labelled with the booth but not owned by it is removed.
    await docker.createContainer({
      name: "liar",
      image: "x",
      sandbox: [...docker.containers.values()][0]!.spec.sandbox,
      networkId: "n",
      environment: {},
      labels: { "kancil.service": "orchestrator", "kancil.instance_id": a.instance.id },
    });
    const orph = await reaper.cleanupOrphans();
    expect(orph.removedContainersCount).toBe(1);
    expect(docker.containers.size).toBe(1);
  });
});

describe("Kotak Serang proxy: tickets, cookies, origin and owner", () => {
  let repo: MemoryInstanceRepository;
  let upstream: net.Server;
  let kotakServer: http.Server;
  let labServer: http.Server;
  let base: string;
  let labBase: string;
  const activity = new KotakActivity();
  const ID = "6f1b8a52-2c3d-4e5f-8a9b-0c1d2e3f4a5b";
  const received: string[] = [];

  async function addInstance(userId: string) {
    await repo.createInstance({
      id: ID,
      userId,
      challengeId: WITH_KOTAK,
      state: "running",
      flagHash: "a".repeat(64),
      ttlMinutes: 60,
      expiresAt: new Date(Date.now() + 3_600_000).toISOString(),
      correlationId: CORR,
    });
    await repo.updateState(ID, "running", {
      containerIp: "127.0.0.1",
      kotakContainerId: "cnt-kotak",
      kotakIp: "127.0.0.1",
    });
  }

  beforeEach(async () => {
    repo = new MemoryInstanceRepository();
    await repo.init();
    received.length = 0;
    // Stand-in for websockify: answers HTTP and echoes after a WebSocket handshake.
    upstream = net.createServer((sock) => {
      sock.once("data", (buf) => {
        const text = buf.toString("utf8");
        received.push(text);
        if (/upgrade: websocket/i.test(text)) {
          sock.write(
            "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n\r\n",
          );
          sock.on("data", (d) => sock.write(d));
        } else {
          sock.end(
            "HTTP/1.1 200 OK\r\nContent-Type: text/html\r\nSet-Cookie: x=1\r\nContent-Length: 5\r\n\r\nnoVNC",
          );
        }
      });
    });
    await new Promise<void>((r) => upstream.listen(0, "127.0.0.1", r));
    process.env.KOTAK_UPSTREAM_PORT = String((upstream.address() as AddressInfo).port);

    const proxy = createKotakProxy({ repository: repo, activity });
    kotakServer = http.createServer(proxy.onRequest);
    kotakServer.on("upgrade", proxy.onUpgrade);
    await new Promise<void>((r) => kotakServer.listen(0, "127.0.0.1", r));
    base = `http://127.0.0.1:${(kotakServer.address() as AddressInfo).port}`;
    process.env.KOTAK_PROXY_URL = base;

    labServer = http.createServer(createLabProxyHandler({ repository: repo }));
    await new Promise<void>((r) => labServer.listen(0, "127.0.0.1", r));
    labBase = `http://127.0.0.1:${(labServer.address() as AddressInfo).port}`;
  });

  afterEach(async () => {
    delete process.env.KOTAK_UPSTREAM_PORT;
    delete process.env.KOTAK_PROXY_URL;
    await new Promise<void>((r) => kotakServer.close(() => r()));
    await new Promise<void>((r) => labServer.close(() => r()));
    await new Promise<void>((r) => upstream.close(() => r()));
  });

  const exp = () => Math.floor(Date.now() / 1000) + 60;
  const kotakTicket = (userId: string) =>
    signLabTicket({ userId, instanceId: ID, exp: exp(), scope: "kotak" });

  async function session(userId: string): Promise<string> {
    const res = await fetch(
      `${base}/kotak/${ID}/?ticket=${encodeURIComponent(kotakTicket(userId))}`,
      {
        redirect: "manual",
      },
    );
    expect(res.status).toBe(303);
    expect(res.headers.get("location")).toContain(`/kotak/${ID}/vnc.html`);
    expect(res.headers.get("location")).not.toContain("ticket");
    const cookie = res.headers.get("set-cookie") ?? "";
    expect(cookie).toContain(`Path=/kotak/${ID}/`);
    expect(cookie).toContain("HttpOnly");
    expect(cookie).toContain("SameSite=Strict");
    return cookie.split(";")[0]!;
  }

  it("exchanges a kotak ticket for a scoped cookie and serves the desktop without leaking cookies", async () => {
    await addInstance("mhs-a");
    const cookie = await session("mhs-a");
    const page = await fetch(`${base}/kotak/${ID}/vnc.html`, { headers: { cookie } });
    expect(page.status).toBe(200);
    expect(await page.text()).toBe("noVNC");
    expect(page.headers.get("x-frame-options")).toBe("DENY");
    expect(page.headers.get("set-cookie")).toBeNull();
    expect(received.at(-1)).toMatch(/^GET \/vnc\.html HTTP/);
    expect(received.at(-1)).not.toMatch(/cookie:/i);
  });

  it("rejects lab tickets at the desktop and desktop tickets at the lab proxy", async () => {
    await addInstance("mhs-a");
    const lab = signLabTicket({ userId: "mhs-a", instanceId: ID, exp: exp() });
    expect(
      (
        await fetch(`${base}/kotak/${ID}/?ticket=${encodeURIComponent(lab)}`, {
          redirect: "manual",
        })
      ).status,
    ).toBe(401);
    const res = await fetch(
      `${labBase}/lab/${ID}?ticket=${encodeURIComponent(kotakTicket("mhs-a"))}`,
    );
    expect(res.status).toBe(401);
  });

  it("refuses another student's ticket, a missing session, and a booth without desktop", async () => {
    await addInstance("mhs-a");
    const other = await fetch(
      `${base}/kotak/${ID}/?ticket=${encodeURIComponent(kotakTicket("mhs-b"))}`,
      {
        redirect: "manual",
      },
    );
    expect(other.status).toBe(403);
    expect((await fetch(`${base}/kotak/${ID}/vnc.html`)).status).toBe(401);

    await repo.updateState(ID, "running", { kotakContainerId: null, kotakIp: null });
    const gone = await fetch(
      `${base}/kotak/${ID}/?ticket=${encodeURIComponent(kotakTicket("mhs-a"))}`,
      {
        redirect: "manual",
      },
    );
    expect(gone.status).toBe(404);
  });

  function upgrade(cookie: string, origin: string): Promise<{ status: string; echo?: string }> {
    return new Promise((resolve) => {
      const url = new URL(base);
      const sock = net.connect(Number(url.port), url.hostname, () => {
        sock.write(
          `GET /kotak/${ID}/websockify HTTP/1.1\r\nHost: ${url.host}\r\nUpgrade: websocket\r\n` +
            `Connection: Upgrade\r\nSec-WebSocket-Version: 13\r\nSec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==\r\n` +
            `Origin: ${origin}\r\nCookie: ${cookie}\r\n\r\n`,
        );
      });
      let buf = "";
      sock.on("data", (d) => {
        buf += d.toString("utf8");
        if (buf.startsWith("HTTP/1.1 101") && buf.includes("\r\n\r\n")) {
          const rest = buf.slice(buf.indexOf("\r\n\r\n") + 4);
          if (rest === "") {
            sock.write("ping");
            return;
          }
          resolve({ status: "101", echo: rest });
          sock.destroy();
        } else if (!buf.startsWith("HTTP/1.1 101") && buf.includes("\r\n\r\n")) {
          resolve({ status: buf.slice(9, 12) });
          sock.destroy();
        }
      });
      sock.on("error", () => resolve({ status: "error" }));
    });
  }

  it("bridges the WebSocket for the owner from the desktop origin only", async () => {
    await addInstance("mhs-a");
    const cookie = await session("mhs-a");

    expect((await upgrade(cookie, "http://evil.example")).status).toBe("403");
    expect((await upgrade(cookie, "http://127.0.0.1:1")).status).toBe("403");
    expect((await upgrade("kancil_kotak_session=palsu", base)).status).toBe("401");

    const ok = await upgrade(cookie, base);
    expect(ok).toEqual({ status: "101", echo: "ping" });
    const handshake = received.find((r) => /upgrade: websocket/i.test(r)) ?? "";
    expect(handshake).toMatch(/^GET \/websockify HTTP\/1\.1/);
    expect(handshake).not.toMatch(/cookie:|origin:/i);
  });
});
