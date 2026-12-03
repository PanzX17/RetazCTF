<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\AdminOwner;
use Illuminate\Support\Facades\DB;

/**
 * Finds and removes throw-away test accounts. An account is a dummy only when it is marked as
 * one: its address is on the reserved example.test domain (RFC 2606, never a real mailbox).
 * Real students, lecturers and the owner are never candidates.
 */
class DummyUserService
{
    public const DUMMY_DOMAIN = 'example.test';

    /** @return list<string> */
    public function dummyUserIds(): array
    {
        $ownerEmail = strtolower((string) AdminOwner::email());

        return DB::table('users')
            ->where('email', 'like', '%@'.self::DUMMY_DOMAIN)
            ->where('role', '!=', 'admin')
            ->where('email', '!=', $ownerEmail)
            ->whereNotIn('id', DB::table('admin_audit_logs')->select('actor_id'))
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }

    /** @param list<string> $userIds */
    public function purge(array $userIds): int
    {
        foreach (array_chunk($userIds, 250) as $chunk) {
            foreach ([
                'sessions' => 'user_id', 'ai_messages' => 'user_id', 'ai_conversations' => 'user_id',
                'flag_submissions' => 'user_id', 'hint_openings' => 'user_id', 'hint_unlocks' => 'user_id',
                'task_progress' => 'user_id', 'user_scores' => 'user_id', 'user_badges' => 'user_id',
                'class_memberships' => 'user_id', 'classes' => 'lecturer_id', 'class_join_tokens' => 'created_by',
                'cases' => 'user_id', 'account_appeals' => 'user_id', 'challenge_patches' => 'user_id',
                'lab_instances' => 'user_id', 'security_events' => 'user_id', 'system_metrics' => 'user_id',
                'ai_quotas' => 'user_id', 'admin_recovery_codes' => 'user_id', 'admin_totp_devices' => 'user_id',
                'users' => 'id',
            ] as $table => $column) {
                DB::table($table)->whereIn($column, $chunk)->delete();
            }
        }

        return count($userIds);
    }
}
