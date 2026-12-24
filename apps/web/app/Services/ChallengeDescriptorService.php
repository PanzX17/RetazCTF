<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

class ChallengeDescriptorService
{
    public const OWASP_2021_CATEGORIES = [
        'N/A (Pengenalan)',
        'A01:2021 - Broken Access Control',
        'A02:2021 - Cryptographic Failures',
        'A03:2021 - Injection',
        'A04:2021 - Insecure Design',
        'A05:2021 - Security Misconfiguration',
        'A06:2021 - Vulnerable and Outdated Components',
        'A07:2021 - Identification and Authentication Failures',
        'A08:2021 - Software and Data Integrity Failures',
        'A09:2021 - Security Logging and Monitoring Failures',
        'A10:2021 - Server-Side Request Forgery',
    ];

    private const SKILL_LEVELS = ['Pemula', 'Dasar', 'Menengah', 'Mahir', 'Ahli'];

    private const MODES = ['lab', 'content'];

    private const FLAG_PATTERN = '/KANCIL\{[A-Za-z0-9_\-\.\$\#\@\!]+\}/i';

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

    public function getBasePointsForSkillLevel(string $skillLevel): int
    {
        return match ($skillLevel) {
            'Pemula' => (int) $this->getEnvVar('SCORE_BASE_PEMULA', '50'),
            'Dasar' => (int) $this->getEnvVar('SCORE_BASE_DASAR', '100'),
            'Menengah' => (int) $this->getEnvVar('SCORE_BASE_MENENGAH', '200'),
            'Mahir' => (int) $this->getEnvVar('SCORE_BASE_MAHIR', '300'),
            'Ahli' => (int) $this->getEnvVar('SCORE_BASE_AHLI', '400'),
            default => (int) $this->getEnvVar('SCORE_BASE_DASAR', '100'),
        };
    }

    public function getChallengesRootDir(): string
    {
        return realpath(base_path('../../challenges')) ?: base_path('../../challenges');
    }

    /**
     * @return array{ok: bool, descriptor?: array<string, mixed>, sha256Hash?: string, errors: list<string>}
     */
    public function validateDescriptorYaml(
        string $yamlContent,
        ?string $challengeDir = null,
        bool $checkReferencedFiles = true
    ): array {
        try {
            $parsed = Yaml::parse($yamlContent);
        } catch (ParseException $e) {
            return [
                'ok' => false,
                'errors' => ['Gagal membaca sintaks YAML: '.$e->getMessage()],
            ];
        }

        if (! is_array($parsed) || array_is_list($parsed)) {
            return [
                'ok' => false,
                'errors' => ['Isi berkas deskriptor harus berupa objek YAML yang valid.'],
            ];
        }

        $result = $this->validateDescriptor($parsed, $challengeDir, $checkReferencedFiles);
        if ($result['ok']) {
            $result['sha256Hash'] = hash('sha256', $yamlContent);
        }

        return $result;
    }

