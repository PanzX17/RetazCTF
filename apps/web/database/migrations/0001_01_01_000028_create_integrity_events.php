<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Exam-mode (class-token challenge) proxy signals. A different domain from security_events and the admin audit:
// these rows are read by the lecturer who owns the class, are deleted with the student or the challenge, and
// never hold the copied text, only the kind of event and how long it lasted.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared('CREATE TABLE integrity_events (
            id CHAR(36) NOT NULL PRIMARY KEY,
            user_id CHAR(36) NOT NULL,
            challenge_id VARCHAR(64) NOT NULL,
            kind VARCHAR(24) NOT NULL,
            duration_ms INT UNSIGNED NULL,
            metadata JSON NULL,
            created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
            INDEX idx_integrity_events_lookup (challenge_id, user_id, created_at),
            CONSTRAINT fk_integrity_events_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_integrity_events_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        DB::unprepared('ALTER TABLE challenges ADD COLUMN require_fullscreen TINYINT(1) NOT NULL DEFAULT 0');
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE challenges DROP COLUMN require_fullscreen');
        DB::unprepared('DROP TABLE IF EXISTS integrity_events');
    }
};
