import type { ChallengeDescriptor } from "@kancil/shared";
import type { SandboxConfig } from "./types.js";

export const DEFAULT_TMPFS_MOUNTS: Record<string, string> = {
  "/tmp": "rw,noexec,nosuid,size=16m",
  "/run": "rw,noexec,nosuid,size=8m",
  "/var/tmp": "rw,noexec,nosuid,size=8m",
};

export const STRICT_SECCOMP_PROFILE = {
  defaultAction: "SCMP_ACT_ERRNO",
  architectures: ["SCMP_ARCH_X86_64", "SCMP_ARCH_AARCH64"],
  syscalls: [
    {
      names: [
        "accept",
        "accept4",
        "access",
        "bind",
        "brk",
        "clone",
        "close",
        "connect",
        "dup",
        "dup2",
        "dup3",
        "epoll_create",
        "epoll_create1",
        "epoll_ctl",
        "epoll_pwait",
        "epoll_wait",
        "execve",
        "exit",
        "exit_group",
        "faccessat",
        "faccessat2",
        "fchmod",
        "fchmodat",
        "fchown",
        "fchownat",
        "fcntl",
        "fstat",
        "fstatfs",
        "fsync",
        "ftruncate",
        "futex",
        "getcwd",
        "getdents",
        "getdents64",
        "getegid",
        "geteuid",
        "getgid",
        "getgroups",
        "getpeername",
        "getpgid",
        "getpgrp",
        "getpid",
        "getppid",
        "getrandom",
        "getrlimit",
        "getsockname",
        "getsockopt",
        "gettid",
        "gettimeofday",
        "getuid",
        "ioctl",
        "listen",
        "lseek",
        "madvise",
        "mmap",
        "mprotect",
        "munmap",
        "nanosleep",
        "newfstatat",
        "open",
        "openat",
        "pipe",
        "pipe2",
        "poll",
        "ppoll",
        "prctl",
        "pread64",
        "pwrite64",
        "read",
        "readlink",
        "readlinkat",
        "readv",
        "recvfrom",
        "recvmmsg",
        "recvmsg",
        "restart_syscall",
        "rt_sigaction",
        "rt_sigprocmask",
        "rt_sigreturn",
        "sched_getaffinity",
        "sched_yield",
        "select",
        "sendmmsg",
        "sendmsg",
        "sendto",
        "set_robust_list",
        "set_tid_address",
        "setsockopt",
        "shutdown",
        "sigaltstack",
        "socket",
        "socketpair",
        "stat",
        "statfs",
        "statx",
        "sysinfo",
        "tgkill",
        "time",
        "uname",
        "unlink",
        "unlinkat",
        "wait4",
        "waitid",
        "write",
        "writev",
      ],
      action: "SCMP_ACT_ALLOW",
    },
  ],
};

/**
 * `runc` (shared host kernel) is only acceptable for local development, and only when the
 * owner opted in explicitly. Anything else (production, unset NODE_ENV) must use gVisor.
 */
export function isRuncOptInAllowed(env: NodeJS.ProcessEnv = process.env): boolean {
  const nodeEnv = env.NODE_ENV ?? "";
  return env.ORCHESTRATOR_ALLOW_RUNC === "1" && (nodeEnv === "development" || nodeEnv === "test");
}

export function buildSandboxConfig(params: {
  descriptor?: ChallengeDescriptor;
  hasGvisor?: boolean;
}): SandboxConfig {
  const resources = params.descriptor?.resources;

  const memoryMb = resources?.memoryMb ?? 256;
  const cpuCores = resources?.cpuCores ?? 0.5;
  const pidsLimit = resources?.pidsLimit ?? 64;
  const readOnlyRootfs = resources?.readOnlyRootfs ?? true;
  const useGvisor = Boolean(params.hasGvisor);

  return {
    useGvisor,
    runtime: useGvisor ? "runsc" : "runc",
    capDrop: ["ALL"],
    noNewPrivileges: true,
    readOnlyRootfs,
    tmpfsMounts: { ...DEFAULT_TMPFS_MOUNTS },
    memoryBytes: memoryMb * 1024 * 1024,
    cpuQuota: Math.round(cpuCores * 1000000000), // Nanocpus
    pidsLimit,
    isolatedNetwork: true,
  };
}

export function validateSafeContainerConfig(config: {
  privileged?: boolean;
  networkMode?: string;
  binds?: string[];
}): void {
  if (config.privileged) {
    throw new Error(
      "Pelanggaran isolasi: parameter --privileged dilarang keras di bilik RetazCTF.",
    );
  }

  if (config.networkMode === "host") {
    throw new Error("Pelanggaran isolasi: parameter --net=host dilarang keras di bilik RetazCTF.");
  }

  if (config.binds) {
    for (const bind of config.binds) {
      if (bind.includes("docker.sock")) {
        throw new Error("Pelanggaran isolasi: mount docker.sock ke dalam bilik dilarang keras.");
      }
    }
  }
}

/**
 * Sandbox of a Kotak Serang desktop (docs/rancangan-kotak-serang-vnc.md, section 5). Same
 * isolation as a booth (gVisor when present, no capabilities, read-only root) with the extra
 * memory, processes and writable home a desktop needs.
 */
export function buildKotakSandboxConfig(params: { hasGvisor?: boolean }): SandboxConfig {
  const useGvisor = Boolean(params.hasGvisor);
  const memoryMb = Number(process.env.KOTAK_MEMORY_MB ?? 1536);
  return {
    useGvisor,
    runtime: useGvisor ? "runsc" : "runc",
    capDrop: ["ALL"],
    noNewPrivileges: true,
    readOnlyRootfs: true,
    tmpfsMounts: {
      // The home allows exec: Burp (Java) loads native libraries it unpacks there.
      "/home/kali": "rw,nosuid,nodev,size=256m,uid=1000,gid=1000,mode=0700",
      "/tmp": "rw,noexec,nosuid,nodev,size=128m,mode=1777",
      "/run": "rw,noexec,nosuid,nodev,size=16m",
    },
    memoryBytes: memoryMb * 1024 * 1024,
    cpuQuota: 1_000_000_000,
    // Counts threads: Firefox and the XFCE session need several hundred.
    pidsLimit: 1024,
    isolatedNetwork: true,
  };
}