    /**
     * The single validator for every descriptor, whether it comes from challenges/<id>/challenge.yaml
     * or from the database. Mode "lab" (default) is a challenge with a bilik and keeps every requirement.
     * Mode "content" has no bilik image, flag, or reference solution (admin-created challenges).
     *
     * @param  array<string, mixed>  $parsed
     * @return array{ok: bool, descriptor?: array<string, mixed>, errors: list<string>}
     */
    public function validateDescriptor(array $parsed, ?string $challengeDir = null, bool $checkReferencedFiles = true): array
    {
        $mode = $parsed['mode'] ?? 'lab';
        if (! in_array($mode, self::MODES, true)) {
            return ['ok' => false, 'errors' => ["mode: Mode deskriptor harus 'lab' atau 'content'."]];
        }
        $isLab = $mode === 'lab';

        $errors = [];

        $id = isset($parsed['id']) && is_string($parsed['id']) ? trim($parsed['id']) : '';
        if ($id === '' || preg_match('/^[a-z0-9-]{3,64}$/', $id) !== 1) {
            $errors[] = 'id: ID tantangan wajib berupa huruf kecil, angka, dan tanda hubung (3-64 karakter).';
        }

        $version = isset($parsed['version']) && is_string($parsed['version']) ? trim($parsed['version']) : '';
        if (preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
            $errors[] = 'version: Versi deskriptor wajib berformat semver (contoh: 1.0.0).';
        }

        $title = isset($parsed['title']) && is_string($parsed['title']) ? trim($parsed['title']) : '';
        if (strlen($title) < 5 || strlen($title) > 140) {
            $errors[] = 'title: Judul tantangan wajib diisi (5-140 karakter).';
        }

        $summary = isset($parsed['summary']) && is_string($parsed['summary']) ? trim($parsed['summary']) : '';
        if (strlen($summary) < 15 || strlen($summary) > 240) {
            $errors[] = 'summary: Ringkasan tantangan wajib diisi (15-240 karakter).';
        }

        $description = isset($parsed['description']) && is_string($parsed['description']) ? trim($parsed['description']) : '';
        if (strlen($description) < 30) {
            $errors[] = 'description: Deskripsi tantangan minimal 30 karakter.';
        }

        $owasp = isset($parsed['owaspCategory']) && is_string($parsed['owaspCategory']) ? trim($parsed['owaspCategory']) : '';
        if (! in_array($owasp, self::OWASP_2021_CATEGORIES, true)) {
            $errors[] = 'owaspCategory: Kategori OWASP harus mengikuti daftar OWASP Top 10 edisi 2021.';
        }

        $skillLevel = isset($parsed['skillLevel']) && is_string($parsed['skillLevel']) ? trim($parsed['skillLevel']) : '';
        if (! in_array($skillLevel, self::SKILL_LEVELS, true)) {
            $errors[] = 'skillLevel: Tingkat keahlian harus salah satu dari Pemula, Dasar, Menengah, Mahir, Ahli.';
        }

        // Tujuan belajar (wajib untuk lab, opsional tetapi divalidasi bila ada untuk content)
        $objectives = $parsed['learningObjectives'] ?? null;
        if ($objectives === null && ! $isLab) {
            $objectives = [];
        }
        if (! is_array($objectives) || ($isLab && count($objectives) < 1)) {
            $errors[] = 'learningObjectives: Tantangan wajib memiliki minimal satu tujuan belajar (CPL).';
        } else {
            foreach ($objectives as $idx => $obj) {
                $code = is_array($obj) && isset($obj['code']) && is_string($obj['code']) ? trim($obj['code']) : '';
                $desc = is_array($obj) && isset($obj['description']) && is_string($obj['description']) ? trim($obj['description']) : '';
                if (preg_match('/^CPL-[A-Z0-9-]+$/', $code) !== 1 || strlen($desc) < 10) {
                    $errors[] = "learningObjectives.{$idx}: Kode CPL dan deskripsi tujuan belajar tidak valid.";
                }
            }
        }

        // Modul prasyarat
        $prereqs = $parsed['prerequisites'] ?? null;
        if ($isLab && (! is_array($prereqs) || count($prereqs) < 1)) {
            $errors[] = 'prerequisites: Tantangan wajib mencantumkan minimal satu modul prasyarat.';
        }

        if ($isLab) {
            // Image dan digest
            $image = $parsed['image'] ?? null;
            $digest = is_array($image) && isset($image['digest']) && is_string($image['digest']) ? trim($image['digest']) : '';
            if (! is_array($image) || empty($image['repository']) || empty($image['tag']) || preg_match('/^sha256:[a-f0-9]{64}$/', $digest) !== 1) {
                $errors[] = 'image: Deskriptor wajib mencantumkan repository, tag, dan digest sha256:<64 hex>.';
            }

            // Batas sumber daya
            $resources = $parsed['resources'] ?? null;
            if (
                ! is_array($resources) ||
                ! isset($resources['memoryMb'], $resources['cpuCores'], $resources['pidsLimit'], $resources['ttlMinutes'], $resources['readOnlyRootfs'])
            ) {
                $errors[] = 'resources: Batas sumber daya (memoryMb, cpuCores, pidsLimit, ttlMinutes, readOnlyRootfs) wajib lengkap.';
            }

            // Flag
            $flag = $parsed['flag'] ?? null;
            if (! is_array($flag) || ! in_array($flag['type'] ?? '', ['dynamic_hmac', 'static'], true) || empty($flag['prefix'])) {
                $errors[] = 'flag: Tipe flag (dynamic_hmac/static) dan prefix wajib diisi.';
            }
        }

        // Tiga tingkat hint (lab: wajib tepat 3; content: kosong atau tepat 3)
        $hints = $parsed['hints'] ?? null;
        if ($hints === null && ! $isLab) {
            $hints = [];
        }
        if (! is_array($hints) || (count($hints) !== 3 && ($isLab || count($hints) !== 0))) {
            $errors[] = 'hints: Deskriptor wajib memiliki tepat 3 tingkat petunjuk (hint).';
        } elseif (count($hints) === 3) {
            $expected = [
                0 => ['level' => 1, 'tier' => 'konsep'],
                1 => ['level' => 2, 'tier' => 'arah'],
                2 => ['level' => 3, 'tier' => 'langkah'],
            ];
            foreach ($expected as $idx => $exp) {
                $item = $hints[$idx] ?? null;
                $lvl = is_array($item) && isset($item['level']) ? (int) $item['level'] : 0;
                $tier = is_array($item) && isset($item['tier']) && is_string($item['tier']) ? trim($item['tier']) : '';
                $text = is_array($item) && isset($item['text']) && is_string($item['text']) ? trim($item['text']) : '';

                if ($lvl !== $exp['level'] || $tier !== $exp['tier'] || strlen($text) < 15) {
                    $errors[] = "hints.{$idx}: Petunjuk ke-".($idx + 1)." wajib memiliki level={$exp['level']}, tier='{$exp['tier']}', dan teks minimal 15 karakter.";
                }
            }
        }

        if ($isLab) {
            // Solusi referensi
            $refSol = $parsed['referenceSolution'] ?? null;
            if (! is_array($refSol)) {
                $errors[] = 'referenceSolution: Deskriptor ditolak karena tidak memiliki solusi referensi (referenceSolution).';
            } else {
                $refSummary = isset($refSol['summary']) && is_string($refSol['summary']) ? trim($refSol['summary']) : '';
                $refSteps = $refSol['reproductionSteps'] ?? null;
                $refPatch = isset($refSol['patchSummary']) && is_string($refSol['patchSummary']) ? trim($refSol['patchSummary']) : '';

                if (strlen($refSummary) < 20 || ! is_array($refSteps) || count($refSteps) < 2 || strlen($refPatch) < 15) {
                    $errors[] = 'referenceSolution: Solusi referensi wajib memuat summary (min 20 karakter), minimal 2 reproductionSteps, dan patchSummary.';
                }
            }

            // Analisis Kode & Berkas Uji
            $codeAnalysis = $parsed['codeAnalysis'] ?? null;
            if (
                ! is_array($codeAnalysis) ||
                empty($codeAnalysis['files']) ||
                ! is_array($codeAnalysis['files']) ||
                empty($codeAnalysis['exploitTestPath']) ||
                empty($codeAnalysis['functionalTestPath'])
            ) {
                $errors[] = 'codeAnalysis: Daftar berkas kode, exploitTestPath, dan functionalTestPath wajib diisi.';
            } elseif ($challengeDir !== null && $checkReferencedFiles) {
                foreach ($codeAnalysis['files'] as $fileItem) {
                    $relPath = is_array($fileItem) && isset($fileItem['path']) && is_string($fileItem['path']) ? $fileItem['path'] : '';
                    if ($relPath === '' || str_contains($relPath, '..') || ! is_file($challengeDir.'/'.$relPath)) {
                        $errors[] = "codeAnalysis.files: Berkas kode '{$relPath}' tidak ditemukan.";
                    }
                }
                $expPath = (string) $codeAnalysis['exploitTestPath'];
                if (str_contains($expPath, '..') || ! is_file($challengeDir.'/'.$expPath)) {
                    $errors[] = "codeAnalysis.exploitTestPath: Berkas uji eksploit '{$expPath}' tidak ditemukan.";
                }
                $funcPath = (string) $codeAnalysis['functionalTestPath'];
                if (str_contains($funcPath, '..') || ! is_file($challengeDir.'/'.$funcPath)) {
                    $errors[] = "codeAnalysis.functionalTestPath: Berkas uji fungsional '{$funcPath}' tidak ditemukan.";
                }
            }
        } else {
            // A content challenge has no bilik, so none of the bilik-only blocks may be smuggled in.
            foreach (['image', 'resources', 'flag', 'codeAnalysis', 'referenceSolution'] as $labOnly) {
                if (array_key_exists($labOnly, $parsed)) {
                    $errors[] = "{$labOnly}: Blok ini hanya berlaku untuk tantangan ber-bilik (mode lab).";
                }
            }
        }

        // Blok pedagogis opsional (sebelumnya ChallengeYamlValidator yang terpisah)
        $this->validatePedagogicalBlocks($parsed, $errors);

        if (count($errors) > 0) {
            return [
                'ok' => false,
                'errors' => $errors,
            ];
        }

        return [
            'ok' => true,
            'descriptor' => $parsed,
            'errors' => [],
        ];
    }

