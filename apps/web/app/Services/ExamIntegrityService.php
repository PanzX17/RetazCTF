<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SolveTimeAnomaly;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Proxy signals for class-token (exam) challenges: tab switches, leaving fullscreen, copying the question,
 * too-fast solves and overlapping logins. They are recorded and shown as raw data for a lecturer to judge.
 * Nothing here blocks a student, and nothing here says that anyone cheated.
 */
class ExamIntegrityService
{
    public const KINDS = ['tab_hidden', 'tab_visible', 'fullscreen_exit', 'copy_task'];

    /** One event of each kind per student and challenge in this many seconds. */
    public const MIN_GAP_SECONDS = 2;

    /** A hard ceiling per student and challenge, so a broken or hostile client cannot fill the table. */
    public const MAX_ROWS = 500;

    private const RECENT_EVENTS = 20;

    /** A challenge given to a class is a class-token (exam) challenge. */
    public function isExam(string $challengeId): bool
    {
        return DB::table('challenge_classes')->where('challenge_id', $challengeId)->exists();
    }

    public function studentInExam(string $userId, string $challengeId): bool
    {
        return DB::table('challenge_classes as cc')
            ->join('class_memberships as cm', 'cm.class_id', '=', 'cc.class_id')
            ->where('cc.challenge_id', $challengeId)
            ->where('cm.user_id', $userId)
            ->where('cm.role_in_class', 'mahasiswa')
            ->exists();
    }

    public function requiresFullscreen(string $challengeId): bool
    {
        return (bool) DB::table('challenges')->where('id', $challengeId)->value('require_fullscreen');
    }

    /**
     * Stores one event unless the same kind arrived within the gap or the student hit the ceiling.
     * One statement, so two requests at once cannot both slip past the gap.
     *
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(string $userId, string $challengeId, string $kind, ?int $durationMs, ?array $metadata): bool
    {
        $now = CarbonImmutable::now('UTC');

        return DB::affectingStatement(
            'INSERT INTO integrity_events (id, user_id, challenge_id, kind, duration_ms, metadata, created_at)
             SELECT ?, ?, ?, ?, ?, ?, ? FROM DUAL
             WHERE NOT EXISTS (SELECT 1 FROM integrity_events WHERE user_id = ? AND challenge_id = ? AND kind = ? AND created_at > ?)
               AND (SELECT COUNT(*) FROM integrity_events WHERE user_id = ? AND challenge_id = ?) < ?',
            [
                (string) Str::uuid(), $userId, $challengeId, $kind, $durationMs,
                $metadata === null ? null : json_encode($metadata, JSON_UNESCAPED_UNICODE), $now->format('Y-m-d H:i:s.v'),
                $userId, $challengeId, $kind, $now->subSeconds(self::MIN_GAP_SECONDS)->format('Y-m-d H:i:s.v'),
                $userId, $challengeId, self::MAX_ROWS,
            ]
        ) === 1;
    }

    /**
     * Raw exam signals of one class, per exam challenge and student. Ordered by how many kinds of signal and how
     * many events; never a verdict.
     *
     * @return list<array<string, mixed>>
     */
    public function summaryForClass(string $classId, bool $maskNames): array
    {
        $challenges = DB::table('challenge_classes as cc')
            ->join('challenges as c', 'c.id', '=', 'cc.challenge_id')
            ->where('cc.class_id', $classId)
            ->orderBy('c.title')
            ->get(['c.id', 'c.title']);
        if ($challenges->isEmpty()) {
            return [];
        }

        $students = DB::table('class_memberships as cm')
            ->join('users as u', 'u.id', '=', 'cm.user_id')
            ->where('cm.class_id', $classId)
            ->where('cm.role_in_class', 'mahasiswa')
            ->orderBy('u.created_at')
            ->get(['u.id', 'u.full_name']);
        $studentIds = $students->pluck('id')->all();
        $names = [];
        foreach ($students as $i => $st) {
            $names[(string) $st->id] = $maskNames ? 'Mahasiswa '.($i + 1) : (string) $st->full_name;
        }

        $out = [];
        foreach ($challenges as $ch) {
            $cid = (string) $ch->id;
            $events = $studentIds === [] ? collect() : DB::table('integrity_events')
                ->where('challenge_id', $cid)->whereIn('user_id', $studentIds)->orderBy('created_at')->get()->groupBy('user_id');
            $solveTimes = $this->solveTimes($cid);
            $anomalies = [];
            foreach (SolveTimeAnomaly::detect(array_map(static fn (array $r): array => ['userId' => $r['userId'], 'seconds' => $r['seconds']], $solveTimes)) as $a) {
                $anomalies[$a['userId']] = $a;
            }

            $rows = [];
            foreach ($studentIds as $uid) {
                $uid = (string) $uid;
                $mine = $events->get($uid, collect());
                $anomaly = $anomalies[$uid] ?? null;
                $counts = ['tab_hidden' => 0, 'fullscreen_exit' => 0, 'copy_task' => 0];
                $hiddenMs = 0;
                foreach ($mine as $e) {
                    if (isset($counts[$e->kind])) {
                        $counts[$e->kind]++;
                    }
                    if ($e->kind === 'tab_visible') {
                        $hiddenMs += (int) $e->duration_ms;
                    }
                }
                ['count' => $sessions, 'distinctIps' => $distinctIps] = $this->activeSessions($uid, $mine, $solveTimes[$uid] ?? null);
                $kinds = (int) ($counts['tab_hidden'] > 0) + (int) ($counts['fullscreen_exit'] > 0) + (int) ($counts['copy_task'] > 0)
                    + (int) ($anomaly !== null) + (int) ($sessions > 1);
                if ($kinds === 0) {
                    continue;
                }

                $rows[] = [
                    'studentName' => $names[$uid] ?? 'Mahasiswa',
                    'counts' => $counts,
                    'hiddenSeconds' => (int) round($hiddenMs / 1000),
                    'solveTime' => $anomaly === null ? null : ['method' => $anomaly['method'], 'evidence' => $anomaly['evidence']],
                    'activeSessions' => $sessions,
                    'distinctIps' => $distinctIps,
                    'signalKinds' => $kinds,
                    'totalEvents' => $mine->count(),
                    'events' => $mine->reverse()->take(self::RECENT_EVENTS)->map(static fn (object $e): array => [
                        'kind' => (string) $e->kind,
                        'at' => CarbonImmutable::parse((string) $e->created_at, 'UTC')->toISOString(),
                        'durationMs' => $e->duration_ms === null ? null : (int) $e->duration_ms,
                    ])->values()->all(),
                ];
            }
            usort($rows, static fn (array $a, array $b): int => [$b['signalKinds'], $b['totalEvents'], $a['studentName']] <=> [$a['signalKinds'], $a['totalEvents'], $b['studentName']]);

            $out[] = ['challengeId' => $cid, 'title' => (string) $ch->title, 'students' => $rows];
        }

        return $out;
    }

