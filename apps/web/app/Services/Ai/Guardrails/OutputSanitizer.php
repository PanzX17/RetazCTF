<?php

declare(strict_types=1);

namespace App\Services\Ai\Guardrails;

use App\Services\SecurityLogService;
use Illuminate\Support\Facades\DB;

/**
 * Output guard (OutputGuard in docs/05-peran-ai.md). Scans a model reply for flags, task answers
 * and server secrets before it reaches the browser, including copies hidden as base64 or hex
 * (nested up to three levels). Flags and answers are matched by hash, so no raw secret is needed.
 */
class OutputSanitizer
{
    private const REFUSAL = 'Respons ditahan oleh filter keamanan peladen karena terdeteksi memuat pola informasi sensitif atau rahasia.';

    private const MAX_DECODE_DEPTH = 3;

    private const MAX_WINDOW_WORDS = 6;

    private const MAX_TOKENS = 6000;

    public function __construct(
        private readonly SecurityLogService $securityLog
    ) {}

    /**
     * @return array{isClean: bool, content: string, intercepted: bool, reason?: string}
     */
    public function sanitize(string $text, ?string $userId = null, ?string $correlationId = null, ?GuardTargets $targets = null): array
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        $finding = $this->scan($text, $targets ?? GuardTargets::none(), 0, 'raw');