    /**
     * Optional Kartu Serangan, animation and tugas blocks, plus a scan so no flag pattern sits in the
     * story or in hints 1 and 2.
     *
     * @param  array<string, mixed>  $parsed
     * @param  list<string>  $errors
     */
    private function validatePedagogicalBlocks(array $parsed, array &$errors): void
    {
        if (isset($parsed['cerita']) && (! is_string($parsed['cerita']) || preg_match(self::FLAG_PATTERN, $parsed['cerita']) === 1)) {
            $errors[] = 'cerita: Cerita harus berupa teks dan tidak boleh memuat pola flag.';
        }

        if (array_key_exists('kartu_serangan', $parsed)) {
            $card = $parsed['kartu_serangan'];
            if (! is_array($card)) {
                $errors[] = 'kartu_serangan: Kartu Serangan harus berupa objek lima slot.';
            } else {
                foreach (['target', 'celah', 'cara_kerja', 'keuntungan', 'pertahanan'] as $slot) {
                    if (! isset($card[$slot]) || (is_string($card[$slot]) && trim($card[$slot]) === '')) {
                        $errors[] = "kartu_serangan: Slot '{$slot}' wajib diisi.";
                    }
                }
            }
        }

        if (array_key_exists('kotakSerang', $parsed)) {
            $kotak = $parsed['kotakSerang'];
            if (! is_array($kotak) || ! is_bool($kotak['tersedia'] ?? false)) {
                $errors[] = 'kotakSerang: Harus berupa objek dengan tersedia bernilai true atau false.';
            } else {
                $tools = $kotak['alatDisarankan'] ?? [];
                if (! is_array($tools) || count($tools) > 10) {
                    $errors[] = 'kotakSerang: alatDisarankan berupa daftar paling banyak 10 alat.';
                } else {
                    foreach ($tools as $tool) {
                        if (! is_string($tool) || preg_match('/^[A-Za-z0-9 ._+-]{2,40}$/', $tool) !== 1) {
                            $errors[] = 'kotakSerang: Nama alat harus teks 2 sampai 40 karakter.';
                            break;
                        }
                    }
                }
            }
        }

        if (array_key_exists('animasi', $parsed)) {
            $anim = $parsed['animasi'];
            $actors = is_array($anim) ? ($anim['pelaku'] ?? null) : null;
            $steps = is_array($anim) ? ($anim['langkah'] ?? null) : null;
            if (! is_array($actors) || count($actors) < 2 || ! is_array($steps) || count($steps) < 3) {
                $errors[] = 'animasi: Animasi memerlukan minimal 2 pelaku dan 3 langkah.';
            } else {
                foreach ($steps as $idx => $step) {
                    if (! is_array($step) || empty($step['dari']) || empty($step['ke']) || empty($step['teks'])) {
                        $errors[] = 'animasi: Langkah ke-'.($idx + 1).' wajib memuat dari, ke, dan teks.';
                    }
                }
            }
        }

        if (array_key_exists('tugas', $parsed)) {
            $tasks = $parsed['tugas'];
            if (! is_array($tasks) || $tasks === []) {
                $errors[] = 'tugas: Daftar tugas tidak boleh kosong bila dicantumkan.';

                return;
            }
            foreach ($tasks as $idx => $task) {
                $n = $idx + 1;
                $taskId = is_array($task) && isset($task['id']) && is_string($task['id']) ? trim($task['id']) : '';
                if ($taskId === '') {
                    $errors[] = "tugas.{$n}: ID tugas wajib diisi.";

                    continue;
                }
                if (! in_array($task['jenis'] ?? null, ['flag', 'angka_acak', 'teks'], true)) {
                    $errors[] = "tugas.{$taskId}: Jenis tugas harus 'flag', 'angka_acak', atau 'teks'.";
                }
                if (! is_int($task['poin'] ?? null) || $task['poin'] <= 0) {
                    $errors[] = "tugas.{$taskId}: Poin dasar harus bilangan bulat lebih dari 0.";
                }
                $taskHints = $task['petunjuk'] ?? [];
                if (! is_array($taskHints) || ! in_array(count($taskHints), [0, 3], true)) {
                    $errors[] = "tugas.{$taskId}: Petunjuk harus kosong atau tepat 3 tingkat.";

                    continue;
                }
                $last = -1;
                foreach ($taskHints as $hIdx => $hint) {
                    $content = is_array($hint) && isset($hint['isi']) && is_string($hint['isi']) ? trim($hint['isi']) : '';
                    $cut = is_array($hint) ? ($hint['potongan'] ?? null) : null;
                    if ($content === '' || ! is_int($cut) || $cut < 0 || $cut > 100 || $cut < $last) {
                        $errors[] = "tugas.{$taskId}: Petunjuk ke-".($hIdx + 1).' wajib berisi teks dan potongan 0 sampai 100 yang menaik.';

                        continue;
                    }
                    $last = $cut;
                    if ($hIdx < 2 && preg_match(self::FLAG_PATTERN, $content) === 1) {
                        $errors[] = "tugas.{$taskId}: Pola flag terdeteksi pada Petunjuk ".($hIdx + 1).'.';
                    }
                }
            }
        }
    }

