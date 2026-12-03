<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The audit table has triggers that reject UPDATE/DELETE; adding a column is a schema change
        // and leaves every existing row (and its hash) untouched, defaulting to the legacy algorithm.
        if (! Schema::hasColumn('admin_audit', 'hash_algo')) {
            DB::statement("ALTER TABLE admin_audit ADD COLUMN hash_algo VARCHAR(16) NOT NULL DEFAULT 'sha256' AFTER current_hash");
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('admin_audit', 'hash_algo')) {
            DB::statement('ALTER TABLE admin_audit DROP COLUMN hash_algo');
        }
    }
};
