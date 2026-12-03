<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(base_path('migrations/0019_class_ai_summaries.sql'));
        if ($sql === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0019_class_ai_summaries.sql');
        }

        DB::unprepared($sql);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS feedback_drafts; DROP TABLE IF EXISTS class_ai_summaries;');
    }
};