    /**
     * @return list<array{descriptor: array<string, mixed>, filePath: string, sha256Hash: string}>
     */
    public function loadAllDescriptors(?string $customRootDir = null): array
    {
        $rootDir = $customRootDir ?? $this->getChallengesRootDir();
        if (! is_dir($rootDir)) {
            throw new RuntimeException("Direktori tantangan tidak ditemukan: {$rootDir}");
        }

        $entries = scandir($rootDir);
        if ($entries === false) {
            throw new RuntimeException("Gagal membaca direktori tantangan: {$rootDir}");
        }

        $dirs = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            if (is_dir($rootDir.'/'.$entry)) {
                $dirs[] = $entry;
            }
        }
        sort($dirs);

        $loaded = [];
        foreach ($dirs as $dirName) {
            $challengeDir = $rootDir.'/'.$dirName;
            $yamlPath = $challengeDir.'/challenge.yaml';
            if (! is_file($yamlPath)) {
                throw new RuntimeException("Berkas challenge.yaml tidak ditemukan di dalam folder '{$dirName}'.");
            }

            $rawYaml = (string) file_get_contents($yamlPath);
            $validation = $this->validateDescriptorYaml($rawYaml, $challengeDir, true);
            if (! $validation['ok'] || ! isset($validation['descriptor'], $validation['sha256Hash'])) {
                throw new RuntimeException(
                    "Deskriptor tantangan '{$dirName}/challenge.yaml' tidak valid:\n- ".implode("\n- ", $validation['errors'])
                );
            }

            if ((string) $validation['descriptor']['id'] !== $dirName) {
                throw new RuntimeException(
                    "ID deskriptor '{$validation['descriptor']['id']}' harus sama dengan nama foldernya ('{$dirName}')."
                );
            }

            $loaded[] = [
                'descriptor' => $validation['descriptor'],
                'filePath' => "challenges/{$dirName}/challenge.yaml",
                'sha256Hash' => $validation['sha256Hash'],
            ];
        }

