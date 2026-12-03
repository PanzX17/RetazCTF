import { execFile } from "node:child_process";
import { promisify } from "node:util";
import crypto from "node:crypto";
import { isRuncOptInAllowed } from "./sandbox.js";

const execFileAsync = promisify(execFile);

/** Where the sandbox directory is mounted (read-only) inside the container. */
export const CONTAINER_WORKDIR = "/work";
const HARNESS_FILE = "__kancil_harness.php";

export type CommandRunner = (
  file: string,
  args: string[],
  opts: { timeout: number; maxBuffer: number; env: Record<string, string> },
) => Promise<{ stdout: string }>;

/** The sandbox itself could not run (no image, no docker, daemon error). Never a verdict on the patch. */
export class PatchInfrastructureError extends Error {
  constructor(message: string) {
    super(message);
    this.name = "PatchInfrastructureError";
  }
}

// `docker run` exits with 125 (daemon error), 126 (command not invokable), 127 (command not found).
// Any other non-zero code belongs to the PHP process, i.e. to the student's code.
const DOCKER_INFRA_EXIT_CODES = new Set([125, 126, 127]);

export interface PatchExecutor {
  /** Runs `${sandboxDir}/__kancil_harness.php` and returns its stdout. */
  run(params: { sandboxDir: string; correlationId: string }): Promise<{ stdout: string }>;
}

const defaultRunner: CommandRunner = async (file, args, opts) => {
  const { stdout } = await execFileAsync(file, args, opts);
  return { stdout: String(stdout) };
};

/** Only what the docker CLI itself needs to find the daemon. No application secrets. */
const DOCKER_CLIENT_ENV_ALLOWLIST = [
  "PATH",
  "HOME",
  "DOCKER_HOST",
  "DOCKER_CONFIG",
  "XDG_RUNTIME_DIR",
];

function dockerClientEnv(): Record<string, string> {
  const env: Record<string, string> = {};
  for (const name of DOCKER_CLIENT_ENV_ALLOWLIST) {
    const value = process.env[name];
    if (value !== undefined) env[name] = value;
  }
  if (env.PATH === undefined) env.PATH = "/usr/local/bin:/usr/bin:/bin";
  return env;
}

export function buildPatchContainerArgs(params: {
  image: string;
  sandboxDir: string;
  correlationId: string;
  containerName: string;
  runtime: "runsc" | "runc";
}): string[] {
  return [
    "run",
    "--rm",
    "--name",
    params.containerName,
    "--network=none",
    `--runtime=${params.runtime}`,
    "--read-only",
    "--cap-drop=ALL",
    "--security-opt=no-new-privileges",
    "--pids-limit=64",
    "--memory=256m",
    "--memory-swap=256m",
    "--cpus=0.5",
    "--user",
    "65534:65534",
    "--tmpfs",
    "/tmp:rw,noexec,nosuid,size=16m",
    "-v",
    `${params.sandboxDir}:${CONTAINER_WORKDIR}:ro`,
    "-w",
    CONTAINER_WORKDIR,
    "-e",
    `KANCIL_CORRELATION_ID=${params.correlationId}`,
    params.image,
    "php",
    "-d",
    "memory_limit=128M",
    "-d",
    "max_execution_time=10",
    `${CONTAINER_WORKDIR}/${HARNESS_FILE}`,
  ];
}

/**
 * Runs untrusted student code inside a throwaway container: no network, read-only rootfs,
 * all capabilities dropped, non-root, resource limits, a clean environment, and gVisor
 * unless the owner explicitly opted into runc for local development.
 */
export class ContainerPatchExecutor implements PatchExecutor {
  private readonly runCommand: CommandRunner;

  constructor(options?: { commandRunner?: CommandRunner }) {
    this.runCommand = options?.commandRunner ?? defaultRunner;
  }

  async run(params: { sandboxDir: string; correlationId: string }): Promise<{ stdout: string }> {
    const image = (process.env.PATCH_RUNNER_IMAGE ?? "").trim();
    if (image === "") {
      throw new PatchInfrastructureError(
        "Variabel lingkungan PATCH_RUNNER_IMAGE wajib diisi untuk menjalankan patch.",
      );
    }

    const runtime = isRuncOptInAllowed() ? "runc" : "runsc";
    const containerName = `kancil-patch-${crypto.randomBytes(6).toString("hex")}`;
    const args = buildPatchContainerArgs({
      image,
      sandboxDir: params.sandboxDir,
      correlationId: params.correlationId,
      containerName,
      runtime,
    });
    const env = dockerClientEnv();

    try {
      return await this.runCommand("docker", args, {
        timeout: 15000,
        maxBuffer: 2 * 1024 * 1024,
        env,
      });
    } catch (err) {
      // The CLI timing out does not stop the container; make sure nothing is left running.
      await this.runCommand("docker", ["rm", "-f", containerName], {
        timeout: 10000,
        maxBuffer: 64 * 1024,
        env,
      }).catch(() => undefined);

      const code = (err as { code?: unknown }).code;
      if (code === "ENOENT" || (typeof code === "number" && DOCKER_INFRA_EXIT_CODES.has(code))) {
        throw new PatchInfrastructureError(
          "Runner patch tidak dapat dijalankan: Docker tidak tersedia atau gagal.",
        );
      }
      throw err;
    }
  }
}
