<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Ai\AiGatewayService;
use App\Services\Ai\ContextBuilder;
use App\Services\Concerns\LogsLearningEvents;
use App\Support\StuckRule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lecturer side of the Asisten dosen (role 4). Builds pseudonymised class aggregates, asks the gateway for a
 * summary, stores it with draft feedback, and lets the lecturer approve or reject each draft. The AI never changes
 * a status; only the lecturer's decision does. Everything is scoped to a class the lecturer owns (admins may open any).
 * Class assistants (role_in_class = asisten) are refused: summaries and feedback are the lecturer's decisions.
 */
class ClassSummaryService
{
    use LogsLearningEvents;

    public function __construct(
        private readonly LecturerReportingService $reporting,
        private readonly AiGatewayService $gateway,
        private readonly CryptoService $crypto,
        private readonly SecurityLogService $securityLog
    ) {}

    private function assertOwner(string $classId, string $actorId, string $actorRole): void
    {
        if (! in_array($actorRole, ['dosen', 'admin'], true)) {
            throw new AppErrorException(403, 'FORBIDDEN_ROLE', 'Hanya dosen pemilik kelas yang dapat memakai ringkasan kelas.');
        }
        $this->reporting->verifyClassAccess($classId, $actorId, $actorRole);
    }

    /**
     * Pseudonymised aggregates plus the threshold rule, which is independent of the AI.
     *
     * @return array{students: list<array<string, mixed>>, challenges: list<array<string, mixed>>}
     */
    public function aggregate(string $classId): array
    {
        $members = DB::table('class_memberships as cm')
            ->join('users as u', 'u.id', '=', 'cm.user_id')
            ->where('cm.class_id', $classId)
            ->where('cm.role_in_class', 'mahasiswa')
            ->limit(200)
            ->get(['u.id', 'u.research_pseudonym']);
        $ids = $members->pluck('id')->map(fn ($v) => (string) $v)->all();
        if ($ids === []) {
            return ['students' => [], 'challenges' => []];
        }

        $challengeIds = app(ChallengeAccess::class)->idsForClass($classId);

        $solved = DB::table('user_scores')->whereIn('user_id', $ids)->whereIn('challenge_id', $challengeIds)->get(['user_id', 'challenge_id'])
            ->groupBy('user_id')->map(fn ($rows) => $rows->pluck('challenge_id')->map(fn ($c) => (string) $c)->all());

        $wrongRows = DB::table('learning_events')->whereIn('user_id', $ids)->whereIn('challenge_id', $challengeIds)->where('event_type', 'jawaban_dikirim')
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.verdict')) = 'incorrect'")
            ->groupBy('user_id', 'challenge_id')->get(['user_id', 'challenge_id', DB::raw('COUNT(*) AS n')]);
        $startedRows = DB::table('learning_events')->whereIn('user_id', $ids)->whereIn('challenge_id', $challengeIds)
            ->whereIn('event_type', ['tugas_mulai', 'bilik_mulai', 'jawaban_dikirim', 'patch_dikirim'])
            ->groupBy('user_id', 'challenge_id')->get(['user_id', 'challenge_id']);
        $lastRows = DB::table('learning_events')->whereIn('user_id', $ids)->groupBy('user_id')
            ->get(['user_id', DB::raw('MAX(created_at) AS last_at')])->keyBy('user_id');
        $hintRows = DB::table('hint_unlocks')->whereIn('user_id', $ids)->whereIn('challenge_id', $challengeIds)->groupBy('user_id', 'challenge_id')
            ->get(['user_id', 'challenge_id', DB::raw('MAX(hint_level) AS lvl')]);
        $patchRows = DB::table('challenge_patches')->whereIn('user_id', $ids)->whereIn('challenge_id', $challengeIds)->where('submission_type', 'patch')->where('status', '<>', 'passed')
            ->groupBy('user_id')->get(['user_id', DB::raw('COUNT(*) AS n')])->keyBy('user_id');

        $wrongBy = [];
        foreach ($wrongRows as $r) {
            $wrongBy[(string) $r->user_id][(string) $r->challenge_id] = (int) $r->n;
        }
        $startedBy = [];
        foreach ($startedRows as $r) {
            $startedBy[(string) $r->user_id][(string) $r->challenge_id] = true;
        }
        $hintBy = [];
        foreach ($hintRows as $r) {
            $hintBy[(string) $r->user_id][(string) $r->challenge_id] = (int) $r->lvl;
        }

        $now = CarbonImmutable::now('UTC');
        $students = [];
        $perChallenge = [];
        foreach ($members as $m) {
            $uid = (string) $m->id;
            $done = $solved->get($uid, []);
            $started = array_keys($startedBy[$uid] ?? []);
            $wrongMap = $wrongBy[$uid] ?? [];
            $unsolvedWrong = array_filter($wrongMap, static fn (int $n, string $c): bool => ! in_array($c, $done, true), ARRAY_FILTER_USE_BOTH);
            $unfinished = array_values(array_diff($started, $done));
            $lastAt = $lastRows->get($uid)->last_at ?? null;
            $daysIdle = $lastAt === null ? null : (int) floor(abs($now->diffInSeconds(CarbonImmutable::parse((string) $lastAt, 'UTC'))) / 86400);
            $hints = $hintBy[$uid] ?? [];

            foreach ($started as $c) {
                $perChallenge[$c]['started'] = ($perChallenge[$c]['started'] ?? 0) + 1;
                $perChallenge[$c]['wrong'] = ($perChallenge[$c]['wrong'] ?? 0) + ($wrongMap[$c] ?? 0);
            }
            foreach ($done as $c) {
                $perChallenge[$c]['solved'] = ($perChallenge[$c]['solved'] ?? 0) + 1;
            }

            $students[] = [
                'userId' => $uid,
                'pseudonym' => is_string($m->research_pseudonym) && $m->research_pseudonym !== '' ? $m->research_pseudonym : $this->crypto->deriveResearchPseudonym($uid),
                'solved' => count($done),
                'started' => count($started),
                'wrong' => array_sum($wrongMap),
                'avgHint' => $hints === [] ? 0.0 : round(array_sum($hints) / count($hints), 1),
                'patchFailed' => (int) ($patchRows->get($uid)->n ?? 0),
                'daysIdle' => $daysIdle,
                'stuckReasons' => StuckRule::evaluate($unsolvedWrong === [] ? 0 : max($unsolvedWrong), $daysIdle, $unfinished !== []),
            ];
        }

        $meta = $perChallenge === [] ? collect() : DB::table('challenges')->whereIn('id', array_keys($perChallenge))->get(['id', 'title', 'owasp_category', 'skill_level'])->keyBy('id');
        $challenges = [];
        foreach ($perChallenge as $cid => $stat) {
            $row = $meta->get($cid);
            if ($row === null) {
                continue;
            }
            $n = (int) ($stat['started'] ?? 0);
            $challenges[] = [
                'id' => (string) $cid, 'title' => (string) $row->title, 'category' => (string) $row->owasp_category, 'level' => (string) $row->skill_level,
                'started' => $n, 'solved' => (int) ($stat['solved'] ?? 0), 'avgWrong' => $n > 0 ? round(((int) ($stat['wrong'] ?? 0)) / $n, 1) : 0.0,
            ];
        }
        usort($challenges, static fn (array $a, array $b): int => [$b['avgWrong'], $a['id']] <=> [$a['avgWrong'], $b['id']]);

        return ['students' => $students, 'challenges' => array_slice($challenges, 0, 15)];
    }

