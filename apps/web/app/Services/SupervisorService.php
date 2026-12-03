<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Ai\AiGatewayService;
use App\Services\Concerns\LogsLearningEvents;
use App\Support\AnomalyDetector;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The Pengawas (role 6), admin only. It PROPOSES: it scans behaviour counts, stores proposals and never acts on a
 * user. Proposals show pseudonyms. Seeing who a pseudonym is, or what a user wrote to the Pemandu, is access to
 * personal data: it needs a written reason, is written to the hash-chained admin audit, and conversation text
 * additionally needs the emergency mode (docs/KEPUTUSAN.md #19).
 */
class SupervisorService
{
    use LogsLearningEvents;

    public const WINDOW_HOURS = 24;

    public const MIN_REASON_IDENTITY = 15;

    public const MIN_REASON_CONVERSATION = 20;

    private const MAX_MESSAGES = 30;

    public function __construct(
        private readonly AiGatewayService $gateway,
        private readonly CryptoService $crypto,
        private readonly AdminAuditService $audit
    ) {}

    /**
     * @param  array{id: string, email: string}  $actor
     * @return array{scanId: string, cohort: int, proposals: int, narrative: ?string}
     */
    public function scan(array $actor, string $mode, string $correlationId): array
    {
        $since = CarbonImmutable::now('UTC')->subHours(self::WINDOW_HOURS)->format('Y-m-d H:i:s.v');

        $events = DB::table('learning_events')->where('created_at', '>=', $since)
            ->whereIn('event_type', ['jawaban_dikirim', 'patch_dikirim', 'mentor_pesan'])
            ->groupBy('user_id', 'event_type')->get(['user_id', 'event_type', DB::raw('COUNT(*) AS n')]);
        $guard = DB::table('ai_queries')->where('created_at', '>=', $since)->whereIn('role', ['mentor', 'ruang_tanya'])
            ->whereIn('guard_result', ['intercepted', 'blocked_dual_use'])->whereNotNull('user_id')
            ->groupBy('user_id')->get(['user_id', DB::raw('COUNT(*) AS n')]);

        $byUser = [];
        foreach ($events as $e) {
            $u = (string) $e->user_id;
            $byUser[$u] ??= ['submissions' => 0, 'mentor' => 0, 'guardBlocked' => 0];
            $key = $e->event_type === 'mentor_pesan' ? 'mentor' : 'submissions';
            $byUser[$u][$key] += (int) $e->n;
        }
        foreach ($guard as $g) {
            $u = (string) $g->user_id;
            $byUser[$u] ??= ['submissions' => 0, 'mentor' => 0, 'guardBlocked' => 0];
            $byUser[$u]['guardBlocked'] = (int) $g->n;
        }

        // Only students take part: staff and admin behaviour is not what this role watches.
        $students = $byUser === [] ? [] : DB::table('users')->whereIn('id', array_keys($byUser))->where('role', 'mahasiswa')
            ->get(['id', 'research_pseudonym'])->keyBy('id');
        $rows = [];
        foreach ($byUser as $uid => $m) {
            $row = $students[$uid] ?? null;
            if ($row === null) {
                continue;
            }
            $rows[] = $m + [
                'userId' => (string) $uid,
                'pseudonym' => is_string($row->research_pseudonym) && $row->research_pseudonym !== '' ? $row->research_pseudonym : $this->crypto->deriveResearchPseudonym((string) $uid),
            ];
        }

        $found = AnomalyDetector::detect($rows);

        // The same user and kind is not proposed again while an earlier proposal still waits.
        $open = DB::table('supervisor_proposals')->where('status', 'baru')->where('created_at', '>=', $since)->get(['user_id', 'kind']);
        $openKeys = [];
        foreach ($open as $o) {
            $openKeys[$o->user_id.'|'.$o->kind] = true;
        }
        $fresh = array_values(array_filter($found, static fn (array $f): bool => ! isset($openKeys[$f['userId'].'|'.$f['kind']])));

        $narrative = null;
        $provider = null;
        if ($fresh !== []) {
            $ai = $this->gateway->explainAnomalies((string) $actor['id'], $fresh, count($rows), self::WINDOW_HOURS, $correlationId);
            if ($ai['ok']) {
                $narrative = $ai['narrative'];
                $provider = $ai['provider'] ?? null;
            }
        }

        $scanId = (string) Str::uuid();
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::transaction(function () use ($scanId, $actor, $rows, $narrative, $provider, $correlationId, $now, $fresh): void {
            DB::table('supervisor_scans')->insert([
                'id' => $scanId, 'created_by' => $actor['id'], 'window_hours' => self::WINDOW_HOURS, 'cohort_size' => count($rows),
                'narrative' => $narrative, 'provider' => $provider, 'correlation_id' => $correlationId, 'created_at' => $now,
            ]);
            foreach ($fresh as $f) {
                DB::table('supervisor_proposals')->insert([
                    'id' => (string) Str::uuid(), 'scan_id' => $scanId, 'user_id' => $f['userId'], 'research_pseudonym' => $f['pseudonym'],
                    'kind' => $f['kind'], 'method' => $f['method'], 'severity' => $f['severity'],
                    'evidence_json' => json_encode($f['evidence']), 'status' => 'baru', 'created_at' => $now,
                ]);
            }
        });

        $this->logLearningEvent((string) $actor['id'], 'pengawas_pindai', null, ['cohort' => count($rows), 'proposals' => count($fresh)], $correlationId);

        return ['scanId' => $scanId, 'cohort' => count($rows), 'proposals' => count($fresh), 'narrative' => $narrative];
    }

    /**
     * Pseudonyms only: nothing here identifies a person.
     *
     * @return array{narrative: ?string, scannedAt: ?string, proposals: list<array<string, mixed>>, baseline: array<string, mixed>}
     */
    public function overview(): array
    {
        $scan = DB::table('supervisor_scans')->orderByDesc('created_at')->first();
        $rows = DB::table('supervisor_proposals')->orderByRaw("FIELD(status, 'baru', 'ditinjau', 'diabaikan')")->orderByDesc('created_at')->limit(100)->get();

        return [
            'narrative' => $scan->narrative ?? null,
            'scannedAt' => $scan->created_at ?? null,
            'proposals' => $rows->map(fn ($r): array => [
                'id' => (string) $r->id, 'pseudonym' => (string) $r->research_pseudonym, 'kind' => (string) $r->kind, 'method' => (string) $r->method,
                'severity' => (string) $r->severity, 'evidence' => json_decode((string) $r->evidence_json, true) ?: [],
                'status' => (string) $r->status, 'createdAt' => (string) $r->created_at,
            ])->all(),
            'baseline' => [
                'zThreshold' => AnomalyDetector::Z_THRESHOLD, 'minCohort' => AnomalyDetector::MIN_COHORT,
                'ceilings' => AnomalyDetector::RULE_CEILING, 'guardHits' => AnomalyDetector::GUARD_HITS,
            ],
        ];
    }

    public function setStatus(string $proposalId, string $status, string $actorId): void
    {
        if (! in_array($status, ['ditinjau', 'diabaikan'], true)) {
            throw new AppErrorException(422, 'VALIDATION_ERROR', 'Status tidak dikenal.');
        }
        $changed = DB::table('supervisor_proposals')->where('id', $proposalId)->where('status', 'baru')->update([
            'status' => $status, 'decided_by' => $actorId, 'decided_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
        ]);
        if ($changed === 0) {
            throw new AppErrorException(404, 'PROPOSAL_NOT_FOUND', 'Usulan tidak ditemukan atau sudah diputuskan.');
        }
    }

    /**
     * @param  array{id: string, email: string}  $actor
     * @param  array{ip: string, userAgent: string, mode: string, correlationId: string}  $ctx
     * @return array{name: string, email: string}
     */
    public function revealIdentity(string $proposalId, string $reason, array $actor, array $ctx): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < self::MIN_REASON_IDENTITY) {
            throw new AppErrorException(422, 'REASON_REQUIRED', 'Alasan wajib diisi, minimal '.self::MIN_REASON_IDENTITY.' karakter.');
        }
        $p = $this->proposal($proposalId);
        $user = DB::table('users')->where('id', $p->user_id)->first(['full_name', 'email']);
        if ($user === null) {
            throw new AppErrorException(404, 'USER_NOT_FOUND', 'Pengguna tidak ditemukan.');
        }

        // The audit row is written before the data is returned: no audit, no data.
        $this->auditAccess('supervisor_reveal_identity', $proposalId, $reason, [], $actor, $ctx);

        return ['name' => (string) $user->full_name, 'email' => (string) $user->email];
    }

    /**
     * @param  array{id: string, email: string}  $actor
     * @param  array{ip: string, userAgent: string, mode: string, correlationId: string}  $ctx
     * @return list<array{role: string, content: string, at: string}>
     */
    public function emergencyConversation(string $proposalId, string $reason, array $actor, array $ctx): array
    {
        if ($ctx['mode'] !== 'darurat') {
            throw new AppErrorException(403, 'EMERGENCY_MODE_REQUIRED', 'Isi percakapan hanya dapat dibuka dalam Mode Darurat.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < self::MIN_REASON_CONVERSATION) {
            throw new AppErrorException(422, 'REASON_REQUIRED', 'Alasan wajib diisi, minimal '.self::MIN_REASON_CONVERSATION.' karakter.');
        }
        $p = $this->proposal($proposalId);
        $messages = DB::table('ai_messages')->where('user_id', $p->user_id)->orderByDesc('created_at')->limit(self::MAX_MESSAGES)->get(['role', 'content', 'created_at']);

        $this->auditAccess('supervisor_read_conversation', $proposalId, $reason, ['message_count' => $messages->count()], $actor, $ctx);

        return $messages->reverse()->values()->map(fn ($m): array => [
            'role' => (string) $m->role, 'content' => mb_substr((string) $m->content, 0, 1000), 'at' => (string) $m->created_at,
        ])->all();
    }

    private function proposal(string $id): object
    {
        $p = DB::table('supervisor_proposals')->where('id', $id)->first();
        if ($p === null) {
            throw new AppErrorException(404, 'PROPOSAL_NOT_FOUND', 'Usulan tidak ditemukan.');
        }

        return $p;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  array{id: string, email: string}  $actor
     * @param  array{ip: string, userAgent: string, mode: string, correlationId: string}  $ctx
     */
    private function auditAccess(string $action, string $proposalId, string $reason, array $extra, array $actor, array $ctx): void
    {
        $this->audit->record([
            'actor_id' => $actor['id'], 'actor_email' => $actor['email'], 'operational_mode' => $ctx['mode'],
            'action' => $action, 'target_type' => 'supervisor_proposal', 'target_id' => $proposalId,
            'details' => ['reason' => $reason] + $extra, 'ip_address' => $ctx['ip'], 'user_agent' => $ctx['userAgent'],
            'correlation_id' => $ctx['correlationId'],
        ]);
    }
}
