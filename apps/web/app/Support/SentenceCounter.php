<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Counts the sentences of a student's explanation. The server decides with this class; the browser has a
 * twin (public/js/kalimat.js) for the live hint. Both read tests/fixtures/kalimat.json, so they cannot drift.
 *
 * It is a heuristic and says so: code between backticks, dots inside a token (config.php, 1.5) and a short
 * list of Indonesian abbreviations do not end a sentence, and a piece with fewer than two words is not a
 * sentence. That is why the rules built on it only block clear cases and merely warn about the upper limit.
 */
final class SentenceCounter
{
    /** Must equal LIMITS in public/js/kalimat.js (a test compares them). */
    public const LIMITS = ['minSentences' => 3, 'warnAbove' => 5, 'minChars' => 60, 'maxChars' => 1200];

    private const ABBREVIATIONS = 'dll|dsb|dst|dkk|mis|yg|dg|tsb|spt|no|hlm|sdr|ttg';

    /** A private-use character that stands for a dot that does not end a sentence. */
    private const DOT = "\u{E000}";

    public static function count(string $text): int
    {
        $t = preg_replace('/`[^`]*`/u', ' kode ', $text) ?? $text;
        $t = trim((string) preg_replace('/\s+/u', ' ', $t));
        if ($t === '') {
            return 0;
        }

        $t = (string) preg_replace('/\b('.self::ABBREVIATIONS.')\./iu', '$1'.self::DOT, $t);
        $t = (string) preg_replace('/(?<=[\p{L}\p{N}])\.(?=[\p{L}\p{N}])/u', self::DOT, $t);

        $count = 0;
        foreach (preg_split('/[.!?…]+(?:\s+|$)/u', $t) ?: [] as $segment) {
            if (preg_match_all('/[\p{L}\p{N}]+/u', $segment) >= 2) {
                $count++;
            }
        }

        return $count;
    }
}
