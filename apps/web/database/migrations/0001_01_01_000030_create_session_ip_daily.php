<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Counts only, no hashes: per student and UTC day, how many sessions were created and from how many different
// IPs. Written once by kancil:prune-session-ips just before the raw hashes in sessions pass 14 days (owner
// decision: raw hashes 14 days, aggregates may be kept longer for class reports).
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared('CREATE TABLE session_ip_daily (
            user_id CHAR(36) NOT NULL,
            day DATE NOT NULL,
            sessions SMALLINT UNSIGNED NOT NULL,
            distinct_ips SMALLINT UNSIGNED NOT NULL,
            PRIMARY KEY (user_id, day),
            CONSTRAINT fk_session_ip_daily_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS session_ip_daily');
    }
};
