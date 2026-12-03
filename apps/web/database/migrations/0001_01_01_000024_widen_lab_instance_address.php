<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(base_path('migrations/0024_lab_instance_address_length.sql'));
        if ($sql === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0024_lab_instance_address_length.sql');
        }

        DB::unprepared($sql);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE lab_instances MODIFY fake_address VARCHAR(255) NOT NULL');
    }
};
