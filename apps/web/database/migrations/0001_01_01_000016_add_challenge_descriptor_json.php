<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(base_path('migrations/0016_challenge_descriptor_json.sql'));
        if ($sql === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0016_challenge_descriptor_json.sql');
        }

        DB::unprepared($sql);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE challenges DROP COLUMN IF EXISTS descriptor_json;');
    }
};
