import { describe, it, expect, beforeEach } from "vitest";
import {
  isValidTransition,
  assertValidTransition,
  InvalidStateTransitionError,
} from "../src/state-machine.js";
import { MemoryInstanceRepository } from "../src/db/repository.js";
import type { CreateInstanceData } from "../src/types.js";

describe("Orchestrator State Machine and Transitions", () => {
  it("allows only strictly valid transitions", () => {
    // Valid transitions
    expect(isValidTransition("requested", "provisioning")).toBe(true);
    expect(isValidTransition("requested", "failed")).toBe(true);
    expect(isValidTransition("provisioning", "running")).toBe(true);
    expect(isValidTransition("provisioning", "failed")).toBe(true);
    expect(isValidTransition("running", "expiring")).toBe(true);
    expect(isValidTransition("running", "killed")).toBe(true);
    expect(isValidTransition("running", "failed")).toBe(true);
    expect(isValidTransition("expiring", "running")).toBe(true);
    expect(isValidTransition("expiring", "killed")).toBe(true);
    expect(isValidTransition("expiring", "failed")).toBe(true);

    // Terminal states cannot transition to anything
    expect(isValidTransition("killed", "running")).toBe(false);
    expect(isValidTransition("killed", "provisioning")).toBe(false);
    expect(isValidTransition("failed", "running")).toBe(false);

    // Invalid backwards or jumping transitions
    expect(isValidTransition("requested", "running")).toBe(false);
    expect(isValidTransition("running", "requested")).toBe(false);
    expect(isValidTransition("running", "provisioning")).toBe(false);
  });

  it("throws InvalidStateTransitionError on invalid transition assertion", () => {
    expect(() => assertValidTransition("killed", "running", "inst-123")).toThrowError(
      InvalidStateTransitionError,
    );
  });

  describe("Repository active instance constraints and idempotency", () => {
    let repo: MemoryInstanceRepository;

    beforeEach(async () => {
      repo = new MemoryInstanceRepository();
      await repo.init();
    });

    it("enforces single active instance per user per challenge", async () => {
      const baseData: CreateInstanceData = {
        id: "inst-1",
        userId: "user-alpha",
        challengeId: "01-berkas-cadangan-terlupa",
        state: "requested",
        flagHash: "hash-alpha",
        ttlMinutes: 60,
        expiresAt: new Date(Date.now() + 3600000).toISOString(),
        correlationId: "corr-1",
      };

      const created = await repo.createInstance(baseData);
      expect(created.id).toBe("inst-1");

      // Mencoba membuat bilik kedua dengan user dan tantangan yang sama wajib ditolak
      await expect(
        repo.createInstance({
          ...baseData,
          id: "inst-2",
        }),
      ).rejects.toThrowError(/sudah memiliki bilik aktif/);
    });

    it("allows creating a new instance after previous instance is killed", async () => {
      const baseData: CreateInstanceData = {
        id: "inst-1",
        userId: "user-beta",
        challengeId: "01-berkas-cadangan-terlupa",
        state: "requested",
        flagHash: "hash-beta",
        ttlMinutes: 60,
        expiresAt: new Date(Date.now() + 3600000).toISOString(),
        correlationId: "corr-1",
      };

      await repo.createInstance(baseData);
      await repo.updateState("inst-1", "provisioning");
      await repo.updateState("inst-1", "running");
      await repo.updateState("inst-1", "killed", { killReason: "user_requested" });

      // Sekarang membuat bilik baru untuk tantangan yang sama harus diizinkan
      const second = await repo.createInstance({
        ...baseData,
        id: "inst-2",
      });
      expect(second.id).toBe("inst-2");
    });
  });
});
