<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Concerns\LogsLearningEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Content and events of the module screens (Pahami, Briefing, ...). It reads the single descriptor
 * source and returns plain text only; the views escape everything. Nothing here can carry an
 * answer, a hint text or a flag, because the descriptor sections it reads never hold them.
 */
class ModulService
{
    use LogsLearningEvents;

    private const SLOTS = [
        'target' => 'Target',
        'celah' => 'Celah',
        'cara_kerja' => 'Cara kerja',
        'keuntungan' => 'Keuntungan bagi penyerang',
        'pertahanan' => 'Pertahanan',
    ];

    private const EVENT_LIMIT_PER_HOUR = 30;

    public function __construct(
        private readonly ChallengeDescriptorService $descriptors,
        private readonly RateLimitService $rateLimit,
        private readonly ChallengeScoringService $scoring
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function pahami(string $userId, string $challengeId, ?string $correlationId = null): array
    {
        $descriptor = $this->descriptors->getDescriptorById($challengeId);

        $this->logLearningEvent($userId, 'modul_dibuka', $challengeId, ['tahap' => 'pahami'], $correlationId);

        $card = $this->card($descriptor['kartu_serangan'] ?? null);
        $animation = $this->animation($descriptor['animasi'] ?? null);

        return [
            'id' => (string) $descriptor['id'],
            'title' => (string) $descriptor['title'],
            'skillLevel' => (string) $descriptor['skillLevel'],
            'story' => $this->story($descriptor),
            'card' => $card,
            'videoSimulation' => VideoSimulation::enabledFor($challengeId),
            'actors' => $animation['actors'] ?? [],
            'steps' => $animation['steps'] ?? [],
        ];
    }

    private const TASK_TYPES = [
        'teks' => 'Jawaban teks',
        'flag' => 'Flag dari bilik',
        'angka_acak' => 'Angka dari bilik',
    ];

    private const HINT_NAMES = [1 => 'Konsep', 2 => 'Arah', 3 => 'Langkah'];

    /**
     * What the student needs to know before starting: the mission, the task table (number, kind and
     * points only; questions stay in the Lab, one at a time) and the scoring and help rules. Every
     * number comes from stored data or the scoring config, never from fixed text.
     *
     * @return array<string, mixed>
     */
    public function briefing(string $userId, string $challengeId, ?string $correlationId = null): array
    {
        $descriptor = $this->descriptors->getDescriptorById($challengeId);
        $row = DB::table('challenges')->where('id', $challengeId)->first();

        $this->logLearningEvent($userId, 'modul_dibuka', $challengeId, ['tahap' => 'briefing'], $correlationId);

        $hasBilik = ($descriptor['mode'] ?? 'lab') === 'lab';
        $taskRows = DB::table('tasks')->where('challenge_id', $challengeId)->orderBy('task_number')->get();

        $tasks = [];
        $costs = [];
        if ($taskRows->isNotEmpty()) {
            foreach ($taskRows as $t) {
                $tasks[] = [
                    'number' => (int) $t->task_number,
                    'kind' => self::TASK_TYPES[(string) $t->type] ?? (string) $t->type,
                    'points' => (int) $t->base_points,
                ];
            }
            $levels = DB::table('hints')->where('challenge_id', $challengeId)
                ->selectRaw('hint_level, MIN(deduction_percent) AS lo, MAX(deduction_percent) AS hi')
                ->groupBy('hint_level')->orderBy('hint_level')->get();
            foreach ($levels as $l) {
                $costs[] = ['level' => (int) $l->hint_level, 'cost' => $this->percent((int) $l->lo, (int) $l->hi)];
            }
        } else {
            // A bundled challenge has no task rows: it is one flag task worth the challenge's base points.
            $base = $row !== null ? (int) $row->base_points : $this->descriptors->getBasePointsForSkillLevel((string) $descriptor['skillLevel']);
            $tasks[] = ['number' => 1, 'kind' => self::TASK_TYPES['flag'], 'points' => $base];
            foreach ([1, 2, 3] as $level) {
                $pct = (int) round($this->scoring->getHintDeductionRatio($level) * 100);
                $costs[] = ['level' => $level, 'cost' => $this->percent($pct, $pct)];
            }
        }
        foreach ($costs as $i => $c) {
            $costs[$i]['name'] = self::HINT_NAMES[$c['level']] ?? 'Tingkat '.$c['level'];
        }

        return [
            'id' => (string) $descriptor['id'],
            'title' => (string) $descriptor['title'],
            'skillLevel' => (string) $descriptor['skillLevel'],
            'story' => $this->story($descriptor),
            'minutes' => $row !== null ? (int) $row->estimated_minutes : null,
            'hasBilik' => $hasBilik,
            'bilikMinutes' => $hasBilik ? (int) ($descriptor['resources']['ttlMinutes'] ?? ($row->container_ttl_minutes ?? 60)) : null,
            'tasks' => $tasks,
            'hintCosts' => $costs,
            'totalPoints' => array_sum(array_column($tasks, 'points')),
        ];
    }

    private function percent(int $low, int $high): string
    {
        return $low === $high ? "{$low}%" : "{$low}% sampai {$high}%";
    }

    /**
     * Records that the student reached the last animation step. "Finished" means every step was
     * shown, so a count that differs from the real number of steps is refused.
     *
     * @return array<string, mixed>
     */
    public function finishAnimation(string $userId, string $challengeId, int $steps, int $durationSeconds, ?string $correlationId = null, string $stage = 'pahami'): array
    {
        if (! in_array($stage, ['pahami', 'jelaskan'], true)) {
            throw new AppErrorException(404, 'STAGE_NOT_FOUND', 'Tahap modul tidak dikenal.');
        }

        $descriptor = $this->descriptors->getDescriptorById($challengeId);
        $animation = $this->animation($descriptor['animasi'] ?? null);
        if ($animation === null) {
            throw new AppErrorException(404, 'ANIMATION_NOT_AVAILABLE', 'Tantangan ini belum memiliki animasi alur serangan.');
        }
        if ($steps !== count($animation['steps'])) {
            throw new AppErrorException(422, 'INVALID_INPUT', 'Jumlah langkah tidak sesuai dengan animasi tantangan ini.');
        }

        $limit = $this->rateLimit->consumeRateLimit([
            'action' => 'modul_event',
            'subjectKey' => "{$stage}:{$userId}:{$challengeId}",
            'limit' => self::EVENT_LIMIT_PER_HOUR,
            'windowSeconds' => 3600,
            'correlationId' => $correlationId,
            'userId' => $userId,
        ]);
        if (! $limit['allowed']) {
            throw new AppErrorException(429, 'RATE_LIMITED', 'Terlalu banyak permintaan. Coba lagi beberapa saat lagi.');
        }

        $this->logLearningEvent($userId, 'langkah_animasi_selesai', $challengeId, [
            'tahap' => $stage,
            'steps' => $steps,
            'duration_seconds' => $durationSeconds,
        ], $correlationId);

        return ['ok' => true];
    }

    /**
     * The five Kartu Serangan slots of a descriptor, or null when the card is missing or incomplete.
     *
     * @param  array<string, mixed>  $descriptor
     * @return list<array{key: string, label: string, text: string, motif: list<string>}>|null
     */
    public function attackCard(array $descriptor): ?array
    {
        return $this->card($descriptor['kartu_serangan'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $descriptor
     * @return array{actors: list<string>, steps: list<array{from: string, to: string, text: string}>}|null
     */
    public function attackAnimation(array $descriptor): ?array
    {
        return $this->animation($descriptor['animasi'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $descriptor
     */
    private function story(array $descriptor): string
    {
        $story = $descriptor['cerita'] ?? null;
        if (is_string($story) && trim($story) !== '') {
            return trim($story);
        }

        return trim((string) ($descriptor['summary'] ?? ''));
    }

    /**
     * @return list<array{key: string, label: string, text: string, motif: list<string>}>|null
     */
    private function card(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $out = [];
        foreach (self::SLOTS as $key => $label) {
            $value = $raw[$key] ?? null;
            $motif = [];
            if (is_array($value)) {
                $motif = array_values(array_filter(array_map(static fn ($m): string => is_string($m) ? trim($m) : '', (array) ($value['motif'] ?? []))));
                $value = $value['uraian'] ?? '';
            }
            $text = is_string($value) ? trim($value) : '';
            if ($text === '') {
                return null; // an incomplete card is not shown half-way
            }
            $out[] = ['key' => $key, 'label' => $label, 'text' => $text, 'motif' => $motif];
        }

        return $out;
    }

    /**
     * @return array{actors: list<string>, steps: list<array{from: string, to: string, text: string}>}|null
     */
    private function animation(mixed $raw): ?array
    {
        if (! is_array($raw) || ! is_array($raw['pelaku'] ?? null) || ! is_array($raw['langkah'] ?? null)) {
            return null;
        }

        $steps = [];
        foreach ($raw['langkah'] as $step) {
            $from = is_array($step) && is_string($step['dari'] ?? null) ? trim($step['dari']) : '';
            $to = is_array($step) && is_string($step['ke'] ?? null) ? trim($step['ke']) : '';
            $text = is_array($step) && is_string($step['teks'] ?? null) ? trim($step['teks']) : '';
            if ($from === '' || $to === '' || $text === '') {
                return null;
            }
            $steps[] = ['from' => Str::limit($from, 40, ''), 'to' => Str::limit($to, 40, ''), 'text' => $text];
        }
        if (count($steps) < 3) {
            return null;
        }

        return [
            'actors' => array_values(array_filter(array_map(static fn ($a): string => is_string($a) ? trim($a) : '', $raw['pelaku']))),
            'steps' => $steps,
        ];
    }
}
