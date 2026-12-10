<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Concerns\LogsLearningEvents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Per-task flow for the student (T-17, data side): tasks open one at a time, hints open in order
 * per task, and score and progress are separate (finishing with every hint open still opens the
 * next task). Everything is keyed by the session user, and a task id must belong to the challenge
 * in the URL. Answers are only ever compared by hash and never returned.
 */
class TaskProgressService
{
    use LogsLearningEvents;

    private const ID_PATTERN = '/^[a-z0-9-]{1,80}$/';

    public function __construct(
        private readonly ChallengeDescriptorService $descriptors,
        private readonly CryptoService $crypto,
        private readonly RateLimitService $rateLimit
    ) {}

    private function envInt(string $key, int $default): int
    {
        $value = getenv($key);

        return is_string($value) && $value !== '' ? (int) $value : $default;
    }

    /**
     * @return list<object>
     */
    private function loadTasks(string $challengeId): array
    {
        // Published check and 404 for unknown ids come from the single descriptor source.
        $this->descriptors->getDescriptorById($challengeId);

        $tasks = DB::table('tasks')->where('challenge_id', $challengeId)->orderBy('task_number')->get()->all();
        if ($tasks === []) {
            throw new AppErrorException(404, 'TASKS_NOT_AVAILABLE', 'Tantangan ini tidak memakai daftar tugas.');
        }

        return $tasks;
    }

    /**
     * @param  list<object>  $tasks
     */
    private function findTask(array $tasks, string $taskId): object
    {
        if (preg_match(self::ID_PATTERN, $taskId) === 1) {
            foreach ($tasks as $task) {
                if ((string) $task->id === $taskId) {
                    return $task;
                }
            }
        }

        throw new AppErrorException(404, 'TASK_NOT_FOUND', 'Tugas yang diminta tidak ditemukan pada tantangan ini.');
    }

    /**
     * @return array<string, object> task id => progress row
     */
    private function progressRows(string $userId, string $challengeId): array
    {
        $rows = [];
        foreach (DB::table('task_progress')->where('user_id', $userId)->where('challenge_id', $challengeId)->get() as $row) {
            $rows[(string) $row->task_id] = $row;
        }

        return $rows;
    }

    /**
     * @param  list<object>  $tasks
     * @param  array<string, object>  $progress
     * @return array<string, 'completed'|'open'|'locked'> task id => state
     */
    private function states(array $tasks, array $progress): array
    {
        $states = [];
        $currentFound = false;
        foreach ($tasks as $task) {
            $id = (string) $task->id;
            if (isset($progress[$id]) && (string) $progress[$id]->status === 'completed') {
                $states[$id] = 'completed';
            } elseif (! $currentFound) {
                $states[$id] = 'open';
                $currentFound = true;
            } else {
                $states[$id] = 'locked';
            }
        }

        return $states;
    }

    private function pointsAfterDeduction(int $basePoints, int $deductionPercent): int
    {
        return max(0, (int) round($basePoints * (100 - $deductionPercent) / 100));
    }

    /**
     * @return array<int, array{id: string, content: string, deduction: int, opened: bool}> hint level => hint
     */
    private function hintsFor(string $userId, string $taskId): array
    {
        $opened = DB::table('hint_openings')->where('user_id', $userId)->where('task_id', $taskId)->pluck('hint_id')->all();
        $opened = array_flip(array_map('strval', $opened));

        $hints = [];
        foreach (DB::table('hints')->where('task_id', $taskId)->orderBy('hint_level')->get() as $h) {
            $hints[(int) $h->hint_level] = [
                'id' => (string) $h->id,
                'content' => (string) $h->content,
                'deduction' => (int) $h->deduction_percent,
                'opened' => isset($opened[(string) $h->id]),
            ];
        }

        return $hints;
    }

    /**
     * @param  array<int, array{id: string, content: string, deduction: int, opened: bool}>  $hints
     */
    private function highestDeduction(array $hints): int
    {
        $max = 0;
        foreach ($hints as $h) {
            if ($h['opened']) {
                $max = max($max, $h['deduction']);
            }
        }

        return $max;
    }

