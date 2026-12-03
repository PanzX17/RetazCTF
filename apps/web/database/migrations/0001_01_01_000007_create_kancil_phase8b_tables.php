<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sqlPath = base_path('migrations/0007_soc_cases_and_signals.sql');
        $sqlContent = file_get_contents($sqlPath);
        if ($sqlContent === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0007_soc_cases_and_signals.sql');
        }

        DB::unprepared($sqlContent);
    }

    public function down(): void
    {
        DB::unprepared('
            ALTER TABLE security_events DROP COLUMN IF EXISTS case_id;
            DROP TABLE IF EXISTS cases;
        ');
    }
};
