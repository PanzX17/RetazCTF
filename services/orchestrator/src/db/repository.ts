import type { InstanceLifecycleState } from "@kancil/shared";
import pg from "pg";
import type { CreateInstanceData, InstanceRecord, InstanceRepository } from "../types.js";
import { assertValidTransition, isActiveState } from "../state-machine.js";

export class MemoryInstanceRepository implements InstanceRepository {
  private instances = new Map<string, InstanceRecord>();

  async init(): Promise<void> {}

  async close(): Promise<void> {
    this.instances.clear();
  }

  async createInstance(data: CreateInstanceData): Promise<InstanceRecord> {
    // Periksa apakah sudah ada bilik aktif untuk user dan tantangan yang sama (unique active instance)
    const existing = await this.findActiveByUserAndChallenge(data.userId, data.challengeId);
    if (existing) {
      throw new Error(
        `Pengguna ${data.userId} sudah memiliki bilik aktif (${existing.id}) untuk tantangan ${data.challengeId}.`,
      );
    }

    const now = new Date().toISOString();
    const record: InstanceRecord = {
      id: data.id,
      userId: data.userId,
      challengeId: data.challengeId,
      state: data.state,
      containerId: null,
      networkId: null,
      containerIp: null,
      containerPort: 8080,
      kotakContainerId: null,
      kotakIp: null,
      flagHash: data.flagHash,
      ttlMinutes: data.ttlMinutes,
      extensionsCount: 0,
      maxExtensions: data.maxExtensions ?? 3,
      expiresAt: data.expiresAt,
      killReason: null,
      correlationId: data.correlationId,
      createdAt: now,
      updatedAt: now,
    };

    this.instances.set(record.id, record);
    return { ...record };
  }

  async findById(id: string): Promise<InstanceRecord | null> {
    const item = this.instances.get(id);
    return item ? { ...item } : null;
  }

  async findActiveByUserAndChallenge(
    userId: string,
    challengeId: string,
  ): Promise<InstanceRecord | null> {
    for (const inst of this.instances.values()) {
      if (inst.userId === userId && inst.challengeId === challengeId && isActiveState(inst.state)) {
        return { ...inst };
      }
    }
    return null;
  }

  async countActiveByUser(userId: string): Promise<number> {
    let count = 0;
    for (const inst of this.instances.values()) {
      if (inst.userId === userId && isActiveState(inst.state)) {
        count++;
      }
    }
    return count;
  }

  async updateState(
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
  ): Promise<InstanceRecord> {
    const existing = this.instances.get(id);
    if (!existing) {
      throw new Error(`Bilik ${id} tidak ditemukan.`);
    }

    assertValidTransition(existing.state, newState, id);

    const updated: InstanceRecord = {
      ...existing,
      ...extra,
      state: newState,
      updatedAt: new Date().toISOString(),
    };

    this.instances.set(id, updated);
    return { ...updated };
  }

  async listExpiredInstances(nowIso: string): Promise<InstanceRecord[]> {
    const nowDate = new Date(nowIso).getTime();
    const expired: InstanceRecord[] = [];
    for (const inst of this.instances.values()) {
      if (isActiveState(inst.state) && new Date(inst.expiresAt).getTime() <= nowDate) {
        expired.push({ ...inst });
      }
    }
    return expired;
  }

  async listActiveInstances(): Promise<InstanceRecord[]> {
    const active: InstanceRecord[] = [];
    for (const inst of this.instances.values()) {
      if (isActiveState(inst.state)) {
        active.push({ ...inst });
      }
    }
    return active;
  }
}

export class PostgresInstanceRepository implements InstanceRepository {
  private pool: pg.Pool;

  constructor(connectionString: string) {
    this.pool = new pg.Pool({ connectionString });
  }

  async init(): Promise<void> {
    const client = await this.pool.connect();
    try {
      await client.query(`
        CREATE TABLE IF NOT EXISTS orchestrator_instances (
          id VARCHAR(64) PRIMARY KEY,
          user_id VARCHAR(64) NOT NULL,
          challenge_id VARCHAR(64) NOT NULL,
          state VARCHAR(32) NOT NULL,
          container_id VARCHAR(128),
          network_id VARCHAR(128),
          container_ip VARCHAR(64),
          container_port INT NOT NULL DEFAULT 8080,
          flag_hash VARCHAR(64) NOT NULL,
          ttl_minutes INT NOT NULL DEFAULT 60,
          extensions_count INT NOT NULL DEFAULT 0,
          max_extensions INT NOT NULL DEFAULT 3,
          expires_at TIMESTAMPTZ NOT NULL,
          kill_reason VARCHAR(64),
          correlation_id VARCHAR(64) NOT NULL,
          created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
        );

        ALTER TABLE orchestrator_instances ADD COLUMN IF NOT EXISTS kotak_container_id VARCHAR(128);
        ALTER TABLE orchestrator_instances ADD COLUMN IF NOT EXISTS kotak_ip VARCHAR(64);

        CREATE UNIQUE INDEX IF NOT EXISTS idx_orch_active_instance 
        ON orchestrator_instances (user_id, challenge_id) 
        WHERE state IN ('requested', 'provisioning', 'running', 'expiring');
      `);
    } finally {
      client.release();
    }
  }

  async close(): Promise<void> {
    await this.pool.end();
  }