    private function ensureProgressRow(string $userId, object $task): bool
    {
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');

        return DB::affectingStatement(
            "INSERT IGNORE INTO task_progress (id, user_id, task_id, challenge_id, status, attempts_count, awarded_points, created_at, updated_at)
             VALUES (?, ?, ?, ?, 'pending', 0, 0, ?, ?)",
            [(string) Str::uuid(), $userId, (string) $task->id, (string) $task->challenge_id, $now, $now]
        ) > 0;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function listTasks(array $ctx, string $challengeId, ?string $correlationId = null): array
    {
        $userId = (string) $ctx['user']['id'];
        $tasks = $this->loadTasks($challengeId);
        $progress = $this->progressRows($userId, $challengeId);
        $states = $this->states($tasks, $progress);

        // The task that becomes open is started once; asking for the list again changes nothing.
        foreach ($tasks as $task) {
            if ($states[(string) $task->id] === 'open') {
                if ($this->ensureProgressRow($userId, $task)) {
                    $this->logLearningEvent($userId, 'tugas_mulai', $challengeId, [
                        'task_number' => (int) $task->task_number,
                        'type' => (string) $task->type,
                    ], $correlationId, (string) $task->id);
                    $progress = $this->progressRows($userId, $challengeId);
                }
                break;
            }
        }

        $out = [];
        $completed = 0;
        foreach ($tasks as $task) {
            $id = (string) $task->id;
            $state = $states[$id];
            $base = (int) $task->base_points;
            $item = [
                'id' => $id,
                'number' => (int) $task->task_number,
                'type' => (string) $task->type,
                'basePoints' => $base,
                'status' => $state,
                'needsBilik' => (string) $task->type !== 'teks',
                'question' => null,
                'currentPoints' => null,
                'awardedPoints' => null,
                'attempts' => 0,
                'hints' => [],
            ];

            if ($state !== 'locked') {
                $hints = $this->hintsFor($userId, $id);
                $item['question'] = (string) $task->question;
                $item['attempts'] = (int) ($progress[$id]->attempts_count ?? 0);
                $item['currentPoints'] = $this->pointsAfterDeduction($base, $this->highestDeduction($hints));
                foreach ($hints as $level => $h) {
                    $previousOpened = $level === 1 || ($hints[$level - 1]['opened'] ?? false);
                    $item['hints'][] = [
                        'level' => $level,
                        'deductionPercent' => $h['deduction'],
                        'unlocked' => $h['opened'],
                        'canUnlock' => $state === 'open' && ! $h['opened'] && $previousOpened,
                        // Hint text only after the student opened it.
                        'text' => $h['opened'] ? $h['content'] : null,
                    ];
                }
            }
            if ($state === 'completed') {
                $completed++;
                $item['awardedPoints'] = (int) $progress[$id]->awarded_points;
            }
            $out[] = $item;
        }

        return [
            'ok' => true,
            'challengeId' => $challengeId,
            'total' => count($tasks),
            'completedCount' => $completed,
            'challengeCompleted' => $completed === count($tasks),
            'tasks' => $out,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function unlockHint(array $ctx, string $challengeId, string $taskId, int $level, ?string $correlationId = null): array
    {
        $userId = (string) $ctx['user']['id'];
        $corrId = $correlationId ?? ($ctx['correlationId'] ?? null);
        $tasks = $this->loadTasks($challengeId);
        $task = $this->findTask($tasks, $taskId);
        $this->assertOpen($tasks, $task, $userId, $challengeId);

        if (! in_array($level, [1, 2, 3], true)) {
            throw new AppErrorException(400, 'INVALID_HINT_LEVEL', 'Tingkat petunjuk harus bernilai 1, 2, atau 3.');
        }

        $result = DB::transaction(function () use ($userId, $task, $level, $challengeId): array {
            $this->ensureProgressRow($userId, $task);
            // Serialise concurrent unlocks and answers for this student and task.
            $progress = DB::selectOne('SELECT status FROM task_progress WHERE user_id = ? AND task_id = ? FOR UPDATE', [$userId, (string) $task->id]);
            if ($progress === null || (string) $progress->status === 'completed') {
                throw new AppErrorException(409, 'TASK_ALREADY_COMPLETED', 'Tugas ini sudah selesai.');
            }

            $hints = $this->hintsFor($userId, (string) $task->id);
            if (! isset($hints[$level])) {
                throw new AppErrorException(404, 'HINT_NOT_FOUND', 'Tugas ini tidak memiliki petunjuk pada tingkat tersebut.');
            }

            $before = $this->pointsAfterDeduction((int) $task->base_points, $this->highestDeduction($hints));
            $newlyOpened = false;
            if (! $hints[$level]['opened']) {
                if ($level > 1 && ! ($hints[$level - 1]['opened'] ?? false)) {
                    throw new AppErrorException(400, 'HINT_PREREQUISITE_REQUIRED', 'Buka petunjuk tingkat sebelumnya lebih dulu.');
                }
                HintQuota::assertCanOpenAnother($userId, $challengeId);
                $after = $this->pointsAfterDeduction((int) $task->base_points, max($this->highestDeduction($hints), $hints[$level]['deduction']));
                DB::table('hint_openings')->insert([
                    'id' => (string) Str::uuid(),
                    'user_id' => $userId,
                    'hint_id' => $hints[$level]['id'],
                    'task_id' => (string) $task->id,
                    'challenge_id' => (string) $task->challenge_id,
                    'points_before' => $before,
                    'points_after' => $after,
                    'deduction_applied' => $hints[$level]['deduction'],
                    'opened_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
                ]);
                $newlyOpened = true;
            } else {
                $after = $before;
            }

            return [
                'newlyOpened' => $newlyOpened,
                'before' => $before,
                'after' => $after,
                'hint' => ['level' => $level, 'text' => $hints[$level]['content'], 'deductionPercent' => $hints[$level]['deduction'], 'projectedPoints' => $after],
            ];
        });

        if ($result['newlyOpened']) {
            $this->logLearningEvent($userId, 'petunjuk_dibuka', $challengeId, [
                'task_number' => (int) $task->task_number,
                'level' => $level,
                'score_before' => $result['before'],
                'score_after' => $result['after'],
            ], $corrId, (string) $task->id);
        }

        return $result['hint'];
    }

    /**
     * @param  list<object>  $tasks
     */
    private function assertOpen(array $tasks, object $task, string $userId, string $challengeId): void
    {
        $state = $this->states($tasks, $this->progressRows($userId, $challengeId))[(string) $task->id];
        if ($state === 'locked') {
            throw new AppErrorException(403, 'TASK_LOCKED', 'Selesaikan tugas sebelumnya lebih dulu.');
        }
        if ($state === 'completed') {
            throw new AppErrorException(409, 'TASK_ALREADY_COMPLETED', 'Tugas ini sudah selesai.');
        }
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function answer(array $ctx, string $challengeId, string $taskId, string $rawAnswer, ?string $ipHash = null, ?string $correlationId = null): array
    {
        $userId = (string) $ctx['user']['id'];
        $corrId = $this->securityCorrelation($correlationId ?? ($ctx['correlationId'] ?? null));
        $tasks = $this->loadTasks($challengeId);
        $task = $this->findTask($tasks, $taskId);
        $this->assertOpen($tasks, $task, $userId, $challengeId);

        if ((string) $task->type !== 'teks') {
            throw new AppErrorException(422, 'TASK_NEEDS_BILIK', 'Tugas ini membutuhkan bilik dan belum dapat dijawab.');
        }
        $expected = (string) ($task->expected_answer_hash ?? '');
        if ($expected === '') {
            throw new AppErrorException(422, 'TASK_NOT_CONFIGURED', 'Tugas ini belum memiliki kunci jawaban.');
        }
        $answer = trim($rawAnswer);
        if ($answer === '' || strlen($answer) > 160) {
            throw new AppErrorException(422, 'INVALID_INPUT', 'Jawaban wajib diisi dan paling panjang 160 karakter.');
        }

        $maxPerWindow = max(1, $this->envInt('FLAG_RATE_LIMIT_MAX_PER_MINUTE', 5));
        $window = max(1, $this->envInt('FLAG_RATE_LIMIT_WINDOW_SECONDS', 60));
        $limit = $this->rateLimit->consumeRateLimit([
            'action' => 'flag_submit',
            'subjectKey' => "task:{$userId}:{$taskId}",
            'limit' => $maxPerWindow,
            'windowSeconds' => $window,
            'correlationId' => $corrId,
            'userId' => $userId,
            'ipHash' => $ipHash,
        ]);
        if (! $limit['allowed']) {
            $retry = max(1, (int) $limit['retryAfterSeconds']);

            return [
                'ok' => false,
                'statusCode' => 429,
                'code' => 'TASK_ANSWER_RATE_LIMITED',
                'retryAfterSeconds' => $retry,
                'message' => "Terlalu banyak percobaan (maksimal {$maxPerWindow} kali per menit). Tunggu {$retry} detik sebelum mencoba lagi.",
            ];
        }

        $submittedHash = $this->crypto->sha256Hex(strtolower($answer));
        $correct = $this->crypto->constantTimeEquals($expected, $submittedHash);

        $outcome = DB::transaction(function () use ($userId, $task, $correct, $challengeId, $tasks): array {
            $this->ensureProgressRow($userId, $task);
            $row = DB::selectOne('SELECT status, attempts_count FROM task_progress WHERE user_id = ? AND task_id = ? FOR UPDATE', [$userId, (string) $task->id]);
            if ($row === null || (string) $row->status === 'completed') {
                throw new AppErrorException(409, 'TASK_ALREADY_COMPLETED', 'Tugas ini sudah selesai.');
            }

            $attempts = (int) $row->attempts_count + 1;
            $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');

            if (! $correct) {
                DB::update('UPDATE task_progress SET attempts_count = ?, updated_at = ? WHERE user_id = ? AND task_id = ?', [$attempts, $now, $userId, (string) $task->id]);

                return ['correct' => false, 'attempts' => $attempts, 'awarded' => null, 'completedAll' => false];
            }

            $awarded = $this->pointsAfterDeduction((int) $task->base_points, $this->highestDeduction($this->hintsFor($userId, (string) $task->id)));
            DB::update(
                "UPDATE task_progress SET status = 'completed', attempts_count = ?, awarded_points = ?, completed_at = ?, updated_at = ? WHERE user_id = ? AND task_id = ?",
                [$attempts, $awarded, $now, $now, $userId, (string) $task->id]
            );

            $remaining = DB::table('task_progress')->where('user_id', $userId)->where('challenge_id', $challengeId)->where('status', 'completed')->count();
            $completedAll = $remaining === count($tasks);
            if ($completedAll) {
                $this->writeScore($userId, $challengeId, $tasks, $now);
            }

            return ['correct' => true, 'attempts' => $attempts, 'awarded' => $awarded, 'completedAll' => $completedAll];
        });

        $this->logLearningEvent($userId, 'jawaban_dikirim', $challengeId, [
            'task_number' => (int) $task->task_number,
            'verdict' => $outcome['correct'] ? 'correct' : 'incorrect',
            'attempt' => $outcome['attempts'],
        ], $corrId, (string) $task->id);

        $next = null;
        if ($outcome['correct'] && ! $outcome['completedAll']) {
            $next = (int) $task->task_number + 1;
        }

        return [
            'ok' => true,
            'statusCode' => 200,
            'correct' => $outcome['correct'],
            'attempts' => $outcome['attempts'],
            'awardedPoints' => $outcome['awarded'],
            'nextTaskNumber' => $next,
            'challengeCompleted' => $outcome['completedAll'],
            'message' => $outcome['correct'] ? 'Jawaban tepat.' : 'Jawaban belum tepat. Coba lagi atau buka petunjuk.',
        ];
    }

    private function securityCorrelation(?string $id): string
    {
        return $id !== null && $id !== '' ? $id : (string) Str::uuid();
    }

    /**
     * One user_scores row per challenge, so the leaderboard and the lecturer report need no change.
     *
     * @param  list<object>  $tasks
     */
    private function writeScore(string $userId, string $challengeId, array $tasks, string $now): void
    {
        $base = 0;
        foreach ($tasks as $t) {
            $base += (int) $t->base_points;
        }
        $total = (int) DB::table('task_progress')->where('user_id', $userId)->where('challenge_id', $challengeId)->sum('awarded_points');
        $highest = (int) (DB::selectOne(
            'SELECT COALESCE(MAX(h.hint_level), 0) AS lvl FROM hint_openings o JOIN hints h ON h.id = o.hint_id WHERE o.user_id = ? AND o.challenge_id = ?',
            [$userId, $challengeId]
        )->lvl ?? 0);
        $ratio = $base > 0 ? round(max(0.0, 1.0 - ($total / $base)), 4) : 0.0;

        DB::affectingStatement(
            'INSERT IGNORE INTO user_scores (id, user_id, challenge_id, base_points, highest_hint_level, hint_deduction_ratio, code_analysis_points, final_score, solved_at, correlation_id, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)',
            [(string) Str::uuid(), $userId, $challengeId, $base, min(3, $highest), $ratio, $total, $now, (string) Str::uuid(), $now]
        );
    }

    /**
     * What the Mentor may know about the student's work: the question of the task that is open and
     * the hints the student already opened. Never an answer, never a closed hint.
     *
     * @return array{number: int, question: string, hints: list<array{level: int, text: string}>}|null
     */
    public function openTaskContext(string $userId, string $challengeId): ?array
    {
        $tasks = DB::table('tasks')->where('challenge_id', $challengeId)->orderBy('task_number')->get()->all();
        if ($tasks === []) {
            return null;
        }
        $states = $this->states($tasks, $this->progressRows($userId, $challengeId));
        foreach ($tasks as $task) {
            if ($states[(string) $task->id] === 'open') {
                $hints = [];
                foreach ($this->hintsFor($userId, (string) $task->id) as $level => $h) {
                    if ($h['opened']) {
                        $hints[] = ['level' => $level, 'text' => $h['content']];
                    }
                }

                return ['number' => (int) $task->task_number, 'question' => (string) $task->question, 'hints' => $hints];
            }
        }

        return null;
    }
}
