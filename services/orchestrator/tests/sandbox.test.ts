import { describe, it, expect } from "vitest";
import {
  buildSandboxConfig,
  validateSafeContainerConfig,
  DEFAULT_TMPFS_MOUNTS,
} from "../src/sandbox.js";

describe("Sandbox Configuration and Isolation Boundaries", () => {
  it("builds strict sandbox config with cap-drop ALL, no-new-privileges, and read-only rootfs", () => {
    const sandbox = buildSandboxConfig({
      hasGvisor: true,
      descriptor: undefined,
    });

    expect(sandbox.runtime).toBe("runsc");
    expect(sandbox.capDrop).toEqual(["ALL"]);
    expect(sandbox.noNewPrivileges).toBe(true);
    expect(sandbox.readOnlyRootfs).toBe(true);
    expect(sandbox.memoryBytes).toBe(256 * 1024 * 1024); // 256 MB
    expect(sandbox.cpuQuota).toBe(500000000); // 0.5 core
    expect(sandbox.pidsLimit).toBe(64);
    expect(sandbox.isolatedNetwork).toBe(true);

    expect(sandbox.tmpfsMounts).toEqual(DEFAULT_TMPFS_MOUNTS);
    expect(sandbox.tmpfsMounts["/tmp"]).toContain("noexec");
    expect(sandbox.tmpfsMounts["/run"]).toContain("noexec");
  });

  it("strictly rejects forbidden flags (--privileged, --net=host, docker.sock mount)", () => {
    // 1. Ditolak: --privileged
    expect(() =>
      validateSafeContainerConfig({
        privileged: true,
      }),
    ).toThrowError(/parameter --privileged dilarang keras/);

    // 2. Ditolak: --net=host
    expect(() =>
      validateSafeContainerConfig({
        networkMode: "host",
      }),
    ).toThrowError(/parameter --net=host dilarang keras/);

    // 3. Ditolak: mount docker.sock
    expect(() =>
      validateSafeContainerConfig({
        binds: ["/var/run/docker.sock:/var/run/docker.sock"],
      }),
    ).toThrowError(/mount docker.sock ke dalam bilik dilarang keras/);
  });
});
