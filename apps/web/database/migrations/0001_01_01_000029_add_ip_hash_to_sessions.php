<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// A keyed hash (HMAC, CryptoService::hashClientIp) of the IP a session was created from, so the exam panel
// can show how many different IPs overlapping sessions came from. Never the raw IP. Old sessions stay NULL.
// Raw hashes are kept 14 days and then cleared (owner decision); see the prune command in the next step.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared('ALTER TABLE sessions
            ADD COLUMN ip_hash CHAR(64) NULL,
            ADD INDEX idx_sessions_user_created (user_id, created_at)');
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE sessions
            DROP INDEX idx_sessions_user_created,
            DROP COLUMN ip_hash');
    }
};
