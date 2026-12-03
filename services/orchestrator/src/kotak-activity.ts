/**
 * Tracks open Kotak Serang WebSocket connections per booth, so the reaper can stop a desktop
 * nobody has looked at for a while. In memory only: after a restart every desktop counts as
 * just started, which errs on the side of keeping it.
 */
export class KotakActivity {
  private entries = new Map<string, { connections: number; lastSeen: number }>();

  constructor(private readonly now: () => number = Date.now) {}

  started(instanceId: string): void {
    this.entries.set(instanceId, { connections: 0, lastSeen: this.now() });
  }

  opened(instanceId: string): void {
    const e = this.entries.get(instanceId) ?? { connections: 0, lastSeen: this.now() };
    e.connections++;
    e.lastSeen = this.now();
    this.entries.set(instanceId, e);
  }

  closed(instanceId: string): void {
    const e = this.entries.get(instanceId);
    if (!e) return;
    e.connections = Math.max(0, e.connections - 1);
    e.lastSeen = this.now();
  }

  forget(instanceId: string): void {
    this.entries.delete(instanceId);
  }

  /** True when the desktop has had no open connection for at least idleMs. */
  isIdle(instanceId: string, idleMs: number): boolean {
    const e = this.entries.get(instanceId);
    if (!e) {
      this.started(instanceId);
      return false;
    }
    return e.connections === 0 && this.now() - e.lastSeen >= idleMs;
  }
}
