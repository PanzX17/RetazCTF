<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Ai\AiGatewayService;
use App\Services\Concerns\LogsLearningEvents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

/**
 * The placement flow (B1). One question per screen, answers kept per attempt on the server, and an objective score
 * that gives a suggested level from 0 to 3. The answer key is read here and never leaves this class. The result is a
 * suggestion only: it sets the student's starting level, and the student can still choose another (B2).
 * Short free-text answers belong to the AI step and are not served until `placement.ai` is switched on.
 */
class PlacementService
{
    use LogsLearningEvents;

    public const LEVELS = ['Pemula', 'Dasar', 'Menengah', 'Mahir', 'Ahli'];

    /** No challenges exist above Mahir yet, so a suggestion never goes higher. */
    public const MAX_SUGGESTED = 3;

    public const DAILY_ATTEMPTS = 3;

    /** @var list<array<string, mixed>>|null */
    private ?array $bank = null;

    public function __construct(private readonly AiGatewayService $gateway) {}

    /** @return list<array<string, mixed>> */
    private function bank(): array
    {
        return $this->bank ??= Yaml::parseFile(database_path('placement/soal.yaml'))['soal'];
    }

    /** @return list<array<string, mixed>> the questions served to students, in order */
    private function served(): array
    {
        $ai = (bool) config('placement.ai', false);

        return array_values(array_filter($this->bank(), static fn (array $q): bool => $q['jenis'] !== 'singkat' || $ai));
    }

    private function now(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
    }

    private function attemptsToday(string $userId): int
    {
        $start = CarbonImmutable::now('UTC')->startOfDay()->format('Y-m-d H:i:s.v');

        return DB::table('placement_results')->where('user_id', $userId)->where('created_at', '>=', $start)->count();
    }

    private function createAttempt(string $userId): object
    {
        if ($this->attemptsToday($userId) >= self::DAILY_ATTEMPTS) {
            throw new AppErrorException(429, 'PLACEMENT_LIMIT', 'Batas percobaan tes penempatan hari ini sudah tercapai. Coba lagi besok.');
        }
        $id = (string) Str::uuid();
        DB::table('placement_results')->insert(['id' => $id, 'user_id' => $userId, 'status' => 'berjalan', 'answers_json' => '{}', 'created_at' => $this->now()]);

        return DB::table('placement_results')->where('id', $id)->first();
    }

    private function latest(string $userId, bool $lock = false): ?object
    {
        $q = DB::table('placement_results')->where('user_id', $userId)->orderByDesc('created_at')->orderByDesc('id');

        return ($lock ? $q->lockForUpdate() : $q)->first();
    }

    /** @param  array<string, string>  $answers */
    private function nextQuestion(array $answers): ?array
    {
        foreach ($this->served() as $q) {
            if (! array_key_exists($q['id'], $answers)) {
                return $q;
            }
        }

        return null;
    }

    /**
     * What the screen needs: the current question without any key, or the finished result.
     *
     * @return array<string, mixed>
     */
    public function state(string $userId): array
    {
        $row = $this->latest($userId);
        if ($row === null) {
            $row = $this->createAttempt($userId);
        }
        if ($row->status !== 'berjalan') {
            return ['ok' => true, 'done' => true, 'result' => $this->resultOf($row)];
        }

        $answers = (array) json_decode((string) $row->answers_json, true);
        $next = $this->nextQuestion($answers);
        $total = count($this->served());

        return [
            'ok' => true,
            'done' => false,
            'position' => count($answers) + 1,
            'total' => $total,
            'question' => $this->publicQuestion($next),
        ];
    }

    /** @return array<string, mixed> */
    private function publicQuestion(?array $q): array
    {
        $out = ['id' => $q['id'], 'jenis' => $q['jenis'], 'teks' => $q['teks']];
        if (isset($q['pilihan'])) {
            $out['pilihan'] = $q['pilihan'];
        }
        if ($q['jenis'] === 'singkat') {
            $out['maks'] = (int) ($q['maks'] ?? 400);
        }

        return $out;
    }

    /** Starts a new attempt after a finished one. An attempt still running is returned as is. */
    public function start(string $userId): array
    {
        return DB::transaction(function () use ($userId): array {
            $row = $this->latest($userId, true);
            if ($row === null || $row->status !== 'berjalan') {
                $this->createAttempt($userId);
            }

            return $this->state($userId);
        });
    }

