import type { RuntimeAnomalyEvent } from "@kancil/shared";
import type { OrchestratorService } from "./orchestrator.js";

export class TelemetryService {
  private recentEvents: RuntimeAnomalyEvent[] = [];
  private maxBufferSize = 200;

  constructor(private readonly orchestrator: OrchestratorService) {}

  async handleAnomalyEvent(event: RuntimeAnomalyEvent): Promise<{
    handled: boolean;
    autoKilled: boolean;
    reason?: string;
  }> {
    this.recentEvents.unshift({
      ...event,
      timestamp: event.timestamp || new Date().toISOString(),
    });
    if (this.recentEvents.length > this.maxBufferSize) {
      this.recentEvents.pop();
    }

    // Aturan auto-kill pada anomali kritis (pelanggaran seccomp, upaya koneksi keluar, atau keparahan critical)
    const isCritical =
      event.severity === "critical" ||
      event.ruleName.toLowerCase().includes("outbound") ||
      event.ruleName.toLowerCase().includes("seccomp") ||
      event.ruleName.toLowerCase().includes("escape");

    let autoKilled = false;
    if (isCritical && event.instanceId) {
      try {
        await this.orchestrator.kill({
          instanceId: event.instanceId,
          reason: "security_anomaly",
          correlationId: `anomaly-${Date.now()}`,
        });
        autoKilled = true;
      } catch {
        // Bilik mungkin sudah mati
      }
    }

    return {
      handled: true,
      autoKilled,
      reason: isCritical
        ? `Bilik ${event.instanceId} dimatikan otomatis karena anomali keamanan kritis (${event.ruleName}).`
        : undefined,
    };
  }

  getRecentEvents(limit = 50): RuntimeAnomalyEvent[] {
    return this.recentEvents.slice(0, limit);
  }
}