        return $loaded;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDescriptorById(string $challengeId, ?string $customRootDir = null): array
    {
        $cleanId = trim($challengeId);
        if (preg_match('/^[a-z0-9-]{3,64}$/', $cleanId) !== 1) {
            throw new AppErrorException(404, 'CHALLENGE_NOT_FOUND', 'Tantangan yang diminta tidak ditemukan.');
        }

        $rootDir = $customRootDir ?? $this->getChallengesRootDir();
        $challengeDir = $rootDir.'/'.$cleanId;
        $yamlPath = $challengeDir.'/challenge.yaml';

        if (! is_file($yamlPath)) {
            // Not a repository challenge: the only other source is a published admin challenge.
            return $this->getDatabaseDescriptor($cleanId);
        }

        $rawYaml = (string) file_get_contents($yamlPath);
        $validation = $this->validateDescriptorYaml($rawYaml, $challengeDir, true);
        if (! $validation['ok'] || ! isset($validation['descriptor'])) {
            throw new AppErrorException(500, 'INVALID_DESCRIPTOR', 'Deskriptor tantangan rusak dan tidak dapat dimuat.');
        }

        return $validation['descriptor'];
    }

    /**
     * Reads the descriptor of an admin-created challenge. Only published challenges are visible, and
     * the stored hash must match the stored content, so a row edited behind the app's back is refused.
     *
     * @return array<string, mixed>
     */
    private function getDatabaseDescriptor(string $challengeId): array
    {
        $row = DB::table('challenges')
            ->where('id', $challengeId)
            ->where('status', 'published')
            ->whereNotNull('descriptor_json')
            ->first(['descriptor_json', 'descriptor_hash']);

        if ($row === null) {
            throw new AppErrorException(404, 'CHALLENGE_NOT_FOUND', 'Tantangan yang diminta tidak ditemukan.');
        }

        $json = (string) $row->descriptor_json;
        $decoded = json_decode($json, true);
        if (! hash_equals((string) $row->descriptor_hash, hash('sha256', $json)) || ! is_array($decoded)) {
            throw new AppErrorException(500, 'INVALID_DESCRIPTOR', 'Deskriptor tantangan rusak dan tidak dapat dimuat.');
        }

        $validation = $this->validateDescriptor($decoded, null, false);
        if (! $validation['ok'] || ! isset($validation['descriptor']) || (string) $validation['descriptor']['id'] !== $challengeId) {
            throw new AppErrorException(500, 'INVALID_DESCRIPTOR', 'Deskriptor tantangan rusak dan tidak dapat dimuat.');
        }

        return $validation['descriptor'];
    }