    /**
     * Stores one answer and moves on. A right and a wrong answer return the same shape, so the response says nothing
     * about correctness.
     *
     * @return array{ok: bool, done: bool}
     */
    public function answer(string $userId, string $questionId, string $value, ?string $correlationId = null): array
    {
        // A short answer is rated outside the transaction so no row stays locked during the model call. Order and
        // validity are checked first, so a bad request never reaches the model.
        $rating = null;
        $row = $this->latest($userId);
        if ($row !== null && $row->status === 'berjalan') {
            $next = $this->nextQuestion((array) json_decode((string) $row->answers_json, true));
            if ($next !== null && $next['id'] === $questionId && $next['jenis'] === 'singkat') {
                $this->assertValid($next, $value);
                $res = $this->gateway->ratePlacementAnswer($userId, (string) $next['teks'], $value, $correlationId);
                $rating = $res['ok'] ? (int) $res['score'] : null;
            }
        }

        return DB::transaction(function () use ($userId, $questionId, $value, $correlationId, $rating): array {
            $row = $this->latest($userId, true);
            if ($row === null || $row->status !== 'berjalan') {
                throw new AppErrorException(409, 'PLACEMENT_NOT_RUNNING', 'Tidak ada tes penempatan yang sedang berjalan.');
            }
            $answers = (array) json_decode((string) $row->answers_json, true);
            $next = $this->nextQuestion($answers);
            if ($next === null || $next['id'] !== $questionId) {
                throw new AppErrorException(422, 'PLACEMENT_OUT_OF_ORDER', 'Pertanyaan ini bukan pertanyaan yang sedang dijawab.');
            }
            $this->assertValid($next, $value);

            // A short answer text is never kept: only its rating "ai:0..2", or "-" when no rating was possible.
            $answers[$questionId] = $next['jenis'] === 'singkat' ? ($rating === null ? '-' : 'ai:'.$rating) : $value;
            DB::table('placement_results')->where('id', $row->id)->update(['answers_json' => json_encode($answers)]);

            if ($this->nextQuestion($answers) !== null) {
                return ['ok' => true, 'done' => false];
            }
            $this->finish($row, $userId, $answers, $correlationId);

            return ['ok' => true, 'done' => true];
        });
    }

    /** @param  array<string, mixed>  $q */
    private function assertValid(array $q, string $value): void
    {
        $ok = match ($q['jenis']) {
            'pilihan_ganda', 'skala' => array_key_exists($value, array_map('strval', array_combine(array_map('strval', array_keys($q['pilihan'])), $q['pilihan']))),
            'singkat' => $value !== '' && mb_strlen($value) <= (int) ($q['maks'] ?? 400),
            default => false,
        };
        if (! $ok) {
            throw new AppErrorException(422, 'PLACEMENT_INVALID_ANSWER', 'Jawaban tidak valid untuk pertanyaan ini.');
        }
    }

    /**
     * Objective score per level; a level is passed with at least half right. The suggestion is the first level not
     * passed, so a gap at a low level stops the climb. Passing every level gives the cap.
     *
     * @param  array<string, string>  $answers
     * @return array{correct: int, total: int, level: int}
     */
    private function score(array $answers): array
    {
        $perLevel = [];
        $correct = 0;
        $total = 0;
        foreach ($this->bank() as $q) {
            if ($q['jenis'] !== 'pilihan_ganda') {
                continue;
            }
            $level = (int) $q['tingkat'];
            $perLevel[$level]['n'] = ($perLevel[$level]['n'] ?? 0) + 1;
            $perLevel[$level]['c'] = $perLevel[$level]['c'] ?? 0;
            $total++;
            if (($answers[$q['id']] ?? null) === $q['kunci']) {
                $perLevel[$level]['c']++;
                $correct++;
            }
        }
        ksort($perLevel);
        $suggested = self::MAX_SUGGESTED;
        foreach ($perLevel as $level => $s) {
            if ($s['c'] * 2 < $s['n']) {
                $suggested = min($level, self::MAX_SUGGESTED);
                break;
            }
        }

        return ['correct' => $correct, 'total' => $total, 'level' => $suggested];
    }

    /**
     * The AI moves the suggestion only when it rated every short question and agreed on all of them: +1 when all were
     * clear (2), -1 when all were empty or wrong (0), otherwise 0. A missing rating, for any reason, gives 0, so the
     * objective score stands alone.
     *
     * @param  array<string, string>  $answers
     */
    private function aiDelta(array $answers): int
    {
        $short = array_filter($this->served(), static fn (array $q): bool => $q['jenis'] === 'singkat');
        if ($short === []) {
            return 0;
        }
        $ratings = [];
        foreach ($short as $q) {
            if (! preg_match('/^ai:([0-2])$/', (string) ($answers[$q['id']] ?? ''), $m)) {
                return 0;
            }
            $ratings[] = (int) $m[1];
        }

        return min($ratings) === 2 ? 1 : (max($ratings) === 0 ? -1 : 0);
    }

