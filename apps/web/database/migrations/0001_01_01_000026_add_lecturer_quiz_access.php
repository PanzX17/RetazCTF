<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// A challenge with a lecturer_id is a class quiz: only students of the classes listed in
// challenge_classes may see it. No cascade or SET NULL on the lecturer, which would turn it public.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared('ALTER TABLE challenges
            ADD COLUMN lecturer_id CHAR(36) NULL,
            ADD COLUMN review_note VARCHAR(500) NULL,
            ADD CONSTRAINT fk_challenges_lecturer FOREIGN KEY (lecturer_id) REFERENCES users(id) ON DELETE RESTRICT');

        DB::unprepared('CREATE TABLE challenge_classes (
            challenge_id VARCHAR(64) NOT NULL,
            class_id CHAR(36) NOT NULL,
            created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
            PRIMARY KEY (challenge_id, class_id),
            INDEX idx_challenge_classes_class (class_id),
            CONSTRAINT fk_challenge_classes_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE,
            CONSTRAINT fk_challenge_classes_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public function down(): void
    {
        // Without the columns every class quiz would be public, so archive them first.
        DB::unprepared("UPDATE challenges SET status = 'archived' WHERE lecturer_id IS NOT NULL");
        DB::unprepared('DROP TABLE IF EXISTS challenge_classes');
        DB::unprepared('ALTER TABLE challenges DROP FOREIGN KEY fk_challenges_lecturer, DROP COLUMN lecturer_id, DROP COLUMN review_note');
    }
};
