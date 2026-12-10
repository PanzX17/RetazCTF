<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;

/** T-33: filtered columns have an index, and the email lookup can use its unique index. */
class DatabaseIndexesTest extends IsolatedTestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function indexedColumns(): array
    {
        return [
            'sessions.expires_at' => ['sessions', 'expires_at'],
            'lab_instances.expires_at' => ['lab_instances', 'expires_at'],
            'lab_instances.state' => ['lab_instances', 'state'],
            'users.status' => ['users', 'status'],
            'security_events.created_at' => ['security_events', 'created_at'],
            'security_events.severity' => ['security_events', 'severity'],
            'ai_messages.created_at' => ['ai_messages', 'created_at'],
        ];
    }

    /** @dataProvider indexedColumns */
    public function test_the_column_is_the_first_column_of_some_index(string $table, string $column): void
    {
        $row = DB::selectOne(
            'SELECT COUNT(*) AS n FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND seq_in_index = 1',
            [$table, $column]
        );

        $this->assertGreaterThan(0, (int) $row->n, "{$table}.{$column} tidak punya indeks di depan.");
    }

    public function test_no_query_wraps_the_email_column_in_lower(): void
    {
        $hits = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php' && preg_match('/LOWER\(\s*email\s*\)/i', (string) file_get_contents($file->getPathname())) === 1) {
                $hits[] = str_replace(app_path().'/', '', $file->getPathname());
            }
        }

        $this->assertSame([], $hits, 'LOWER(email) mematikan indeks unik users.email.');
    }

    public function test_the_email_lookup_uses_the_unique_index_and_is_case_insensitive(): void
    {
        $id = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $id, 'correlation_id' => (string) Str::uuid(), 'email' => 'case.'.substr($id, 0, 8).'@kampus.ac.id',
            'full_name' => 'Uji', 'role' => 'mahasiswa', 'status' => 'active',
        ]);
        $email = (string) DB::table('users')->where('id', $id)->value('email');
        $plan = DB::selectOne('EXPLAIN SELECT id FROM users WHERE email = ?', [$email]);
        $this->assertContains((string) $plan->key, ['email', 'users_email_unique'], 'Pencarian email tidak memakai indeks unik.');
        $this->assertSame($id, (string) DB::table('users')->where('email', strtoupper($email))->value('id'));
    }
}
