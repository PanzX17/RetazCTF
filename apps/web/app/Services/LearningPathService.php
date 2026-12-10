<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Concerns\LogsLearningEvents;
use App\Support\Elo;
use App\Support\LearningPath;
use Illuminate\Support\Facades\DB;

/**
 * The learning adapter (role 5, "Penyesuai belajar"): a system role, no LLM. It estimates proficiency per OWASP
 * category with Elo from facts the platform already holds (solves and the help used, and repeated wrong answers
 * on a challenge left unfinished) and proposes the next challenge. A student with no history gets the plain rule.
 * It only proposes; the student chooses. Showings and clicks go to learning_events.
 */
class LearningPathService
{
    use LogsLearningEvents;

    /** Wrong answers on one unfinished challenge that count as one failed attempt. */
    public const FAILURE_AFTER_WRONG_ANSWERS = 3;

    /** Score of a solve by the highest hint level opened: 0 hints = 1.0 ... 3 hints = 0.4. */
    private const SOLVE_SCORE = [0 => 1.0, 1 => 0.8, 2 => 0.6, 3 => 0.4];

    public function __construct(private readonly ChallengeScoringService $challenges) {}

    /**
     * Elo rating per OWASP category, replayed in time order. A category without history starts from the average
     * of the categories seen so far.
     *
     * @return array<string, float>
     */
    public function ratingsFor(string $userId): array
    {
        $observations = [];

        $solved = DB::select(
            'SELECT c.id, c.owasp_category, c.skill_level, us.highest_hint_level, us.solved_at AS at
               FROM user_scores us JOIN challenges c ON c.id = us.challenge_id
              WHERE us.user_id = ? AND us.solved_at IS NOT NULL',
            [$userId]
        );
        $solvedIds = [];
        foreach ($solved as $row) {
            $solvedIds[(string) $row->id] = true;
            $observations[] = [
                'at' => (string) $row->at, 'category' => (string) $row->owasp_category, 'level' => (string) $row->skill_level,
                'score' => self::SOLVE_SCORE[min(3, max(0, (int) $row->highest_hint_level))],
            ];
        }

        $wrong = DB::select(
            "SELECT c.id, c.owasp_category, c.skill_level, COUNT(*) AS n, MAX(le.created_at) AS at
               FROM learning_events le JOIN challenges c ON c.id = le.challenge_id
              WHERE le.user_id = ? AND le.event_type = 'jawaban_dikirim'
                AND JSON_UNQUOTE(JSON_EXTRACT(le.payload_json, '\$.verdict')) = 'incorrect'
              GROUP BY c.id, c.owasp_category, c.skill_level
             HAVING COUNT(*) >= ?",
            [$userId, self::FAILURE_AFTER_WRONG_ANSWERS]
        );
        foreach ($wrong as $row) {
            if (isset($solvedIds[(string) $row->id])) {
                continue;
            }
            $observations[] = ['at' => (string) $row->at, 'category' => (string) $row->owasp_category, 'level' => (string) $row->skill_level, 'score' => 0.0];
        }

        usort($observations, static fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        $ratings = [];
        foreach ($observations as $o) {
            $current = $ratings[$o['category']] ?? ($ratings === [] ? Elo::DEFAULT_RATING : array_sum($ratings) / count($ratings));
            $ratings[$o['category']] = Elo::update($current, LearningPath::difficulty($o['level']), $o['score']);
        }

        return $ratings;
    }

    /**
     * @return array{challengeId: string, title: string, level: string, category: string, method: string, reason: string}|null
     */
    public function recommendFor(string $userId): ?array
    {
        $list = $this->challenges->listPublishedChallengesForUser($userId);
        $catalog = [];
        $finished = [];
        $titles = [];
        foreach ($list as $item) {
            // Class quizzes are set by the lecturer, so they are never recommended.
            if (empty($item['classQuiz'])) {
                $catalog[] = ['id' => $item['id'], 'category' => $item['owaspCategory'], 'level' => $item['skillLevel']];
            }
            $titles[$item['id']] = $item['title'];
            if (! empty($item['solved'])) {
                $finished[] = $item['id'];
            }
        }

        $ratings = $this->ratingsFor($userId);
        if ($ratings === []) {
            // No history yet: start from the level the student chose after the placement test (Pemula by default).
            $chosen = (string) (DB::table('users')->where('id', $userId)->value('skill_level') ?? 'Pemula');
            $pick = LearningPath::forLevel($catalog, $finished, $chosen);
            $method = 'aturan';
            $reason = $chosen === 'Pemula'
                ? 'Tantangan paling dasar yang belum Anda selesaikan. Mulai dari sini, lalu saran berikutnya menyesuaikan hasil Anda.'
                : 'Tantangan tingkat '.($pick['level'] ?? $chosen).' sesuai tingkat awal yang Anda pilih. Saran berikutnya menyesuaikan hasil Anda.';
        } else {
            $pick = LearningPath::byElo($catalog, $ratings, $finished);
            $method = 'elo';
            $reason = 'Tingkat '.($pick['level'] ?? '').' pada kategori '.($pick['category'] ?? '')
                .' sesuai dengan hasil Anda sejauh ini: cukup menantang tanpa terlalu sulit.';
        }
        if ($pick === null) {
            return null;
        }

        return [
            'challengeId' => $pick['id'], 'title' => $titles[$pick['id']], 'level' => $pick['level'],
            'category' => $pick['category'], 'method' => $method, 'reason' => $reason,
        ];
    }

    /** @param array{challengeId: string, level: string, method: string} $rec */
    public function logShown(string $userId, array $rec, ?string $correlationId = null): void
    {
        $this->logLearningEvent($userId, 'rekomendasi_tampil', $rec['challengeId'], ['method' => $rec['method'], 'level' => $rec['level']], $correlationId);
    }

    public function logClicked(string $userId, string $challengeId, string $method, ?string $correlationId = null): void
    {
        $exists = DB::table('challenges')->where('id', $challengeId)->where('status', 'published')->whereNull('lecturer_id')->exists();
        if (! $exists) {
            throw new AppErrorException(404, 'CHALLENGE_NOT_FOUND', 'Tantangan tidak ditemukan.');
        }
        $this->logLearningEvent($userId, 'rekomendasi_diklik', $challengeId, ['method' => $method], $correlationId);
    }
}
