<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sqlPath = base_path('migrations/0006_admin_dashboard_foundation.sql');
        $sqlContent = file_get_contents($sqlPath);
        if ($sqlContent === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0006_admin_dashboard_foundation.sql');
        }

        DB::unprepared($sqlContent);
    }

    public function down(): void
    {
        DB::unprepared('
            DROP TRIGGER IF EXISTS trg_prevent_admin_audit_delete;
            DROP TRIGGER IF EXISTS trg_prevent_admin_audit_update;
            DROP TABLE IF EXISTS admin_audit;
        ');
    }
};
