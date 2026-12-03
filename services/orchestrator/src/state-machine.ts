import type { InstanceLifecycleState } from "@kancil/shared";

export const VALID_TRANSITIONS: Record<InstanceLifecycleState, readonly InstanceLifecycleState[]> =
  {
    requested: ["provisioning", "failed"],
    provisioning: ["running", "failed"],
    running: ["expiring", "killed", "failed"],
    expiring: ["running", "killed", "failed"],
    killed: [],
    failed: [],
  };

export const ACTIVE_STATES: readonly InstanceLifecycleState[] = [
  "requested",
  "provisioning",
  "running",
  "expiring",
];

export class InvalidStateTransitionError extends Error {
  constructor(
    public readonly current: InstanceLifecycleState,
    public readonly target: InstanceLifecycleState,
    public readonly instanceId: string,
  ) {
    super(
      `Transisi status bilik tidak sah dari '${current}' ke '${target}' untuk bilik ${instanceId}.`,
    );
    this.name = "InvalidStateTransitionError";
  }
}

export function isValidTransition(
  current: InstanceLifecycleState,
  target: InstanceLifecycleState,
): boolean {
  if (current === target) return true;
  const allowed = VALID_TRANSITIONS[current] ?? [];
  return allowed.includes(target);
}

export function assertValidTransition(
  current: InstanceLifecycleState,
  target: InstanceLifecycleState,
  instanceId: string,
): void {
  if (!isValidTransition(current, target)) {
    throw new InvalidStateTransitionError(current, target, instanceId);
  }
}

export function isActiveState(state: InstanceLifecycleState): boolean {
  return ACTIVE_STATES.includes(state);
}

export function isTerminalState(state: InstanceLifecycleState): boolean {
  return state === "killed" || state === "failed";
}
