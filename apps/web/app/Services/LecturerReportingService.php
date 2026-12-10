<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SolveTimeAnomaly;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LecturerReportingService
{
    public function __construct(
        private readonly SecurityLogService $securityLog,
        private readonly CryptoService $crypto,
        private readonly LearningEventService $learningEvents
    ) {}

    /**
     * Verifies that the actor has legitimate access to the class.
     * Enforces strict IDOR prevention for lecturers.
     *
     * @throws AppErrorException
     */
    public function verifyClassAccess(string $classId, string $actorId, string $actorRole): object
    {
        $class = DB::table('classes')->where('id', $classId)->first();
        if ($class === null) {
            throw new AppErrorException(404, 'CLASS_NOT_FOUND', 'Kelas tidak ditemukan.');
        }

        if ($actorRole === 'admin') {
            return $class;
        }

        if ($actorRole === 'dosen') {
            if ($class->lecturer_id !== $actorId) {
                $this->securityLog->logSecurityEvent(
                    'lecturer_idor_attempt',
                    'authz',
                    'high',
                    [
                        'actor_id' => $actorId,
                        'target_class_id' => $classId,
                        'owner_lecturer_id' => $class->lecturer_id,
                    ],
                    request()->header('x-correlation-id') ?? Str::uuid()->toString(),
                    $actorId
                );

                throw new AppErrorException(
                    403,
                    'FORBIDDEN_CLASS_ACCESS',
                    'Anda tidak memiliki izin untuk mengakses data kelas ini.'
                );
            }

            return $class;
        }

        if ($actorRole === 'asisten') {
            $membership = DB::table('class_memberships')
                ->where('class_id', $classId)
                ->where('user_id', $actorId)
                ->where('role_in_class', 'asisten')
                ->first();

            if ($membership === null) {
                throw new AppErrorException(
                    403,
                    'FORBIDDEN_ASSISTANT_ACCESS',
                    'Anda tidak terdaftar sebagai asisten pada kelas ini.'
                );
            }

            return $class;
        }

        throw new AppErrorException(403, 'FORBIDDEN', 'Peran Anda tidak diizinkan mengakses laporan kelas.');
    }

    /**
     * Returns class progress matrix, student performance, and OWASP mapping.
     */
    public function getClassOverview(string $classId, string $actorId, string $actorRole): array
    {
        $class = $this->verifyClassAccess($classId, $actorId, $actorRole);
        $maskPii = ($actorRole === 'asisten');

        // Fetch all students in class
        $students = DB::table('class_memberships as cm')
            ->join('users as u', 'cm.user_id', '=', 'u.id')
            ->where('cm.class_id', $classId)
            ->where('cm.role_in_class', 'mahasiswa')
            ->select([
                'u.id',
                'u.full_name',
                'u.email',
                'u.skill_level',
                'u.research_consent',
                'u.research_pseudonym',
                'u.status',
            ])
            ->orderBy('u.full_name')
            ->get();

        // Challenges and results that belong to this class; other classes' quizzes stay out.
        $challengeIds = app(ChallengeAccess::class)->idsForClass($classId);
        $challenges = DB::table('challenges')
            ->whereIn('id', $challengeIds)
            ->select(['id', 'title', 'owasp_category', 'skill_level', 'base_points'])
            ->orderBy('id')
            ->get();

        // Fetch all scores
        $scores = DB::table('user_scores')
            ->whereIn('user_id', $students->pluck('id'))
            ->whereIn('challenge_id', $challengeIds)
            ->get()
            ->groupBy('user_id');

        // Fetch all hint unlocks
        $hints = DB::table('hint_unlocks')
            ->whereIn('user_id', $students->pluck('id'))
            ->get()
            ->groupBy('user_id');

        // Fetch all patches / code analysis
        $patches = DB::table('challenge_patches')
            ->whereIn('user_id', $students->pluck('id'))
            ->get()
            ->groupBy('user_id');

        // Fetch all badges
        $badges = DB::table('user_badges')
            ->whereIn('user_id', $students->pluck('id'))
            ->get()
            ->groupBy('user_id');

        $studentMatrix = [];
        $owaspStats = [];

        foreach ($challenges as $ch) {
            $cat = (string) $ch->owasp_category;
            if (! isset($owaspStats[$cat])) {
                $owaspStats[$cat] = [
                    'category' => $cat,
                    'totalChallenges' => 0,
                    'totalPossibleCompletions' => 0,
                    'actualCompletions' => 0,
                ];
            }
            $owaspStats[$cat]['totalChallenges']++;
            $owaspStats[$cat]['totalPossibleCompletions'] += count($students);
        }

        foreach ($students as $idx => $st) {
            $stId = (string) $st->id;
            $userScores = $scores->get($stId, collect());
            $userHints = $hints->get($stId, collect());
            $userPatches = $patches->get($stId, collect());
            $userBadges = $badges->get($stId, collect());

            $totalScore = (int) $userScores->sum('final_score');
            $challengeProgress = [];

            foreach ($challenges as $ch) {
                $chId = (string) $ch->id;
                $scoreItem = $userScores->firstWhere('challenge_id', $chId);
                $isSolved = $scoreItem !== null;

                $maxHint = (int) ($userHints->where('challenge_id', $chId)->max('hint_level') ?? 0);
                $latestPatch = $userPatches->where('challenge_id', $chId)->sortByDesc('created_at')->first();

                $patchStatus = 'none';
                if ($latestPatch !== null) {
                    $patchStatus = (string) $latestPatch->status;
                }

                if ($isSolved) {
                    $owaspStats[(string) $ch->owasp_category]['actualCompletions']++;
                }

                $challengeProgress[$chId] = [
                    'solved' => $isSolved,
                    'score' => $scoreItem !== null ? (int) $scoreItem->final_score : 0,
                    'highestHintLevel' => $maxHint,
                    'patchStatus' => $patchStatus,
                ];
            }

            $displayName = $maskPii ? 'Mahasiswa #'.($idx + 1) : (string) $st->full_name;
            $displayEmail = $maskPii
                ? (is_string($st->research_pseudonym) ? $st->research_pseudonym.'@anon.kancil' : 'mhs-'.substr($stId, 0, 8).'@anon.kancil')
                : (string) $st->email;

            $studentMatrix[] = [
                'id' => $stId,
                'name' => $displayName,
                'email' => $displayEmail,
                'skillLevel' => (string) $st->skill_level,
                'status' => (string) $st->status,
                'researchConsent' => (bool) $st->research_consent,
                'totalScore' => $totalScore,
                'badgesCount' => count($userBadges),
                'challenges' => $challengeProgress,
            ];
        }

        // Sort students by total score descending
        usort($studentMatrix, fn ($a, $b) => $b['totalScore'] <=> $a['totalScore']);

        $owaspList = array_values(array_map(function ($item): array {
            $pct = $item['totalPossibleCompletions'] > 0
                ? (int) round(($item['actualCompletions'] / $item['totalPossibleCompletions']) * 100)
                : 0;

            return [
                'category' => $item['category'],
                'totalChallenges' => $item['totalChallenges'],
                'completionPercent' => $pct,
                'solvedCount' => $item['actualCompletions'],
            ];
        }, $owaspStats));

        return [
            'class' => [
                'id' => (string) $class->id,
                'name' => (string) $class->name,
                'period' => (string) $class->period,
                'leaderboardEnabled' => (bool) $class->leaderboard_enabled,
                'studentCount' => count($students),
            ],
            'challenges' => $challenges->map(fn ($c): array => [
                'id' => (string) $c->id,
                'title' => (string) $c->title,
                'category' => (string) $c->owasp_category,
                'skillLevel' => (string) $c->skill_level,
                'basePoints' => (int) $c->base_points,
            ])->all(),
            'students' => $studentMatrix,
            'owaspSummary' => $owaspList,
        ];
    }

    /**
     * Detects integrity review signals (foreign flags, abnormal solve durations, writeup similarity).
     * These are presented explicitly as human review items, NEVER automatic academic sanctions.
     */
    public function getIntegrityReviewSignals(string $classId, string $actorId, string $actorRole): array
    {
        $this->verifyClassAccess($classId, $actorId, $actorRole);
        $maskPii = ($actorRole === 'asisten');

        $students = DB::table('class_memberships as cm')
            ->join('users as u', 'cm.user_id', '=', 'u.id')
            ->where('cm.class_id', $classId)
            ->where('cm.role_in_class', 'mahasiswa')
            ->select(['u.id', 'u.full_name', 'u.research_pseudonym'])
            ->get()
            ->keyBy('id');

        $studentIds = $students->keys()->all();
        if (empty($studentIds)) {
            return [];
        }

        $signals = [];
        $challengeIds = app(ChallengeAccess::class)->idsForClass($classId);

        // 1. Foreign flag submissions
        $foreignSubs = DB::table('flag_submissions')
            ->whereIn('user_id', $studentIds)
            ->whereIn('challenge_id', $challengeIds)
            ->where('verdict', 'foreign_flag')
            ->orderBy('created_at', 'desc')
            ->get();

        foreach ($foreignSubs as $fs) {
            $st = $students->get((string) $fs->user_id);
            $name = $maskPii ? 'Mahasiswa Anonim' : ($st !== null ? (string) $st->full_name : 'Mahasiswa');
            $signals[] = [
                'id' => 'sig-ff-'.(string) $fs->id,
                'type' => 'foreign_flag',
                'title' => 'Pengiriman Flag Milik Peserta Lain',
                'studentName' => $name,
                'challengeId' => (string) $fs->challenge_id,
                'severity' => 'high',
                'description' => sprintf(
                    'Mahasiswa mengirimkan flag dinamis yang di-generate untuk peserta lain (Hash: %s...).',
                    substr((string) $fs->submitted_flag_hash, 0, 12)
                ),
                'detectedAt' => CarbonImmutable::parse((string) $fs->created_at)->toISOString(),
            ];
        }

        // 2. Solve times that are too short. Same source and rule as the exam panel: the first bilik opening to
        // the correct flag, judged by SolveTimeAnomaly against everyone who solved the same challenge.
        $scoreIds = [];
        foreach (DB::table('user_scores')->whereIn('user_id', $studentIds)->whereIn('challenge_id', $challengeIds)->get(['id', 'user_id', 'challenge_id']) as $sc) {
            $scoreIds[$sc->challenge_id.'|'.$sc->user_id] = (string) $sc->id;
        }

        foreach (app(SolveTimes::class)->forChallenges($challengeIds) as $chId => $times) {
            foreach (SolveTimeAnomaly::detect(array_values(array_map(static fn (array $t): array => ['userId' => $t['userId'], 'seconds' => $t['seconds']], $times))) as $a) {
                $scoreId = $scoreIds[$chId.'|'.$a['userId']] ?? null;
                if ($scoreId === null) {
                    continue; // solved by someone outside this class: only their time feeds the cohort
                }
                $st = $students->get($a['userId']);
                $name = $maskPii ? 'Mahasiswa Anonim' : ($st !== null ? (string) $st->full_name : 'Mahasiswa');
                $e = $a['evidence'];
                $signals[] = [
                    'id' => 'sig-dur-'.$scoreId,
                    'type' => 'abnormal_duration',
                    'title' => 'Durasi Penyelesaian Tidak Wajar',
                    'studentName' => $name,
                    'challengeId' => (string) $chId,
                    'severity' => 'medium',
                    'method' => $a['method'],
                    'evidence' => $e,
                    'description' => sprintf(
                        'Tantangan diselesaikan %d detik setelah bilik pertama dibuka (median %s detik dari %d mahasiswa, metode: %s). Bahan tinjauan, bukan kesimpulan.',
                        $e['seconds'],
                        rtrim(rtrim(number_format($e['median'], 1, '.', ''), '0'), '.'),
                        $e['cohort'],
                        $a['method']
                    ),
                    'detectedAt' => $times[$a['userId']]['end']->toISOString(),
                ];
            }
        }

        // 3. Writeup similarity (explanation text similarity in challenge_patches)
        $explanations = DB::table('challenge_patches')
            ->whereIn('user_id', $studentIds)
            ->whereIn('challenge_id', $challengeIds)
            ->where('submission_type', 'line_explanation')
            ->whereNotNull('explanation')
            ->select(['id', 'user_id', 'challenge_id', 'explanation', 'created_at'])
            ->get()
            ->groupBy('challenge_id');

        foreach ($explanations as $chId => $submissions) {
            $items = $submissions->all();
            $count = count($items);
            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    if ($items[$i]->user_id === $items[$j]->user_id) {
                        continue;
                    }
                    $sim = $this->calculateTextSimilarity((string) $items[$i]->explanation, (string) $items[$j]->explanation);
                    if ($sim >= 0.70) {
                        $stA = $students->get((string) $items[$i]->user_id);
                        $stB = $students->get((string) $items[$j]->user_id);
                        $nameA = $maskPii ? 'Mahasiswa 1' : ($stA !== null ? (string) $stA->full_name : 'Mahasiswa 1');
                        $nameB = $maskPii ? 'Mahasiswa 2' : ($stB !== null ? (string) $stB->full_name : 'Mahasiswa 2');

                        $signals[] = [
                            'id' => sprintf('sig-sim-%s-%s', $items[$i]->id, $items[$j]->id),
                            'type' => 'writeup_similarity',
                            'title' => 'Kemiripan Penjelasan Analisis Kode',
                            'studentName' => sprintf('%s dan %s', $nameA, $nameB),
                            'challengeId' => (string) $chId,
                            'severity' => 'medium',
                            'description' => sprintf(
                                'Ditemukan kemiripan teks penjelasan sebesar %d%% antara dua mahasiswa pada tantangan ini.',
                                (int) round($sim * 100)
                            ),
                            'detectedAt' => CarbonImmutable::parse((string) $items[$j]->created_at)->toISOString(),
                        ];
                    }
                }
            }
        }

        return $signals;
    }

    /**
     * Exports pseudonymized research data CSV, strictly restricted to students who consented to research.
     * Excludes real names, emails, and raw user IDs.
     */
    public function exportResearchCsv(string $classId, string $actorId, string $actorRole): string
    {
        $this->verifyClassAccess($classId, $actorId, $actorRole);

        // Fetch only students with research_consent = 1
        $consentedStudents = DB::table('class_memberships as cm')
            ->join('users as u', 'cm.user_id', '=', 'u.id')
            ->where('cm.class_id', $classId)
            ->where('cm.role_in_class', 'mahasiswa')
            ->where('u.research_consent', 1)
            ->select(['u.id', 'u.research_pseudonym'])
            ->get();

        $rows = [];
        $rows[] = ['pseudonim', 'id_tantangan', 'status_selesai', 'skor', 'tingkat_hint_tertinggi', 'status_patch', 'durasi_detik', 'jumlah_percobaan'];

        if ($consentedStudents->isEmpty()) {
            return $this->formatCsv($rows);
        }

        $studentIds = $consentedStudents->pluck('id')->all();
        $scores = DB::table('user_scores')->whereIn('user_id', $studentIds)->get()->groupBy('user_id');
        $hints = DB::table('hint_unlocks')->whereIn('user_id', $studentIds)->get()->groupBy('user_id');
        $patches = DB::table('challenge_patches')->whereIn('user_id', $studentIds)->get()->groupBy('user_id');
        $submissions = DB::table('flag_submissions')->whereIn('user_id', $studentIds)->get()->groupBy('user_id');
        $instances = DB::table('lab_instances')->whereIn('user_id', $studentIds)->get()->groupBy('user_id');
        $challenges = DB::table('challenges')->whereIn('id', app(ChallengeAccess::class)->idsForClass($classId))->select(['id'])->get();

        foreach ($consentedStudents as $st) {
            $stId = (string) $st->id;
            $pseudonym = is_string($st->research_pseudonym) && $st->research_pseudonym !== ''
                ? (string) $st->research_pseudonym
                : $this->crypto->deriveResearchPseudonym($stId);

            $userScores = $scores->get($stId, collect());
            $userHints = $hints->get($stId, collect());
            $userPatches = $patches->get($stId, collect());
            $userSubs = $submissions->get($stId, collect());
            $userInsts = $instances->get($stId, collect());

            foreach ($challenges as $ch) {
                $chId = (string) $ch->id;
                $sc = $userScores->firstWhere('challenge_id', $chId);
                $isSolved = $sc !== null ? '1' : '0';
                $score = $sc !== null ? (string) $sc->final_score : '0';
                $maxHint = (string) ($userHints->where('challenge_id', $chId)->max('hint_level') ?? 0);

                $latestPatch = $userPatches->where('challenge_id', $chId)->sortByDesc('created_at')->first();
                $patchStatus = $latestPatch !== null ? (string) $latestPatch->status : 'none';

                $subCount = (string) $userSubs->where('challenge_id', $chId)->count();

                $inst = $userInsts->where('challenge_id', $chId)->sortByDesc('created_at')->first();
                $duration = '0';
                if ($sc !== null && $inst !== null) {
                    $spawn = CarbonImmutable::parse((string) $inst->created_at);
                    $solve = CarbonImmutable::parse((string) $sc->solved_at);
                    $duration = (string) max(0, $spawn->diffInSeconds($solve));
                }

                $rows[] = [
                    $pseudonym,
                    $chId,
                    $isSolved,
                    $score,
                    $maxHint,
                    $patchStatus,
                    $duration,
                    $subCount,
                ];
            }
        }

        return $this->formatCsv($rows);
    }

    /**
     * Grade sheet with real names, one row per student. Only the lecturer who owns the class may
     * take it: assistants never see names, and research uses the pseudonymous export instead.
     */
    public function exportGradesCsv(string $classId, string $actorId, ?string $correlationId = null): string
    {
        $overview = $this->getClassOverview($classId, $actorId, 'dosen');

        $passed = DB::table('challenge_patches')
            ->whereIn('user_id', array_column($overview['students'], 'id'))
            ->where('submission_type', 'patch')
            ->where('status', 'passed')
            ->get(['user_id', 'challenge_id'])
            ->mapWithKeys(fn ($row): array => [$row->user_id.'|'.$row->challenge_id => true]);

        $header = ['Nama', 'Email'];
        foreach ($overview['challenges'] as $challenge) {
            $header[] = 'Skor: '.$challenge['title'];
            $header[] = 'Perbaikan: '.$challenge['title'];
        }
        $header[] = 'Total skor';
        $rows = [$header];

        $students = $overview['students'];
        usort($students, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        foreach ($students as $student) {
            $row = [$student['name'], $student['email']];
            foreach ($overview['challenges'] as $challenge) {
                $progress = $student['challenges'][$challenge['id']];
                $row[] = $progress['score'];
                $row[] = isset($passed[$student['id'].'|'.$challenge['id']])
                    ? 'Lulus'
                    : ($progress['patchStatus'] === 'none' ? '-' : 'Belum lulus');
            }
            $row[] = $student['totalScore'];
            $rows[] = $row;
        }

        $this->learningEvents->record($actorId, 'nilai_diunduh', payload: [
            'kelas_id' => $classId,
            'jumlah_mahasiswa' => count($students),
        ], correlationId: $correlationId);

        // The byte order mark makes spreadsheet programs read the file as UTF-8.
        return "\u{FEFF}".$this->formatCsv($rows);
    }

    public function toggleLeaderboard(string $classId, string $actorId): bool
    {
        $class = $this->verifyClassAccess($classId, $actorId, 'dosen');
        $newVal = $class->leaderboard_enabled ? 0 : 1;

        DB::table('classes')
            ->where('id', $classId)
            ->update([
                'leaderboard_enabled' => $newVal,
                'updated_at' => CarbonImmutable::now()->format('Y-m-d H:i:s.v'),
            ]);

        return (bool) $newVal;
    }

    public function getClassLeaderboard(string $classId, string $actorId, string $actorRole): array
    {
        $class = DB::table('classes')->where('id', $classId)->first();
        if ($class === null) {
            throw new AppErrorException(404, 'CLASS_NOT_FOUND', 'Kelas tidak ditemukan.');
        }

        // Only people related to this class may see it: its students, its lecturer (or an assistant
        // of the class), and the owner admin. Everyone else gets 403 and no data.
        if ($actorRole === 'mahasiswa') {
            $isMember = DB::table('class_memberships')
                ->where('class_id', $classId)
                ->where('user_id', $actorId)
                ->where('role_in_class', 'mahasiswa')
                ->exists();
            if (! $isMember) {
                throw new AppErrorException(403, 'FORBIDDEN_CLASS_ACCESS', 'Anda bukan anggota kelas ini.');
            }
        } else {
            $this->verifyClassAccess($classId, $actorId, $actorRole);
        }

        $isPrivileged = in_array($actorRole, ['dosen', 'admin'], true);
        if (! $class->leaderboard_enabled && ! $isPrivileged) {
            return [
                'enabled' => false,
                'className' => (string) $class->name,
                'message' => 'Papan peringkat untuk kelas ini dinonaktifkan oleh dosen pengampu.',
                'students' => [],
            ];
        }

        $maskPii = ($actorRole === 'asisten');

        $students = DB::table('class_memberships as cm')
            ->join('users as u', 'cm.user_id', '=', 'u.id')
            ->where('cm.class_id', $classId)
            ->where('cm.role_in_class', 'mahasiswa')
            ->select(['u.id', 'u.full_name', 'u.email', 'u.research_pseudonym'])
            ->get();

        $studentIds = $students->pluck('id')->all();
        $scores = DB::table('user_scores')->whereIn('user_id', $studentIds)
            ->whereIn('challenge_id', app(ChallengeAccess::class)->idsForClass($classId))
            ->get()->groupBy('user_id');
        $badges = DB::table('user_badges')->whereIn('user_id', $studentIds)->get()->groupBy('user_id');

        $leaderboard = [];
        foreach ($students as $idx => $st) {
            $stId = (string) $st->id;
            $userScores = $scores->get($stId, collect());
            $userBadges = $badges->get($stId, collect());

            $displayName = $maskPii ? 'Mahasiswa #'.($idx + 1) : (string) $st->full_name;

            $leaderboard[] = [
                'userId' => $stId,
                'name' => $displayName,
                'totalScore' => (int) $userScores->sum('final_score'),
                'solvedCount' => count($userScores),
                'badgesCount' => count($userBadges),
            ];
        }

        usort($leaderboard, fn ($a, $b) => $b['totalScore'] <=> $a['totalScore']);

        foreach ($leaderboard as $rank => &$item) {
            $item['rank'] = $rank + 1;
        }

        return [
            'enabled' => true,
            'className' => (string) $class->name,
            'students' => $leaderboard,
        ];
    }

    private function calculateTextSimilarity(string $textA, string $textB): float
    {
        $tokensA = array_unique(array_filter(preg_split('/\W+/', strtolower($textA))));
        $tokensB = array_unique(array_filter(preg_split('/\W+/', strtolower($textB))));

        if (empty($tokensA) || empty($tokensB)) {
            return 0.0;
        }

        $intersection = count(array_intersect($tokensA, $tokensB));
        $union = count(array_unique(array_merge($tokensA, $tokensB)));

        return $union > 0 ? (float) ($intersection / $union) : 0.0;
    }

    private function formatCsv(array $rows): string
    {
        $f = fopen('php://memory', 'r+');
        foreach ($rows as $row) {
            // Text starting like a formula is quoted so a spreadsheet never runs it.
            fputcsv($f, array_map(
                static fn ($cell) => is_string($cell) && preg_match('/^[=+\-@\t\r]/', $cell) === 1 && $cell !== '-' ? "'".$cell : $cell,
                $row
            ), ',', '"', '');
        }
        rewind($f);
        $csv = stream_get_contents($f);
        fclose($f);

        return $csv !== false ? $csv : '';
    }
}
