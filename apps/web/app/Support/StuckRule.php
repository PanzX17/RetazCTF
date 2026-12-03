<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Threshold rule for "student is stuck" (the baseline of docs/05-peran-ai.md section 5). It is deliberately plain:
 * the same rule is shown to the lecturer next to the AI summary so the two can be compared, and any model added later
 * has to beat it. It makes no prediction claim of its own; it flags students for a human to look at.
 */
final class StuckRule
{
    /** Wrong answers on one unfinished challenge. */
    public const WRONG_STREAK = 3;

    /** Days without any activity while a started challenge is still unfinished. */
    public const IDLE_DAYS = 7;

    /**
     * @param  int  $maxWrongOnUnsolved  highest number of wrong answers on a single unfinished challenge
     * @param  int|null  $daysIdle  days since the last event, null when the student has no events
     * @param  bool  $hasUnfinishedStarted  at least one challenge was started and not solved
     * @return list<string> reason codes, empty when not stuck
     */
    public static function evaluate(int $maxWrongOnUnsolved, ?int $daysIdle, bool $hasUnfinishedStarted): array
    {
        $reasons = [];
        if ($maxWrongOnUnsolved >= self::WRONG_STREAK) {
            $reasons[] = 'salah_beruntun';
        }
        if ($hasUnfinishedStarted && $daysIdle !== null && $daysIdle >= self::IDLE_DAYS) {
            $reasons[] = 'tanpa_aktivitas';
        }

        return $reasons;
    }

    public static function describe(string $code): string
    {
        return match ($code) {
            'salah_beruntun' => 'Jawaban salah '.self::WRONG_STREAK.' kali atau lebih pada satu tantangan yang belum selesai',
            'tanpa_aktivitas' => 'Tidak ada aktivitas '.self::IDLE_DAYS.' hari atau lebih padahal ada tantangan yang belum selesai',
            default => $code,
        };
    }
}
