<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sqlPath = base_path('migrations/0005_soc_appeals_and_governance.sql');
        $sqlContent = file_get_contents($sqlPath);
        if ($sqlContent === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0005_soc_appeals_and_governance.sql');
        }

        DB::unprepared($sqlContent);
    }

    public function down(): void
    {
        DB::unprepared('
            DROP TABLE IF EXISTS system_metrics;
            DROP TABLE IF EXISTS ip_allowlist;
            DROP TABLE IF EXISTS account_appeals;
            ALTER TABLE users DROP COLUMN IF EXISTS suspended_until;
            ALTER TABLE users DROP COLUMN IF EXISTS suspension_reason;
            ALTER TABLE classes DROP COLUMN IF EXISTS leaderboard_enabled;
        ');
    }
};
