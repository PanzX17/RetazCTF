<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Services\AdminAuditService;
use App\Services\AuthService;
use App\Services\CryptoService;
use App\Support\RequiredEnv;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;

/**
 * T-24: keyed audit chain, correct actor, one row per action, reads of personal data recorded,
 * a separate low-privilege audit DB user, and a chunked verifier.
 */
class AdminAuditHardeningTest extends IsolatedTestCase
{
    private const OWNER = 'admin.soc@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => self::OWNER, 'admin.session_ttl_minutes' => 30]);
    }

    private function service(): AdminAuditService
    {
        return app(AdminAuditService::class);
    }

    /** @return array{token: string, id: string} */
    private function ownerSession(): array
    {
        $owner = $this->ensureOwnerAdmin(self::OWNER);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $owner->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token),
            'mfa_verified' => 1,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);
        $this->withSession($this->adminMfaSession());

        return ['token' => $token, 'id' => (string) $owner->id];
    }

    private function recordSample(): AdminAudit
    {
        return $this->service()->record([
            'actor_id' => 'system', 'actor_email' => 'sistem@kancil.local', 'action' => 'uji_hmac',
            'target_type' => 'uji', 'details' => ['a' => 1], 'ip_address' => '127.0.0.1', 'user_agent' => 'uji',
        ]);
    }

    private function hashOf(AdminAudit $r, string $algo): string
    {
        return $this->service()->calculateHash(
            (string) $r->prev_hash, (string) $r->actor_id, (string) $r->actor_email, (string) $r->operational_mode,
            (string) $r->action, (string) $r->target_type, $r->target_id !== null ? (string) $r->target_id : null,
            (string) json_encode($r->details_sanitized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            (string) $r->ip_address, (string) $r->user_agent_sanitized, $r->created_at->format('Y-m-d H:i:s'), $algo
        );
    }

    public function test_new_rows_are_keyed_with_hmac_and_not_reproducible_without_the_key(): void
    {
        $row = $this->recordSample()->fresh();

        $this->assertSame('hmac-sha256', $row->hash_algo);
        $this->assertSame($this->hashOf($row, 'hmac-sha256'), $row->current_hash);
        $this->assertNotSame($this->hashOf($row, 'sha256'), $row->current_hash, 'SHA-256 tanpa kunci tidak boleh menghasilkan hash yang sama');
    }

    public function test_chain_verification_fails_under_a_different_key(): void
    {
        $this->recordSample();
        $this->assertTrue($this->service()->verifyChain()['valid']);

        config(['admin.audit_hmac_key' => 'kunci-yang-lain-0123456789abcdef0123456789']);
        $res = $this->service()->verifyChain();

        $this->assertFalse($res['valid']);
        $this->assertSame('CURRENT_HASH_MISMATCH', $res['reason']);
    }

    public function test_audit_page_reports_a_broken_chain_instead_of_crashing(): void
    {
        $s = $this->ownerSession();
        // A tampered row, verified in memory so the shared audit table is never written with a wrong hash.
        $row = (object) ['id' => 1, 'prev_hash' => AdminAuditService::GENESIS_HASH, 'hash_algo' => 'hmac-sha256', 'actor_id' => 'a', 'actor_email' => 'a@x', 'operational_mode' => 'harian', 'action' => 'x', 'target_type' => 't', 'target_id' => null, 'details_sanitized' => [], 'ip_address' => '127.0.0.1', 'user_agent_sanitized' => 'u', 'created_at' => now(), 'current_hash' => str_repeat('0', 64)];
        $broken = $this->service()->verifyRecords([$row], 1);

        $this->assertFalse($broken['valid']);
        $this->assertArrayHasKey('latest_hash', $broken);
        $this->assertArrayHasKey('genesis_time', $broken);

        $this->partialMock(AdminAuditService::class, fn ($m) => $m->shouldReceive('verifyChain')->andReturn($broken));

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $s['token'])
            ->get('/pintu-uji-rahasia/audit')
            ->assertStatus(200)
            ->assertSee('MANIPULASI DATA TERDETEKSI');
    }

    public function test_recording_without_a_key_fails_and_names_only_the_variable(): void
    {
        config(['admin.audit_hmac_key' => '']);
        $thrown = null;
        try {
            $this->recordSample();
        } catch (\RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown);
        $this->assertStringContainsString('AUDIT_HMAC_KEY', $thrown->getMessage());
    }

    public function test_legacy_sha256_rows_still_verify_but_cannot_follow_an_hmac_row(): void
    {
        $legacy = (object) ['id' => 1, 'prev_hash' => AdminAuditService::GENESIS_HASH, 'hash_algo' => 'sha256', 'actor_id' => 'a', 'actor_email' => 'a@x', 'operational_mode' => 'harian', 'action' => 'x', 'target_type' => 't', 'target_id' => null, 'details_sanitized' => [], 'ip_address' => '127.0.0.1', 'user_agent_sanitized' => 'u', 'created_at' => now()];
        $legacy->current_hash = $this->service()->calculateHash(AdminAuditService::GENESIS_HASH, 'a', 'a@x', 'harian', 'x', 't', null, '[]', '127.0.0.1', 'u', $legacy->created_at->format('Y-m-d H:i:s'), 'sha256');

        $hmac = (object) array_merge((array) $legacy, ['id' => 2, 'prev_hash' => $legacy->current_hash, 'hash_algo' => 'hmac-sha256']);
        $hmac->current_hash = $this->service()->calculateHash($legacy->current_hash, 'a', 'a@x', 'harian', 'x', 't', null, '[]', '127.0.0.1', 'u', $legacy->created_at->format('Y-m-d H:i:s'), 'hmac-sha256');

        $this->assertTrue($this->service()->verifyRecords([$legacy, $hmac], 2)['valid'], 'rantai campuran lama lalu baru harus valid');

        // Downgrade: a forger who has no key appends an unkeyed row after the keyed one.
        $forged = (object) array_merge((array) $legacy, ['id' => 3, 'prev_hash' => $hmac->current_hash, 'hash_algo' => 'sha256']);
        $forged->current_hash = $this->service()->calculateHash($hmac->current_hash, 'a', 'a@x', 'harian', 'x', 't', null, '[]', '127.0.0.1', 'u', $legacy->created_at->format('Y-m-d H:i:s'), 'sha256');
        $res = $this->service()->verifyRecords([$legacy, $hmac, $forged], 3);

        $this->assertFalse($res['valid']);
        $this->assertSame('ALGORITHM_DOWNGRADE', $res['reason']);
    }

    public function test_verifier_reads_the_table_in_chunks(): void
    {
        $src = (string) file_get_contents(app_path('Services/AdminAuditService.php'));
        $start = (int) strpos($src, 'public function verifyChain');
        $body = substr($src, $start, 900);

        $this->assertMatchesRegularExpression('/lazyById|chunkById/', $body);
        $this->assertStringNotContainsString("orderBy('id', 'asc')->get()", $body);
    }

    public function test_challenge_audit_rows_carry_the_real_actor_id(): void
    {
        $s = $this->ownerSession();

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $s['token'])
            ->post('/pintu-uji-rahasia/tantangan', $this->challengePayload())->assertSessionHas('success');

        $row = AdminAudit::where('action', 'create_challenge')->latest('id')->first();
        $this->assertNotNull($row);
        $this->assertSame($s['id'], $row->actor_id);
        $this->assertSame(self::OWNER, $row->actor_email);
    }

    public function test_one_admin_action_writes_one_audit_row(): void
    {
        $s = $this->ownerSession();
        $before = AdminAudit::count();

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $s['token'])->post('/pintu-uji-rahasia/pengguna', [
            'full_name' => 'Pengguna Baru', 'email' => 'baru.'.Str::random(6).'@kampus.ac.id',
            'password' => 'KataSandiKuat123#', 'role' => 'mahasiswa',
        ])->assertSessionHasNoErrors();

        $this->assertSame($before + 1, AdminAudit::count(), 'Satu aksi harus menghasilkan satu baris audit');
    }

    public function test_listing_users_is_recorded_as_access_to_personal_data(): void
    {
        $s = $this->ownerSession();

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $s['token'])->get('/pintu-uji-rahasia/pengguna')->assertStatus(200);

        $row = AdminAudit::latest('id')->first();
        $this->assertSame('view_user_list', $row->action);
        $this->assertSame($s['id'], $row->actor_id);
    }

    public function test_audit_db_user_settings_and_sql_script(): void
    {
        $this->assertContains('AUDIT_HMAC_KEY', RequiredEnv::PLATFORM);
        $this->assertSame(['DB_AUDIT_USERNAME', 'DB_AUDIT_PASSWORD'], RequiredEnv::NON_LOCAL);

        $sql = (string) file_get_contents(base_path('../../docs/skrip-pengguna-audit-db.sql'));
        $this->assertMatchesRegularExpression('/GRANT\s+INSERT,\s*SELECT\s+ON\s+[^\s;]*admin_audit/i', $sql);
        $this->assertDoesNotMatchRegularExpression('/GRANT[^;]*\b(UPDATE|DELETE|ALL)\b/i', $sql);
        $this->assertMatchesRegularExpression('/REVOKE\s+UPDATE,\s*DELETE\s+ON\s+[^\s;]*admin_audit/i', $sql);

        $example = (string) file_get_contents(base_path('../../.env.example'));
        foreach (['AUDIT_HMAC_KEY', 'DB_AUDIT_USERNAME', 'DB_AUDIT_PASSWORD'] as $name) {
            $this->assertMatchesRegularExpression('/^'.$name.'=\s*$/m', $example, $name);
        }
    }

    public function test_the_lab_node_never_holds_the_audit_key(): void
    {
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('../../services/orchestrator/src'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile() && str_contains((string) file_get_contents($file->getPathname()), 'AUDIT_HMAC_KEY')) {
                $hits[] = $file->getFilename();
            }
        }

        $this->assertSame([], $hits, 'Node lab lebih terpapar; pemegang kunci bisa memalsukan rantai audit');
    }

    /** @return array<string, mixed> */
    private function challengePayload(): array
    {
        return [
            'id' => 'uji-audit-'.bin2hex(random_bytes(3)),
            'title' => 'Tantangan Uji Audit',
            'summary' => 'Skenario pengujian audit untuk kerentanan SQL Injection.',
            'nav_teaser' => 'Satu kalimat pemancing tanpa bocoran.',
            'owasp_category' => 'A03:2021-Injection',
            'skill_level' => 'Dasar',
            'estimated_minutes' => 20,
            'container_template' => 'node-express-sqlite',
            'status' => 'published',
            'story' => 'Sebuah portal akademik diduga rentan terhadap manipulasi parameter.',
            'target' => 'Portal Nilai', 'celah' => 'Penggabungan string pada kueri SQL',
            'cara_kerja' => 'Menyisipkan tanda kutip', 'keuntungan' => 'Akses tanpa kata sandi', 'pertahanan' => 'Kueri berparameter',
            'tasks' => [[
                'question' => 'Identifikasi titik celah masukan pada form login', 'type' => 'text', 'base_points' => 100,
                'expected_answer' => 'username',
                'hints' => [
                    ['content' => 'Periksa atribut name pada input.', 'deduction_percent' => 10],
                    ['content' => 'Fokus pada kolom kredensial.', 'deduction_percent' => 25],
                    ['content' => 'Parameter langsung digabung ke kueri.', 'deduction_percent' => 40],
                ],
            ]],
        ];
    }
}
