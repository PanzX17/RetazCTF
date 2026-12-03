<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Where a student is in the module flow (Pahami, Briefing, Lab, Perbaiki, Jelaskan) for each challenge, and
 * which screen to open next. Everything is read from data the screens already write, in four bulk queries
 * for any number of challenges. It is the only place the "continue where you left off" rule lives.
 */
class ModulProgressService
{
    private const ORDER = ['pahami' => 1, 'briefing' => 2, 'lab' => 3, 'perbaiki' => 4, 'jelaskan' => 5];

    private const LABELS = ['pahami' => 'Pahami', 'briefing' => 'Briefing', 'lab' => 'Lab', 'perbaiki' => 'Perbaiki', 'jelaskan' => 'Jelaskan'];

    public function __construct(private readonly ChallengeDescriptorService $descriptors) {}

    /**
     * @return array<string, mixed>
     */
    public function forChallenge(string $userId, string $challengeId): array
    {
        // Unknown and draft challenges answer 404 here, like every module screen.
        $this->descriptors->getDescriptorById($challengeId);

        return $this->forUser($userId, [$challengeId])[$challengeId];
    }

    /**
     * @param  list<string>  $challengeIds
     * @return array<string, array{next: string, label: string, action: string, done: bool, position: int, total: int, url: string, solved: bool}>
     */
    public function forUser(string $userId, array $challengeIds): array
    {
        if ($challengeIds === []) {
            return [];
        }

        /** @var array<string, list<string>> $opened */
        $opened = [];
        $events = DB::table('learning_events')
            ->where('user_id', $userId)->where('event_type', 'modul_dibuka')->whereIn('challenge_id', $challengeIds)
            ->selectRaw("challenge_id, JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.tahap')) AS tahap")
            ->groupBy('challenge_id', 'tahap')->get();
        foreach ($events as $e) {
            if (isset(self::ORDER[(string) $e->tahap])) {
                $opened[(string) $e->challenge_id][] = (string) $e->tahap;
            }
        }

        $solved = array_flip(array_map('strval', DB::table('user_scores')
            ->where('user_id', $userId)->whereNotNull('solved_at')->whereIn('challenge_id', $challengeIds)->pluck('challenge_id')->all()));
        $passed = array_flip(array_map('strval', DB::table('challenge_patches')
            ->where('user_id', $userId)->where('submission_type', 'patch')->where('status', 'passed')->whereIn('challenge_id', $challengeIds)
            ->distinct()->pluck('challenge_id')->all()));
        $explained = array_flip(array_map('strval', DB::table('module_explanations')
            ->where('user_id', $userId)->whereIn('challenge_id', $challengeIds)->distinct()->pluck('challenge_id')->all()));

        $out = [];
        foreach ($challengeIds as $id) {
            $r = self::resolve($opened[$id] ?? [], isset($solved[$id]), $this->verifiable($id), isset($passed[$id]), isset($explained[$id]));
            $r['url'] = '/tantangan/'.rawurlencode($id).'/'.$r['next'];
            $r['solved'] = isset($solved[$id]);
            $out[$id] = $r;
        }

        return $out;
    }

    /**
     * The "continue where you left off" rule.
     *
     * @param  array<int, string>  $opened  stages the student has opened
     * @return array{next: string, label: string, action: string, done: bool, position: int, total: int}
     */
    public static function resolve(array $opened, bool $solved, bool $verifiable, bool $passed, bool $explained): array
    {
        $furthest = 0;
        foreach ($opened as $stage) {
            $furthest = max($furthest, self::ORDER[$stage] ?? 0);
        }

        if ($explained) {
            $next = 'jelaskan';
        } elseif ($solved) {
            // Flag found (or every task done): fix the code when that applies, otherwise explain.
            $next = ($verifiable && ! $passed && ! in_array('jelaskan', $opened, true)) ? 'perbaiki' : 'jelaskan';
        } elseif ($furthest === 0) {
            $next = 'pahami';
        } else {
            $next = (string) array_search($furthest, self::ORDER, true);
        }

        $stages = array_keys(self::ORDER);
        if (! $verifiable) {
            $stages = array_values(array_diff($stages, ['perbaiki']));
        }

        return [
            'next' => $next,
            'label' => $explained ? 'Selesai' : self::LABELS[$next],
            'action' => $explained ? 'tinjau' : (($furthest === 0 && ! $solved) ? 'mulai' : 'lanjutkan'),
            'done' => $explained,
            'position' => $explained ? count($stages) : ((int) array_search($next, $stages, true)) + 1,
            'total' => count($stages),
        ];
    }

    /** Only a bundled challenge can have a patch the sandbox verifies; this needs no database query. */
    private function verifiable(string $challengeId): bool
    {
        if (! $this->descriptors->isRepositoryChallengeId($challengeId)) {
            return false;
        }
        try {
            return $this->descriptors->hasVerifiablePatch($this->descriptors->getDescriptorById($challengeId));
        } catch (\Throwable) {
            return false;
        }
    }
}
