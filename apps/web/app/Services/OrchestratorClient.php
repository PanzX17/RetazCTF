<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

class OrchestratorClient
{
    public function __construct(
        private readonly SecurityLogService $securityLog
    ) {}

    private function getEnvVar(string $key, string $default): string
    {
        $fromGetenv = getenv($key);
        if (is_string($fromGetenv) && $fromGetenv !== '') {
            return $fromGetenv;
        }
        $fromEnv = env($key, $default);

        return is_scalar($fromEnv) ? (string) $fromEnv : $default;
    }

    public function getOrchestratorUrl(): string
    {
        return rtrim($this->getEnvVar('ORCHESTRATOR_URL', 'http://127.0.0.1:4100'), '/');
    }

    public function getApiSecret(): string
    {
        $secret = $this->getEnvVar('ORCHESTRATOR_API_SECRET', '');
        if (trim($secret) === '') {
            throw new \RuntimeException('Variabel lingkungan wajib belum diisi: ORCHESTRATOR_API_SECRET');
        }

        return $secret;
    }

    private function generateSignature(
        string $method,
        string $path,
        string $timestamp,
        string $correlationId,
        string $bodyString = ''
    ): string {
        $bodyHash = hash('sha256', $bodyString);
        $payload = strtoupper($method).':'.$path.':'.$timestamp.':'.$correlationId.':'.$bodyHash;

        return hash_hmac('sha256', $payload, $this->getApiSecret());
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function request(
        string $method,
        string $path,
        array $body = [],
        ?string $correlationId = null
    ): array {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        $timestamp = (string) CarbonImmutable::now('UTC')->timestamp;
        $bodyStr = count($body) > 0 ? (json_encode($body, JSON_UNESCAPED_SLASHES) ?: '{}') : '';

        $signature = $this->generateSignature($method, $path, $timestamp, $corrId, $bodyStr);
        $url = $this->getOrchestratorUrl().$path;

        try {
            $req = Http::withHeaders([
                'x-correlation-id' => $corrId,
                'x-kancil-timestamp' => $timestamp,
                'x-kancil-signature' => $signature,
                'content-type' => 'application/json',
                'accept' => 'application/json',
            ])->timeout(12);

            $response = match (strtoupper($method)) {
                'POST' => $req->withBody($bodyStr, 'application/json')->post($url),
                'GET' => $req->get($url),
                default => throw new AppErrorException(500, 'HTTP_METHOD_NOT_SUPPORTED', "Metode HTTP {$method} tidak didukung."),
            };

            $json = $response->json();
            if (! is_array($json)) {
                $json = [];
            }

            if (! $response->successful()) {
                $errorMessage = isset($json['error']) && is_string($json['error'])
                    ? $json['error']
                    : "Layanan orchestrator mengembalikan status {$response->status()}.";
                // Kotak Serang refusals keep their own code so the platform can explain them.
                $code = isset($json['code']) && is_string($json['code']) && preg_match('/^KOTAK_[A-Z_]{1,40}$/', $json['code']) === 1
                    ? $json['code']
                    : 'ORCHESTRATOR_ERROR';
                throw new AppErrorException($response->status(), $code, $errorMessage);
            }

            return $json;
        } catch (ConnectionException $e) {
            // Bilik tiruan hanya boleh ada di pengembangan lokal atau pengujian, dan hanya dengan
            // izin eksplisit. Di luar itu pengguna menerima galat generik, bukan bilik palsu.
            if (! $this->isLocalFallbackAllowed()) {
                throw new AppErrorException(
                    503,
                    'ORCHESTRATOR_UNAVAILABLE',
                    'Layanan bilik sedang tidak tersedia. Coba lagi beberapa saat lagi.'
                );
            }

            return $this->handleLocalDevFallback($method, $path, $body, $corrId);
        }
    }

    private function isLocalFallbackAllowed(): bool
    {
        return app()->environment(['local', 'testing'])
            && $this->getEnvVar('ORCHESTRATOR_FALLBACK', '') === '1';
    }

    /**
     * Fallback terkontrol untuk lingkungan pengembangan lokal bila daemon orchestrator belum dijalankan.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function handleLocalDevFallback(
        string $method,
        string $path,
        array $body,
        string $correlationId
    ): array {
        $now = CarbonImmutable::now('UTC');

        if (strtoupper($method) === 'POST' && $path === '/api/v1/instances/spawn') {
            $instanceId = (string) Str::uuid();
            $challengeId = (string) ($body['challenge_id'] ?? '01-berkas-cadangan-terlupa');
            $userId = (string) ($body['user_id'] ?? 'unknown-user');
            $ttlMinutes = 60;
            $expiresAt = $now->addMinutes($ttlMinutes)->toISOString();
            $labProxyBase = rtrim($this->getEnvVar('LAB_PROXY_URL', 'http://127.0.0.1:4200'), '/');
            // Platform tidak pernah membangkitkan atau mengetahui flag. Bilik tiruan menerima hash
            // acak yang tidak bisa dipecahkan; flag asli hanya ada di orchestrator.
            $flagHash = bin2hex(random_bytes(32));

            return [
                'ok' => true,
                'instance' => [
                    'id' => $instanceId,
                    'userId' => $userId,
                    'challengeId' => $challengeId,
                    'state' => 'running',
                    'flagHash' => $flagHash,
                    'ttlMinutes' => $ttlMinutes,
                    'expiresAt' => $expiresAt,
                    'correlationId' => $correlationId,
                ],
                'labUrl' => "{$labProxyBase}/lab/{$instanceId}?ticket=dev_fallback_ticket",
                'remainingMinutes' => $ttlMinutes,
                'estimatedSpawnSeconds' => 4,
            ];
        }

        if (strtoupper($method) === 'POST' && str_contains($path, '/extend')) {
            return [
                'ok' => true,
                'remainingMinutes' => 60,
                'newExpiresAt' => $now->addMinutes(60)->toISOString(),
            ];
        }

        if (strtoupper($method) === 'POST' && str_contains($path, '/kill')) {
            return [
                'ok' => true,
                'instance' => [
                    'state' => 'killed',
                    'killReason' => $body['reason'] ?? 'user_requested',
                ],
            ];
        }

        if (strtoupper($method) === 'GET' && str_contains($path, '/analysis-files')) {
            preg_match('#/api/v1/challenges/([^/]+)/analysis-files#', $path, $matches);
            $challengeId = $matches[1] ?? '';
            $challengesRoot = base_path('../../challenges');
            $yamlPath = $challengesRoot.'/'.$challengeId.'/challenge.yaml';
            if (file_exists($yamlPath)) {
                $yaml = Yaml::parseFile($yamlPath);
                $files = [];
                foreach ($yaml['codeAnalysis']['files'] ?? [] as $f) {
                    $p = $f['path'] ?? '';
                    $fullPath = $challengesRoot.'/'.$challengeId.'/'.$p;
                    $content = file_exists($fullPath) ? (string) file_get_contents($fullPath) : '';
                    $files[] = [
                        'path' => $p,
                        'language' => $f['language'] ?? 'php',
                        'content' => $content,
                        'vulnerableLines' => $f['vulnerableLines'] ?? [],
                    ];
                }

                return [
                    'ok' => true,
                    'challengeId' => $challengeId,
                    'files' => $files,
                ];
            }

            return ['ok' => false, 'error' => 'Tantangan tidak ditemukan.'];
        }

        if (strtoupper($method) === 'POST' && $path === '/api/v1/patch/verify') {
            $submissionType = (string) ($body['submission_type'] ?? 'patch');
            $challengeId = (string) ($body['challenge_id'] ?? '');

            if ($submissionType === 'line_explanation') {
                $line = (int) ($body['vulnerable_line'] ?? 0);
                $explanation = trim((string) ($body['explanation'] ?? ''));
                $validLines = match ($challengeId) {
                    '02-pencarian-pantul-xss' => [14, 15, 16],
                    '03-dokumen-idor' => [52, 53, 54],
                    '04-masuk-tanpa-sandi-sqli' => [66, 67, 68],
                    '07-kata-sandi-tersimpan-lemah' => [43, 44, 59, 60],
                    default => [10, 11, 12],
                };
                $passed = in_array($line, $validLines, true) && strlen($explanation) >= 20;

                return [
                    'ok' => true,
                    'passed' => $passed,
                    'submissionType' => 'line_explanation',
                    'status' => $passed ? 'passed' : 'failed',
                    'exploitTest' => [
                        'name' => 'Identifikasi Baris Rentan',
                        'passed' => $passed,
                        'summary' => $passed ? "Baris {$line} berhasil diidentifikasi." : 'Baris tidak sesuai.',
                    ],
                    'functionalTest' => [
                        'name' => 'Kualitas Penjelasan Mitigasi',
                        'passed' => $passed,
                        'summary' => $passed ? 'Analisis penyebab celah valid.' : 'Penjelasan kurang memadai.',
                    ],
                    'feedback' => $passed
                        ? 'Analisis Anda tepat! Anda berhasil menemukan baris rentan dan menjelaskan serangannya.'
                        : 'Baris yang ditunjuk atau penjelasan belum tepat.',
                ];
            }

            $diff = (string) ($body['patch_diff'] ?? '');
            $hasFix = match ($challengeId) {
                '02-pencarian-pantul-xss' => str_contains($diff, 'htmlspecialchars'),
                '03-dokumen-idor' => str_contains($diff, 'owner_user_id'),
                '04-masuk-tanpa-sandi-sqli' => str_contains($diff, 'prepare('),
                '07-kata-sandi-tersimpan-lemah' => str_contains($diff, 'password_hash'),
                default => false,
            };
            $passed = $hasFix && ! str_contains($diff, 'throw new RuntimeException');

            return [
                'ok' => true,
                'passed' => $passed,
                'submissionType' => 'patch',
                'status' => $passed ? 'passed' : 'failed',
                'exploitTest' => [
                    'name' => 'Uji Mitigasi Eksploitasi',
                    'passed' => $passed,
                    'summary' => $passed ? 'Serangan eksploitasi berhasil dicegah.' : 'Serangan masih tembus.',
                ],
                'functionalTest' => [
                    'name' => 'Uji Fungsionalitas Aplikasi',
                    'passed' => $passed,
                    'summary' => $passed ? 'Fungsi normal berjalan dengan benar.' : 'Fungsionalitas terganggu.',
                ],
                'feedback' => $passed
                    ? 'Patch perbaikan berhasil menutup celah keamanan tanpa merusak fungsi normal aplikasi.'
                    : 'Patch belum menutup celah atau merusak fungsionalitas.',
            ];
        }

        return ['ok' => true];
    }

    /**
     * @return array{
     *   ok: bool,
     *   instance: array<string, mixed>,
     *   labUrl: string,
     *   remainingMinutes: number,
     *   estimatedSpawnSeconds: number
     * }
     */
    public function spawn(string $challengeId, string $userId, ?string $correlationId = null, bool $kotak = false): array
    {
        $body = ['challenge_id' => $challengeId, 'user_id' => $userId];
        if ($kotak) {
            $body['kotak'] = true;
        }

        /** @var array{ok: bool, instance: array<string, mixed>, labUrl: string, kotakUrl?: string|null, remainingMinutes: number, estimatedSpawnSeconds: number} */
        return $this->request('POST', '/api/v1/instances/spawn', $body, $correlationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function extend(string $instanceId, ?string $correlationId = null): array
    {
        return $this->request('POST', "/api/v1/instances/{$instanceId}/extend", [], $correlationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function kill(string $instanceId, string $reason = 'user_requested', ?string $correlationId = null): array
    {
        return $this->request('POST', "/api/v1/instances/{$instanceId}/kill", [
            'reason' => $reason,
        ], $correlationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function status(string $instanceId, ?string $correlationId = null): array
    {
        return $this->request('GET', "/api/v1/instances/{$instanceId}/status", [], $correlationId);
    }

    /**
     * Mengambil daftar berkas kode yang diizinkan untuk dianalisis mahasiswa.
     *
     * @return array{ok: bool, challengeId: string, files: array<array<string, mixed>>}
     */
    public function getAnalysisFiles(string $challengeId, ?string $correlationId = null): array
    {
        /** @var array{ok: bool, challengeId: string, files: array<array<string, mixed>>} */
        return $this->request('GET', "/api/v1/challenges/{$challengeId}/analysis-files", [], $correlationId);
    }

    /**
     * Memverifikasi analisis baris rentan atau patch diff melalui runner sandbox orchestrator.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function verifyPatch(array $payload, ?string $correlationId = null): array
    {
        return $this->request('POST', '/api/v1/patch/verify', $payload, $correlationId);
    }
}
