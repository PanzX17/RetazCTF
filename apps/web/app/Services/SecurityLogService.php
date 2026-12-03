<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SecurityLogService
{
    public function ensureCorrelationId(?string $correlationId = null): string
    {
        $trimmed = trim((string) $correlationId);
        if (
            $trimmed !== '' &&
            preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
                $trimmed
            ) === 1
        ) {
            return strtolower($trimmed);
        }

        return (string) Str::uuid();
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public function sanitizeAuditMetadata(array $metadata): array
    {
        $sanitized = [];
        foreach ($metadata as $key => $value) {
            if (preg_match('/(secret|token|password|flag|key|cookie|authorization)/i', (string) $key) === 1) {
                $sanitized[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->sanitizeAuditMetadata($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * @param array{
     *   correlationId?: ?string,
     *   eventType: string,
     *   source: string,
     *   severity: string,
     *   userId?: ?string,
     *   ipHash?: ?string,
     *   metadata?: array<string, mixed>
     * } $input
     */
    public function recordSecurityEvent(array $input): string
    {
        $id = (string) Str::uuid();
        $correlationId = $this->ensureCorrelationId($input['correlationId'] ?? null);
        $sanitized = $this->sanitizeAuditMetadata($input['metadata'] ?? []);

        DB::table('security_events')->insert([
            'id' => $id,
            'correlation_id' => $correlationId,
            'event_type' => $input['eventType'],
            'source' => $input['source'],
            'severity' => $input['severity'],
            'user_id' => $input['userId'] ?? null,
            'ip_hash' => $input['ipHash'] ?? null,
            'metadata_sanitized' => json_encode($sanitized, JSON_UNESCAPED_SLASHES) ?: '{}',
            'created_at' => now()->utc()->format('Y-m-d H:i:s.v'),
        ]);

        return $id;
    }

    public function logSecurityEvent(
        string $eventType,
        string $source,
        string $severity,
        array $metadata = [],
        ?string $correlationId = null,
        ?string $userId = null,
        ?string $ipHash = null
    ): string {
        return $this->recordSecurityEvent([
            'correlationId' => $correlationId,
            'eventType' => $eventType,
            'source' => $source,
            'severity' => $severity,
            'userId' => $userId,
            'ipHash' => $ipHash,
            'metadata' => $metadata,
        ]);
    }

    public function logAdminAudit(
        string $actorId,
        string $action,
        string $targetType,
        string $targetId,
        array $details = [],
        ?string $correlationId = null
    ): string {
        return $this->recordAdminAuditLog([
            'correlationId' => $correlationId,
            'actorId' => $actorId,
            'action' => $action,
            'targetType' => $targetType,
            'targetId' => $targetId,
            'details' => $details,
        ]);
    }

    /**
     * @param array{
     *   correlationId?: ?string,
     *   actorId: string,
     *   action: string,
     *   targetType: string,
     *   targetId: string,
     *   details?: array<string, mixed>
     * } $input
     */
    public function recordAdminAuditLog(array $input): string
    {
        $id = (string) Str::uuid();
        $correlationId = $this->ensureCorrelationId($input['correlationId'] ?? null);
        $sanitized = $this->sanitizeAuditMetadata($input['details'] ?? []);

        DB::table('admin_audit_logs')->insert([
            'id' => $id,
            'correlation_id' => $correlationId,
            'actor_id' => $input['actorId'],
            'action' => $input['action'],
            'target_type' => $input['targetType'],
            'target_id' => $input['targetId'],
            'details_sanitized' => json_encode($sanitized, JSON_UNESCAPED_SLASHES) ?: '{}',
            'created_at' => now()->utc()->format('Y-m-d H:i:s.v'),
        ]);

        return $id;
    }
}
