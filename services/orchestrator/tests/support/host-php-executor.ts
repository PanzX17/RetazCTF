import { execFile } from "node:child_process";
import { promisify } from "node:util";
import path from "node:path";
import type { PatchExecutor } from "../../src/patch-container.js";

const execFileAsync = promisify(execFile);

/**
 * TEST ONLY. Runs the harness with the host PHP so the verification logic of the
 * patch runner can be exercised without Docker. It must never be imported from src/.
 */
export class HostPhpTestExecutor implements PatchExecutor {
  constructor(private readonly phpBinary = process.env.PHP_BINARY || "/usr/bin/php8.4") {}

  async run(params: { sandboxDir: string; correlationId: string }): Promise<{ stdout: string }> {
    const { stdout } = await execFileAsync(
      this.phpBinary,
      ["-d", "memory_limit=128M", "-d", "max_execution_time=10", path.join(params.sandboxDir, "__kancil_harness.php")],
      {
        cwd: params.sandboxDir,
        timeout: 10000,
        maxBuffer: 2 * 1024 * 1024,
        env: { PATH: process.env.PATH ?? "/usr/bin", KANCIL_CORRELATION_ID: params.correlationId },
      },
    );
    return { stdout };
  }
}
