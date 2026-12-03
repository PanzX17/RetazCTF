<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(base_path('migrations/0021_query_indexes.sql'));
        if ($sql === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0021_query_indexes.sql');
        }

        DB::unprepared($sql);
    }

    public function down(): void
    {
        DB::unprepared('DROP INDEX idx_sessions_expires_at ON sessions; DROP INDEX idx_lab_instances_expires_at ON lab_instances; DROP INDEX idx_lab_instances_state ON lab_instances; DROP INDEX idx_users_status ON users; DROP INDEX idx_security_events_created_at ON security_events; DROP INDEX idx_security_events_severity ON security_events; DROP INDEX idx_ai_messages_created_at ON ai_messages;');
    }
};
