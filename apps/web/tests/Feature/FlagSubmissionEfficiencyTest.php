<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ChallengeScoringService;
use App\Services\LecturerReportingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeOrchestrator;
use Tests\Support\FlagHelper;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-23: atomic flag rate limit, indexed foreign-flag lookup, no per-row queries in reporting.
 */
class FlagSubmissionEfficiencyTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const CHALLENGE = '01-berkas-cadangan-terlupa';

    /** @return list<string> SQL statements run while $fn executes */
    private function captureSql(callable $fn): array
    {
        $queries = [];
        DB::listen(function ($q) use (&$queries): void {
            $queries[] = $q->sql;
        });
        $fn();

        return $queries;
    }

    public function test_rate_limit_does_not_depend_on_reading_back_previous_submissions(): void
    {
        FakeOrchestrator::fakeSpawn();
        $s = $this->createStudentSession('t23a');
        $scoring = app(ChallengeScoringService::class);
        $scoring->spawnStubInstance($s['ctx'], self::CHALLENGE);

        $codes = [];
        for ($i = 1; $i <= 6; $i++) {
            // Wipe the audit rows between attempts: a counter that is read back from them would never trip.
            DB::table('flag_submissions')->where('user_id', $s['userId'])->delete();
            try {
                $res = $scoring->submitFlag($s['ctx'], self::CHALLENGE, "KANCIL{salah{$i}}", 'iphash', null);
                $codes[] = $res['statusCode'] ?? 200;
            } catch (\Throwable $e) {
                $codes[] = (int) ($e->statusCode ?? 500);
            }
        }

        $this->assertSame([400, 400, 400, 400, 400, 429], $codes); // five wrong flags, then the limit
    }

    public function test_the_counter_lives_in_one_atomic_row_per_user_and_challenge(): void
    {
        FakeOrchestrator::fakeSpawn();
        $s = $this->createStudentSession('t23b');
        $scoring = app(ChallengeScoringService::class);
        $scoring->spawnStubInstance($s['ctx'], self::CHALLENGE);

        for ($i = 1; $i <= 3; $i++) {
            $scoring->submitFlag($s['ctx'], self::CHALLENGE, "KANCIL{x{$i}}", 'iphash', null);
        }

        $row = DB::table('rate_limits')->where('rate_key', 'like', '%flag_submit%'.$s['userId'].'%')->first();
        $this->assertNotNull($row, 'Penghitung atomik di rate_limits tidak ditemukan');
        $this->assertSame(3, (int) $row->hit_count);
    }

    public function test_foreign_flag_lookup_filters_by_hash_instead_of_scanning_instances(): void
    {
        FakeOrchestrator::fakeSpawn();
        $a = $this->createStudentSession('t23c1');
        $b = $this->createStudentSession('t23c2');
        $scoring = app(ChallengeScoringService::class);
        $scoring->spawnStubInstance($a['ctx'], self::CHALLENGE);
        $scoring->spawnStubInstance($b['ctx'], self::CHALLENGE);

        $sql = $this->captureSql(fn () => $scoring->submitFlag($a['ctx'], self::CHALLENGE, 'KANCIL{tidak-ada}', 'iphash', null));

        $instanceQueries = array_values(array_filter($sql, fn ($q) => stripos($q, 'from `lab_instances`') !== false || stripos($q, 'from lab_instances') !== false));
        $foreign = array_values(array_filter($instanceQueries, fn ($q) => stripos($q, 'user_id <> ?') !== false || stripos($q, 'user_id != ?') !== false));
        $this->assertNotEmpty($foreign, 'Pencarian flag asing tidak ditemukan');
        foreach ($foreign as $q) {
            $this->assertMatchesRegularExpression('/flag_hash\s*=\s*\?/i', $q, 'Pencarian flag asing harus memakai WHERE flag_hash = ?');
        }
    }

    public function test_foreign_flag_is_still_detected_with_the_indexed_lookup(): void
    {
        FakeOrchestrator::fakeSpawn();
        $a = $this->createStudentSession('t23d1');
        $b = $this->createStudentSession('t23d2');
        $scoring = app(ChallengeScoringService::class);
        $scoring->spawnStubInstance($a['ctx'], self::CHALLENGE);
        $instB = $scoring->spawnStubInstance($b['ctx'], self::CHALLENGE);
        $flagB = FlagHelper::flagFor($b['userId'], self::CHALLENGE, (string) $instB['id']);

        $res = $scoring->submitFlag($a['ctx'], self::CHALLENGE, $flagB, 'iphash', null);

        $this->assertFalse($res['ok']);
        $this->assertSame('foreign_flag', $res['verdict']);
    }

    public function test_flag_hash_has_an_index(): void
    {
        $indexes = DB::select("SHOW INDEX FROM lab_instances WHERE Column_name = 'flag_hash'");
        $this->assertNotEmpty($indexes, 'lab_instances.flag_hash perlu indeks agar pencarian tidak memindai tabel (T-33 membahas indeks lain)');
    }

    public function test_integrity_signals_query_instances_once_not_once_per_score(): void
    {
        $lecturer = $this->createStudentSession('t23e');
        $classId = $lecturer['classId'];
        for ($i = 0; $i < 4; $i++) {
            $extra = $this->createStudentSession('t23e'.$i);
            DB::table('class_memberships')->insertOrIgnore([
                'id' => (string) Str::uuid(), 'user_id' => $extra['userId'], 'class_id' => $classId,
                'role_in_class' => 'mahasiswa', 'correlation_id' => (string) Str::uuid(),
            ]);
            DB::table('user_scores')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $extra['userId'], 'challenge_id' => self::CHALLENGE,
                'base_points' => 100, 'highest_hint_level' => 0, 'hint_deduction_ratio' => 0, 'code_analysis_points' => 0,
                'final_score' => 100, 'solved_at' => now()->utc()->format('Y-m-d H:i:s.v'), 'correlation_id' => (string) Str::uuid(),
            ]);
        }

        $sql = $this->captureSql(fn () => app(LecturerReportingService::class)->getIntegrityReviewSignals($classId, $lecturer['lecturerId'], 'dosen'));

        $perRow = array_filter($sql, fn ($q) => stripos($q, 'lab_instances') !== false);
        $this->assertLessThanOrEqual(1, count($perRow), 'lab_instances harus dibaca satu kali, bukan per skor');
    }
}
