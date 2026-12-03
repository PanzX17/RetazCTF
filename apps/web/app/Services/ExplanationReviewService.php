<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Agreement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lecturer side of the Evaluator. The AI score is a suggestion; only the lecturer's decision counts, and the
 * two are compared with weighted kappa. Reading student text is access to personal data, so it is logged
 * (without the text). Every query is scoped to a class the actor may access.
 */
class ExplanationReviewService
{
    public const MIN_PAIRS_FOR_CONCLUSION = 30;

    private const ITEMS = ['konsep', 'dampak', 'mitigasi'];

    public function __construct(
        private readonly LecturerReportingService $reporting,
        private readonly SecurityLogService $securityLog
    ) {}

    /**
     * The latest explanation version of every student of the class that has an AI suggestion.
     *
     * @return list<array<string, mixed>>
     */
    public function listForClass(string $classId, string $actorId, string $actorRole, string $correlationId): array
    {
        $this->reporting->verifyClassAccess($classId, $actorId, $actorRole);

        $rows = DB::select(
            'SELECT e.id AS evaluation_id, me.challenge_id, me.version, me.explanation, e.ai_konsep, e.ai_dampak, e.ai_mitigasi,
                    e.ai_feedback, e.provider, e.lecturer_konsep, e.lecturer_dampak, e.lecturer_mitigasi, e.lecturer_decided_at,
                    u.research_pseudonym
               FROM explanation_evaluations e
               JOIN module_explanations me ON me.id = e.explanation_id
               JOIN class_memberships cm ON cm.user_id = me.user_id AND cm.class_id = ? AND cm.role_in_class = ?
               JOIN users u ON u.id = me.user_id
              WHERE me.version = (SELECT MAX(m2.version) FROM module_explanations m2 WHERE m2.user_id = me.user_id AND m2.challenge_id = me.challenge_id)
              ORDER BY e.created_at DESC
              LIMIT 200',
            [$classId, 'mahasiswa']
        );

        $this->securityLog->recordSecurityEvent([
            'eventType' => 'lecturer_read_explanations',
            'source' => 'lecturer_review',
            'severity' => 'low',
            'userId' => $actorId,
            'correlationId' => $correlationId,
            'metadata' => ['class_id' => $classId, 'count' => count($rows)],
        ]);

        return array_map(static fn (object $r): array => [
            'evaluationId' => (string) $r->evaluation_id,
            'challengeId' => (string) $r->challenge_id,
            'version' => (int) $r->version,
            'student' => (string) $r->research_pseudonym,
            'explanation' => (string) $r->explanation,
            'ai' => ['konsep' => (int) $r->ai_konsep, 'dampak' => (int) $r->ai_dampak, 'mitigasi' => (int) $r->ai_mitigasi],
            'aiFeedback' => (string) $r->ai_feedback,
            'simulated' => str_contains(strtolower((string) $r->provider), 'mock'),
            'lecturer' => $r->lecturer_decided_at === null ? null : [
                'konsep' => (int) $r->lecturer_konsep, 'dampak' => (int) $r->lecturer_dampak, 'mitigasi' => (int) $r->lecturer_mitigasi,
            ],
        ], $rows);
    }

    /**
     * @param  array{konsep: int, dampak: int, mitigasi: int}  $scores
     */
    public function decide(string $evaluationId, array $scores, string $actorId, string $actorRole, string $correlationId): void
    {
        if (! in_array($actorRole, ['dosen', 'admin'], true)) {
            throw new AppErrorException(403, 'FORBIDDEN_ROLE', 'Hanya dosen yang dapat memutuskan nilai penjelasan.');
        }

        $row = DB::selectOne(
            'SELECT e.id, me.user_id FROM explanation_evaluations e JOIN module_explanations me ON me.id = e.explanation_id WHERE e.id = ?',
            [$evaluationId]
        );
        if ($row === null) {
            throw new AppErrorException(404, 'EVALUATION_NOT_FOUND', 'Saran penjelasan tidak ditemukan.');
        }

        // The student must belong to a class this lecturer may access (IDOR guard).
        $classIds = DB::table('class_memberships')->where('user_id', $row->user_id)->where('role_in_class', 'mahasiswa')->pluck('class_id')->all();
        $allowed = false;
        foreach ($classIds as $classId) {
            try {
                $this->reporting->verifyClassAccess((string) $classId, $actorId, $actorRole);
                $allowed = true;
                break;
            } catch (AppErrorException) {
                continue;
            }
        }
        if (! $allowed) {
            throw new AppErrorException(403, 'FORBIDDEN_CLASS_ACCESS', 'Anda tidak memiliki izin untuk menilai penjelasan ini.');
        }

        DB::table('explanation_evaluations')->where('id', $evaluationId)->update([
            'lecturer_konsep' => $scores['konsep'],
            'lecturer_dampak' => $scores['dampak'],
            'lecturer_mitigasi' => $scores['mitigasi'],
            'lecturer_id' => $actorId,
            'lecturer_decided_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
        ]);

        $this->securityLog->recordSecurityEvent([
            'eventType' => 'lecturer_decided_explanation',
            'source' => 'lecturer_review',
            'severity' => 'low',
            'userId' => $actorId,
            'correlationId' => $correlationId,
            'metadata' => ['evaluation_id' => $evaluationId],
        ]);
    }

    /**
     * Agreement between the AI suggestion and the lecturer's decision, on decided pairs only.
     *
     * @return array<string, mixed>
     */
    public function kappaForClass(string $classId, string $actorId, string $actorRole): array
    {
        $this->reporting->verifyClassAccess($classId, $actorId, $actorRole);

        $rows = DB::select(
            'SELECT e.ai_konsep, e.ai_dampak, e.ai_mitigasi, e.lecturer_konsep, e.lecturer_dampak, e.lecturer_mitigasi
               FROM explanation_evaluations e
               JOIN module_explanations me ON me.id = e.explanation_id
               JOIN class_memberships cm ON cm.user_id = me.user_id AND cm.class_id = ? AND cm.role_in_class = ?
              WHERE e.lecturer_decided_at IS NOT NULL',
            [$classId, 'mahasiswa']
        );

        $ai = array_fill_keys(self::ITEMS, []);
        $human = array_fill_keys(self::ITEMS, []);
        foreach ($rows as $r) {
            foreach (self::ITEMS as $item) {
                $ai[$item][] = (int) $r->{'ai_'.$item};
                $human[$item][] = (int) $r->{'lecturer_'.$item};
            }
        }

        $allAi = array_merge(...array_values($ai));
        $allHuman = array_merge(...array_values($human));
        $kappa = [];
        foreach (self::ITEMS as $item) {
            $kappa[$item] = Agreement::weightedKappa($ai[$item], $human[$item]);
        }
        $kappa['overall'] = Agreement::weightedKappa($allAi, $allHuman);

        $pairs = count($rows);
        $few = $pairs < self::MIN_PAIRS_FOR_CONCLUSION;

        return [
            'ok' => true,
            'pairs' => $pairs,
            'kappa' => $kappa,
            'exactAgreement' => Agreement::exactAgreement($allAi, $allHuman),
            'tooFewForConclusion' => $few,
            'note' => $few
                ? 'Data belum cukup untuk kesimpulan (kurang dari '.self::MIN_PAIRS_FOR_CONCLUSION.' pasang). Angka ini hanya gambaran awal.'
                : 'Kappa terbobot kuadratik antara saran AI dan keputusan dosen.',
        ];
    }
}