    /**
     * Whether a student's patch can actually be verified. The runner reads the two test specs as JSON, so
     * a descriptor whose specs are not .json files (a placeholder .txt) can never produce a verdict, and
     * the sandbox only runs PHP code. Such a challenge has no Perbaiki step.
     *
     * @param  array<string, mixed>  $descriptor
     */
    public function hasVerifiablePatch(array $descriptor): bool
    {
        if (($descriptor['mode'] ?? 'lab') !== 'lab' || empty($descriptor['codeAnalysis']['files'])) {
            return false;
        }

        foreach (['exploitTestPath', 'functionalTestPath'] as $key) {
            if (! str_ends_with(strtolower((string) ($descriptor['codeAnalysis'][$key] ?? '')), '.json')) {
                return false;
            }
        }

        return true;
    }

    /**
     * True when a folder in challenges/ owns this id (an admin challenge may never reuse it).
     */
    public function isRepositoryChallengeId(string $challengeId): bool
    {
        return preg_match('/^[a-z0-9-]{3,64}$/', $challengeId) === 1
            && is_file($this->getChallengesRootDir().'/'.$challengeId.'/challenge.yaml');
    }

    /**
     * Maps free text such as "A03:2021-Injection" to the canonical OWASP 2021 name, or null.
     */
    public function canonicalOwaspCategory(string $input): ?string
    {
        $trimmed = trim($input);
        if (in_array($trimmed, self::OWASP_2021_CATEGORIES, true)) {
            return $trimmed;
        }
        if (preg_match('/^(A(?:0[1-9]|10)):2021\b/i', $trimmed, $m) === 1) {
            $prefix = strtoupper($m[1]).':2021';
            foreach (self::OWASP_2021_CATEGORIES as $category) {
                if (str_starts_with($category, $prefix)) {
                    return $category;
                }
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function syncDescriptorsToDatabase(?string $correlationId = null): array
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        $loaded = $this->loadAllDescriptors();
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        $syncedIds = [];

        foreach ($loaded as $item) {
            $d = $item['descriptor'];
            $id = (string) $d['id'];
            $skillLevel = (string) $d['skillLevel'];
            $basePoints = $this->getBasePointsForSkillLevel($skillLevel);

            DB::statement(
                "INSERT INTO challenges (
                    id, version, title, summary, owasp_category, skill_level,
                    descriptor_path, descriptor_hash, status, base_points,
                    correlation_id, created_at, updated_at
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'published', ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    version = VALUES(version),
                    title = VALUES(title),
                    summary = VALUES(summary),
                    owasp_category = VALUES(owasp_category),
                    skill_level = VALUES(skill_level),
                    descriptor_path = VALUES(descriptor_path),
                    descriptor_hash = VALUES(descriptor_hash),
                    descriptor_json = NULL,
                    base_points = VALUES(base_points),
                    updated_at = VALUES(updated_at)",
                [
                    $id,
                    (string) $d['version'],
                    (string) $d['title'],
                    (string) $d['summary'],
                    (string) $d['owaspCategory'],
                    $skillLevel,
                    $item['filePath'],
                    $item['sha256Hash'],
                    $basePoints,
                    $corrId,
                    $nowStr,
                    $nowStr,
                ]
            );

            $syncedIds[] = $id;
        }

        return $syncedIds;
    }

    /**
     * Kotak Serang offer of a challenge (KEPUTUSAN butir 30): whether a desktop may be started and
     * which tools the Lab screen suggests. Admin challenges never offer one.
     *
     * @param  array<string, mixed>  $descriptor
     * @return array{tersedia: bool, alat: list<string>}
     */
    public function kotakOffer(array $descriptor): array
    {
        $kotak = $descriptor['kotakSerang'] ?? null;
        if (! config('kotak.aktif') || ! is_array($kotak) || ($kotak['tersedia'] ?? false) !== true || ($descriptor['mode'] ?? 'lab') !== 'lab') {
            return ['tersedia' => false, 'alat' => []];
        }
        $tools = array_values(array_filter((array) ($kotak['alatDisarankan'] ?? []), 'is_string'));

        return ['tersedia' => true, 'alat' => array_slice($tools, 0, 10)];
    }
}
