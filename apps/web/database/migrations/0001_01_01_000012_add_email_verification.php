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
        if (! Schema::hasColumn('users', 'email_verified_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dateTime('email_verified_at', 3)->nullable()->after('email');
            });

            // Accounts that did not sign up with their own password were already vouched for
            // (Google sign-in verifies the address; admin-created and imported accounts are
            // trusted). Only self-registered password accounts must verify.
            DB::statement("UPDATE users SET email_verified_at = COALESCE(created_at, NOW(3)) WHERE google_sub NOT LIKE 'pwd-sub-%'");
        }

        $sql = file_get_contents(base_path('migrations/0012_email_verification.sql'));
        if ($sql === false) {
            throw new RuntimeException('Gagal membaca berkas migrasi 0012_email_verification.sql');
        }

        DB::unprepared($sql);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS email_verification_tokens;');
        if (Schema::hasColumn('users', 'email_verified_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('email_verified_at');
            });
        }
    }
};