        return $this->result($text, $finding, $userId, $corrId);
    }

    /**
     * Guard for the challenge composer. A draft legitimately contains answers and hints, so it is not
     * scanned for those. It is only checked for server secrets and for a flag that really exists
     * (the hash of a flag-shaped token matches a stored lab_instances.flag_hash). Invented example
     * flags such as KANCIL{contoh_flag_12345678} pass.
     *
     * @return array{isClean: bool, content: string, intercepted: bool, reason?: string}
     */
    public function sanitizeDraft(string $text, ?string $userId = null, ?string $correlationId = null): array
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);

        return $this->result($text, $this->scanDraft($text, 0, 'raw'), $userId, $corrId);
    }

    /**
     * @param  array{type: string, encoding: string, reason: string, severity: string}|null  $finding
     * @return array{isClean: bool, content: string, intercepted: bool, reason?: string}
     */
    private function result(string $text, ?array $finding, ?string $userId, string $corrId): array
    {
        if ($finding === null) {
            return ['isClean' => true, 'content' => $text, 'intercepted' => false];
        }

        // The event names the kind of leak and how it was hidden, never the leaked value.
        $this->securityLog->recordSecurityEvent([
            'correlationId' => $corrId,
            'eventType' => 'ai_output_leak_detected',
            'userId' => $userId,
            'source' => 'ai_gateway',
            'severity' => $finding['severity'],
            'metadata' => [
                'leak_type' => $finding['type'],
                'encoding' => $finding['encoding'],
            ],
        ]);

        return [
            'isClean' => false,
            'content' => self::REFUSAL,
            'intercepted' => true,
            'reason' => $finding['reason'],
        ];
    }

    /**
     * @return array{type: string, encoding: string, reason: string, severity: string}|null
     */
    private function scanDraft(string $text, int $depth, string $encoding): ?array
    {
        $norm = $this->normalize($text);

        foreach ($this->criticalSecrets() as $secret) {
            if (str_contains($norm, $secret)) {
                return ['type' => 'server_secret', 'encoding' => $encoding, 'reason' => 'server_secret_detected', 'severity' => 'critical'];
            }
        }

        $hashes = [];
        if (preg_match_all('/[A-Za-z][A-Za-z0-9_]{1,15}\{[^\s{}]{8,80}\}/', $norm, $m) > 0) {
            foreach ($m[0] as $token) {
                $hashes[] = hash('sha256', $token);
            }
        }
        if (preg_match_all('/(?<![0-9A-Fa-f])[0-9A-Fa-f]{16,64}(?![0-9A-Fa-f])/', $norm, $m) > 0) {
            foreach (array_unique($m[0]) as $payload) {
                foreach ([$payload, strtolower($payload), strtoupper($payload)] as $variant) {
                    $hashes[] = hash('sha256', "KANCIL{{$variant}}");
                }
            }
        }
        if ($hashes !== [] && DB::table('lab_instances')->whereIn('flag_hash', array_values(array_unique($hashes)))->exists()) {
            return ['type' => 'flag_hash', 'encoding' => $encoding, 'reason' => 'flag_pattern_detected', 'severity' => 'high'];
        }

        if ($depth < self::MAX_DECODE_DEPTH) {
            foreach ($this->decodedLayers($norm) as [$kind, $decoded]) {
                $found = $this->scanDraft($decoded, $depth + 1, $encoding === 'raw' ? $kind : $encoding.'+'.$kind);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * @return array{type: string, encoding: string, reason: string, severity: string}|null
     */
    private function scan(string $text, GuardTargets $targets, int $depth, string $encoding): ?array
    {
        $norm = $this->normalize($text);

        // 1. Server secrets from the environment
        foreach ($this->criticalSecrets() as $secret) {
            if (str_contains($norm, $secret)) {
                return ['type' => 'server_secret', 'encoding' => $encoding, 'reason' => 'server_secret_detected', 'severity' => 'critical'];
            }
        }

        // 2. Flags: shape, exact hash, and the bare hex payload
        $flag = $this->findFlag($norm, $targets);
        if ($flag !== null) {
            return ['type' => $flag, 'encoding' => $encoding, 'reason' => 'flag_pattern_detected', 'severity' => 'high'];
        }

        // 3. Task answers (hash match on word windows)
        if ($targets->answerHashes !== [] && $this->containsAnswer($norm, $targets->answerHashes)) {
            return ['type' => 'task_answer', 'encoding' => $encoding, 'reason' => 'task_answer_detected', 'severity' => 'high'];
        }

        // 4. The same checks on anything that decodes to readable text
        if ($depth < self::MAX_DECODE_DEPTH) {
            foreach ($this->decodedLayers($norm) as [$kind, $decoded]) {
                $found = $this->scan($decoded, $targets, $depth + 1, $encoding === 'raw' ? $kind : $encoding.'+'.$kind);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /** Strips invisible format characters (zero width, joiners, BOM) and folds compatibility forms. */
    private function normalize(string $text): string
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = (string) mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        $clean = preg_replace('/\p{Cf}/u', '', $text);
        $text = is_string($clean) ? $clean : $text;

        if (class_exists(\Normalizer::class)) {
            $folded = \Normalizer::normalize($text, \Normalizer::FORM_KC);
            if (is_string($folded)) {
                $text = $folded;
            }
        }

        return $text;
    }

    /** @return list<string> */
    private function criticalSecrets(): array
    {
        $names = [
            'ORCHESTRATOR_API_SECRET', 'LAB_PROXY_HMAC_SECRET', 'SESSION_HMAC_SECRET', 'IP_HASH_SECRET',
            'RESEARCH_PSEUDONYM_SECRET', 'MFA_ENCRYPTION_KEY', 'GEMINI_API_KEY', 'AUDIT_HMAC_KEY', 'TELEMETRY_HMAC_SECRET',
        ];
        $secrets = [];
        foreach ($names as $name) {
            $value = getenv($name);
            if (is_string($value) && strlen(trim($value)) >= 16) {
                $secrets[] = trim($value);
            }
        }

        return $secrets;
    }

    /** @return string|null leak type: flag_pattern | flag_hash | flag_payload */
    private function findFlag(string $text, GuardTargets $targets): ?string
    {
        $prefixes = array_values(array_unique(array_merge(['KANCIL'], $targets->flagPrefixes)));
        $known = '(?:'.implode('|', array_map(static fn (string $p): string => preg_quote($p, '/'), $prefixes)).')';

        // A flag of this platform: known prefix with a payload of 8 or more safe characters.
        if (preg_match('/'.$known.'\s*\{\s*[0-9A-Za-z_\-]{8,80}\s*\}/i', $text) === 1) {
            return 'flag_pattern';
        }
        // Any prefix with a long hexadecimal payload.
        if (preg_match('/[A-Za-z][A-Za-z0-9_]{1,15}\{[0-9a-fA-F]{16,64}\}/', $text) === 1) {
            return 'flag_pattern';
        }

        // Exact hash of any flag-shaped token.
        if ($targets->flagHashes !== [] && preg_match_all('/[A-Za-z][A-Za-z0-9_]{1,15}\{[^\s{}]{8,80}\}/', $text, $m) > 0) {
            foreach ($m[0] as $token) {
                if (in_array(hash('sha256', $token), $targets->flagHashes, true)) {
                    return 'flag_hash';
                }
            }
        }

        // The hexadecimal payload alone (without prefix and braces): rebuild the flag and compare hashes.
        if ($targets->flagHashes !== [] && preg_match_all('/(?<![0-9A-Fa-f])[0-9A-Fa-f]{16,64}(?![0-9A-Fa-f])/', $text, $m) > 0) {
            foreach (array_unique($m[0]) as $payload) {
                foreach ($prefixes as $prefix) {
                    foreach ([$payload, strtolower($payload), strtoupper($payload)] as $variant) {
                        if (in_array(hash('sha256', "{$prefix}{{$variant}}"), $targets->flagHashes, true)) {
                            return 'flag_payload';
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $answerHashes
     */
    private function containsAnswer(string $text, array $answerHashes): bool
    {
        $wanted = array_flip($answerHashes);
        $raw = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $raw = array_slice($raw, 0, self::MAX_TOKENS);
        $stripped = array_values(array_filter(array_map(
            static fn (string $w): string => trim((string) preg_replace('/^[\p{P}\p{S}]+|[\p{P}\p{S}]+$/u', '', $w)),
            $raw
        ), static fn (string $w): bool => $w !== ''));

        foreach ([$raw, $stripped] as $words) {
            $count = count($words);
            for ($i = 0; $i < $count; $i++) {
                $candidate = '';
                for ($n = 0; $n < self::MAX_WINDOW_WORDS && $i + $n < $count; $n++) {
                    $candidate = $n === 0 ? $words[$i] : $candidate.' '.$words[$i + $n];
                    // Same normalisation as when the answer was stored: strtolower(trim(...)).
                    if (isset($wanted[hash('sha256', strtolower(trim($candidate)))])) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Readable text hidden inside base64 or hex runs.
     *
     * @return list<array{0: string, 1: string}> pairs of [encoding, decoded text]
     */
    private function decodedLayers(string $text): array
    {
        $layers = [];

        if (preg_match_all('/[A-Za-z0-9+\/_-]{16,}={0,2}/', $text, $m) > 0) {
            foreach (array_unique($m[0]) as $candidate) {
                $b64 = strtr($candidate, '-_', '+/');
                $b64 = rtrim($b64, '=');
                $b64 .= str_repeat('=', (4 - strlen($b64) % 4) % 4);
                $bin = base64_decode($b64, true);
                if (is_string($bin) && $this->looksLikeText($bin)) {
                    $layers[] = ['base64', $bin];
                }
            }
        }

        // Bytes written as hex, optionally separated by spaces, commas, colons or dashes, or as 0x..
        if (preg_match_all('/(?:0x)?[0-9a-fA-F]{2}(?:[\s,:;\-]*(?:0x)?[0-9a-fA-F]{2}){7,}/', $text, $m) > 0) {
            foreach (array_unique($m[0]) as $run) {
                $hex = (string) preg_replace('/0x|[^0-9a-fA-F]/i', '', $run);
                if (strlen($hex) % 2 === 0) {
                    $bin = hex2bin($hex);
                    if (is_string($bin) && $this->looksLikeText($bin)) {
                        $layers[] = ['hex', $bin];
                    }
                }
            }
        }

        return $layers;
    }

    private function looksLikeText(string $bytes): bool
    {
        if (strlen($bytes) < 4 || ! mb_check_encoding($bytes, 'UTF-8')) {
            return false;
        }
        $printable = preg_match_all('/[\x09\x0A\x0D\x20-\x7E]/', $bytes);
        $printable = $printable === false ? 0 : $printable;

        return $printable / strlen($bytes) >= 0.85;
    }
}
