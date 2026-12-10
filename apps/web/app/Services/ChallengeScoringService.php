<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Concerns\LogsLearningEvents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChallengeScoringService
{
    use LogsLearningEvents;

    public function __construct(
        private readonly ChallengeDescriptorService $descriptors,
        private readonly CryptoService $crypto,
        private readonly SecurityLogService $securityLog,
        private readonly OrchestratorClient $orchestratorClient,
        private readonly RateLimitService $rateLimit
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

    public function getHintDeductionRatio(int $highestHintLevel): float
    {
        return match ($highestHintLevel) {
            1 => (float) $this->getEnvVar('SCORE_HINT_DEDUCTION_L1', '0.10'),
            2 => (float) $this->getEnvVar('SCORE_HINT_DEDUCTION_L2', '0.25'),
            3 => (float) $this->getEnvVar('SCORE_HINT_DEDUCTION_L3', '0.40'),
            default => (float) $this->getEnvVar('SCORE_HINT_DEDUCTION_L0', '0'),
        };
    }

    public function getCodeAnalysisRatio(): float
    {
        return (float) $this->getEnvVar('SCORE_CODE_ANALYSIS_RATIO', '0.50');
    }

    /**
     * Rumus skor di server: S = P * (1 - d_hint) + A
     *
     * @return array{
     *   basePoints: int,
     *   highestHintLevel: int,
     *   hintDeductionRatio: float,
     *   codeAnalysisPoints: int,
     *   finalScore: int
     * }
     */
    public function calculateScore(int $basePoints, int $highestHintLevel, bool $codeAnalysisPassed = false): array
    {
        $clampedLevel = max(0, min(3, $highestHintLevel));
        $dHint = $this->getHintDeductionRatio($clampedLevel);
        $codeAnalysisPoints = $codeAnalysisPassed
            ? (int) round($basePoints * $this->getCodeAnalysisRatio())
            : 0;
        $flagPoints = (int) round($basePoints * (1.0 - $dHint));
        $finalScore = max(0, $flagPoints + $codeAnalysisPoints);

        return [
            'basePoints' => $basePoints,
            'highestHintLevel' => $clampedLevel,
            'hintDeductionRatio' => $dHint,
            'codeAnalysisPoints' => $codeAnalysisPoints,
            'finalScore' => $finalScore,
        ];
    }

    private function ensureChallengesSynced(): void
    {
        $count = DB::table('challenges')->count();
        if ($count === 0) {
            $this->descriptors->syncDescriptorsToDatabase();
        }
    }

    public function listAllDescriptors(): array
    {
        $this->ensureChallengesSynced();
        $items = $this->descriptors->loadAllDescriptors();

        return array_map(static fn (array $item): array => $item['descriptor'], $items);
    }

    /**
     * How many distinct students tried, and how many solved, the shared challenges of one category and level.
     * Null when nobody has tried any. Used to ground the scenario recommendation in measured data.
     *
     * @return array{attempted: int, solved: int}|null
     */
    public function solveRateFor(string $category, string $level): ?array
    {
        $where = "c.owasp_category = ? AND c.skill_level = ? AND c.lecturer_id IS NULL AND c.status IN ('published', 'archived')";
        $attempted = (int) (DB::selectOne(
            "SELECT COUNT(DISTINCT t.user_id) AS n FROM (
                SELECT tp.user_id FROM task_progress tp JOIN challenges c ON c.id = tp.challenge_id WHERE $where
                UNION
                SELECT li.user_id FROM lab_instances li JOIN challenges c ON c.id = li.challenge_id WHERE $where
            ) t",
            [$category, $level, $category, $level]
        )->n ?? 0);
        if ($attempted === 0) {
            return null;
        }

        $solved = (int) (DB::selectOne(
            "SELECT COUNT(DISTINCT us.user_id) AS n FROM user_scores us JOIN challenges c ON c.id = us.challenge_id WHERE $where",
            [$category, $level]
        )->n ?? 0);

        return ['attempted' => $attempted, 'solved' => min($solved, $attempted)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPublishedChallengesForUser(string $userId): array
    {
        $this->ensureChallengesSynced();
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');

        $visible = app(ChallengeAccess::class)->visibleTo($userId)->pluck('challenges.id')->flip();

        $rows = DB::select(
            "SELECT
                c.id,
                c.lecturer_id,
                c.version,
                c.title,
                c.summary,
                c.owasp_category,
                c.skill_level,
                c.base_points,
                us.final_score,
                us.highest_hint_level,
                us.solved_at,
                (
                    SELECT COUNT(*) FROM hint_unlocks hu
                    WHERE hu.user_id = ? AND hu.challenge_id = c.id
                ) AS unlocked_hints_count,
                (
                    SELECT li.expires_at FROM lab_instances li
                    WHERE li.user_id = ? AND li.challenge_id = c.id
                      AND li.state = 'running' AND li.expires_at > ?
                    ORDER BY li.created_at DESC
                    LIMIT 1
                ) AS active_instance_expires_at
             FROM challenges c
             LEFT JOIN user_scores us ON us.challenge_id = c.id AND us.user_id = ?
             WHERE c.status = 'published'
             ORDER BY c.id ASC",
            [$userId, $userId, $nowStr, $userId]
        );

        $now = CarbonImmutable::now('UTC');
        $result = [];

        foreach ($rows as $row) {
            if (! $visible->has((string) $row->id)) {
                continue;
            }
            $expiresAtRaw = $row->active_instance_expires_at !== null ? (string) $row->active_instance_expires_at : null;
            $remainingMinutes = null;
            if ($expiresAtRaw !== null) {
                $exp = CarbonImmutable::parse($expiresAtRaw, 'UTC');
                $remainingMinutes = max(1, (int) ceil($now->diffInSeconds($exp, false) / 60));
            }

            $result[] = [
                'id' => (string) $row->id,
                'classQuiz' => $row->lecturer_id !== null,
                'version' => (string) $row->version,
                'title' => (string) $row->title,
                'summary' => (string) $row->summary,
                'owaspCategory' => (string) $row->owasp_category,
                'skillLevel' => (string) $row->skill_level,
                'basePoints' => (int) $row->base_points,
                'solved' => $row->solved_at !== null,
                'finalScore' => $row->final_score !== null ? (int) $row->final_score : null,
                'solvedAt' => $row->solved_at !== null ? (string) $row->solved_at : null,
                'unlockedHintsCount' => (int) $row->unlocked_hints_count,
                'hasActiveInstance' => $expiresAtRaw !== null,
                'remainingMinutes' => $remainingMinutes,
            ];
        }

        return $result;
    }

    /**
     * Memuat detail satu tantangan untuk pengguna tanpa pernah mengirim teks hint
     * yang belum dibuka ataupun solusi referensi.
     *
     * @return array<string, mixed>
     */
    public function getChallengeDetailForUser(string $userId, string $challengeId): array
    {
        $this->ensureChallengesSynced();
        $descriptor = $this->descriptors->getDescriptorById($challengeId);

        $challengeRow = DB::table('challenges')->where('id', $challengeId)->first();
        $basePoints = $challengeRow !== null
            ? (int) $challengeRow->base_points
            : $this->descriptors->getBasePointsForSkillLevel((string) $descriptor['skillLevel']);

        // Ambil hint yang sudah dibuka oleh pengguna ini
        $unlockedRows = DB::select(
            'SELECT hint_level, unlocked_at
             FROM hint_unlocks
             WHERE user_id = ? AND challenge_id = ?
             ORDER BY hint_level ASC',
            [$userId, $challengeId]
        );
        $unlockedMap = [];
        $highestUnlocked = 0;
        foreach ($unlockedRows as $uRow) {
            $lvl = (int) $uRow->hint_level;
            $unlockedMap[$lvl] = (string) $uRow->unlocked_at;
            if ($lvl > $highestUnlocked) {
                $highestUnlocked = $lvl;
            }
        }

        // Susun daftar hint bertingkat: teks HANYA disertakan jika tingkat tersebut sudah dibuka
        $sanitizedHints = [];
        foreach ((array) ($descriptor['hints'] ?? []) as $hintDef) {
            $lvl = (int) $hintDef['level'];
            $tier = (string) $hintDef['tier'];
            $isUnlocked = array_key_exists($lvl, $unlockedMap);
            $canUnlock = $lvl === 1 || array_key_exists($lvl - 1, $unlockedMap);

            $sanitizedHints[] = [
                'level' => $lvl,
                'tier' => $tier,
                'unlocked' => $isUnlocked,
                'canUnlock' => ! $isUnlocked && $canUnlock,
                'deductionPercent' => (int) round($this->getHintDeductionRatio($lvl) * 100),
                'unlockedAt' => $unlockedMap[$lvl] ?? null,
                // Prinsip keamanan: jangan pernah mengirim teks hint yang belum dibuka ke klien
                'text' => $isUnlocked ? (string) $hintDef['text'] : null,
            ];
        }

        // Ambil bilik stub aktif milik pengguna (jika ada)
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        $instanceRows = DB::select(
            "SELECT id, state, node_id, fake_address, expires_at, created_at
             FROM lab_instances
             WHERE user_id = ? AND challenge_id = ? AND state = 'running' AND expires_at > ?
             ORDER BY created_at DESC
             LIMIT 1",
            [$userId, $challengeId, $nowStr]
        );
        $activeInstanceRow = $instanceRows[0] ?? null;
        $activeInstance = null;

        if ($activeInstanceRow !== null) {
            $instanceId = (string) $activeInstanceRow->id;
            $exp = CarbonImmutable::parse((string) $activeInstanceRow->expires_at, 'UTC');
            $remainingMinutes = max(1, (int) ceil(CarbonImmutable::now('UTC')->diffInSeconds($exp, false) / 60));

            $activeInstance = [
                'id' => $instanceId,
                'state' => (string) $activeInstanceRow->state,
                'fakeAddress' => (string) $activeInstanceRow->fake_address,
                'expiresAt' => $exp->toIso8601String(),
                'remainingMinutes' => $remainingMinutes,
            ];
        }

        // Ambil skor pengguna pada tantangan ini (jika sudah selesai)
        $scoreRow = DB::table('user_scores')
            ->where('user_id', $userId)
            ->where('challenge_id', $challengeId)
            ->first();

        $userScore = null;
        if ($scoreRow !== null) {
            $userScore = [
                'basePoints' => (int) $scoreRow->base_points,
                'highestHintLevel' => (int) $scoreRow->highest_hint_level,
                'hintDeductionRatio' => (float) $scoreRow->hint_deduction_ratio,
                'codeAnalysisPoints' => (int) $scoreRow->code_analysis_points,
                'finalScore' => (int) $scoreRow->final_score,
                'solvedAt' => (string) $scoreRow->solved_at,
            ];
        }

        $projectedScore = $this->calculateScore($basePoints, $highestUnlocked, false);

        // Ambil riwayat analisis kode / patch terakhir pengguna
        $latestPatchRow = DB::table('challenge_patches')
            ->where('user_id', $userId)
            ->where('challenge_id', $challengeId)
            ->orderBy('created_at', 'desc')
            ->first();

        $latestPatch = null;
        if ($latestPatchRow !== null) {
            $latestPatch = [
                'id' => (string) $latestPatchRow->id,
                'submissionType' => (string) $latestPatchRow->submission_type,
                'targetFile' => (string) $latestPatchRow->target_file,
                'vulnerableLine' => $latestPatchRow->vulnerable_line !== null ? (int) $latestPatchRow->vulnerable_line : null,
                'explanation' => (string) ($latestPatchRow->explanation ?? ''),
                'patchDiff' => (string) ($latestPatchRow->patch_diff ?? ''),
                'exploitPassed' => (bool) $latestPatchRow->exploit_passed,
                'functionalPassed' => (bool) $latestPatchRow->functional_passed,
                'status' => (string) $latestPatchRow->status,
                'feedback' => (string) ($latestPatchRow->feedback ?? ''),
                'createdAt' => (string) $latestPatchRow->created_at,
            ];
        }

        $hasCodeAnalysis = ! empty($descriptor['codeAnalysis']);
        $analysisFiles = [];
        if ($hasCodeAnalysis) {
            $filesRes = $this->orchestratorClient->getAnalysisFiles($challengeId, null);
            if (! empty($filesRes['files']) && is_array($filesRes['files'])) {
                $analysisFiles = $this->sanitizeAnalysisFiles($filesRes['files']);
            }
        }

        return [
            'id' => (string) $descriptor['id'],
            'version' => (string) $descriptor['version'],
            'title' => (string) $descriptor['title'],
            'summary' => (string) $descriptor['summary'],
            'description' => (string) $descriptor['description'],
            'owaspCategory' => (string) $descriptor['owaspCategory'],
            'skillLevel' => (string) $descriptor['skillLevel'],
            'basePoints' => $basePoints,
            'learningObjectives' => (array) ($descriptor['learningObjectives'] ?? []),
            'prerequisites' => (array) ($descriptor['prerequisites'] ?? []),
            'resources' => (array) ($descriptor['resources'] ?? []),
            'hasBilik' => ($descriptor['mode'] ?? 'lab') === 'lab',
            'hints' => $sanitizedHints,
            'highestHintLevel' => $highestUnlocked,
            'projectedScore' => $projectedScore['finalScore'],
            'activeInstance' => $activeInstance,
            'userScore' => $userScore,
            'hasCodeAnalysis' => $hasCodeAnalysis,
            'hasFlagSolved' => $userScore !== null && ! empty($userScore['solvedAt']),
            'latestPatch' => $latestPatch,
            'analysisFiles' => $analysisFiles,
        ];
    }

    /**
     * Hanya path, language, dan content yang boleh sampai ke peserta. Kunci jawaban
     * (vulnerableLines) dan anotasi jawaban di dalam komentar kode dibuang di server.
     * Baris anotasi dikosongkan, bukan dihapus, agar nomor baris yang dilihat peserta
     * tetap sama dengan yang diverifikasi orchestrator.
     *
     * @param  array<int, mixed>  $files
     * @return list<array{path: string, language: string, content: string}>
     */
    private function sanitizeAnalysisFiles(array $files): array
    {
        $clean = [];
        foreach ($files as $file) {
            if (! is_array($file)) {
                continue;
            }
            $lines = preg_split('/\R/', (string) ($file['content'] ?? '')) ?: [];
            $lines = array_map(
                static fn (string $line): string => preg_match('/\bBaris\s+\d+(\s*-\s*\d+)?\s*:/i', $line) === 1 ? '' : $line,
                $lines
            );
            $clean[] = [
                'path' => (string) ($file['path'] ?? ''),
                'language' => (string) ($file['language'] ?? 'text'),
                'content' => implode("\n", $lines),
            ];
        }

        return $clean;
    }

    /**
     * Membuka bilik via layanan Orchestrator terpisah.
     * Hanya hash SHA-256 dari flag yang disimpan di basis data platform.
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function spawnInstance(array $ctx, string $challengeId, ?string $correlationId = null, bool $kotak = false): array
    {
        $this->ensureChallengesSynced();
        $descriptor = $this->descriptors->getDescriptorById($challengeId);
        if (($descriptor['mode'] ?? 'lab') !== 'lab') {
            throw new AppErrorException(422, 'CHALLENGE_HAS_NO_BILIK', 'Tantangan ini tidak memakai bilik, jadi tidak ada yang perlu dibuka.');
        }
        if ($kotak && ! $this->descriptors->kotakOffer($descriptor)['tersedia']) {
            throw new AppErrorException(422, 'KOTAK_TIDAK_TERSEDIA', 'Kotak Serang tidak ditawarkan untuk tantangan ini.');
        }
        $userId = (string) $ctx['user']['id'];
        $corrId = $this->securityLog->ensureCorrelationId($correlationId ?? ($ctx['correlationId'] ?? null));
        $now = CarbonImmutable::now('UTC');
        $nowStr = $now->format('Y-m-d H:i:s.v');

        // Periksa idempoten: jika bilik aktif sudah ada, kembalikan langsung tanpa spawn ulang
        $activeRow = DB::selectOne(
            "SELECT id, fake_address, flag_hash, expires_at, kotak FROM lab_instances 
             WHERE user_id = ? AND challenge_id = ? AND state = 'running' AND expires_at > ?
             ORDER BY created_at DESC LIMIT 1",
            [$userId, $challengeId, $nowStr]
        );

        if ($activeRow !== null) {
            $exp = CarbonImmutable::parse((string) $activeRow->expires_at, 'UTC');
            $remainingMinutes = max(1, (int) ceil($now->diffInSeconds($exp, false) / 60));

            return [
                'id' => (string) $activeRow->id,
                'challengeId' => $challengeId,
                'state' => 'running',
                'fakeAddress' => (string) $activeRow->fake_address,
                'labUrl' => (string) $activeRow->fake_address,
                'expiresAt' => $exp->toISOString(),
                'remainingMinutes' => $remainingMinutes,
                'estimatedSpawnSeconds' => 0,
                'kotak' => (bool) $activeRow->kotak,
            ];
        }

        // Panggil layanan orchestrator
        try {
            $orchRes = $this->orchestratorClient->spawn($challengeId, $userId, $corrId, $kotak);
        } catch (AppErrorException $e) {
            if (str_starts_with($e->errorCode, 'KOTAK_')) {
                $this->logLearningEvent($userId, 'kotak_ditolak', $challengeId, ['alasan' => strtolower(substr($e->errorCode, 6))], $corrId);
            }
            throw $e;
        }
        // The desktop only counts as started when the orchestrator really made one.
        $kotakStarted = $kotak && ! empty($orchRes['instance']['kotakContainerId']);
        $instData = $orchRes['instance'];
        $instanceId = (string) $instData['id'];
        $flagHash = (string) ($instData['flagHash'] ?? $instData['flag_hash'] ?? '');
        $expiresAtStr = (string) ($instData['expiresAt'] ?? $instData['expires_at'] ?? $now->addMinutes(60)->toISOString());
        $labUrl = (string) ($orchRes['labUrl'] ?? $orchRes['lab_url'] ?? '');
        $remainingMinutes = (int) ($orchRes['remainingMinutes'] ?? 60);
        $estimatedSpawn = (int) ($orchRes['estimatedSpawnSeconds'] ?? 4);

        // Selaraskan ke tabel lab_instances di platform (hanya menyimpan flag_hash)
        $existing = DB::table('lab_instances')->where('id', $instanceId)->first();
        if ($existing === null) {
            DB::table('lab_instances')->insert([
                'id' => $instanceId,
                'user_id' => $userId,
                'challenge_id' => $challengeId,
                'state' => 'running',
                'node_id' => 'lab-node-1',
                'fake_address' => $labUrl,
                'flag_hash' => $flagHash,
                'kotak' => $kotakStarted ? 1 : 0,
                'expires_at' => CarbonImmutable::parse($expiresAtStr)->format('Y-m-d H:i:s.v'),
                'correlation_id' => $corrId,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);
            $this->logLearningEvent($userId, 'bilik_mulai', $challengeId, ['ttl_minutes' => $remainingMinutes], $corrId);
            if ($kotakStarted) {
                $this->logLearningEvent($userId, 'kotak_mulai', $challengeId, ['detik_siap' => $estimatedSpawn], $corrId);
            }
        } else {
            DB::table('lab_instances')->where('id', $instanceId)->update([
                'state' => 'running',
                'fake_address' => $labUrl,
                'expires_at' => CarbonImmutable::parse($expiresAtStr)->format('Y-m-d H:i:s.v'),
                'updated_at' => $nowStr,
            ]);
        }

        return [
            'id' => $instanceId,
            'challengeId' => $challengeId,
            'state' => 'running',
            'fakeAddress' => $labUrl,
            'labUrl' => $labUrl,
            'expiresAt' => $expiresAtStr,
            'remainingMinutes' => $remainingMinutes,
            'estimatedSpawnSeconds' => $estimatedSpawn,
            'kotak' => $kotakStarted,
        ];
    }

    /**
     * Short-lived link to the student's own Kotak Serang, asked fresh from the orchestrator.
     * Null when the student has no running booth with a desktop.
     *
     * @param  array<string, mixed>  $ctx
     */
    public function kotakLink(array $ctx, string $challengeId, ?string $correlationId = null): ?string
    {
        $userId = (string) $ctx['user']['id'];
        $corrId = $this->securityLog->ensureCorrelationId($correlationId ?? ($ctx['correlationId'] ?? null));
        $row = DB::selectOne(
            "SELECT id FROM lab_instances
             WHERE user_id = ? AND challenge_id = ? AND state = 'running' AND kotak = 1 AND expires_at > ?
             ORDER BY created_at DESC LIMIT 1",
            [$userId, $challengeId, CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v')]
        );
        if ($row === null) {
            return null;
        }

        $status = $this->orchestratorClient->status((string) $row->id, $corrId);
        $url = $status['kotakUrl'] ?? null;
        if (! is_string($url) || preg_match('#^https?://[^\s]+/kotak/[a-f0-9-]{36}/\?ticket=[A-Za-z0-9._%-]+$#', $url) !== 1) {
            return null;
        }
        $this->logLearningEvent($userId, 'kotak_dibuka', $challengeId, [], $corrId);

        return $url;
    }

    /**
     * Alias kompatibilitas ke spawnInstance.
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function spawnStubInstance(array $ctx, string $challengeId, ?string $correlationId = null): array
    {
        return $this->spawnInstance($ctx, $challengeId, $correlationId);
    }

    /**
     * Memperpanjang masa aktif bilik aktif (+30 menit).
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function extendInstance(array $ctx, string $challengeId, ?string $correlationId = null): array
    {
        $userId = (string) $ctx['user']['id'];
        $corrId = $this->securityLog->ensureCorrelationId($correlationId ?? ($ctx['correlationId'] ?? null));
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');

        $activeRow = DB::selectOne(
            "SELECT id FROM lab_instances 
             WHERE user_id = ? AND challenge_id = ? AND state = 'running' AND expires_at > ?
             ORDER BY created_at DESC LIMIT 1",
            [$userId, $challengeId, $nowStr]
        );

        if ($activeRow === null) {
            throw new AppErrorException(404, 'INSTANCE_NOT_FOUND', 'Tidak ada bilik aktif yang dapat diperpanjang.');
        }

        $instanceId = (string) $activeRow->id;
        $res = $this->orchestratorClient->extend($instanceId, $corrId);

        $newExpIso = (string) ($res['newExpiresAt'] ?? $res['new_expires_at'] ?? now()->addMinutes(30)->toISOString());
        $newExpFormatted = CarbonImmutable::parse($newExpIso)->format('Y-m-d H:i:s.v');

        DB::table('lab_instances')->where('id', $instanceId)->update([
            'expires_at' => $newExpFormatted,
            'updated_at' => $nowStr,
        ]);

        return [
            'ok' => true,
            'remainingMinutes' => (int) ($res['remainingMinutes'] ?? 30),
            'newExpiresAt' => $newExpIso,
        ];
    }

    /**
     * Mematikan / me-reset bilik pengguna.
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function killInstance(array $ctx, string $challengeId, string $reason = 'user_requested', ?string $correlationId = null): array
    {
        $userId = (string) $ctx['user']['id'];
        $corrId = $this->securityLog->ensureCorrelationId($correlationId ?? ($ctx['correlationId'] ?? null));
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');

        $activeRow = DB::selectOne(
            "SELECT id, created_at, kotak FROM lab_instances 
             WHERE user_id = ? AND challenge_id = ? AND state = 'running'
             ORDER BY created_at DESC LIMIT 1",
            [$userId, $challengeId]
        );

        if ($activeRow !== null) {
            $instanceId = (string) $activeRow->id;
            try {
                $this->orchestratorClient->kill($instanceId, $reason, $corrId);
            } catch (\Exception) {
                // Abaikan error jaringan bila kontainer sudah mati di node lab
            }

            DB::table('lab_instances')->where('id', $instanceId)->update([
                'state' => 'killed',
                'updated_at' => $nowStr,
            ]);

            $durationSeconds = max(0, (int) CarbonImmutable::parse((string) $activeRow->created_at, 'UTC')->diffInSeconds(CarbonImmutable::now('UTC')));
            $this->logLearningEvent($userId, 'bilik_berhenti', $challengeId, [
                'reason' => $reason,
                'duration_seconds' => $durationSeconds,
            ], $corrId);
            if ((bool) $activeRow->kotak) {
                // The desktop ends with its booth. Idle and expiry stops happen on the lab node and
                // are not reported back to the platform.
                $this->logLearningEvent($userId, 'kotak_berhenti', $challengeId, [
                    'alasan' => 'diakhiri',
                    'duration_seconds' => $durationSeconds,
                ], $corrId);
            }
        }

        return ['ok' => true, 'state' => 'killed'];
    }

    /**
     * Mengambil status terbaru bilik.
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function getInstanceStatus(array $ctx, string $challengeId, ?string $correlationId = null): array
    {
        $userId = (string) $ctx['user']['id'];
        $corrId = $this->securityLog->ensureCorrelationId($correlationId ?? ($ctx['correlationId'] ?? null));
        $now = CarbonImmutable::now('UTC');
        $nowStr = $now->format('Y-m-d H:i:s.v');

        $row = DB::selectOne(
            "SELECT id, state, fake_address, expires_at FROM lab_instances 
             WHERE user_id = ? AND challenge_id = ? AND state = 'running' AND expires_at > ?
             ORDER BY created_at DESC LIMIT 1",
            [$userId, $challengeId, $nowStr]
        );

        if ($row === null) {
            return [
                'ok' => true,
                'active' => false,
                'remainingMinutes' => 0,
                'remainingSeconds' => 0,
            ];
        }

        $exp = CarbonImmutable::parse((string) $row->expires_at, 'UTC');
        $remainingSec = max(0, $now->diffInSeconds($exp, false));
        $remainingMin = max(1, (int) ceil($remainingSec / 60));

        return [
            'ok' => true,
            'active' => true,
            'instanceId' => (string) $row->id,
            'labUrl' => (string) $row->fake_address,
            'remainingMinutes' => $remainingMin,
            'remainingSeconds' => $remainingSec,
        ];
    }

    /**
     * Membuka petunjuk (hint) secara berurutan: Tingkat 1 -> Tingkat 2 -> Tingkat 3.
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function unlockHint(array $ctx, string $challengeId, int $level, ?string $correlationId = null): array
    {
        if (! in_array($level, [1, 2, 3], true)) {
            throw new AppErrorException(400, 'INVALID_HINT_LEVEL', 'Tingkat petunjuk harus bernilai 1, 2, atau 3.');
        }

        $this->ensureChallengesSynced();
        $descriptor = $this->descriptors->getDescriptorById($challengeId);
        $userId = (string) $ctx['user']['id'];
        $corrId = $this->securityLog->ensureCorrelationId($correlationId ?? ($ctx['correlationId'] ?? null));

        $unlockedRows = DB::select(
            'SELECT hint_level FROM hint_unlocks WHERE user_id = ? AND challenge_id = ?',
            [$userId, $challengeId]
        );
        $unlockedLevels = array_map(static fn (object $r): int => (int) $r->hint_level, $unlockedRows);

        if ($level === 2 && ! in_array(1, $unlockedLevels, true)) {
            throw new AppErrorException(
                400,
                'HINT_PREREQUISITE_REQUIRED',
                'Petunjuk Tingkat 2 (Arah) belum dapat dibuka sebelum Petunjuk Tingkat 1 (Konsep) dibuka.'
            );
        }

        if ($level === 3 && (! in_array(1, $unlockedLevels, true) || ! in_array(2, $unlockedLevels, true))) {
            throw new AppErrorException(
                400,
                'HINT_PREREQUISITE_REQUIRED',
                'Petunjuk Tingkat 3 (Langkah) belum dapat dibuka sebelum Petunjuk Tingkat 1 dan Tingkat 2 dibuka.'
            );
        }

        $hintDefFound = null;
        foreach ((array) ($descriptor['hints'] ?? []) as $hintDef) {
            if ((int) $hintDef['level'] === $level) {
                $hintDefFound = ['text' => (string) $hintDef['text'], 'tier' => (string) $hintDef['tier']];
                break;
            }
        }
        if ($hintDefFound === null) {
            throw new AppErrorException(404, 'HINT_NOT_FOUND', 'Tantangan ini tidak memiliki petunjuk pada tingkat tersebut.');
        }

        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        $newlyOpened = DB::transaction(function () use ($userId, $challengeId, $level, $corrId, $nowStr, $unlockedLevels): bool {
            if (! in_array($level, $unlockedLevels, true)) {
                HintQuota::assertCanOpenAnother($userId, $challengeId);
            }

            return DB::affectingStatement(
                'INSERT IGNORE INTO hint_unlocks (id, user_id, challenge_id, hint_level, correlation_id, unlocked_at)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [(string) Str::uuid(), $userId, $challengeId, $level, $corrId, $nowStr]
            ) > 0;
        });

        $hintText = $hintDefFound['text'];
        $hintTier = $hintDefFound['tier'];

        $highestHintLevel = max(array_merge($unlockedLevels, [$level]));
        $challengeRow = DB::table('challenges')->where('id', $challengeId)->first();
        $basePoints = $challengeRow !== null
            ? (int) $challengeRow->base_points
            : $this->descriptors->getBasePointsForSkillLevel((string) $descriptor['skillLevel']);
        $projected = $this->calculateScore($basePoints, $highestHintLevel, false);

        if ($newlyOpened) {
            $before = $this->calculateScore($basePoints, $unlockedLevels === [] ? 0 : max($unlockedLevels), false);
            $this->logLearningEvent($userId, 'petunjuk_dibuka', $challengeId, [
                'level' => $level,
                'deduction_percent' => (int) round($this->getHintDeductionRatio($level) * 100),
                'score_before' => $before['finalScore'],
                'score_after' => $projected['finalScore'],
            ], $corrId);
        }

        return [
            'level' => $level,
            'tier' => $hintTier,
            'text' => $hintText,
            'deductionPercent' => (int) round($this->getHintDeductionRatio($level) * 100),
            'highestHintLevel' => $highestHintLevel,
            'projectedScore' => $projected['finalScore'],
        ];
    }

    /**
     * Memverifikasi kiriman flag dengan batas laju 5 per menit per pengguna per tantangan,
     * penundaan bertahap, perbandingan waktu konstan, dan deteksi flag milik pengguna lain.
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function submitFlag(
        array $ctx,
        string $challengeId,
        string $rawSubmittedFlag,
        ?string $ipHash = null,
        ?string $correlationId = null
    ): array {
        $result = $this->evaluateFlagSubmission($ctx, $challengeId, $rawSubmittedFlag, $ipHash, $correlationId);

        // Every verdict leaves a row in flag_submissions; read the attempt number from it. The flag itself is never recorded.
        $userId = (string) $ctx['user']['id'];
        $last = DB::table('flag_submissions')->where('user_id', $userId)->where('challenge_id', $challengeId)->orderByDesc('created_at')->first();
        $this->logLearningEvent($userId, 'jawaban_dikirim', $challengeId, [
            'verdict' => (string) ($result['verdict'] ?? 'unknown'),
            'attempt' => $last !== null ? (int) $last->attempt_in_window : 1,
        ], $correlationId ?? ($ctx['correlationId'] ?? null));

        return $result;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    private function evaluateFlagSubmission(
        array $ctx,
        string $challengeId,
        string $rawSubmittedFlag,
        ?string $ipHash = null,
        ?string $correlationId = null
    ): array {
        $this->ensureChallengesSynced();
        $descriptor = $this->descriptors->getDescriptorById($challengeId);
        $userId = (string) $ctx['user']['id'];
        $corrId = $this->securityLog->ensureCorrelationId($correlationId ?? ($ctx['correlationId'] ?? null));

        $submittedFlag = trim($rawSubmittedFlag);
        if ($submittedFlag === '' || strlen($submittedFlag) > 160) {
            throw new AppErrorException(400, 'INVALID_FLAG_FORMAT', 'Masukkan nilai flag dengan format KANCIL{...}.');
        }

        $maxPerMinute = max(1, (int) $this->getEnvVar('FLAG_RATE_LIMIT_MAX_PER_MINUTE', '5'));
        $windowSeconds = max(1, (int) $this->getEnvVar('FLAG_RATE_LIMIT_WINDOW_SECONDS', '60'));
        $baseDelayMs = max(0, (int) $this->getEnvVar('FLAG_PROGRESSIVE_DELAY_BASE_MS', '500'));

        $now = CarbonImmutable::now('UTC');
        $nowStr = $now->format('Y-m-d H:i:s.v');
        $windowStartStr = $now->subSeconds($windowSeconds)->format('Y-m-d H:i:s.v');

        // Satu penghitung atomik per pengguna dan tantangan (baris rate_limits dikunci FOR UPDATE di dalam
        // transaksi). Membaca ulang flag_submissions lalu menyisipkan tidak aman: dua kiriman serentak
        // sama-sama melihat jumlah lama dan keduanya lolos.
        $limit = $this->rateLimit->consumeRateLimit([
            'action' => 'flag_submit',
            'subjectKey' => "{$userId}:{$challengeId}",
            'limit' => $maxPerMinute,
            'windowSeconds' => $windowSeconds,
            'correlationId' => $corrId,
            'userId' => $userId,
            'ipHash' => $ipHash,
            'silent' => true, // below, flag_rate_limit_exceeded is recorded with more detail
        ]);
        $attemptsInWindow = max(0, $limit['currentCount'] - 1); // percobaan sebelum yang ini
        $submittedHash = $this->crypto->sha256Hex($submittedFlag);

        if (! $limit['allowed']) {
            $retryAfterSeconds = max(1, (int) $limit['retryAfterSeconds']);
            $delayMs = ($attemptsInWindow - $maxPerMinute + 1) * $baseDelayMs;

            DB::table('flag_submissions')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'challenge_id' => $challengeId,
                'instance_id' => null,
                'submitted_flag_hash' => $submittedHash,
                'verdict' => 'rate_limited',
                'attempt_in_window' => $attemptsInWindow + 1,
                'delay_ms' => $delayMs,
                'ip_hash' => $ipHash,
                'correlation_id' => $corrId,
                'created_at' => $nowStr,
            ]);

            $this->securityLog->recordSecurityEvent([
                'correlationId' => $corrId,
                'eventType' => 'flag_rate_limit_exceeded',
                'source' => 'flag_submission',
                'severity' => 'medium',
                'userId' => $userId,
                'ipHash' => $ipHash,
                'metadata' => [
                    'challengeId' => $challengeId,
                    'attemptsInWindow' => $attemptsInWindow + 1,
                    'maxPerMinute' => $maxPerMinute,
                    'delayMs' => $delayMs,
                ],
            ]);

            return [
                'ok' => false,
                'statusCode' => 429,
                'code' => 'FLAG_RATE_LIMIT_EXCEEDED',
                'verdict' => 'rate_limited',
                'retryAfterSeconds' => $retryAfterSeconds,
                'delayMs' => $delayMs,
                'remainingAttempts' => 0,
                'message' => "Terlalu banyak percobaan pengiriman flag (maksimal {$maxPerMinute} kali per menit). Tunggu {$retryAfterSeconds} detik sebelum mencoba kembali.",
            ];
        }

        $attemptNumber = $attemptsInWindow + 1;
        $progressiveDelayMs = ($attemptNumber - 1) * $baseDelayMs;

        // Ambil bilik aktif pengguna sendiri
        $ownInstanceRows = DB::select(
            "SELECT id, flag_hash
             FROM lab_instances
             WHERE user_id = ? AND challenge_id = ? AND state = 'running' AND expires_at > ?
             ORDER BY created_at DESC
             LIMIT 1",
            [$userId, $challengeId, $nowStr]
        );
        $ownInstance = $ownInstanceRows[0] ?? null;

        // 1. Cek apakah cocok dengan flag bilik pengguna sendiri (waktu konstan)
        if ($ownInstance !== null && $this->crypto->constantTimeEquals((string) $ownInstance->flag_hash, $submittedHash)) {
            DB::table('flag_submissions')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'challenge_id' => $challengeId,
                'instance_id' => (string) $ownInstance->id,
                'submitted_flag_hash' => $submittedHash,
                'verdict' => 'correct',
                'attempt_in_window' => $attemptNumber,
                'delay_ms' => 0,
                'ip_hash' => $ipHash,
                'correlation_id' => $corrId,
                'created_at' => $nowStr,
            ]);

            // Hitung skor sesuai rumus S = P * (1 - d_hint) + A
            $challengeRow = DB::table('challenges')->where('id', $challengeId)->first();
            $basePoints = $challengeRow !== null
                ? (int) $challengeRow->base_points
                : $this->descriptors->getBasePointsForSkillLevel((string) $descriptor['skillLevel']);

            $maxHintRow = DB::selectOne(
                'SELECT COALESCE(MAX(hint_level), 0) AS max_level
                 FROM hint_unlocks
                 WHERE user_id = ? AND challenge_id = ?',
                [$userId, $challengeId]
            );
            $highestHintLevel = (int) ($maxHintRow->max_level ?? 0);
            $scoreCalc = $this->calculateScore($basePoints, $highestHintLevel, false);

            // Simpan skor jika belum pernah diselesaikan sebelumnya
            $existingScore = DB::table('user_scores')
                ->where('user_id', $userId)
                ->where('challenge_id', $challengeId)
                ->first();

            if ($existingScore === null) {
                DB::table('user_scores')->insert([
                    'id' => (string) Str::uuid(),
                    'user_id' => $userId,
                    'challenge_id' => $challengeId,
                    'base_points' => $scoreCalc['basePoints'],
                    'highest_hint_level' => $scoreCalc['highestHintLevel'],
                    'hint_deduction_ratio' => $scoreCalc['hintDeductionRatio'],
                    'code_analysis_points' => $scoreCalc['codeAnalysisPoints'],
                    'final_score' => $scoreCalc['finalScore'],
                    'solved_at' => $nowStr,
                    'correlation_id' => $corrId,
                    'updated_at' => $nowStr,
                ]);
            } else {
                $scoreCalc = [
                    'basePoints' => (int) $existingScore->base_points,
                    'highestHintLevel' => (int) $existingScore->highest_hint_level,
                    'hintDeductionRatio' => (float) $existingScore->hint_deduction_ratio,
                    'codeAnalysisPoints' => (int) $existingScore->code_analysis_points,
                    'finalScore' => (int) $existingScore->final_score,
                ];
            }

            // Berikan lencana penyelesaian tantangan
            $badgeCode = 'tuntas-'.$challengeId;
            $badgeName = 'Tuntas: '.(string) $descriptor['title'];
            DB::statement(
                'INSERT IGNORE INTO user_badges (id, user_id, badge_code, badge_name, challenge_id, correlation_id, awarded_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [(string) Str::uuid(), $userId, $badgeCode, $badgeName, $challengeId, $corrId, $nowStr]
            );

            return [
                'ok' => true,
                'statusCode' => 200,
                'verdict' => 'correct',
                'delayMs' => 0,
                'remainingAttempts' => max(0, $maxPerMinute - $attemptNumber),
                'score' => $scoreCalc,
                'badge' => [
                    'code' => $badgeCode,
                    'name' => $badgeName,
                ],
                'message' => "Flag benar. Tantangan diselesaikan dengan skor {$scoreCalc['finalScore']} poin.",
            ];
        }

        // 2. Cek apakah flag yang dikirim adalah milik pengguna lain (anti-curang berbagi flag)
        // Pencarian berfilter lewat indeks flag_hash: tidak memindai semua bilik tantangan ini.
        $otherInstances = DB::select(
            'SELECT id, user_id, flag_hash
             FROM lab_instances
             WHERE flag_hash = ? AND challenge_id = ? AND user_id <> ?
             LIMIT 1',
            [$submittedHash, $challengeId, $userId]
        );

        foreach ($otherInstances as $other) {
            if ($this->crypto->constantTimeEquals((string) $other->flag_hash, $submittedHash)) {
                DB::table('flag_submissions')->insert([
                    'id' => (string) Str::uuid(),
                    'user_id' => $userId,
                    'challenge_id' => $challengeId,
                    'instance_id' => $ownInstance !== null ? (string) $ownInstance->id : null,
                    'submitted_flag_hash' => $submittedHash,
                    'verdict' => 'foreign_flag',
                    'attempt_in_window' => $attemptNumber,
                    'delay_ms' => $progressiveDelayMs,
                    'ip_hash' => $ipHash,
                    'correlation_id' => $corrId,
                    'created_at' => $nowStr,
                ]);

                $this->securityLog->recordSecurityEvent([
                    'correlationId' => $corrId,
                    'eventType' => 'foreign_flag_submission',
                    'source' => 'flag_submission',
                    'severity' => 'high',
                    'userId' => $userId,
                    'ipHash' => $ipHash,
                    'metadata' => [
                        'challengeId' => $challengeId,
                        'flagOwnerUserId' => (string) $other->user_id,
                        'foreignInstanceId' => (string) $other->id,
                    ],
                ]);

                $remaining = max(0, $maxPerMinute - $attemptNumber);

                return [
                    'ok' => false,
                    'statusCode' => 403,
                    'code' => 'FOREIGN_FLAG_REJECTED',
                    'verdict' => 'foreign_flag',
                    'delayMs' => $progressiveDelayMs,
                    'remainingAttempts' => $remaining,
                    'message' => "Flag ditolak karena berasal dari bilik pengguna lain. Sisa {$remaining} percobaan dalam menit ini.",
                ];
            }
        }

        // 3. Flag salah biasa
        DB::table('flag_submissions')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'challenge_id' => $challengeId,
            'instance_id' => $ownInstance !== null ? (string) $ownInstance->id : null,
            'submitted_flag_hash' => $submittedHash,
            'verdict' => 'incorrect',
            'attempt_in_window' => $attemptNumber,
            'delay_ms' => $progressiveDelayMs,
            'ip_hash' => $ipHash,
            'correlation_id' => $corrId,
            'created_at' => $nowStr,
        ]);

        $remaining = max(0, $maxPerMinute - $attemptNumber);

        return [
            'ok' => false,
            'statusCode' => 400,
            'code' => 'FLAG_INCORRECT',
            'verdict' => 'incorrect',
            'delayMs' => $progressiveDelayMs,
            'remainingAttempts' => $remaining,
            'message' => "Flag salah. Sisa {$remaining} percobaan dalam menit ini.",
        ];
    }

    /**
     * Mengambil berkas kode tantangan yang diizinkan untuk analisis mahasiswa.
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function getAnalysisFiles(array $ctx, string $challengeId, ?string $correlationId = null): array
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        $descriptor = $this->descriptors->getDescriptorById($challengeId);
        if ($descriptor === null) {
            throw new AppErrorException(404, 'CHALLENGE_NOT_FOUND', 'Tantangan tidak ditemukan.');
        }

        return [
            'ok' => true,
            'challengeId' => $challengeId,
            'files' => $this->redactedAnalysisFiles($challengeId, $corrId),
        ];
    }

    /**
     * Source files for a student: only path, language and content, with the answer-key annotation lines
     * blanked. The raw orchestrator answer also carries vulnerableLines and must never be handed on.
     *
     * @return list<array{path: string, language: string, content: string}>
     */
    public function redactedAnalysisFiles(string $challengeId, ?string $correlationId = null): array
    {
        $raw = $this->orchestratorClient->getAnalysisFiles($challengeId, $correlationId);

        return $this->sanitizeAnalysisFiles(is_array($raw['files'] ?? null) ? $raw['files'] : []);
    }

    /**
     * Memverifikasi analisis baris rentan (Jalur 1) atau patch diff (Jalur 2) mahasiswa.
     * Setelah verifikasi lulus, menambahkan poin A pada rumus skor dan memberikan lencana penguasaan.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $submission
     * @return array<string, mixed>
     */
    public function submitCodeAnalysis(
        array $ctx,
        string $challengeId,
        array $submission,
        ?string $correlationId = null
    ): array {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        $userId = (string) ($ctx['user']['id'] ?? ($ctx['userId'] ?? ''));
        $now = CarbonImmutable::now('UTC');
        $nowStr = $now->format('Y-m-d H:i:s.v');

        $descriptor = $this->descriptors->getDescriptorById($challengeId);
        if ($descriptor === null) {
            throw new AppErrorException(404, 'CHALLENGE_NOT_FOUND', 'Tantangan tidak ditemukan.');
        }

        // Syarat Bagian 6: Mahasiswa wajib menyelesaikan flag terlebih dahulu sebelum analisis kode / patch
        $scoreRow = DB::table('user_scores')
            ->where('user_id', $userId)
            ->where('challenge_id', $challengeId)
            ->first();

        if ($scoreRow === null || empty($scoreRow->solved_at)) {
            return [
                'ok' => false,
                'statusCode' => 403,
                'code' => 'PREREQUISITE_NOT_MET',
                'message' => 'Analisis kode dan perbaikan hanya dapat dikirimkan setelah Anda berhasil menemukan flag tantangan.',
            ];
        }

        $submissionType = (string) ($submission['submission_type'] ?? 'patch');
        if (! in_array($submissionType, ['patch', 'line_explanation'], true)) {
            throw new AppErrorException(400, 'INVALID_SUBMISSION_TYPE', "Tipe pengiriman '{$submissionType}' tidak valid.");
        }

        $targetFile = trim((string) ($submission['target_file'] ?? ''));
        if ($targetFile === '') {
            throw new AppErrorException(400, 'TARGET_FILE_REQUIRED', 'Berkas target wajib ditentukan.');
        }

        $vulnerableLine = isset($submission['vulnerable_line']) && is_numeric($submission['vulnerable_line'])
            ? (int) $submission['vulnerable_line']
            : null;
        $explanation = isset($submission['explanation']) ? trim((string) $submission['explanation']) : null;
        $patchDiff = isset($submission['patch_diff']) ? (string) $submission['patch_diff'] : null;

        if ($submissionType === 'line_explanation') {
            if ($vulnerableLine === null || $vulnerableLine <= 0) {
                throw new AppErrorException(400, 'INVALID_LINE_NUMBER', 'Nomor baris rentan wajib berupa angka positif.');
            }
            if ($explanation === null || mb_strlen($explanation) < 20) {
                throw new AppErrorException(400, 'EXPLANATION_TOO_SHORT', 'Penjelasan penyebab celah minimal 20 karakter.');
            }
        } elseif ($submissionType === 'patch') {
            if ($patchDiff === null || trim($patchDiff) === '') {
                throw new AppErrorException(400, 'PATCH_DIFF_REQUIRED', 'Diff patch perbaikan wajib diisi.');
            }
            if (strlen($patchDiff) > 10240) {
                throw new AppErrorException(400, 'PATCH_TOO_LARGE', 'Ukuran diff melebihi batas maksimal 10 KB.');
            }
        }

        // Tebakan baris dibatasi (atomik, per pengguna dan tantangan) agar nomor baris tidak bisa ditebak
        // dengan mencoba satu per satu. Kiriman patch tidak dihitung di sini.
        if ($submissionType === 'line_explanation') {
            $maxGuesses = max(1, (int) $this->getEnvVar('CODE_ANALYSIS_LINE_MAX_PER_WINDOW', '5'));
            $windowSeconds = max(1, (int) $this->getEnvVar('CODE_ANALYSIS_LINE_WINDOW_SECONDS', '900'));
            $limit = $this->rateLimit->consumeRateLimit([
                'action' => 'code_line_guess',
                'subjectKey' => "{$userId}:{$challengeId}",
                'limit' => $maxGuesses,
                'windowSeconds' => $windowSeconds,
                'correlationId' => $corrId,
                'userId' => $userId,
            ]);
            if (! $limit['allowed']) {
                $retry = max(1, (int) $limit['retryAfterSeconds']);

                return [
                    'ok' => false,
                    'statusCode' => 429,
                    'code' => 'CODE_ANALYSIS_RATE_LIMITED',
                    'retryAfterSeconds' => $retry,
                    'message' => "Terlalu banyak tebakan baris (maksimal {$maxGuesses} kali per ".(int) ceil($windowSeconds / 60)." menit). Tunggu {$retry} detik, lalu baca kembali kodenya sebelum mencoba lagi.",
                ];
            }
        }

        // Verifikasi patch menjalankan sandbox yang berat, jadi kiriman patch dibatasi sendiri (atomik, per
        // pengguna dan tantangan) dan tidak memakai penghitung tebakan baris.
        if ($submissionType === 'patch') {
            $maxPatches = max(1, (int) $this->getEnvVar('CODE_ANALYSIS_PATCH_MAX_PER_WINDOW', '10'));
            $patchWindow = max(1, (int) $this->getEnvVar('CODE_ANALYSIS_PATCH_WINDOW_SECONDS', '600'));
            $patchLimit = $this->rateLimit->consumeRateLimit([
                'action' => 'code_patch_submit',
                'subjectKey' => "{$userId}:{$challengeId}",
                'limit' => $maxPatches,
                'windowSeconds' => $patchWindow,
                'correlationId' => $corrId,
                'userId' => $userId,
            ]);
            if (! $patchLimit['allowed']) {
                $retry = max(1, (int) $patchLimit['retryAfterSeconds']);

                return [
                    'ok' => false,
                    'statusCode' => 429,
                    'code' => 'CODE_PATCH_RATE_LIMITED',
                    'retryAfterSeconds' => $retry,
                    'message' => "Terlalu banyak pengiriman patch (maksimal {$maxPatches} kali per ".(int) ceil($patchWindow / 60)." menit). Tunggu {$retry} detik, lalu periksa kembali perubahan Anda sebelum mengirim lagi.",
                ];
            }
        }

        // Jalankan pengujian di runner orchestrator yang terisolasi tanpa jaringan
        $runnerPayload = [
            'challenge_id' => $challengeId,
            'user_id' => $userId,
            'submission_type' => $submissionType,
            'target_file' => $targetFile,
            'vulnerable_line' => $vulnerableLine,
            'explanation' => $explanation,
            'patch_diff' => $patchDiff,
        ];

        $runnerResult = $this->orchestratorClient->verifyPatch($runnerPayload, $corrId);

        $passed = ! empty($runnerResult['passed']);
        $status = (string) ($runnerResult['status'] ?? ($passed ? 'passed' : 'failed'));
        $exploitPassed = ! empty($runnerResult['exploitTest']['passed']);
        $functionalPassed = ! empty($runnerResult['functionalTest']['passed']);
        $feedback = (string) ($runnerResult['feedback'] ?? '');

        // Catat kiriman ke tabel challenge_patches
        $patchId = (string) Str::uuid();
        DB::table('challenge_patches')->insert([
            'id' => $patchId,
            'user_id' => $userId,
            'challenge_id' => $challengeId,
            'submission_type' => $submissionType,
            'target_file' => $targetFile,
            'vulnerable_line' => $vulnerableLine,
            'explanation' => $explanation,
            'patch_diff' => $patchDiff,
            'exploit_passed' => $exploitPassed ? 1 : 0,
            'functional_passed' => $functionalPassed ? 1 : 0,
            'status' => $status,
            'feedback' => $feedback,
            'correlation_id' => $corrId,
            'created_at' => $nowStr,
        ]);

        $basePoints = (int) $scoreRow->base_points;
        $hintDeductionRatio = (float) $scoreRow->hint_deduction_ratio;
        $codeAnalysisPoints = (int) $scoreRow->code_analysis_points;
        $finalScore = (int) $scoreRow->final_score;

        // Poin A dan lencana hanya untuk patch yang lulus verifikasi (Jalur 2). Jalur 1 (tunjuk baris dan
        // jelaskan) menilai pemahaman tetapi tidak memberi poin.
        $earnsPoints = $passed && $submissionType === 'patch';

        if ($earnsPoints) {
            // Hitung poin A = P * 0.50
            $awardedAnalysisPoints = (int) round($basePoints * $this->getCodeAnalysisRatio());
            $flagPoints = (int) round($basePoints * (1.0 - $hintDeductionRatio));
            $newFinalScore = max($finalScore, $flagPoints + $awardedAnalysisPoints);

            if ($awardedAnalysisPoints > $codeAnalysisPoints) {
                $codeAnalysisPoints = $awardedAnalysisPoints;
                $finalScore = $newFinalScore;

                DB::table('user_scores')
                    ->where('user_id', $userId)
                    ->where('challenge_id', $challengeId)
                    ->update([
                        'code_analysis_points' => $codeAnalysisPoints,
                        'final_score' => $finalScore,
                        'updated_at' => $nowStr,
                    ]);
            }

            // Berikan lencana penguasaan (Mastery Badge)
            $badgeCode = "mastery:{$challengeId}";
            $badgeName = 'Penguasaan: '.(string) $descriptor['title'];
            DB::statement(
                'INSERT IGNORE INTO user_badges (id, user_id, badge_code, badge_name, challenge_id, correlation_id, awarded_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [(string) Str::uuid(), $userId, $badgeCode, $badgeName, $challengeId, $corrId, $nowStr]
            );
        }

        if ($submissionType === 'patch') {
            $this->logLearningEvent($userId, 'patch_dikirim', $challengeId, [
                'status' => $status,
                'exploit_passed' => $exploitPassed,
                'functional_passed' => $functionalPassed,
            ], $corrId);
        } else {
            // Only the length: the explanation text stays in challenge_patches, never in the event.
            $this->logLearningEvent($userId, 'penjelasan_dikirim', $challengeId, [
                'passed' => $passed,
                'explanation_chars' => mb_strlen((string) $explanation),
            ], $corrId);
        }

        $this->securityLog->recordSecurityEvent([
            'correlationId' => $corrId,
            'eventType' => 'code_analysis_submitted',
            'source' => 'code_analysis',
            'severity' => $passed ? 'low' : 'medium',
            'userId' => $userId,
            'metadata' => [
                'challengeId' => $challengeId,
                'submissionType' => $submissionType,
                'passed' => $passed,
                'status' => $status,
            ],
        ]);

        return [
            'ok' => true,
            'passed' => $passed,
            'submissionType' => $submissionType,
            'status' => $status,
            'exploitTest' => [
                'name' => $runnerResult['exploitTest']['name'] ?? 'Uji Mitigasi Eksploitasi',
                'passed' => $exploitPassed,
                'summary' => $runnerResult['exploitTest']['summary'] ?? ($exploitPassed ? 'Serangan berhasil dicegah.' : 'Celah masih terbuka.'),
            ],
            'functionalTest' => [
                'name' => $runnerResult['functionalTest']['name'] ?? 'Uji Fungsionalitas',
                'passed' => $functionalPassed,
                'summary' => $runnerResult['functionalTest']['summary'] ?? ($functionalPassed ? 'Fungsi normal aplikasi terjaga.' : 'Fungsionalitas aplikasi terganggu.'),
            ],
            'feedback' => $feedback,
            'pointsAwarded' => $earnsPoints ? $codeAnalysisPoints : 0,
            'badgeAwarded' => $earnsPoints ? "mastery:{$challengeId}" : null,
            'pointsNote' => $passed && ! $earnsPoints
                ? 'Analisis tepat. Poin Analisis Kode diberikan setelah patch Anda lulus verifikasi.'
                : null,
            'finalScore' => $finalScore,
        ];
    }
}
