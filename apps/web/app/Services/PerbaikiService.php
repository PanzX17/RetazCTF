<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Concerns\LogsLearningEvents;
use Illuminate\Support\Facades\DB;

/**
 * View model of the Perbaiki screen: the redacted source the student edits and the result of the
 * last patch. It only exists for a challenge with source code, and only once the flag was found.
 * It never returns the answer key, an annotation line or the reference solution.
 */
class PerbaikiService
{
    use LogsLearningEvents;

    public function __construct(
        private readonly ChallengeDescriptorService $descriptors,
        private readonly ChallengeScoringService $scoring
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function perbaiki(string $userId, string $challengeId, ?string $requestedFile = null, ?string $correlationId = null): array
    {
        $descriptor = $this->descriptors->getDescriptorById($challengeId);
        if (! $this->descriptors->hasVerifiablePatch($descriptor)) {
            throw new AppErrorException(404, 'PERBAIKI_NOT_AVAILABLE', 'Tantangan ini tidak memiliki tahap perbaikan kode yang dapat diverifikasi.');
        }

        $score = DB::table('user_scores')->where('user_id', $userId)->where('challenge_id', $challengeId)->whereNotNull('solved_at')->first();
        if ($score === null) {
            throw new AppErrorException(409, 'FLAG_NOT_SOLVED', 'Temukan flag di Lab lebih dulu sebelum memperbaiki kodenya.');
        }

        $files = $this->scoring->redactedAnalysisFiles($challengeId, $correlationId);
        if ($files === []) {
            throw new AppErrorException(503, 'ANALYSIS_FILES_UNAVAILABLE', 'Kode sumber belum dapat dimuat. Coba lagi beberapa saat lagi.');
        }

        // The file choice is checked against the allowlist the platform itself received.
        $selected = $files[0];
        foreach ($files as $file) {
            if ($requestedFile !== null && $file['path'] === $requestedFile) {
                $selected = $file;
            }
        }

        $this->logLearningEvent($userId, 'modul_dibuka', $challengeId, ['tahap' => 'perbaiki'], $correlationId);

        $last = DB::table('challenge_patches')
            ->where('user_id', $userId)->where('challenge_id', $challengeId)->where('submission_type', 'patch')
            ->orderByDesc('created_at')->first();
        $passedEver = DB::table('challenge_patches')
            ->where('user_id', $userId)->where('challenge_id', $challengeId)->where('submission_type', 'patch')->where('status', 'passed')
            ->exists();

        return [
            'id' => (string) $descriptor['id'],
            'title' => (string) $descriptor['title'],
            'skillLevel' => (string) $descriptor['skillLevel'],
            'file' => $selected,
            'files' => array_map(static fn (array $f): string => $f['path'], $files),
            'lineCount' => substr_count($selected['content'], "\n") + 1,
            'passed' => $passedEver,
            'analysisPoints' => (int) $score->code_analysis_points,
            'last' => $last === null ? null : [
                'status' => (string) $last->status,
                'exploit' => (bool) $last->exploit_passed,
                'functional' => (bool) $last->functional_passed,
                'feedback' => (string) ($last->feedback ?? ''),
            ],
            'next' => '/tantangan/'.rawurlencode((string) $descriptor['id']).'/jelaskan',
        ];
    }
}