    /** @param  array<string, string>  $answers */
    private function finish(object $row, string $userId, array $answers, ?string $correlationId): void
    {
        $s = $this->score($answers);
        $delta = $this->aiDelta($answers);
        // The AI may move the objective suggestion by one level at most, and never past the cap or below Pemula.
        $s['level'] = max(0, min(self::MAX_SUGGESTED, $s['level'] + $delta));
        DB::table('placement_results')->where('id', $row->id)->update([
            'status' => 'selesai', 'objective_correct' => $s['correct'], 'objective_total' => $s['total'],
            'suggested_level' => $s['level'], 'completed_at' => $this->now(),
        ]);
        DB::table('users')->where('id', $userId)->update(['skill_level' => self::LEVELS[$s['level']], 'updated_at' => $this->now()]);
        $this->logLearningEvent($userId, 'penempatan_selesai', null, [
            'suggested_level' => $s['level'], 'objective_correct' => $s['correct'], 'objective_total' => $s['total'], 'skipped' => false, 'ai_delta' => $delta,
        ], $correlationId);
    }

    /** Skipping keeps the level as it is (Pemula for a new account). */
    public function skip(string $userId, ?string $correlationId = null): array
    {
        return DB::transaction(function () use ($userId, $correlationId): array {
            $row = $this->latest($userId, true);
            if ($row === null || $row->status !== 'berjalan') {
                $row = $this->createAttempt($userId);
            }
            DB::table('placement_results')->where('id', $row->id)->update(['status' => 'dilewati', 'completed_at' => $this->now()]);
            $this->logLearningEvent($userId, 'penempatan_selesai', null, [
                'suggested_level' => null, 'objective_correct' => null, 'objective_total' => null, 'skipped' => true,
            ], $correlationId);

            return ['ok' => true, 'done' => true];
        });
    }

    /**
     * The student's own decision (B2). Allowed: the suggestion, any lower level, or one level above it, never past
     * Mahir. Only a finished (not skipped) attempt can be chosen on; the choice can be changed later.
     *
     * @return array{ok: bool}
     */
    public function choose(string $userId, int $level, ?string $correlationId = null): array
    {
        return DB::transaction(function () use ($userId, $level, $correlationId): array {
            $row = $this->latest($userId, true);
            if ($row === null || $row->status !== 'selesai') {
                throw new AppErrorException(409, 'PLACEMENT_NOT_FINISHED', 'Selesaikan tes penempatan dulu sebelum memilih tingkat.');
            }
            $suggested = (int) $row->suggested_level;
            if ($level < 0 || $level > $this->highestChoice($suggested)) {
                throw new AppErrorException(422, 'PLACEMENT_LEVEL_NOT_ALLOWED', 'Tingkat itu belum bisa dipilih. Pilih tingkat saran, tingkat di bawahnya, atau satu tingkat di atasnya.');
            }

            DB::table('placement_results')->where('id', $row->id)->update(['chosen_level' => $level]);
            DB::table('users')->where('id', $userId)->update(['skill_level' => self::LEVELS[$level], 'updated_at' => $this->now()]);
            $this->logLearningEvent($userId, 'tingkat_dipilih', null, ['suggested_level' => $suggested, 'chosen_level' => $level], $correlationId);

            return ['ok' => true];
        });
    }

    private function highestChoice(int $suggested): int
    {
        return min($suggested + 1, self::MAX_SUGGESTED);
    }

    /** @return array<string, mixed> */
    private function resultOf(object $row): array
    {
        if ($row->status === 'dilewati') {
            return ['skipped' => true, 'suggestedLevel' => null, 'suggestedLabel' => null, 'correct' => null, 'total' => null];
        }
        $level = (int) $row->suggested_level;

        return [
            'skipped' => false,
            'suggestedLevel' => $level,
            'suggestedLabel' => self::LEVELS[$level],
            'correct' => (int) $row->objective_correct,
            'total' => (int) $row->objective_total,
            'chosenLevel' => $row->chosen_level === null ? null : (int) $row->chosen_level,
            'options' => array_map(
                static fn (int $l): array => ['level' => $l, 'label' => self::LEVELS[$l], 'suggested' => $l === $level],
                range(0, $this->highestChoice($level))
            ),
        ];
    }
}
