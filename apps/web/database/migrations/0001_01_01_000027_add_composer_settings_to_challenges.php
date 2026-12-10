<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Settings of the guided composer. creator_guide_json and code_skeleton are for the creator only and are
// never part of descriptor_json, so no student or public projection can pick them up by accident.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared("ALTER TABLE challenges
            ADD COLUMN creator_guide_json LONGTEXT NULL,
            ADD COLUMN code_skeleton MEDIUMTEXT NULL,
            ADD COLUMN hint_quota SMALLINT UNSIGNED NULL,
            ADD COLUMN video_sim_enabled TINYINT(1) NOT NULL DEFAULT 0,
            ADD COLUMN hint_editor_scope VARCHAR(16) NOT NULL DEFAULT 'admin'");
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE challenges
            DROP COLUMN creator_guide_json,
            DROP COLUMN code_skeleton,
            DROP COLUMN hint_quota,
            DROP COLUMN video_sim_enabled,
            DROP COLUMN hint_editor_scope');
    }
};
