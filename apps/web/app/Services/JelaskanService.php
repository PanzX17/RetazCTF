<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Concerns\LogsLearningEvents;
use App\Support\SentenceCounter;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The Jelaskan screen: a replay of the attack, three summary cards taken from the Kartu Serangan, and the
 * student's own explanation. Explanations are append-only versions (latest counts, at most five) kept in
 * module_explanations; their words are never written to events or logs. No AI is called here: the Evaluator
 * (AiGatewayService::evaluateExplanation) is triggered by a separate request and only ever suggests.
 */
class JelaskanService
{
    use LogsLearningEvents;

    public const MAX_VERSIONS = 5;

    public function __construct(
        private readonly ChallengeDescriptorService $descriptors,
        private readonly ModulService $modul,
        private readonly RateLimitService $rateLimit
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jelaskan(string $userId, string $challengeId, ?string $correlationId = null): array
    {
        $descriptor = $this->descriptors->getDescriptorById($challengeId);
        $this->assertFinished($userId, $challengeId);

        $this->logLearningEvent($userId, 'modul_dibuka', $challengeId, ['tahap' => 'jelaskan'], $correlationId);

        $animation = $this->modul->attackAnimation($descriptor);
        $latest = DB::table('module_explanations')->where('user_id', $userId)->where('challenge_id', $challengeId)->orderByDesc('version')->first();

        return [
            'id' => (string) $descriptor['id'],
            'title' => (string) $descriptor['title'],
            'skillLevel' => (string) $descriptor['skillLevel'],
            'cards' => $this->cards($this->modul->attackCard($descriptor)),
            'actors' => $animation['actors'] ?? [],
            'steps' => $animation['steps'] ?? [],
            'saved' => $latest === null ? null : ['version' => (int) $latest->version, 'text' => (string) $latest->explanation],
            'suggestion' => $latest === null ? null : $this->suggestionFor((string) $latest->id),
            'maxVersions' => self::MAX_VERSIONS,
            'limits' => SentenceCounter::LIMITS,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function save(string $userId, string $challengeId, string $rawText, ?string $ipHash = null, ?string $correlationId = null): array
    {
        $this->descriptors->getDescriptorById($challengeId);
        $this->assertFinished($userId, $challengeId);
        $corrId = $correlationId ?? (string) Str::uuid();

        $maxPerHour = max(1, (int) (getenv('JELASKAN_MAX_PER_HOUR') ?: 20));
        $limit = $this->rateLimit->consumeRateLimit([
            'action' => 'modul_explain',
            'subjectKey' => $userId,
            'limit' => $maxPerHour,
            'windowSeconds' => 3600,
            'correlationId' => $corrId,
            'userId' => $userId,
            'ipHash' => $ipHash,
        ]);
        if (! $limit['allowed']) {
            $retry = max(1, (int) $limit['retryAfterSeconds']);

            return [
                'ok' => false,
                'statusCode' => 429,
                'code' => 'EXPLANATION_RATE_LIMITED',
                'retryAfterSeconds' => $retry,
                'message' => "Terlalu banyak pengiriman penjelasan. Tunggu {$retry} detik, lalu coba lagi.",
            ];
        }

        $text = $this->clean($rawText);
        $length = mb_strlen($text);
        $sentences = SentenceCounter::count($text);
        $limits = SentenceCounter::LIMITS;

        if ($length > $limits['maxChars']) {
            throw new AppErrorException(422, 'EXPLANATION_TOO_LONG', "Penjelasan paling panjang {$limits['maxChars']} karakter. Ringkas tulisan Anda.");
        }
        if ($length < $limits['minChars'] || $sentences < $limits['minSentences']) {
            throw new AppErrorException(
                422,
                'EXPLANATION_TOO_SHORT',
                "Tulis minimal {$limits['minSentences']} kalimat (sekarang {$sentences}) dan {$limits['minChars']} karakter (sekarang {$length}): apa celahnya, apa dampaknya, dan bagaimana memperbaikinya."
            );
        }

        try {
            $version = DB::transaction(function () use ($userId, $challengeId, $text, $length, $sentences, $corrId): int {
                $current = (int) DB::selectOne(
                    'SELECT COALESCE(MAX(version), 0) AS v FROM module_explanations WHERE user_id = ? AND challenge_id = ?',
                    [$userId, $challengeId]
                )->v;
                if ($current >= self::MAX_VERSIONS) {
                    throw new AppErrorException(409, 'EXPLANATION_VERSION_LIMIT', 'Anda sudah memakai '.self::MAX_VERSIONS.' versi penjelasan untuk tantangan ini. Versi terakhir yang dipakai.');
                }

                DB::table('module_explanations')->insert([
                    'id' => (string) Str::uuid(),
                    'user_id' => $userId,
                    'challenge_id' => $challengeId,
                    'version' => $current + 1,
                    'explanation' => $text,
                    'char_count' => $length,
                    'sentence_count' => min(255, $sentences),
                    'correlation_id' => $corrId,
                    'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
                ]);

                return $current + 1;
            });
        } catch (QueryException $e) {
            // Two saves at the same moment: the unique key refused the second one.
            if ((string) $e->getCode() === '23000') {
                throw new AppErrorException(409, 'EXPLANATION_CONFLICT', 'Penjelasan lain baru saja tersimpan. Muat ulang halaman, lalu coba lagi.');
            }
            throw $e;
        }

        // Counts only: the words stay in module_explanations.
        $this->logLearningEvent($userId, 'penjelasan_dikirim', $challengeId, [
            'tahap' => 'jelaskan',
            'sentences' => $sentences,
            'explanation_chars' => $length,
            'version' => $version,
        ], $corrId);

        return [
            'ok' => true,
            'statusCode' => 200,
            'version' => $version,
            'sentences' => $sentences,
            'warning' => $sentences > $limits['warnAbove'],
            'versionsLeft' => self::MAX_VERSIONS - $version,
        ];
    }

    /**
     * The student's own explanation of one version, or null. Ownership is part of the query.
     */
    public function findOwned(string $userId, string $challengeId, ?int $version): ?object
    {
        $query = DB::table('module_explanations')->where('user_id', $userId)->where('challenge_id', $challengeId);
        $row = $version === null ? $query->orderByDesc('version')->first() : $query->where('version', $version)->first();

        return $row === null ? null : (object) (array) $row;
    }

    /**
     * What the student may see of an evaluation: the short text, never a score.
     *
     * @return array{feedback: string, simulated: bool}|null
     */
    private function suggestionFor(string $explanationId): ?array
    {
        $row = DB::table('explanation_evaluations')->where('explanation_id', $explanationId)->first(['ai_feedback', 'provider']);

        return $row === null ? null : [
            'feedback' => (string) $row->ai_feedback,
            'simulated' => str_contains(strtolower((string) $row->provider), 'mock'),
        ];
    }

    private function assertFinished(string $userId, string $challengeId): void
    {
        // A lab challenge is finished with its flag, a task challenge with its last task: both write one score row.
        $finished = DB::table('user_scores')->where('user_id', $userId)->where('challenge_id', $challengeId)->whereNotNull('solved_at')->exists();
        if (! $finished) {
            throw new AppErrorException(409, 'NOT_FINISHED', 'Selesaikan tantangannya di Lab lebih dulu sebelum menulis penjelasan.');
        }
    }

    private function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);

        return trim($text);
    }

    /**
     * Concept = the vulnerability and how it works; Impact = what it gives the attacker; Mitigation = the defence.
     *
     * @param  list<array{key: string, label: string, text: string, motif: list<string>}>|null  $card
     * @return array<string, array{title: string, items: list<array{label: string, text: string, motif: list<string>}>}>|null
     */
    private function cards(?array $card): ?array
    {
        if ($card === null) {
            return null;
        }

        $slot = [];
        foreach ($card as $s) {
            $slot[$s['key']] = $s;
        }
        $item = static fn (string $key): array => ['label' => $slot[$key]['label'], 'text' => $slot[$key]['text'], 'motif' => $slot[$key]['motif']];

        return [
            'konsep' => ['title' => 'Konsep', 'items' => [$item('celah'), $item('cara_kerja')]],
            'dampak' => ['title' => 'Dampak', 'items' => [$item('keuntungan')]],
            'mitigasi' => ['title' => 'Mitigasi', 'items' => [$item('pertahanan')]],
        ];
    }
}
