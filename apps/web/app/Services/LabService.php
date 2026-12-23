<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Concerns\LogsLearningEvents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * View model of the Lab screen (zones Misi and Bilik). It gathers what the first paint needs and
 * decides the single primary action from the state. It never returns a flag, a flag hash, an answer
 * or a closed hint; the bilik address is only the student's own link.
 */
class LabService
{
    use LogsLearningEvents;

    public function __construct(
        private readonly ChallengeDescriptorService $descriptors,
        private readonly TaskProgressService $tasks,
        private readonly ChallengeScoringService $scoring
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function lab(string $userId, string $challengeId, ?string $correlationId = null): array
    {
        $descriptor = $this->descriptors->getDescriptorById($challengeId);
        $hasBilik = ($descriptor['mode'] ?? 'lab') === 'lab';

        $this->logLearningEvent($userId, 'modul_dibuka', $challengeId, ['tahap' => 'lab'], $correlationId);

        $story = trim((string) ($descriptor['cerita'] ?? ''));
        if ($story === '') {
            $story = trim((string) ($descriptor['summary'] ?? ''));
        }

        $out = [
            'id' => (string) $descriptor['id'],
            'title' => (string) $descriptor['title'],
            'skillLevel' => (string) $descriptor['skillLevel'],
            'story' => $story,
            'hasBilik' => $hasBilik,
            // A challenge whose patch can be verified goes on to Perbaiki; any other goes straight to Jelaskan.
            'next' => '/tantangan/'.rawurlencode((string) $descriptor['id']).($this->descriptors->hasVerifiablePatch($descriptor) ? '/perbaiki' : '/jelaskan'),
            'nextLabel' => $this->descriptors->hasVerifiablePatch($descriptor) ? 'Lanjut ke Perbaiki' : 'Lanjut ke Jelaskan',
            'bilik' => null,
            'kotak' => $this->descriptors->kotakOffer($descriptor),
            'task' => null,
            'help' => ['mode' => $hasBilik ? 'legacy' : 'task', 'hints' => [], 'done' => false, 'base' => null, 'projected' => null],
            'messages' => $this->history($userId, $challengeId),
        ];

        if ($hasBilik) {
            $solved = DB::table('user_scores')->where('user_id', $userId)->where('challenge_id', $challengeId)->whereNotNull('solved_at')->exists();
            $instance = $this->runningInstance($userId, $challengeId);
            $out['bilik'] = $instance;
            $out['solved'] = $solved;
            $out['help'] = $this->legacyHelp($userId, $descriptor, $challengeId);
            $out['primary'] = $solved
                ? ['action' => 'lanjut', 'label' => $out['nextLabel']]
                : ($instance !== null ? ['action' => 'flag', 'label' => 'Kirim flag'] : ['action' => 'spawn', 'label' => 'Jalankan bilik']);

            return $out;
        }

        try {
            $list = $this->tasks->listTasks(['user' => ['id' => $userId]], $challengeId, $correlationId);
        } catch (AppErrorException $e) {
            if ($e->errorCode !== 'TASKS_NOT_AVAILABLE') {
                throw $e;
            }
            $list = null;
        }

        if ($list === null) {
            $out['primary'] = ['action' => 'lanjut', 'label' => 'Lanjut ke Jelaskan'];
            $out['solved'] = false;

            return $out;
        }

        $open = null;
        foreach ($list['tasks'] as $task) {
            if ($task['status'] === 'open') {
                $open = $task;
                break;
            }
        }
        $out['solved'] = (bool) $list['challengeCompleted'];
        $out['help'] = ['mode' => 'task', 'hints' => [], 'done' => $open === null, 'base' => null, 'projected' => null];
        if ($open !== null) {
            foreach ($open['hints'] as $h) {
                $out['help']['hints'][] = [
                    'level' => $h['level'],
                    'name' => self::HINT_NAMES[$h['level']] ?? 'Tingkat '.$h['level'],
                    'cost' => $h['deductionPercent'],
                    'unlocked' => $h['unlocked'],
                    'canUnlock' => $h['canUnlock'],
                    'text' => $h['text'],
                ];
            }
        }
        $out['task'] = $open === null ? null : [
            'id' => $open['id'],
            'number' => $open['number'],
            'total' => $list['total'],
            'question' => $open['question'],
            'points' => $open['currentPoints'],
        ];
        $out['primary'] = $open === null
            ? ['action' => 'lanjut', 'label' => 'Lanjut ke Jelaskan']
            : ['action' => 'jawab', 'label' => 'Kirim jawaban'];

        return $out;
    }

    private const HINT_NAMES = [1 => 'Konsep', 2 => 'Arah', 3 => 'Langkah'];

    /**
     * Hints of a bundled challenge: one set for the whole challenge. A hint's text is only included
     * once the student opened it.
     *
     * @param  array<string, mixed>  $descriptor
     * @return array{mode: string, hints: list<array<string, mixed>>, done: bool, base: int, projected: int}
     */
    private function legacyHelp(string $userId, array $descriptor, string $challengeId): array
    {
        $opened = array_map('intval', DB::table('hint_unlocks')->where('user_id', $userId)->where('challenge_id', $challengeId)->pluck('hint_level')->all());
        $highest = $opened === [] ? 0 : max($opened);

        $row = DB::table('challenges')->where('id', $challengeId)->first();
        $base = $row !== null ? (int) $row->base_points : $this->descriptors->getBasePointsForSkillLevel((string) $descriptor['skillLevel']);

        $hints = [];
        foreach ((array) ($descriptor['hints'] ?? []) as $h) {
            $level = (int) $h['level'];
            $unlocked = in_array($level, $opened, true);
            $hints[] = [
                'level' => $level,
                'name' => self::HINT_NAMES[$level] ?? 'Tingkat '.$level,
                'cost' => (int) round($this->scoring->getHintDeductionRatio($level) * 100),
                'unlocked' => $unlocked,
                'canUnlock' => ! $unlocked && ($level === 1 || in_array($level - 1, $opened, true)),
                'text' => $unlocked ? (string) $h['text'] : null,
            ];
        }

        return [
            'mode' => 'legacy',
            'hints' => $hints,
            'done' => false,
            'base' => $base,
            'projected' => $this->scoring->calculateScore($base, $highest, false)['finalScore'],
        ];
    }

    /**
     * Read-only history of the Pemandu conversation (role and text only). It never creates a
     * conversation just because the page was opened.
     *
     * @return list<array{role: string, text: string}>
     */
    private function history(string $userId, string $challengeId): array
    {
        $conv = DB::selectOne(
            "SELECT id FROM ai_conversations WHERE user_id = ? AND challenge_id <=> ? AND mode = 'tantangan' AND status = 'active' ORDER BY created_at DESC LIMIT 1",
            [$userId, $challengeId]
        );
        if ($conv === null) {
            return [];
        }

        $rows = DB::select(
            'SELECT role, content FROM (SELECT role, content, created_at FROM ai_messages WHERE conversation_id = ? ORDER BY created_at DESC, (role = "assistant") DESC LIMIT 30) recent ORDER BY created_at ASC, (role = "assistant") ASC',
            [(string) $conv->id]
        );

        $out = [];
        foreach ($rows as $r) {
            if (in_array((string) $r->role, ['user', 'assistant'], true)) {
                $out[] = ['role' => (string) $r->role, 'text' => (string) $r->content];
            }
        }

        return $out;
    }

    /**
     * @return array{remainingSeconds: int, url: string}|null
     */
    private function runningInstance(string $userId, string $challengeId): ?array
    {
        $now = CarbonImmutable::now('UTC');
        $row = DB::selectOne(
            "SELECT fake_address, expires_at, kotak FROM lab_instances
             WHERE user_id = ? AND challenge_id = ? AND state = 'running' AND expires_at > ?
             ORDER BY created_at DESC LIMIT 1",
            [$userId, $challengeId, $now->format('Y-m-d H:i:s.v')]
        );
        if ($row === null) {
            return null;
        }

        return [
            'remainingSeconds' => max(1, (int) $now->diffInSeconds(CarbonImmutable::parse((string) $row->expires_at, 'UTC'), false)),
            'url' => (string) $row->fake_address,
            'kotak' => (bool) $row->kotak,
        ];
    }
}
