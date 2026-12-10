<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Who may move a challenge to "published", and from where.
 *
 *  - A class-token (exam) challenge, or one made by a lecturer, goes live only from "review" and only
 *    through the admin review page (the human decision), never by a status switch in the catalogue.
 *  - A plain challenge made by an admin may go live directly.
 *  - Review, draft and archive are always reachable.
 */
final class ChallengeStatusPolicy
{
    public const STATUSES = ['draft', 'review', 'published', 'archived'];

    /** @return string|null The reason the move is refused, or null when it is allowed. */
    public static function check(string $from, string $to, bool $classToken, bool $creatorIsAdmin, bool $viaReview = false): ?string
    {
        if (! in_array($to, self::STATUSES, true)) {
            return 'Status tidak dikenal.';
        }
        if ($to !== 'published') {
            return null;
        }
        if (! $classToken && $creatorIsAdmin) {
            return null;
        }
        if ($viaReview && $from === 'review') {
            return null;
        }

        return $classToken
            ? 'Tantangan token kelas (mode ujian) wajib ditinjau admin. Ajukan tinjauan, lalu setujui di halaman Tinjauan.'
            : 'Tantangan buatan dosen harus ditinjau admin sebelum terbit.';
    }
}
