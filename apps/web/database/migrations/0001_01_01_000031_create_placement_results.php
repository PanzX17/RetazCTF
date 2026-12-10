<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// One row per placement attempt. Holds only choice letters and the objective score; free-text answers are never
// stored. suggested_level is a suggestion (0 to 3); chosen_level is the student's own decision (B2).
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared("CREATE TABLE placement_results (
            id CHAR(36) NOT NULL PRIMARY KEY,
            user_id CHAR(36) NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'berjalan' CHECK (status IN ('berjalan', 'selesai', 'dilewati')),
            answers_json JSON NOT NULL,
            objective_correct TINYINT UNSIGNED NULL,
            objective_total TINYINT UNSIGNED NULL,
            suggested_level TINYINT UNSIGNED NULL,
            chosen_level TINYINT UNSIGNED NULL,
            created_at DATETIME(3) NOT NULL,
            completed_at DATETIME(3) NULL,
            INDEX idx_placement_user_created (user_id, created_at),
            CONSTRAINT fk_placement_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS placement_results');
    }
};
