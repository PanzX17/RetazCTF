import http from "node:http";
import net from "node:net";
import type { Duplex } from "node:stream";
import type { InstanceRecord, InstanceRepository } from "./types.js";
import { signLabTicket, verifyScopedTicket } from "./auth.js";
import type { KotakActivity } from "./kotak-activity.js";

/**
 * Kotak Serang proxy (docs/rancangan-kotak-serang-vnc.md, section 6). Served on its own port,
 * so its origin differs from the booth targets (an XSS in a booth cannot reach it) and from the
 * platform. Path: /kotak/<instanceId>/... -> websockify/noVNC on <kotakIp>:6080.
 */

/** websockify port inside the desktop container; overridable only so tests can stand in for it. */
const kotakPort = (): number => Number(process.env.KOTAK_UPSTREAM_PORT ?? 6080);
const COOKIE = "kancil_kotak_session";
const PATH_RE = /^\/kotak\/([a-f0-9-]{36})(\/.*)?$/;

const SECURITY_HEADERS: Record<string, string> = {
  "x-frame-options": "DENY",
  "content-security-policy": "frame-ancestors 'none'",
  "referrer-policy": "no-referrer",
  "cache-control": "no-store",
  "x-content-type-options": "nosniff",
};

function parseCookies(header?: string): Record<string, string> {
  const out: Record<string, string> = {};
  for (const part of (header ?? "").split(";")) {
    const i = part.indexOf("=");
    if (i > 0) out[part.slice(0, i).trim()] = decodeURIComponent(part.slice(i + 1).trim());
  }
  return out;
}

/** Origin the desktop is served from; WebSocket upgrades from anywhere else are refused. */
export function kotakOrigin(): string {
  return new URL(process.env.KOTAK_PROXY_URL ?? "http://127.0.0.1:4300").origin;
}

type Resolved =
  | { ok: true; instance: InstanceRecord; subPath: string; setCookie?: string; redirectTo?: string }
  | { ok: false; status: number; message: string };

async function resolve(
  req: http.IncomingMessage,
  repository: InstanceRepository,
): Promise<Resolved> {
  const url = new URL(req.url ?? "/", "http://kotak.invalid");
  const match = url.pathname.match(PATH_RE);
  if (!match) return { ok: false, status: 404, message: "Alamat Kotak Serang tidak valid." };
  const instanceId = match[1]!;

  let userId: string | null = null;
  let setCookie: string | undefined;
  let redirectTo: string | undefined;

  const ticket = url.searchParams.get("ticket");
  if (ticket) {
    const t = verifyScopedTicket(ticket, "kotak");
    if (!t || t.instanceId !== instanceId) {
      return {
        ok: false,
        status: 401,
        message:
          "Tautan Kotak Serang tidak valid atau sudah kedaluwarsa. Buka lagi dari halaman Lab.",
      };
    }
    userId = t.userId;
  } else {
    const cookie = parseCookies(req.headers.cookie)[COOKIE];
    const t = cookie ? verifyScopedTicket(cookie, "kotak-session") : null;
    if (t && t.instanceId === instanceId) userId = t.userId;
  }
  if (!userId) {
    return { ok: false, status: 401, message: "Buka Kotak Serang dari halaman Lab di RetazCTF." };
  }

  const instance = await repository.findById(instanceId);
  if (!instance || !instance.kotakContainerId || !instance.kotakIp) {
    return { ok: false, status: 404, message: "Kotak Serang untuk bilik ini tidak aktif." };
  }
  if (instance.state !== "running" && instance.state !== "expiring") {
    return { ok: false, status: 410, message: "Bilik sudah berakhir." };
  }
  if (instance.userId !== userId) {
    return { ok: false, status: 403, message: "Kotak Serang ini milik mahasiswa lain." };
  }

  if (ticket) {
    // Exchange the one-minute ticket for a session cookie scoped to this desktop only, then
    // drop the ticket from the address bar.
    const session = signLabTicket({
      userId,
      instanceId,
      exp: Math.floor(new Date(instance.expiresAt).getTime() / 1000),
      scope: "kotak-session",
    });
    const secure = process.env.KOTAK_COOKIE_SECURE === "1" ? "; Secure" : "";
    setCookie = `${COOKIE}=${encodeURIComponent(session)}; Path=/kotak/${instanceId}/; HttpOnly; SameSite=Strict${secure}`;
    const path = `/kotak/${instanceId}/vnc.html`;
    const ws = `kotak/${instanceId}/websockify`;
    redirectTo = `${path}?autoconnect=1&resize=scale&reconnect=1&show_dot=1&path=${encodeURIComponent(ws)}`;
  }

  url.searchParams.delete("ticket");
  const rest = (match[2] ?? "/") + (url.searchParams.size > 0 ? `?${url.searchParams}` : "");
  return { ok: true, instance, subPath: rest, setCookie, redirectTo };
}

