<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * The numbers on the student dashboard. Everything here belongs to the signed-in user: scores and badges
 * are read by user id, and the class rank exposes only the user's own position and the class size, never
 * another student's name or score.
 */
final class DashboardSummaryService
{
    public function __construct(private readonly LecturerReportingService $reporting) {}

    /**
     * @param  list<array<string, mixed>>  $challenges  Result of ChallengeScoringService::listPublishedChallengesForUser.
     * @return array{selesai: int, tersedia: int, totalSkor: int, lencana: int, peringkat: array{posisi: int, dari: int, kelas: string}|null}
     */
    public function forStudent(string $userId, string $role, array $challenges): array
    {
        $selesai = 0;
        foreach ($challenges as $challenge) {
            if (! empty($challenge['solved'])) {
                $selesai++;
            }
        }

        return [
            'selesai' => $selesai,
            'tersedia' => count($challenges),
            'totalSkor' => (int) DB::table('user_scores')->where('user_id', $userId)->sum('final_score'),
            'lencana' => (int) DB::table('user_badges')->where('user_id', $userId)->count(),
            'peringkat' => $this->classRank($userId, $role),
        ];
    }

    /** @return array{posisi: int, dari: int, kelas: string}|null */
    private function classRank(string $userId, string $role): ?array
    {
        $membership = DB::table('class_memberships')
            ->where('user_id', $userId)
            ->where('role_in_class', 'mahasiswa')
            ->orderBy('created_at')
            ->first();
        if ($membership === null) {
            return null;
        }

        try {
            $board = $this->reporting->getClassLeaderboard((string) $membership->class_id, $userId, $role);
        } catch (\Throwable) {
            return null;
        }
        if (empty($board['enabled'])) {
            return null;
        }

        foreach ($board['students'] as $row) {
            if (($row['userId'] ?? null) === $userId) {
                return ['posisi' => (int) $row['rank'], 'dari' => count($board['students']), 'kelas' => (string) $board['className']];
            }
        }

        return null;
    }
}
