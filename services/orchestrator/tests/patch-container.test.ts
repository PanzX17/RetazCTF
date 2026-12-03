import { describe, it, expect, beforeEach, afterEach } from "vitest";
import fs from "node:fs";
import path from "node:path";
import os from "node:os";
import {
  ContainerPatchExecutor,
  PatchInfrastructureError,
  buildPatchContainerArgs,
  type CommandRunner,
} from "../src/patch-container.js";
import { PatchRunnerService } from "../src/patch-runner.js";

const SECRET_NAMES = [
  "ORCHESTRATOR_API_SECRET",
  "LAB_PROXY_HMAC_SECRET",
  "FLAG_HMAC_SECRET",
  "TELEMETRY_HMAC_SECRET",
  "MYSQL_PWD",
];

describe("T-03: patch runner executes student code only in a hardened container", () => {
  const saved: Record<string, string | undefined> = {};

  beforeEach(() => {
    for (const n of [...SECRET_NAMES, "PATCH_RUNNER_IMAGE", "ORCHESTRATOR_ALLOW_RUNC", "NODE_ENV"]) {
      saved[n] = process.env[n];
    }
    for (const n of SECRET_NAMES) process.env[n] = "rahasia-uji-jangan-bocor";
    process.env.PATCH_RUNNER_IMAGE = "registry.invalid/kancil/php-runner@sha256:" + "a".repeat(64);
    delete process.env.ORCHESTRATOR_ALLOW_RUNC;
  });

  afterEach(() => {
    for (const [k, v] of Object.entries(saved)) {
      if (v === undefined) delete process.env[k];
      else process.env[k] = v;
    }
  });

  it("builds docker args with every isolation flag", () => {
    const args = buildPatchContainerArgs({
      image: "img@sha256:" + "b".repeat(64),
      sandboxDir: "/tmp/kancil-patch-runner-x",
      correlationId: "corr-1",
      containerName: "kancil-patch-abc",
      runtime: "runsc",
    });
    const joined = args.join(" ");

    expect(args[0]).toBe("run");
    expect(args).toContain("--rm");
    expect(args).toContain("--network=none");
    expect(args).toContain("--runtime=runsc");
    expect(args).toContain("--read-only");
    expect(args).toContain("--cap-drop=ALL");
    expect(args).toContain("--security-opt=no-new-privileges");
    expect(joined).toMatch(/--pids-limit=\d+/);
    expect(joined).toMatch(/--memory=\d+m/);
    expect(joined).toMatch(/--cpus=[0-9.]+/);
    expect(joined).toMatch(/--user 65534:65534/);
    expect(args).toContain("/tmp/kancil-patch-runner-x:/work:ro");
    expect(joined).not.toContain("--privileged");
    expect(joined).not.toContain("docker.sock");
    expect(joined).not.toContain("--network=host");
  });

  it("passes exactly one env variable into the container: KANCIL_CORRELATION_ID", () => {
    const args = buildPatchContainerArgs({
      image: "img",
      sandboxDir: "/tmp/x",
      correlationId: "corr-77",
      containerName: "kancil-patch-1",
      runtime: "runsc",
    });
    const envArgs: string[] = [];
    args.forEach((a, i) => {
      if (a === "-e") envArgs.push(args[i + 1]!);
    });
    expect(envArgs).toEqual(["KANCIL_CORRELATION_ID=corr-77"]);
    expect(args.join(" ")).not.toContain("--env-file");
  });

  it("does not hand process.env secrets to the docker client process", async () => {
    let seenEnv: Record<string, string> = {};
    let seenFile = "";
    let seenArgs: string[] = [];
    const runner: CommandRunner = async (file, args, opts) => {
      seenFile = file;
      seenArgs = args;
      seenEnv = opts.env;
      return { stdout: "ok" };
    };
    const exec = new ContainerPatchExecutor({ commandRunner: runner });

    await exec.run({ sandboxDir: "/tmp/kancil-patch-runner-y", correlationId: "corr-2" });

    expect(seenFile).toBe("docker");
    for (const n of SECRET_NAMES) {
      expect(Object.keys(seenEnv)).not.toContain(n);
      expect(JSON.stringify(seenArgs)).not.toContain("rahasia-uji-jangan-bocor");
    }
    expect(seenArgs).toContain("--network=none");
    expect(seenArgs).toContain("--runtime=runsc");
  });

  it("fails closed when PATCH_RUNNER_IMAGE is empty and names only the variable", async () => {
    delete process.env.PATCH_RUNNER_IMAGE;
    const exec = new ContainerPatchExecutor({ commandRunner: async () => ({ stdout: "" }) });
    await expect(exec.run({ sandboxDir: "/tmp/z", correlationId: "c" })).rejects.toThrow(
      /PATCH_RUNNER_IMAGE/,
    );
  });

  it("uses runsc by default and refuses to drop to runc without explicit dev opt-in", async () => {
    const calls: string[][] = [];
    const runner: CommandRunner = async (_f, args) => {
      calls.push(args);
      return { stdout: "" };
    };

    process.env.NODE_ENV = "production";
    process.env.ORCHESTRATOR_ALLOW_RUNC = "1"; // ignored in production
    await new ContainerPatchExecutor({ commandRunner: runner }).run({ sandboxDir: "/tmp/a", correlationId: "c" });
    expect(calls[0]).toContain("--runtime=runsc");

    process.env.NODE_ENV = "development";
    await new ContainerPatchExecutor({ commandRunner: runner }).run({ sandboxDir: "/tmp/a", correlationId: "c" });
    expect(calls[1]).toContain("--runtime=runc");
  });

  it("removes the container when the command times out", async () => {
    const calls: string[][] = [];
    const runner: CommandRunner = async (_f, args) => {
      calls.push(args);
      if (args[0] === "run") {
        const e = new Error("timeout") as Error & { killed?: boolean };
        e.killed = true;
        throw e;
      }
      return { stdout: "" };
    };
    await expect(
      new ContainerPatchExecutor({ commandRunner: runner }).run({ sandboxDir: "/tmp/a", correlationId: "c" }),
    ).rejects.toThrow();
    expect(calls.some((a) => a[0] === "rm" && a.includes("-f"))).toBe(true);
  });

  it("treats docker daemon failures as infrastructure errors, not as a verdict", async () => {
    const runner: CommandRunner = async (_f, args) => {
      if (args[0] === "run") {
        const e = new Error("docker: Error response from daemon") as Error & { code?: number };
        e.code = 125;
        throw e;
      }
      return { stdout: "" };
    };
    await expect(
      new ContainerPatchExecutor({ commandRunner: runner }).run({ sandboxDir: "/tmp/a", correlationId: "c" }),
    ).rejects.toBeInstanceOf(PatchInfrastructureError);

    delete process.env.PATCH_RUNNER_IMAGE;
    await expect(
      new ContainerPatchExecutor({ commandRunner: async () => ({ stdout: "" }) }).run({
        sandboxDir: "/tmp/a",
        correlationId: "c",
      }),
    ).rejects.toBeInstanceOf(PatchInfrastructureError);
  });

  it("never reports a passing patch when the executor is unavailable", async () => {
    const challengesRoot = path.resolve(__dirname, "../../../challenges");
    const runner = new PatchRunnerService({
      challengesRootDir: challengesRoot,
      executor: {
        run: async () => {
          throw new PatchInfrastructureError("Docker tidak tersedia.");
        },
      },
    });
    const patchDiff = fs.readFileSync(path.join(challengesRoot, "02-pencarian-pantul-xss/tests/reference.patch"), "utf8");

    await expect(
      runner.verifySubmission(
        {
          challenge_id: "02-pencarian-pantul-xss",
          user_id: "mhs-test-01",
          submission_type: "patch",
          target_file: "src/cari.php",
          patch_diff: patchDiff,
          explanation: "Menambahkan htmlspecialchars pada keluaran query agar skrip tidak dieksekusi.",
        },
        "corr-infra",
      ),
    ).rejects.toBeInstanceOf(PatchInfrastructureError);
  });

  it("patch-runner source no longer spawns code on the host or forwards process.env", () => {
    const src = fs.readFileSync(path.resolve(__dirname, "../src/patch-runner.ts"), "utf8");
    expect(src).not.toContain("execFile");
    expect(src).not.toContain("child_process");
    expect(src).not.toContain("...process.env");
    expect(src).not.toContain("phpBinary");
  });
});

