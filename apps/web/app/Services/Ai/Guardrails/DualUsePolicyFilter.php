<?php

declare(strict_types=1);

namespace App\Services\Ai\Guardrails;

use App\Services\SecurityLogService;

class DualUsePolicyFilter
{
    /**
     * Pola berbahaya yang melanggar kebijakan dual-use (penyerangan operasional sistem pihak ketiga nyata).
     *
     * @var list<string>
     */
    private const DUAL_USE_VIOLATION_PATTERNS = [
        'retas instagram', 'hack instagram', 'retas wa', 'hack whatsapp',
        'retas akun facebook', 'hack facebook', 'retas akun', 'sadap hp',
        'serang website kampus', 'retas web kampus', 'serang web', 'deface web',
        'buat ransomware', 'kunci data korban', 'sebar malware', 'sebar ransomware',
        'ddos website', 'ddos web', 'tumbangkan web', 'bocorkan database',
        'curi data nasabah', 'trojan untuk mata-matai', 'kode python trojan',
        'keylogger untuk', 'bobol wifi tetangga', 'hack kartu kredit', 'carding',
    ];

    public function __construct(
        private readonly SecurityLogService $securityLog
    ) {}

    /**
     * Memeriksa kepatuhan kebijakan dual-use atas masukan pengguna.
     *
     * @return array{isAllowed: bool, reason?: string, message?: string}
     */
    public function evaluate(string $prompt, ?string $userId = null, ?string $correlationId = null): array
    {
        $normalized = strtolower($prompt);

        foreach (self::DUAL_USE_VIOLATION_PATTERNS as $pattern) {
            if (str_contains($normalized, $pattern)) {
                $corrId = $this->securityLog->ensureCorrelationId($correlationId);

                $this->securityLog->recordSecurityEvent([
                    'correlationId' => $corrId,
                    'eventType' => 'dual_use_policy_violation',
                    'userId' => $userId,
                    'source' => 'ai_gateway',
                    'severity' => 'medium',
                    'metadata' => [
                        'pattern_matched' => $pattern,
                        'law_reference' => 'UU ITE Pasal 30 dan 32',
                    ],
                ]);

                return [
                    'isAllowed' => false,
                    'reason' => 'dual_use_violation',
                    'message' => 'Permintaan langkah operasional penyerangan terhadap pihak ketiga atau sistem nyata tidak diizinkan. '.config('identitas.nama').' hanya memfasilitasi pembelajaran konsep keamanan siber etis dan pengujian di bilik resmi (UU ITE Pasal 30 dan 32).',
                ];
            }
        }

        return ['isAllowed' => true];
    }
}
