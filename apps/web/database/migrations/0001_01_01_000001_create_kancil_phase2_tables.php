<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sqlPath = base_path('migrations/0002_challenges_and_scoring.sql');
        $sqlContent = file_get_contents($sqlPath);
        if ($sqlContent === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0002_challenges_and_scoring.sql');
        }

        DB::unprepared($sqlContent);
    }

    public function down(): void
    {
        DB::unprepared('
            DROP TABLE IF EXISTS user_badges;
            DROP TABLE IF EXISTS user_scores;
            DROP TABLE IF EXISTS hint_unlocks;
            DROP TABLE IF EXISTS flag_submissions;
            DROP TABLE IF EXISTS lab_instances;
            DROP TABLE IF EXISTS challenges;
        ');
    }
};
