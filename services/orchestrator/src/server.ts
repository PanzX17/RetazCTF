import http from "node:http";
import { pathToFileURL } from "node:url";
import {
  ensureCorrelationId,
  SpawnInstanceInputSchema,
  KillInstanceInputSchema,
  RuntimeAnomalyEventSchema,
  PatchVerificationInputSchema,
} from "@kancil/shared";
import { createInstanceRepository } from "./db/repository.js";
import { createDockerDriver } from "./docker/docker-client.js";
import {
  KotakUnavailableError,
  OrchestratorService,
  SandboxUnavailableError,
} from "./orchestrator.js";
import { createKotakProxy } from "./kotak-proxy.js";
import { ReaperService } from "./reaper.js";
import { TelemetryService } from "./telemetry.js";
import { createLabProxyHandler } from "./proxy.js";
import { verifyServiceSignature, getTelemetrySecret, isTelemetrySourceAllowed } from "./auth.js";
import { assertRequiredEnv } from "./env.js";
import { PatchRunnerService } from "./patch-runner.js";
import type { InstanceRepository, DockerDriver } from "./types.js";

export interface OrchestratorApp {
  server: http.Server;
  proxyServer: http.Server;
  kotakServer: http.Server;
  orchestrator: OrchestratorService;
  reaper: ReaperService;
  telemetry: TelemetryService;
  patchRunner: PatchRunnerService;
  repository: InstanceRepository;
  docker: DockerDriver;
  close(): Promise<void>;
}

async function readBodyString(req: http.IncomingMessage): Promise<string> {
  const chunks: Buffer[] = [];
  for await (const chunk of req) {
    chunks.push(typeof chunk === "string" ? Buffer.from(chunk) : chunk);
  }
  return Buffer.concat(chunks).toString("utf8");
}

