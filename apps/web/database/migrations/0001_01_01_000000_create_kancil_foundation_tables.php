<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sqlPath = base_path('migrations/0001_foundation.sql');
        $sqlContent = file_get_contents($sqlPath);
        if ($sqlContent === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0001_foundation.sql');
        }

        DB::unprepared($sqlContent);
    }

    public function down(): void
    {
        DB::unprepared('
            DROP TRIGGER IF EXISTS trg_prevent_admin_audit_logs_update;
            DROP TRIGGER IF EXISTS trg_prevent_admin_audit_logs_delete;
            DROP TABLE IF EXISTS rate_limits;
            DROP TABLE IF EXISTS admin_audit_logs;
            DROP TABLE IF EXISTS security_events;
            DROP TABLE IF EXISTS sessions;
            DROP TABLE IF EXISTS class_memberships;
            DROP TABLE IF EXISTS class_join_tokens;
            DROP TABLE IF EXISTS classes;
            DROP TABLE IF EXISTS users;
        ');
    }
};
