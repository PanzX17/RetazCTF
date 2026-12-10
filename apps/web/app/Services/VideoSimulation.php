<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * The one rule for the simulation video: only for Pemula or Dasar, and never for a class-token
 * (exam) challenge. The admin form and the student screen both ask here so the rule has one home.
 */
final class VideoSimulation
{
    private const LEVELS = ['Pemula', 'Dasar'];

    public static function levelAllows(string $skillLevel): bool
    {
        return in_array($skillLevel, self::LEVELS, true);
    }

    public static function isClassToken(string $challengeId): bool
    {
        return DB::table('challenge_classes')->where('challenge_id', $challengeId)->exists();
    }

    /** Whether a student should be offered the video for this stored challenge. */
    public static function enabledFor(string $challengeId): bool
    {
        $row = DB::table('challenges')->where('id', $challengeId)->first(['video_sim_enabled', 'skill_level']);

        return $row !== null
            && (int) $row->video_sim_enabled === 1
            && self::levelAllows((string) $row->skill_level)
            && ! self::isClassToken($challengeId);
    }
}
