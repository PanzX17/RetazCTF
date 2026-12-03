<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(base_path('migrations/0011_appeal_tokens.sql'));
        if ($sql === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0011_appeal_tokens.sql');
        }

        DB::unprepared($sql);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS appeal_tokens;');
    }
};