    /**
     * Seconds from the first bilik opening to the correct flag, for everyone who solved the challenge.
     *
     * @return array<string, array{userId: string, seconds: int, start: CarbonImmutable, end: CarbonImmutable}>
     */
    private function solveTimes(string $challengeId): array
    {
        return app(SolveTimes::class)->forChallenges([$challengeId])[$challengeId] ?? [];
    }

    /**
     * How many of this student's sessions overlapped the attempt, and from how many different IPs. Login already
     * creates a session row. The IP is a keyed hash that is only counted here and never leaves the server.
     * distinctIps is null when any overlapping session has no hash (older than the column, or past the 14-day
     * retention), because a partial count would read as a fact.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $events
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}|null  $solve
     * @return array{count: int, distinctIps: int|null}
     */
    private function activeSessions(string $userId, $events, ?array $solve): array
    {
        $stamps = $events->map(static fn (object $e): CarbonImmutable => CarbonImmutable::parse((string) $e->created_at, 'UTC'))->all();
        if ($solve !== null) {
            $stamps[] = $solve['start'];
            $stamps[] = $solve['end'];
        }
        if ($stamps === []) {
            return ['count' => 0, 'distinctIps' => null];
        }
        usort($stamps, static fn (CarbonImmutable $a, CarbonImmutable $b): int => $a <=> $b);
        $start = $stamps[0]->format('Y-m-d H:i:s.v');
        $end = $stamps[count($stamps) - 1]->format('Y-m-d H:i:s.v');

        $hashes = DB::table('sessions')->where('user_id', $userId)->where('created_at', '<=', $end)->where('expires_at', '>=', $start)->pluck('ip_hash');
        $known = $hashes->filter(static fn ($h): bool => $h !== null);

        return [
            'count' => $hashes->count(),
            'distinctIps' => $hashes->isEmpty() || $known->count() !== $hashes->count() ? null : $known->unique()->count(),
        ];
    }
}
