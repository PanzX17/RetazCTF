<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sqlPath = base_path('migrations/0003_ai_gateway_and_conversations.sql');
        $sqlContent = file_get_contents($sqlPath);
        if ($sqlContent === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0003_ai_gateway_and_conversations.sql');
        }

        DB::unprepared($sqlContent);
    }

    public function down(): void
    {
        DB::unprepared('
            DROP TABLE IF EXISTS ai_quotas;
            DROP TABLE IF EXISTS ai_messages;
            DROP TABLE IF EXISTS ai_conversations;
        ');
    }
};
