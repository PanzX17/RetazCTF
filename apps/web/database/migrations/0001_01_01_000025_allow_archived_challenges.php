<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The admin panel has offered "Arsip" all along, but the status check never allowed it.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared("ALTER TABLE challenges MODIFY status VARCHAR(32) NOT NULL DEFAULT 'published' CHECK (status IN ('draft', 'review', 'published', 'archived'));");
    }

    public function down(): void
    {
        DB::unprepared("UPDATE challenges SET status = 'draft' WHERE status = 'archived';");
        DB::unprepared("ALTER TABLE challenges MODIFY status VARCHAR(32) NOT NULL DEFAULT 'published' CHECK (status IN ('draft', 'review', 'published'));");
    }
};