function forwardHeaders(req: http.IncomingMessage, target: string): http.OutgoingHttpHeaders {
  const headers: http.OutgoingHttpHeaders = { ...req.headers, host: target };
  delete headers.cookie; // The session cookie never reaches the desktop.
  delete headers.origin;
  delete headers.referer;
  return headers;
}

export function createKotakProxy(params: {
  repository: InstanceRepository;
  activity: KotakActivity;
}): {
  onRequest: http.RequestListener;
  onUpgrade: (req: http.IncomingMessage, socket: Duplex, head: Buffer) => void;
} {
  const onRequest: http.RequestListener = async (req, res) => {
    const r = await resolve(req, params.repository).catch((): Resolved => ({
      ok: false,
      status: 502,
      message: "Kotak Serang tidak dapat dihubungi.",
    }));
    if (!r.ok) {
      res.writeHead(r.status, { "content-type": "text/plain; charset=utf-8", ...SECURITY_HEADERS });
      res.end(r.message);
      return;
    }
    if (r.redirectTo) {
      res.writeHead(303, {
        location: r.redirectTo,
        "set-cookie": r.setCookie!,
        ...SECURITY_HEADERS,
      });
      res.end();
      return;
    }
    if (req.method !== "GET" && req.method !== "HEAD") {
      res.writeHead(405, { "content-type": "text/plain; charset=utf-8", ...SECURITY_HEADERS });
      res.end("Metode tidak diizinkan.");
      return;
    }

    const host = r.instance.kotakIp!;
    const upstream = http.request(
      {
        host,
        port: kotakPort(),
        path: r.subPath,
        method: req.method,
        headers: forwardHeaders(req, `${host}:${kotakPort()}`),
        timeout: 10_000,
      },
      (up) => {
        const headers = { ...up.headers, ...SECURITY_HEADERS };
        delete headers["set-cookie"];
        res.writeHead(up.statusCode ?? 502, headers);
        up.pipe(res);
      },
    );
    upstream.on("error", () => {
      if (!res.headersSent) {
        res.writeHead(502, { "content-type": "text/plain; charset=utf-8", ...SECURITY_HEADERS });
        res.end("Desktop sedang dinyalakan. Muat ulang halaman dalam beberapa detik.");
      }
    });
    upstream.end();
  };

  const reject = (socket: Duplex, status: number, message: string) => {
    socket.end(
      `HTTP/1.1 ${status} ${http.STATUS_CODES[status] ?? "Error"}\r\n` +
        "Content-Type: text/plain; charset=utf-8\r\nConnection: close\r\n\r\n" +
        message,
    );
  };

  const onUpgrade = (req: http.IncomingMessage, socket: Duplex, head: Buffer) => {
    socket.on("error", () => socket.destroy());
    if ((req.headers.upgrade ?? "").toLowerCase() !== "websocket") {
      reject(socket, 400, "Hanya WebSocket yang didukung.");
      return;
    }
    if (req.headers.origin !== kotakOrigin()) {
      reject(socket, 403, "Asal permintaan tidak diizinkan.");
      return;
    }

    void resolve(req, params.repository)
      .catch((): Resolved => ({
        ok: false,
        status: 502,
        message: "Kotak Serang tidak dapat dihubungi.",
      }))
      .then((r) => {
        if (!r.ok || r.redirectTo) {
          reject(socket, r.ok ? 400 : r.status, r.ok ? "Gunakan sesi Kotak Serang." : r.message);
          return;
        }
        const host = r.instance.kotakIp!;
        const instanceId = r.instance.id;
        const upstream = net.connect(kotakPort(), host);
        let counted = false;

        upstream.on("connect", () => {
          const headers = forwardHeaders(req, `${host}:${kotakPort()}`);
          let head0 = `GET ${r.subPath} HTTP/1.1\r\n`;
          for (const [k, v] of Object.entries(headers)) {
            if (v === undefined) continue;
            for (const value of Array.isArray(v) ? v : [String(v)]) head0 += `${k}: ${value}\r\n`;
          }
          upstream.write(head0 + "\r\n");
          if (head.length > 0) upstream.write(head);
          socket.pipe(upstream).pipe(socket);
          params.activity.opened(instanceId);
          counted = true;
        });

        const close = () => {
          if (counted) {
            counted = false;
            params.activity.closed(instanceId);
          }
          socket.destroy();
          upstream.destroy();
        };
        upstream.on("error", () => {
          if (!counted) reject(socket, 502, "Desktop sedang dinyalakan. Coba lagi sebentar.");
          close();
        });
        upstream.on("close", close);
        socket.on("close", close);
      });
  };

  return { onRequest, onUpgrade };
}
