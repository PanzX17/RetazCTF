<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Enforces challenges.hint_quota for class-token challenges: the most hints one student may open on
 * the challenge. NULL means no limit and 0 means none. Challenges without a class are never limited.
 */
final class HintQuota
{
    /**
     * Call inside a transaction, right before a NEW hint opening is written. The user row is locked
     * so two parallel requests from one student cannot both pass the count.
     *
     * @throws AppErrorException when the quota is used up
     */
    public static function assertCanOpenAnother(string $userId, string $challengeId): void
    {
        $quota = DB::table('challenges')->where('id', $challengeId)->value('hint_quota');
        if ($quota === null) {
            return;
        }
        if (! DB::table('challenge_classes')->where('challenge_id', $challengeId)->exists()) {
            return;
        }

        DB::selectOne('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);

        $opened = DB::table('hint_openings')->where('user_id', $userId)->where('challenge_id', $challengeId)->count()
            + DB::table('hint_unlocks')->where('user_id', $userId)->where('challenge_id', $challengeId)->count();

        if ($opened >= (int) $quota) {
            throw new AppErrorException(409, 'HINT_QUOTA_EXCEEDED', 'Jatah petunjuk untuk tantangan ini sudah habis.');
        }
    }
}