    /**
     * @return array<string, mixed>
     */
    public function generate(string $classId, string $actorId, string $actorRole, string $correlationId): array
    {
        $this->assertOwner($classId, $actorId, $actorRole);
        $aggregate = $this->aggregate($classId);
        if ($aggregate['students'] === []) {
            throw new AppErrorException(422, 'CLASS_EMPTY', 'Kelas belum memiliki mahasiswa, jadi belum ada yang dapat diringkas.');
        }

        $this->securityLog->recordSecurityEvent([
            'eventType' => 'lecturer_requested_class_summary', 'source' => 'class_summary', 'severity' => 'low',
            'userId' => $actorId, 'correlationId' => $correlationId,
            'metadata' => ['class_id' => $classId, 'students' => count($aggregate['students'])],
        ]);

        $out = $this->gateway->summarizeClass($actorId, $aggregate, $correlationId);
        if (! $out['ok']) {
            return ['ok' => false, 'reason' => $out['reason'] ?? 'error', 'message' => $out['message'] ?? 'Ringkasan belum tersedia.'];
        }

        $byPseudonym = [];
        foreach ($aggregate['students'] as $s) {
            $byPseudonym[$s['pseudonym']] = $s['userId'];
        }
        $summaryId = (string) Str::uuid();
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        $drafts = $out['result']['umpan_balik'];
        DB::transaction(function () use ($summaryId, $classId, $actorId, $out, $correlationId, $now, $drafts, $byPseudonym): void {
            DB::table('class_ai_summaries')->insert([
                'id' => $summaryId, 'class_id' => $classId, 'created_by' => $actorId,
                'result_json' => json_encode($out['result'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'provider' => $out['provider'] ?? 'unknown', 'model' => $out['model'] ?? null,
                'prompt_version' => ContextBuilder::PROMPT_VERSION_ASISTEN,
                'correlation_id' => $correlationId, 'created_at' => $now,
            ]);
            foreach ($drafts as $d) {
                DB::table('feedback_drafts')->insert([
                    'id' => (string) Str::uuid(), 'summary_id' => $summaryId, 'class_id' => $classId,
                    'student_id' => $byPseudonym[$d['pseudonim']], 'body' => $d['draf'], 'status' => 'draf', 'created_at' => $now,
                ]);
            }
        });

        // Counts only; no text of the summary goes into the event trail.
        $this->logLearningEvent($actorId, 'ringkasan_kelas_dibuat', null, [
            'students' => count($aggregate['students']), 'laggards' => count($out['result']['tertinggal']), 'drafts' => count($drafts),
        ], $correlationId);

        return ['ok' => true] + $this->latest($classId, $actorId, $actorRole);
    }

    /**
     * The latest summary with the independent threshold rule beside it. Pseudonyms are resolved to names for the
     * lecturer of the class only (the same people the class overview already shows them).
     *
     * @return array<string, mixed>
     */
    public function latest(string $classId, string $actorId, string $actorRole): array
    {
        $this->assertOwner($classId, $actorId, $actorRole);
        $aggregate = $this->aggregate($classId);

        $names = [];
        $ids = array_map(static fn (array $s): string => $s['userId'], $aggregate['students']);
        if ($ids !== []) {
            foreach (DB::table('users')->whereIn('id', $ids)->get(['id', 'full_name']) as $u) {
                $names[(string) $u->id] = (string) $u->full_name;
            }
        }
        $nameOf = [];
        $rule = [];
        foreach ($aggregate['students'] as $s) {
            $nameOf[$s['pseudonym']] = $names[$s['userId']] ?? $s['pseudonym'];
            if ($s['stuckReasons'] !== []) {
                $rule[] = ['student' => $nameOf[$s['pseudonym']], 'reasons' => array_map([StuckRule::class, 'describe'], $s['stuckReasons'])];
            }
        }

        $row = DB::table('class_ai_summaries')->where('class_id', $classId)->orderByDesc('created_at')->first();
        $summary = null;
        if ($row !== null) {
            $result = json_decode((string) $row->result_json, true) ?: [];
            $drafts = DB::table('feedback_drafts')->where('summary_id', $row->id)->where('class_id', $classId)->orderBy('created_at')->get();
            $studentName = static fn (string $uid): string => $names[$uid] ?? 'Mahasiswa';
            $summary = [
                'createdAt' => (string) $row->created_at,
                'simulated' => str_contains(strtolower((string) $row->provider), 'mock'),
                'ringkasan' => (string) ($result['ringkasan'] ?? ''),
                'tertinggal' => array_map(static fn (array $i): array => ['student' => $nameOf[$i['pseudonim']] ?? 'Mahasiswa', 'alasan' => $i['alasan']], $result['tertinggal'] ?? []),
                'tersulit' => $result['tersulit'] ?? [],
                'kesalahpahaman' => $result['kesalahpahaman'] ?? [],
                'drafts' => $drafts->map(fn ($d): array => [
                    'id' => (string) $d->id, 'student' => $studentName((string) $d->student_id), 'body' => (string) $d->body, 'status' => (string) $d->status,
                ])->all(),
            ];
        }

        return [
            'summary' => $summary,
            'rule' => ['threshold' => ['wrong' => StuckRule::WRONG_STREAK, 'idleDays' => StuckRule::IDLE_DAYS], 'students' => $rule],
            'challenges' => array_map(static fn (array $c): array => [
                'id' => $c['id'], 'title' => $c['title'], 'started' => $c['started'], 'solved' => $c['solved'], 'avgWrong' => $c['avgWrong'],
            ], array_slice($aggregate['challenges'], 0, 5)),
        ];
    }

    public function decideDraft(string $draftId, string $decision, string $actorId, string $actorRole, string $correlationId): void
    {
        if (! in_array($decision, ['setuju', 'tolak'], true)) {
            throw new AppErrorException(422, 'VALIDATION_ERROR', 'Keputusan tidak dikenal.');
        }
        $draft = DB::table('feedback_drafts')->where('id', $draftId)->first();
        if ($draft === null) {
            throw new AppErrorException(404, 'DRAFT_NOT_FOUND', 'Draf umpan balik tidak ditemukan.');
        }
        $this->assertOwner((string) $draft->class_id, $actorId, $actorRole);

        // Only a draft can be decided, and only once (the update is conditional so two clicks cannot both win).
        $changed = DB::table('feedback_drafts')->where('id', $draftId)->where('status', 'draf')->update([
            'status' => $decision === 'setuju' ? 'disetujui' : 'ditolak',
            'decided_by' => $actorId,
            'decided_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
        ]);
        if ($changed === 0) {
            throw new AppErrorException(409, 'DRAFT_ALREADY_DECIDED', 'Draf ini sudah diputuskan.');
        }

        if ($decision === 'setuju') {
            $this->logLearningEvent($actorId, 'umpan_balik_disetujui', null, ['decision' => 'disetujui'], $correlationId);
        }
        $this->securityLog->recordSecurityEvent([
            'eventType' => 'lecturer_decided_feedback_draft', 'source' => 'class_summary', 'severity' => 'low',
            'userId' => $actorId, 'correlationId' => $correlationId,
            'metadata' => ['class_id' => (string) $draft->class_id, 'decision' => $decision],
        ]);
    }
}
