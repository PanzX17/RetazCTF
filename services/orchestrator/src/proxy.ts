import http from "node:http";
import type { InstanceRepository } from "./types.js";
import { verifyScopedTicket, signLabTicket } from "./auth.js";

function parseCookies(header?: string): Record<string, string> {
  if (!header) return {};
  const cookies: Record<string, string> = {};
  for (const part of header.split(";")) {
    const [k, v] = part.split("=").map((s) => s.trim());
    if (k && v) {
      cookies[k] = decodeURIComponent(v);
    }
  }
  return cookies;
}

export function createLabProxyHandler(params: {
  repository: InstanceRepository;
}): http.RequestListener {
  return async (req, res) => {
    const urlObj = new URL(req.url ?? "/", `http://${req.headers.host || "127.0.0.1"}`);
    const pathname = urlObj.pathname;

    // Format path: /lab/:instanceId OR /lab/:instanceId/...
    const match = pathname.match(/^\/lab\/([a-z0-9-]+)(\/.*)?$/i);
    if (!match) {
      res.writeHead(404, { "content-type": "application/json; charset=utf-8" });
      res.end(
        JSON.stringify({
          error: "Jalur bilik tidak valid. Gunakan format /lab/:instanceId",
        }),
      );
      return;
    }

    const instanceId = match[1]!;
    // Booth pages use relative paths. Without the trailing slash the browser would resolve
    // "login.php" to /lab/login.php and leave the booth. The query (and ticket) is kept.
    if (!match[2]) {
      res.writeHead(307, { location: `/lab/${instanceId}/${urlObj.search}` });
      res.end();
      return;
    }
    // Bersihkan parameter ticket agar tidak diteruskan ke kontainer sasaran
    const targetSearch = new URLSearchParams(urlObj.searchParams);
    targetSearch.delete("ticket");
    const searchStr = targetSearch.toString();
    const subPath = (match[2] || "/") + (searchStr ? `?${searchStr}` : "");

    // 1. Periksa Otentikasi Pemilik: Tiket Query Param atau Cookie Sesi Lab
    const ticketQuery = urlObj.searchParams.get("ticket");
    const cookies = parseCookies(req.headers.cookie);
    let authenticatedUserId: string | null = null;
    let shouldSetSessionCookie = false;

    if (ticketQuery) {
      const verified = verifyScopedTicket(ticketQuery, "lab");
      if (!verified) {
        res.writeHead(401, { "content-type": "text/plain; charset=utf-8" });
        res.end("Tiket akses bilik tidak valid atau sudah kedaluwarsa.");
        return;
      }
      if (verified.instanceId !== instanceId) {
        res.writeHead(403, { "content-type": "text/plain; charset=utf-8" });
        res.end("Akses Ditolak: Tiket ini tidak cocok untuk bilik yang diminta.");
        return;
      }
      authenticatedUserId = verified.userId;
      shouldSetSessionCookie = true;
    } else if (cookies["kancil_lab_session"]) {
      const verified = verifyScopedTicket(cookies["kancil_lab_session"], "lab");
      if (verified) {
        authenticatedUserId = verified.userId;
      }
    }

    if (!authenticatedUserId) {
      res.writeHead(401, { "content-type": "text/plain; charset=utf-8" });
      res.end("Autentikasi bilik diperlukan. Buka kembali tautan bilik dari portal RetazCTF.");
      return;
    }

    // 2. Ambil data bilik dan lakukan pemeriksaan otorisasi Anti-IDOR
    const instance = await params.repository.findById(instanceId);
    if (!instance) {
      res.writeHead(404, { "content-type": "text/plain; charset=utf-8" });
      res.end("Bilik sasaran tidak ditemukan.");
      return;
    }

    if (instance.state !== "running" && instance.state !== "expiring") {
      res.writeHead(410, { "content-type": "text/plain; charset=utf-8" });
      res.end("Bilik sasaran sudah tidak aktif atau telah dimatikan.");
      return;
    }

    // Anti-IDOR: Mahasiswa A tidak boleh mengakses bilik Mahasiswa B
    if (instance.userId !== authenticatedUserId) {
      res.writeHead(403, { "content-type": "text/plain; charset=utf-8" });
      res.end("Akses Ditolak: Bilik ini milik mahasiswa lain atau sesi Anda tidak sah.");
      return;
    }

    // Tetapkan cookie sesi lab jika login via tiket pertama kali
    const responseHeaders: Record<string, string | string[]> = {};
    if (shouldSetSessionCookie) {
      const expSec = Math.floor(new Date(instance.expiresAt).getTime() / 1000);
      const sessionTicket = signLabTicket({
        userId: authenticatedUserId,
        instanceId,
        exp: expSec,
      });
      responseHeaders["set-cookie"] =
        `kancil_lab_session=${encodeURIComponent(sessionTicket)}; Path=/; HttpOnly; SameSite=Lax`;
    }

    // 3. Teruskan ke kontainer sasaran
    const targetHost = instance.containerIp || "127.0.0.1";
    const targetPort = instance.containerPort || 8080;

    const proxyHeaders = { ...req.headers };
    proxyHeaders.host = `${targetHost}:${targetPort}`;
    // Jangan teruskan cookie sesi proxy ke dalam aplikasi rentan. Akibatnya semua cookie peramban
    // ikut terbuang, sehingga sesi aplikasi bilik tidak bertahan: docs/catatan-teknis-bilik.md.
    delete proxyHeaders["cookie"];

    const proxyReq = http.request(
      {
        host: targetHost,
        port: targetPort,
        path: subPath,
        method: req.method,
        headers: proxyHeaders,
        timeout: 10000,
      },
      (proxyRes) => {
        const mergedHeaders = {
          ...proxyRes.headers,
          ...responseHeaders,
        };
        res.writeHead(proxyRes.statusCode ?? 502, mergedHeaders);
        proxyRes.pipe(res);
      },
    );

    proxyReq.on("error", () => {
      if (!res.headersSent) {
        res.writeHead(502, { "content-type": "text/plain; charset=utf-8" });
        res.end(
          "Bilik sasaran sedang memulai atau tidak merespons. Muat ulang halaman dalam beberapa detik.",
        );
      }
    });

    req.pipe(proxyReq);
  };
}
