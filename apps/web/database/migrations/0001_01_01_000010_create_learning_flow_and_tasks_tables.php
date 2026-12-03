<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tambahkan kolom pendukung pedagogis & kontainer ke tabel challenges jika belum ada
        Schema::table('challenges', function (Blueprint $table): void {
            if (! Schema::hasColumn('challenges', 'estimated_minutes')) {
                $table->integer('estimated_minutes')->default(20)->after('base_points');
            }
            if (! Schema::hasColumn('challenges', 'attack_card_json')) {
                $table->json('attack_card_json')->nullable()->after('estimated_minutes');
            }
            if (! Schema::hasColumn('challenges', 'animation_steps_json')) {
                $table->json('animation_steps_json')->nullable()->after('attack_card_json');
            }
            if (! Schema::hasColumn('challenges', 'story')) {
                $table->text('story')->nullable()->after('animation_steps_json');
            }
            if (! Schema::hasColumn('challenges', 'quiz_json')) {
                $table->json('quiz_json')->nullable()->after('story');
            }
            if (! Schema::hasColumn('challenges', 'rubric_json')) {
                $table->json('rubric_json')->nullable()->after('quiz_json');
            }
            if (! Schema::hasColumn('challenges', 'container_template')) {
                $table->string('container_template', 64)->nullable()->after('rubric_json');
            }
            if (! Schema::hasColumn('challenges', 'container_ttl_minutes')) {
                $table->integer('container_ttl_minutes')->default(60)->after('container_template');
            }
            if (! Schema::hasColumn('challenges', 'has_attack_box')) {
                $table->boolean('has_attack_box')->default(false)->after('container_ttl_minutes');
            }
        });

        // 2. Jalankan SQL DDL untuk tabel tasks, hints, task_progress, dan hint_openings
        $sqlPath = base_path('migrations/0010_learning_flow_and_tasks.sql');
        $sqlContent = file_get_contents($sqlPath);
        if ($sqlContent === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0010_learning_flow_and_tasks.sql');
        }

        DB::unprepared($sqlContent);
    }

    public function down(): void
    {
        DB::unprepared('
            DROP TABLE IF EXISTS hint_openings;
            DROP TABLE IF EXISTS task_progress;
            DROP TABLE IF EXISTS hints;
            DROP TABLE IF EXISTS tasks;
        ');

        Schema::table('challenges', function (Blueprint $table): void {
            $cols = [
                'estimated_minutes',
                'attack_card_json',
                'animation_steps_json',
                'story',
                'quiz_json',
                'rubric_json',
                'container_template',
                'container_ttl_minutes',
                'has_attack_box',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('challenges', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
