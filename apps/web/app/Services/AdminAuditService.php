<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AdminAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminAuditService
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Unkeyed SHA-256: only rows written before T-24 use it. */
    public const ALGO_LEGACY = 'sha256';

    /** Keyed HMAC-SHA256 with AUDIT_HMAC_KEY (platform only): every new row. */
    public const ALGO_HMAC = 'hmac-sha256';

    /**
     * Catat aksi administratif ke dalam tabel admin_audit dengan rantai hash SHA-256.
     */
    public function record(array $data): AdminAudit
    {
        return DB::connection('mysql_audit')->transaction(function () use ($data) {
            // Lock baris terakhir untuk menjamin kalkulasi rantai hash serial
            $latest = AdminAudit::on('mysql_audit')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $prevHash = $latest !== null ? (string) $latest->current_hash : self::GENESIS_HASH;

            $actorId = (string) ($data['actor_id'] ?? 'system');
            $actorEmail = (string) ($data['actor_email'] ?? 'system@kancil.local');
            $mode = (string) ($data['operational_mode'] ?? 'harian');
            $action = (string) ($data['action'] ?? 'unknown_action');
            $targetType = (string) ($data['target_type'] ?? 'system');
            $targetId = isset($data['target_id']) && $data['target_id'] !== '' ? (string) $data['target_id'] : null;

            $sanitizedDetails = $this->sanitizeDetails($data['details'] ?? []);
            $detailsJson = json_encode($sanitizedDetails, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($detailsJson === false) {
                $detailsJson = '{}';
            }

            $ipAddress = (string) ($data['ip_address'] ?? '127.0.0.1');
            $userAgent = (string) ($data['user_agent'] ?? 'System/Internal');
            $userAgentSanitized = Str::limit(strip_tags($userAgent), 480);

            $correlationId = isset($data['correlation_id']) && is_string($data['correlation_id']) && Str::isUuid($data['correlation_id'])
                ? $data['correlation_id']
                : (string) Str::uuid();

            $createdAt = now()->format('Y-m-d H:i:s');

            $currentHash = $this->calculateHash(
                $prevHash,
                $actorId,
                $actorEmail,
                $mode,
                $action,
                $targetType,
                $targetId,
                $detailsJson,
                $ipAddress,
                $userAgentSanitized,
                $createdAt,
                self::ALGO_HMAC
            );

            // Insert via Eloquent dengan koneksi mysql_audit
            $audit = new AdminAudit;
            $audit->setConnection('mysql_audit');
            $audit->prev_hash = $prevHash;
            $audit->current_hash = $currentHash;
            $audit->hash_algo = self::ALGO_HMAC;
            $audit->correlation_id = $correlationId;
            $audit->actor_id = $actorId;
            $audit->actor_email = $actorEmail;
            $audit->operational_mode = $mode;
            $audit->action = $action;
            $audit->target_type = $targetType;
            $audit->target_id = $targetId;
            $audit->details_sanitized = $sanitizedDetails;
            $audit->ip_address = $ipAddress;
            $audit->user_agent_sanitized = $userAgentSanitized;
            $audit->created_at = $createdAt;
            $audit->save();

            // Tell the audit middleware this request already wrote its own, more specific row.
            if (app()->bound('request')) {
                request()->attributes->set('admin_audit_recorded', true);
            }

            return $audit;
        });
    }

    /**
     * Hitung hash SHA-256 kanonikal deterministik untuk baris audit.
     */
    public function calculateHash(
        string $prevHash,
        string $actorId,
        string $actorEmail,
        string $mode,
        string $action,
        string $targetType,
        ?string $targetId,
        string $detailsJson,
        string $ipAddress,
        string $userAgentSanitized,
        string $createdAt,
        string $algo = self::ALGO_HMAC
    ): string {
        $payload = implode('|', [
            $prevHash,
            $actorId,
            $actorEmail,
            $mode,
            $action,
            $targetType,
            $targetId ?? '',
            $detailsJson,
            $ipAddress,
            $userAgentSanitized,
            $createdAt,
        ]);

        if ($algo === self::ALGO_LEGACY) {
            return hash('sha256', $payload);
        }
        if ($algo !== self::ALGO_HMAC) {
            return '';
        }

        // Without the key a forger cannot rebuild the chain; the key lives on the platform only.
        $key = config('admin.audit_hmac_key');
        if (! is_string($key) || trim($key) === '') {
            throw new \RuntimeException('Variabel lingkungan wajib belum diisi: AUDIT_HMAC_KEY');
        }

        return hash_hmac('sha256', $payload, $key);
    }

    /**
     * Verifikasi integritas seluruh rantai hash pada tabel admin_audit.
     * Tabel dibaca bertahap (lazyById) agar tidak memuat seluruh log ke memori.
     */
    public function verifyChain(): array
    {
        $total = AdminAudit::on('mysql_audit')->count();

        return $this->verifyRecords(AdminAudit::on('mysql_audit')->lazyById(500), $total);
    }

    /**
     * @param  iterable<object>  $records  rows ordered by id ascending
     */
    public function verifyRecords(iterable $records, int $total): array
    {
        if ($total === 0) {
            return [
                'valid' => true,
                'total' => 0,
                'message' => 'Tabel log audit masih kosong. Rantai siap diinisialisasi.',
                'broken_id' => null,
                'genesis_time' => null,
                'latest_hash' => null,
            ];
        }

        $expectedPrevHash = self::GENESIS_HASH;
        $genesisTime = null;
        $latestHash = null;
        $seenHmac = false;
        $index = 0;

        foreach ($records as $rec) {
            if ($index++ === 0) {
                $genesisTime = $rec->created_at?->toIso8601String();
            }

            // 1. Periksa kesinambungan prev_hash
            if ($rec->prev_hash !== $expectedPrevHash) {
                return [
                    'valid' => false,
                    'total' => $total,
                    'broken_id' => $rec->id,
                    'reason' => 'PREV_HASH_DISCONTINUITY',
                    'genesis_time' => $genesisTime,
                    // A broken chain has no trustworthy head hash.
                    'latest_hash' => null,
                    'message' => "Rantai terputus pada id {$rec->id}. Prev_hash tidak cocok dengan current_hash sebelumnya.",
                ];
            }

            // 2. Algoritma: baris tanpa kunci tidak boleh muncul setelah baris berkunci (penurunan algoritma)
            $algo = (string) ($rec->hash_algo ?? self::ALGO_LEGACY);
            if ($algo === self::ALGO_LEGACY && $seenHmac) {
                return [
                    'valid' => false,
                    'total' => $total,
                    'broken_id' => $rec->id,
                    'reason' => 'ALGORITHM_DOWNGRADE',
                    'genesis_time' => $genesisTime,
                    // A broken chain has no trustworthy head hash.
                    'latest_hash' => null,
                    'message' => "Baris id {$rec->id} memakai SHA-256 tanpa kunci setelah baris berkunci. Rantai dianggap dipalsukan.",
                ];
            }
            if ($algo === self::ALGO_HMAC) {
                $seenHmac = true;
            }

            // 3. Hitung ulang current_hash
            $detailsJson = json_encode($rec->details_sanitized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($detailsJson === false) {
                $detailsJson = '{}';
            }

            $createdAtStr = $rec->created_at ? $rec->created_at->format('Y-m-d H:i:s') : '';

            $recalculatedHash = $this->calculateHash(
                (string) $rec->prev_hash,
                (string) $rec->actor_id,
                (string) $rec->actor_email,
                (string) $rec->operational_mode,
                (string) $rec->action,
                (string) $rec->target_type,
                $rec->target_id !== null ? (string) $rec->target_id : null,
                $detailsJson,
                (string) $rec->ip_address,
                (string) $rec->user_agent_sanitized,
                $createdAtStr,
                $algo
            );

            if ($recalculatedHash === '' || ! hash_equals((string) $rec->current_hash, $recalculatedHash)) {
                return [
                    'valid' => false,
                    'total' => $total,
                    'broken_id' => $rec->id,
                    'reason' => 'CURRENT_HASH_MISMATCH',
                    'genesis_time' => $genesisTime,
                    // A broken chain has no trustworthy head hash.
                    'latest_hash' => null,
                    'message' => "Manipulasi data terdeteksi pada baris id {$rec->id}. Hash rekalkulasi tidak sesuai.",
                ];
            }

            $expectedPrevHash = $rec->current_hash;
            $latestHash = $rec->current_hash;
        }

        return [
            'valid' => true,
            'total' => $total,
            'message' => "Integritas rantai hash valid. Seluruh {$total} baris log audit terverifikasi.",
            'broken_id' => null,
            'genesis_time' => $genesisTime,
            'latest_hash' => $latestHash,
        ];
    }

    /**
     * Sanitasi data detail agar tidak memuat rahasia (kunci HMAC, kata sandi, token).
     */
    private function sanitizeDetails(mixed $input): array
    {
        if (! is_array($input)) {
            return ['value' => is_scalar($input) ? (string) $input : ''];
        }

        $redactedKeys = ['password', 'secret', 'token', 'key', 'flag', 'hmac', 'cookie'];
        $output = [];

        foreach ($input as $k => $v) {
            $keyStr = strtolower((string) $k);
            $isRedacted = false;
            foreach ($redactedKeys as $rk) {
                if (str_contains($keyStr, $rk)) {
                    $isRedacted = true;
                    break;
                }
            }

            if ($isRedacted) {
                $output[$k] = '[TERLINDUNGI]';
            } elseif (is_array($v)) {
                $output[$k] = $this->sanitizeDetails($v);
            } elseif (is_scalar($v) || $v === null) {
                $output[$k] = $v;
            } else {
                $output[$k] = (string) $v;
            }
        }

        return $output;
    }
}