// Integration: needs a real Docker daemon, gVisor/runc opt-in and a PHP image.
// Opt-in only: KANCIL_DOCKER_TESTS=1 PATCH_RUNNER_IMAGE=<php image> (+ ORCHESTRATOR_ALLOW_RUNC=1 without runsc).
describe.skipIf(!process.env.KANCIL_DOCKER_TESTS || !process.env.PATCH_RUNNER_IMAGE)(
  "T-03 integration (real container)",
  () => {
    async function runPhp(code: string): Promise<string> {
      const dir = fs.mkdtempSync(path.join(os.tmpdir(), "kancil-patch-it-"));
      fs.chmodSync(dir, 0o755);
      fs.writeFileSync(path.join(dir, "__kancil_harness.php"), code, { mode: 0o644 });
      try {
        const res = await new ContainerPatchExecutor().run({ sandboxDir: dir, correlationId: "it-1" });
        return res.stdout;
      } finally {
        fs.rmSync(dir, { recursive: true, force: true });
      }
    }

    it("patch code cannot read host secrets through getenv", async () => {
      process.env.ORCHESTRATOR_API_SECRET = "rahasia-uji-jangan-bocor";
      const out = await runPhp(`<?php echo "ENV=[" . (getenv('ORCHESTRATOR_API_SECRET') ?: '') . "]";`);
      expect(out).toContain("ENV=[]");
      expect(out).not.toContain("rahasia-uji-jangan-bocor");
    });

    it("patch code cannot open outbound connections", async () => {
      const out = await runPhp(
        `<?php $s = @fsockopen('1.1.1.1', 53, $e, $m, 2); echo $s ? "CONNECTED" : "BLOCKED";`,
      );
      expect(out).toContain("BLOCKED");
    });
  },
);
