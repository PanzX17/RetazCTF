import { describe, it, expect, beforeEach, afterEach } from "vitest";
import http from "node:http";
import type { AddressInfo } from "node:net";
import { MemoryInstanceRepository } from "../src/db/repository.js";
import { createLabProxyHandler } from "../src/proxy.js";
import { signLabTicket } from "../src/auth.js";
import type { InstanceRecord } from "../src/types.js";

describe("Lab Proxy Owner Authentication and Anti-IDOR", () => {
  let repo: MemoryInstanceRepository;
  let targetServer: http.Server;
  let targetPort: number;
  let proxyServer: http.Server;
  let proxyBaseUrl: string;

  beforeEach(async () => {
    process.env.LAB_PROXY_HMAC_SECRET = "proxy-secret-key-12345678901234567890123456789012";
    repo = new MemoryInstanceRepository();
    await repo.init();

    // 1. Buat target HTTP server pura-pura (sebagai simulasi aplikasi rentan di kontainer)
    targetServer = http.createServer((req, res) => {
      if (req.url === "/config.php.bak") {
        res.writeHead(200, { "content-type": "text/plain" });
        res.end("KANCIL_APP_SECRET = 'KANCIL{flag_rahasia_uji}'");
        return;
      }
      res.writeHead(200, { "content-type": "text/html" });
      res.end("<h1>Selamat Datang di Bilik Sasaran</h1>");
    });
    await new Promise<void>((resolve) => targetServer.listen(0, "127.0.0.1", resolve));
    targetPort = (targetServer.address() as AddressInfo).port;

    // 2. Buat Proxy Server
    const handler = createLabProxyHandler({ repository: repo });
    proxyServer = http.createServer(handler);
    await new Promise<void>((resolve) => proxyServer.listen(0, "127.0.0.1", resolve));
    const proxyPort = (proxyServer.address() as AddressInfo).port;
    proxyBaseUrl = `http://127.0.0.1:${proxyPort}`;
  });

  afterEach(async () => {
    await new Promise<void>((resolve) => targetServer.close(() => resolve()));
    await new Promise<void>((resolve) => proxyServer.close(() => resolve()));
  });

  async function createMockActiveInstance(
    userId: string,
    instanceId: string,
  ): Promise<InstanceRecord> {
    const now = Date.now();
    return repo
      .createInstance({
        id: instanceId,
        userId,
        challengeId: "01-berkas-cadangan-terlupa",
        state: "running",
        flagHash: "a".repeat(64),
        ttlMinutes: 60,
        expiresAt: new Date(now + 3600000).toISOString(),
        correlationId: `corr-${instanceId}`,
      })
      .then(async (inst) => {
        return repo.updateState(inst.id, "running", {
          containerIp: "127.0.0.1",
          containerPort: targetPort,
        });
      });
  }

  it("allows Student A to access their own instance with valid signed ticket", async () => {
    const instanceA = await createMockActiveInstance("user-student-a", "inst-student-a");
    const expSec = Math.floor(Date.now() / 1000) + 3600;
    const ticketA = signLabTicket({
      userId: "user-student-a",
      instanceId: instanceA.id,
      exp: expSec,
    });

    const res = await fetch(
      `${proxyBaseUrl}/lab/${instanceA.id}/config.php.bak?ticket=${encodeURIComponent(ticketA)}`,
    );

    expect(res.status).toBe(200);
    const body = await res.text();
    expect(body).toContain("KANCIL_APP_SECRET");

    // Pastikan cookie kancil_lab_session disetel
    const setCookie = res.headers.get("set-cookie");
    expect(setCookie).toContain("kancil_lab_session=");
  });

  it("adds the trailing slash so relative paths stay inside the booth, keeping the ticket", async () => {
    const instance = await createMockActiveInstance("user-student-a", "inst-student-a");
    const ticket = signLabTicket({
      userId: "user-student-a",
      instanceId: instance.id,
      exp: Math.floor(Date.now() / 1000) + 3600,
    });
    const query = `?ticket=${encodeURIComponent(ticket)}`;

    const res = await fetch(`${proxyBaseUrl}/lab/${instance.id}${query}`, { redirect: "manual" });

    expect(res.status).toBe(307);
    expect(res.headers.get("location")).toBe(`/lab/${instance.id}/${query}`);
    expect(new URL("login.php", `${proxyBaseUrl}${res.headers.get("location")}`).pathname).toBe(
      `/lab/${instance.id}/login.php`,
    );
  });

  it("strictly forbids Student B from accessing Student A instance (Anti-IDOR)", async () => {
    // 1. Siapkan bilik milik Mahasiswa A dan bilik milik Mahasiswa B
    const instanceA = await createMockActiveInstance("user-student-a", "inst-student-a");
    const instanceB = await createMockActiveInstance("user-student-b", "inst-student-b");

    // 2. Mahasiswa B memiliki tiket sah untuk biliknya sendiri
    const expSec = Math.floor(Date.now() / 1000) + 3600;
    const ticketB = signLabTicket({
      userId: "user-student-b",
      instanceId: instanceB.id,
      exp: expSec,
    });

    // Mahasiswa B mencoba membuka bilik Mahasiswa A menggunakan sesi/tiketnya -> WAJIB 403 FORBIDDEN
    const resIdorWithTicket = await fetch(
      `${proxyBaseUrl}/lab/${instanceA.id}/config.php.bak?ticket=${encodeURIComponent(ticketB)}`,
    );
    expect(resIdorWithTicket.status).toBe(403);
    const textIdor = await resIdorWithTicket.text();
    expect(textIdor).toContain("Akses Ditolak");

    // Sekarang coba via cookie sesi Mahasiswa B
    const sessionCookieB = signLabTicket({
      userId: "user-student-b",
      instanceId: instanceB.id,
      exp: expSec,
    });

    const resIdorWithCookie = await fetch(`${proxyBaseUrl}/lab/${instanceA.id}/config.php.bak`, {
      headers: {
        cookie: `kancil_lab_session=${encodeURIComponent(sessionCookieB)}`,
      },
    });
    expect(resIdorWithCookie.status).toBe(403);
    const textCookieIdor = await resIdorWithCookie.text();
    expect(textCookieIdor).toContain("milik mahasiswa lain");
  });

  it("rejects expired tickets with 401 Unauthorized", async () => {
    const instanceA = await createMockActiveInstance("user-student-a", "inst-student-a");
    const expiredTicket = signLabTicket({
      userId: "user-student-a",
      instanceId: instanceA.id,
      exp: Math.floor(Date.now() / 1000) - 30, // kedaluwarsa 30 detik lalu
    });

    const res = await fetch(
      `${proxyBaseUrl}/lab/${instanceA.id}/?ticket=${encodeURIComponent(expiredTicket)}`,
    );
    expect(res.status).toBe(401);
  });
});
