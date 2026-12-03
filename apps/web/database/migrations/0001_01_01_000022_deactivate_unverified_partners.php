<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(base_path('migrations/0022_deactivate_unverified_partners.sql'));
        if ($sql === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0022_deactivate_unverified_partners.sql');
        }

        DB::unprepared($sql);
    }

    public function down(): void
    {
        DB::unprepared("UPDATE technology_partners SET is_active = 1 WHERE id IN ('partner-bssn', 'partner-csirt', 'partner-kampus-merdeka')");
    }
};