export async function createOrchestratorApp(options?: {
  repository?: InstanceRepository;
  docker?: DockerDriver;
  challengesRootDir?: string;
  skipSignatureVerification?: boolean;
}): Promise<OrchestratorApp> {
  // Fail closed: di luar lingkungan uji, orchestrator menolak start tanpa rahasia wajib.
  if (process.env.NODE_ENV !== "test") {
    assertRequiredEnv();
  }
  const repository = options?.repository ?? (await createInstanceRepository());
  const docker = options?.docker ?? createDockerDriver();
  const orchestrator = new OrchestratorService(repository, docker, options?.challengesRootDir);
  await orchestrator.init();

  const reaper = new ReaperService(repository, docker, orchestrator);
  const telemetry = new TelemetryService(orchestrator);
  const patchRunner = new PatchRunnerService({
    challengesRootDir: options?.challengesRootDir,
    docker,
  });
  const proxyHandler = createLabProxyHandler({ repository });
  const kotakProxy = createKotakProxy({ repository, activity: orchestrator.kotakActivity });

  const server = http.createServer(async (req, res) => {
    const correlationId = ensureCorrelationId(
      typeof req.headers["x-correlation-id"] === "string"
        ? req.headers["x-correlation-id"]
        : undefined,
    );
    res.setHeader("x-correlation-id", correlationId);

    const urlObj = new URL(req.url ?? "/", `http://${req.headers.host || "127.0.0.1"}`);
    const pathname = urlObj.pathname;

    // Rute proxy bawaan pada path /lab/*
    if (pathname.startsWith("/lab/")) {
      return proxyHandler(req, res);
    }

    res.setHeader("content-type", "application/json; charset=utf-8");

    // 1. Healthcheck (tidak butuh tanda tangan)
    if (req.method === "GET" && pathname === "/health") {
      res.writeHead(200);
      res.end(
        JSON.stringify({
          status: "ok",
          service: "orchestrator",
          correlationId,
        }),
      );
      return;
    }

    // 2. Webhook Telemetri Falco / Tetragon
    if (req.method === "POST" && pathname === "/api/v1/telemetry/anomalies") {
      // Hanya agen telemetri yang dikenal, dengan tanda tangan HMAC berrahasia khusus telemetri.
      if (!isTelemetrySourceAllowed(req.socket.remoteAddress)) {
        res.writeHead(403);
        res.end(
          JSON.stringify({
            error: "Sumber telemetri tidak diizinkan.",
            code: "TELEMETRY_SOURCE_FORBIDDEN",
          }),
        );
        return;
      }

      const rawBody = await readBodyString(req);
      const telemetryAuth = verifyServiceSignature({
        signature:
          typeof req.headers["x-kancil-signature"] === "string"
            ? req.headers["x-kancil-signature"]
            : "",
        method: "POST",
        path: pathname,
        timestamp:
          typeof req.headers["x-kancil-timestamp"] === "string"
            ? req.headers["x-kancil-timestamp"]
            : "",
        correlationId,
        bodyString: rawBody,
        secret: getTelemetrySecret(),
      });
      if (!telemetryAuth.ok) {
        res.writeHead(401);
        res.end(
          JSON.stringify({
            error: "Otentikasi telemetri ditolak.",
            code: "UNAUTHORIZED_TELEMETRY",
          }),
        );
        return;
      }

      try {
        const parsed = JSON.parse(rawBody || "{}");
        const validated = RuntimeAnomalyEventSchema.safeParse(parsed);
        if (!validated.success) {
          res.writeHead(400);
          res.end(
            JSON.stringify({
              error: "Format payload telemetri anomali tidak valid.",
              details: validated.error.format(),
            }),
          );
          return;
        }

        const result = await telemetry.handleAnomalyEvent(validated.data);
        res.writeHead(200);
        res.end(JSON.stringify(result));
        return;
      } catch (err) {
        res.writeHead(500);
        res.end(JSON.stringify({ error: String(err) }));
        return;
      }
    }

    // 3. Verifikasi Tanda Tangan Antar-Layanan (Platform -> Orchestrator)
    const rawBody = await readBodyString(req);
    const signature =
      typeof req.headers["x-kancil-signature"] === "string"
        ? req.headers["x-kancil-signature"]
        : "";
    const timestamp =
      typeof req.headers["x-kancil-timestamp"] === "string"
        ? req.headers["x-kancil-timestamp"]
        : "";

    if (!options?.skipSignatureVerification) {
      const authCheck = verifyServiceSignature({
        signature,
        method: req.method ?? "GET",
        path: pathname,
        timestamp,
        correlationId,
        bodyString: rawBody,
      });

      if (!authCheck.ok) {
        res.writeHead(401);
        res.end(
          JSON.stringify({
            error: authCheck.reason || "Otentikasi orchestrator ditolak.",
            code: "UNAUTHORIZED_SERVICE_CALL",
          }),
        );
        return;
      }
    }

    // 4. API Sempit: Spawn Bilik
    if (req.method === "POST" && pathname === "/api/v1/instances/spawn") {
      try {
        const body = JSON.parse(rawBody || "{}");
        const validated = SpawnInstanceInputSchema.safeParse(body);
        if (!validated.success) {
          res.writeHead(400);
          res.end(
            JSON.stringify({
              error: "Data permintaan spawn tidak valid.",
              details: validated.error.format(),
            }),
          );
          return;
        }

        const result = await orchestrator.spawn({
          challengeId: validated.data.challenge_id,
          userId: validated.data.user_id,
          correlationId,
          kotak: validated.data.kotak,
        });

        res.writeHead(201);
        res.end(
          JSON.stringify({
            ok: true,
            instance: result.instance,
            labUrl: result.labUrl,
            kotakUrl: result.kotakUrl,
            remainingMinutes: result.remainingMinutes,
            estimatedSpawnSeconds: result.estimatedSpawnSeconds,
          }),
        );
        return;
      } catch (err: unknown) {
        if (err instanceof KotakUnavailableError) {
          res.writeHead(err.code === "KOTAK_TIDAK_TERSEDIA" ? 400 : 429);
          res.end(JSON.stringify({ error: err.message, code: err.code }));
          return;
        }
        const message = err instanceof Error ? err.message : String(err);
        const status =
          err instanceof SandboxUnavailableError
            ? 503
            : message.includes("terdaftar")
              ? 400
              : message.includes("terlampaui")
                ? 429
                : 500;
        res.writeHead(status);
        res.end(JSON.stringify({ error: message }));
        return;
      }
    }

    // 5. API Sempit: Extend TTL
    const extendMatch = pathname.match(/^\/api\/v1\/instances\/([a-z0-9-]+)\/extend$/i);
    if (req.method === "POST" && extendMatch) {
      const instanceId = extendMatch[1]!;
      try {
        const result = await orchestrator.extend({
          instanceId,
          correlationId,
        });
        res.writeHead(200);
        res.end(JSON.stringify({ ok: true, ...result }));
        return;
      } catch (err: unknown) {
        const message = err instanceof Error ? err.message : String(err);
        const status = message.includes("tidak ditemukan") ? 404 : 400;
        res.writeHead(status);
        res.end(JSON.stringify({ error: message }));
        return;
      }
    }

    // 6. API Sempit: Kill Bilik
    const killMatch = pathname.match(/^\/api\/v1\/instances\/([a-z0-9-]+)\/kill$/i);
    if (req.method === "POST" && killMatch) {
      const instanceId = killMatch[1]!;
      try {
        const body = JSON.parse(rawBody || "{}");
        const validated = KillInstanceInputSchema.safeParse({
          instance_id: instanceId,
          reason: body.reason ?? "user_requested",
        });
        if (!validated.success) {
          res.writeHead(400);
          res.end(
            JSON.stringify({
              error: "Data permintaan kill tidak valid.",
              details: validated.error.format(),
            }),
          );
          return;
        }

        const killed = await orchestrator.kill({
          instanceId,
          reason: validated.data.reason,
          correlationId,
        });

        res.writeHead(200);
        res.end(JSON.stringify({ ok: true, instance: killed }));
        return;
      } catch (err: unknown) {
        const message = err instanceof Error ? err.message : String(err);
        const status = message.includes("tidak ditemukan") ? 404 : 400;
        res.writeHead(status);
        res.end(JSON.stringify({ error: message }));
        return;
      }
    }

    // 7. API Sempit: Status Bilik
    const statusMatch = pathname.match(/^\/api\/v1\/instances\/([a-z0-9-]+)\/status$/i);
    if (req.method === "GET" && statusMatch) {
      const instanceId = statusMatch[1]!;
      try {
        const stat = await orchestrator.status(instanceId);
        res.writeHead(200);
        res.end(JSON.stringify({ ok: true, ...stat }));
        return;
      } catch (err: unknown) {
        const message = err instanceof Error ? err.message : String(err);
        const status = message.includes("tidak ditemukan") ? 404 : 500;
        res.writeHead(status);
        res.end(JSON.stringify({ error: message }));
        return;
      }
    }

    // 8. API Sempit: Berkas Sumber Analisis Kode
    const filesMatch = pathname.match(/^\/api\/v1\/challenges\/([a-z0-9-]+)\/analysis-files$/i);
    if (req.method === "GET" && filesMatch) {
      const challengeId = filesMatch[1]!;
      try {
        const files = await patchRunner.getAnalysisFiles(challengeId);
        res.writeHead(200);
        res.end(JSON.stringify({ ok: true, ...files }));
        return;
      } catch (err: unknown) {
        const message = err instanceof Error ? err.message : String(err);
        res.writeHead(400);
        res.end(JSON.stringify({ error: message }));
        return;
      }
    }

    // 9. API Sempit: Verifikasi Patch / Analisis Kode
    if (req.method === "POST" && pathname === "/api/v1/patch/verify") {
      try {
        const body = JSON.parse(rawBody || "{}");
        const validated = PatchVerificationInputSchema.safeParse(body);
        if (!validated.success) {
          res.writeHead(400);
          res.end(
            JSON.stringify({
              error: "Data permintaan verifikasi patch tidak valid.",
              details: validated.error.format(),
            }),
          );
          return;
        }

        const result = await patchRunner.verifySubmission(validated.data, correlationId);
        res.writeHead(200);
        res.end(JSON.stringify(result));
        return;
      } catch (err: unknown) {
        const message = err instanceof Error ? err.message : String(err);
        res.writeHead(500);
        res.end(JSON.stringify({ error: message }));
        return;
      }
    }

    res.writeHead(404);
    res.end(
      JSON.stringify({
        error: "Rute API tidak ditemukan pada orchestrator.",
        correlationId,
      }),
    );
  });

  const proxyServer = http.createServer(proxyHandler);
  const kotakServer = http.createServer(kotakProxy.onRequest);
  kotakServer.on("upgrade", kotakProxy.onUpgrade);

  return {
    server,
    proxyServer,
    kotakServer,
    orchestrator,
    reaper,
    telemetry,
    patchRunner,
    repository,
    docker,
    async close() {
      reaper.stop();
      await new Promise<void>((resolve) => server.close(() => resolve()));
      await new Promise<void>((resolve) => proxyServer.close(() => resolve()));
      if (kotakServer.listening) {
        await new Promise<void>((resolve) => kotakServer.close(() => resolve()));
      }
      await repository.close();
    },
  };
}

// Eksekusi jika dijalankan langsung lewat CLI
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const port = Number(process.env.ORCHESTRATOR_PORT ?? 4100);
  const proxyPort = Number(process.env.LAB_PROXY_PORT ?? 4200);
  const kotakPort = Number(process.env.KOTAK_PROXY_PORT ?? 4300);

  createOrchestratorApp().then(({ server, proxyServer, kotakServer, reaper }) => {
    reaper.start();
    server.listen(port, "127.0.0.1", () => {
      process.stdout.write(`Orchestrator API aktif pada http://127.0.0.1:${port}\n`);
    });
    proxyServer.listen(proxyPort, "127.0.0.1", () => {
      process.stdout.write(`Lab Proxy aktif pada http://127.0.0.1:${proxyPort}\n`);
    });
    kotakServer.listen(kotakPort, "127.0.0.1", () => {
      process.stdout.write(`Kotak Serang Proxy aktif pada http://127.0.0.1:${kotakPort}\n`);
    });
  });
}
