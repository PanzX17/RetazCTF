<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Raw IP hashes in sessions are kept 14 days. Before a hash is cleared, its user and day get one row of
 * counts in session_ip_daily, computed over every session of that day (so a day cut by the 14-day line is
 * still counted whole). An existing row is never rewritten, because later runs only see the sessions that
 * still hold a hash. Sessions deleted earlier (logout, revocation) are not in the counts.
 */
final class SessionIpRetention
{
    public const RETENTION_DAYS = 14;

    /** @return int how many session hashes were cleared */
    public function prune(?CarbonImmutable $now = null): int
    {
        $cutoff = ($now ?? CarbonImmutable::now('UTC'))->subDays(self::RETENTION_DAYS)->format('Y-m-d H:i:s.v');

        return DB::transaction(function () use ($cutoff): int {
            DB::insert(
                'INSERT IGNORE INTO session_ip_daily (user_id, day, sessions, distinct_ips)
                 SELECT s.user_id, DATE(s.created_at), COUNT(*), COUNT(DISTINCT s.ip_hash)
                 FROM sessions s
                 JOIN (SELECT DISTINCT user_id, DATE(created_at) AS d FROM sessions WHERE ip_hash IS NOT NULL AND created_at < ?) o
                   ON o.user_id = s.user_id AND o.d = DATE(s.created_at)
                 GROUP BY s.user_id, DATE(s.created_at)',
                [$cutoff]
            );

            return DB::update('UPDATE sessions SET ip_hash = NULL WHERE ip_hash IS NOT NULL AND created_at < ?', [$cutoff]);
        });
    }
}