  private mapRow(row: Record<string, unknown>): InstanceRecord {
    return {
      id: String(row.id),
      userId: String(row.user_id),
      challengeId: String(row.challenge_id),
      state: row.state as InstanceLifecycleState,
      containerId: row.container_id ? String(row.container_id) : null,
      networkId: row.network_id ? String(row.network_id) : null,
      containerIp: row.container_ip ? String(row.container_ip) : null,
      containerPort: Number(row.container_port ?? 8080),
      kotakContainerId: row.kotak_container_id ? String(row.kotak_container_id) : null,
      kotakIp: row.kotak_ip ? String(row.kotak_ip) : null,
      flagHash: String(row.flag_hash),
      ttlMinutes: Number(row.ttl_minutes),
      extensionsCount: Number(row.extensions_count ?? 0),
      maxExtensions: Number(row.max_extensions ?? 3),
      expiresAt: new Date(row.expires_at as string | Date).toISOString(),
      killReason: (row.kill_reason as InstanceRecord["killReason"]) ?? null,
      correlationId: String(row.correlation_id),
      createdAt: new Date(row.created_at as string | Date).toISOString(),
      updatedAt: new Date(row.updated_at as string | Date).toISOString(),
    };
  }

  async createInstance(data: CreateInstanceData): Promise<InstanceRecord> {
    const query = `
      INSERT INTO orchestrator_instances (
        id, user_id, challenge_id, state, flag_hash, ttl_minutes,
        max_extensions, expires_at, correlation_id, created_at, updated_at
      ) VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, NOW(), NOW())
      RETURNING *;
    `;
    const res = await this.pool.query(query, [
      data.id,
      data.userId,
      data.challengeId,
      data.state,
      data.flagHash,
      data.ttlMinutes,
      data.maxExtensions ?? 3,
      data.expiresAt,
      data.correlationId,
    ]);
    return this.mapRow(res.rows[0]);
  }

  async findById(id: string): Promise<InstanceRecord | null> {
    const res = await this.pool.query(`SELECT * FROM orchestrator_instances WHERE id = $1`, [id]);
    return res.rows[0] ? this.mapRow(res.rows[0]) : null;
  }

  async findActiveByUserAndChallenge(
    userId: string,
    challengeId: string,
  ): Promise<InstanceRecord | null> {
    const res = await this.pool.query(
      `SELECT * FROM orchestrator_instances 
       WHERE user_id = $1 AND challenge_id = $2 
         AND state IN ('requested', 'provisioning', 'running', 'expiring')
       LIMIT 1`,
      [userId, challengeId],
    );
    return res.rows[0] ? this.mapRow(res.rows[0]) : null;
  }

  async countActiveByUser(userId: string): Promise<number> {
    const res = await this.pool.query(
      `SELECT COUNT(*) as cnt FROM orchestrator_instances 
       WHERE user_id = $1 AND state IN ('requested', 'provisioning', 'running', 'expiring')`,
      [userId],
    );
    return parseInt(String(res.rows[0]?.cnt ?? 0), 10);
  }

  async updateState(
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
  ): Promise<InstanceRecord> {
    const existing = await this.findById(id);
    if (!existing) {
      throw new Error(`Bilik ${id} tidak ditemukan.`);
    }

    assertValidTransition(existing.state, newState, id);

    const updates: string[] = ["state = $2", "updated_at = NOW()"];
    const values: unknown[] = [id, newState];
    let idx = 3;

    if (extra?.containerId !== undefined) {
      updates.push(`container_id = $${idx++}`);
      values.push(extra.containerId);
    }
    if (extra?.networkId !== undefined) {
      updates.push(`network_id = $${idx++}`);
      values.push(extra.networkId);
    }
    if (extra?.containerIp !== undefined) {
      updates.push(`container_ip = $${idx++}`);
      values.push(extra.containerIp);
    }
    if (extra?.containerPort !== undefined) {
      updates.push(`container_port = $${idx++}`);
      values.push(extra.containerPort);
    }
    if (extra?.kotakContainerId !== undefined) {
      updates.push(`kotak_container_id = $${idx++}`);
      values.push(extra.kotakContainerId);
    }
    if (extra?.kotakIp !== undefined) {
      updates.push(`kotak_ip = $${idx++}`);
      values.push(extra.kotakIp);
    }
    if (extra?.killReason !== undefined) {
      updates.push(`kill_reason = $${idx++}`);
      values.push(extra.killReason);
    }
    if (extra?.expiresAt !== undefined) {
      updates.push(`expires_at = $${idx++}`);
      values.push(extra.expiresAt);
    }
    if (extra?.extensionsCount !== undefined) {
      updates.push(`extensions_count = $${idx++}`);
      values.push(extra.extensionsCount);
    }

    const query = `
      UPDATE orchestrator_instances 
      SET ${updates.join(", ")}
      WHERE id = $1
      RETURNING *;
    `;
    const res = await this.pool.query(query, values);
    return this.mapRow(res.rows[0]);
  }

  async listExpiredInstances(nowIso: string): Promise<InstanceRecord[]> {
    const res = await this.pool.query(
      `SELECT * FROM orchestrator_instances 
       WHERE state IN ('requested', 'provisioning', 'running', 'expiring')
         AND expires_at <= $1`,
      [nowIso],
    );
    return res.rows.map((r) => this.mapRow(r));
  }

  async listActiveInstances(): Promise<InstanceRecord[]> {
    const res = await this.pool.query(
      `SELECT * FROM orchestrator_instances 
       WHERE state IN ('requested', 'provisioning', 'running', 'expiring')`,
    );
    return res.rows.map((r) => this.mapRow(r));
  }
}

export async function createInstanceRepository(postgresUrl?: string): Promise<InstanceRepository> {
  const url = postgresUrl ?? process.env.POSTGRES_ORCHESTRATOR_URL;
  if (url && url.startsWith("postgres://")) {
    try {
      const repo = new PostgresInstanceRepository(url);
      await repo.init();
      return repo;
    } catch {
      // Jika PostgreSQL tidak aktif di dev, fallback ke in-memory repo
      return new MemoryInstanceRepository();
    }
  }
  return new MemoryInstanceRepository();
}
