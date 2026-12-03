import type { InstanceLifecycleState, KillReason } from "@kancil/shared";

export interface InstanceRecord {
  id: string;
  userId: string;
  challengeId: string;
  state: InstanceLifecycleState;
  containerId: string | null;
  networkId: string | null;
  containerIp: string | null;
  containerPort: number;
  /** Kotak Serang desktop container of this booth, if one was requested. */
  kotakContainerId: string | null;
  kotakIp: string | null;
  flagHash: string;
  ttlMinutes: number;
  extensionsCount: number;
  maxExtensions: number;
  expiresAt: string; // ISO 8601 UTC
  killReason: KillReason | null;
  correlationId: string;
  createdAt: string; // ISO 8601 UTC
  updatedAt: string; // ISO 8601 UTC
}

export interface CreateInstanceData {
  id: string;
  userId: string;
  challengeId: string;
  state: InstanceLifecycleState;
  flagHash: string;
  ttlMinutes: number;
  maxExtensions?: number;
  expiresAt: string;
  correlationId: string;
}

export interface InstanceRepository {
  init(): Promise<void>;
  close(): Promise<void>;
  createInstance(data: CreateInstanceData): Promise<InstanceRecord>;
  findById(id: string): Promise<InstanceRecord | null>;
  findActiveByUserAndChallenge(userId: string, challengeId: string): Promise<InstanceRecord | null>;
  countActiveByUser(userId: string): Promise<number>;
  updateState(
    id: string,
    newState: InstanceLifecycleState,
    extra?: Partial<
      Pick<
        InstanceRecord,
        | "containerId"
        | "networkId"
        | "containerIp"
        | "containerPort"
        | "kotakContainerId"
        | "kotakIp"
        | "killReason"
        | "expiresAt"
        | "extensionsCount"
      >
    >,
  ): Promise<InstanceRecord>;
  listExpiredInstances(nowIso: string): Promise<InstanceRecord[]>;
  listActiveInstances(): Promise<InstanceRecord[]>;
}

export interface SandboxConfig {
  useGvisor: boolean;
  runtime: string; // "runsc" or "runc"
  capDrop: string[];
  noNewPrivileges: boolean;
  seccompProfilePath?: string;
  readOnlyRootfs: boolean;
  tmpfsMounts: Record<string, string>;
  memoryBytes: number;
  cpuQuota: number;
  pidsLimit: number;
  isolatedNetwork: boolean;
}

export interface DockerNetworkSpec {
  name: string;
  internal: boolean;
  labels: Record<string, string>;
  /**
   * Allow containers on this network to reach each other (Docker ICC). Only for a booth with a
   * Kotak Serang, whose network holds exactly the target and the desktop of one student.
   */
  allowIntraNetwork?: boolean;
  /** Host interface name of the bridge; the host firewall matches booth traffic by its prefix. */
  bridgeName?: string;
}

export interface DockerContainerSpec {
  name: string;
  image: string;
  sandbox: SandboxConfig;
  networkId: string;
  environment: Record<string, string>;
  labels: Record<string, string>;
  injectedFiles?: Array<{ path: string; content: string }>;
  /** DNS names of the container on its network (the target is "sasaran"). */
  networkAliases?: string[];
  /** Size of /dev/shm in bytes (Firefox in the Kotak Serang needs more than the default). */
  shmSizeBytes?: number;
}

export interface DockerDriver {
  isAvailable(): Promise<boolean>;
  hasGvisorRuntime(): Promise<boolean>;
  createNetwork(spec: DockerNetworkSpec): Promise<{ id: string; name: string }>;
  removeNetwork(networkId: string): Promise<void>;
  createContainer(spec: DockerContainerSpec): Promise<{ id: string; ip: string; port: number }>;
  startContainer(containerId: string): Promise<void>;
  stopContainer(containerId: string, timeoutSeconds?: number): Promise<void>;
  removeContainer(containerId: string): Promise<void>;
  inspectContainer(containerId: string): Promise<{
    running: boolean;
    ip: string;
    exitCode: number | null;
    /** OCI runtime the container actually runs on ("runsc" or "runc"). */
    runtime?: string;
  } | null>;
  listKancilContainers(): Promise<
    Array<{ id: string; name: string; instanceId: string; state: string }>
  >;
  listKancilNetworks(): Promise<Array<{ id: string; name: string; instanceId: string }>>;
}
