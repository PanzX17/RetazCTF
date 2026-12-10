<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Models\User;
use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;

class AdminChallengeAndAiGeneratorTest extends IsolatedTestCase
{
    protected string $ownerEmail = 'admin.challenge@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => $this->ownerEmail]);
        config(['admin.session_ttl_minutes' => 30]);
    }

    /**
     * Helper autentikasi admin owner dengan sesi valid dan MFA lolos.
     */
    protected function authenticateAdminOwner(): array
    {
        $adminUser = $this->ensureOwnerAdmin($this->ownerEmail);

        $crypto = app(CryptoService::class);
        $token = bin2hex(random_bytes(32));
        $tokenHash = $crypto->sha256Hex($token);

        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $adminUser->id,
            'token_hash' => $tokenHash,
            'mfa_verified' => 1,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);

        // Second factor passed just now (see AdminMfaSession); sessions.mfa_verified alone no longer counts.
        $this->withSession($this->adminMfaSession());

        return ['token' => $token, 'user' => $adminUser];
    }

    /**
     * 1. Pengguna umum atau tamu tidak dapat mengakses manajemen tantangan admin.
     */
    public function test_guest_or_student_cannot_access_admin_challenges(): void
    {
        // Tamu anonim ditolak
        $response = $this->get('/pintu-uji-rahasia/tantangan');
        $this->assertTrue(in_array($response->getStatusCode(), [404, 302]));

        // Mahasiswa biasa ditolak
        $student = User::forceCreate([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'email' => 'mhs.challenge.'.Str::random(6).'@mhs.kampus.ac.id',
            'full_name' => 'Mahasiswa Biasa',
            'role' => 'mahasiswa',
            'status' => 'active',
        ]);

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $student->id,
            'token_hash' => $tokenHash,
            'mfa_verified' => 0,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);

        $resStudent = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->get('/pintu-uji-rahasia/tantangan');
        $this->assertTrue(in_array($resStudent->getStatusCode(), [404, 302]));
    }

    /**
     * 2. Admin pemilik dapat melihat katalog dan form pembuatan tantangan.
     */
    public function test_admin_owner_can_view_challenge_management(): void
    {
        $auth = $this->authenticateAdminOwner();

        $resIndex = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->get('/pintu-uji-rahasia/tantangan');
        $resIndex->assertStatus(200);
        $resIndex->assertSee('Manajemen Tantangan &amp; AI Generator', false);
        $resIndex->assertSee('Buat Tantangan Baru dengan AI');

        $resCreate = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->get('/pintu-uji-rahasia/tantangan/buat');
        $resCreate->assertStatus(200);
        $resCreate->assertSee('Kotak Pilihan Rintangan AI');
        $resCreate->assertSee('Hasilkan Draf dengan AI');
    }

    /**
     * 3. Admin pemilik dapat memanggil generator AI untuk menyusun draf tantangan.
     */
    public function test_admin_owner_can_generate_challenge_draft_via_ai(): void
    {
        $auth = $this->authenticateAdminOwner();

        $response = $this->withCredentials()
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->postJson('/pintu-uji-rahasia/tantangan/generate-ai', [
                'owaspCategory' => 'A03:2021-Injection',
                'skillLevel' => 'Dasar',
                'systemTarget' => 'Linux Alpine + Node.js Express',
                'technique' => 'SQL Injection UNION-based',
                'whatToGet' => 'Flag dinamis format KANCIL{...}',
                'storyContext' => 'Sistem portal data akademik yang belum menggunakan kueri berparameter.',
                'taskCount' => 2,
            ]);

        $response->assertStatus(200);
        $response->assertJsonPath('ok', true);
        $response->assertJsonStructure([
            'ok',
            'draft' => [
                'id',
                'title',
                'summary',
                'owasp_category',
                'skill_level',
                'attack_card' => ['target', 'celah', 'cara_kerja', 'keuntungan', 'pertahanan'],
                'animation' => ['pelaku', 'langkah'],
                'tasks',
                'rubric',
            ],
            'tokensUsed',
        ]);
    }

    /**
     * 4. Admin dapat menyimpan tantangan baru dan tersimpan di tabel challenges, tasks, dan hints.
     */
    public function test_admin_can_store_new_challenge_with_tasks_and_hints(): void
    {
        $auth = $this->authenticateAdminOwner();
        $challengeId = 'uji-sqli-'.bin2hex(random_bytes(3));

        $payload = [
            'id' => $challengeId,
            'title' => 'Tantangan Injeksi SQL Pengujian',
            'summary' => 'Skenario pengujian integrasi database untuk kerentanan SQL Injection.',
            'nav_teaser' => 'Satu kalimat pemancing tanpa bocoran.',
            'owasp_category' => 'A03:2021-Injection',
            'skill_level' => 'Dasar',
            'estimated_minutes' => 20,
            'container_template' => 'node-express-sqlite',
            'status' => 'draft', // a flag task needs a bilik, so it cannot be published yet
            'story' => 'Sebuah portal akademik diduga rentan terhadap manipulasi parameter nama pengguna.',
            'target' => 'Portal Nilai Mahasiswa',
            'celah' => 'String concatenation pada query SQL',
            'cara_kerja' => 'Menyisipkan tanda kutip dan OR 1=1',
            'keuntungan' => 'Akses bypass login tanpa kata sandi',
            'pertahanan' => 'Gunakan parameterized queries',
            'tasks' => [
                [
                    'question' => 'Identifikasi titik celah masukan pada form login',
                    'type' => 'text',
                    'base_points' => 30,
                    'expected_answer' => 'username',
                    'hints' => [
                        ['content' => 'Periksa atribut name pada tag input formulir.', 'deduction_percent' => 10],
                        ['content' => 'Fokus pada kolom yang menerima kredensial akun.', 'deduction_percent' => 25],
                        ['content' => 'Parameter username langsung digabung ke kueri.', 'deduction_percent' => 40],
                    ],
                ],
                [
                    'question' => 'Dapatkan flag rahasia di halaman admin',
                    'type' => 'flag',
                    'base_points' => 70,
                    'hints' => [
                        ['content' => 'Gunakan payload SQL injection standar.', 'deduction_percent' => 10],
                        ['content' => 'Bypass klausul WHERE dengan ekspresi true.', 'deduction_percent' => 25],
                        ['content' => 'Kirim payload \' OR \'1\'=\'1.', 'deduction_percent' => 40],
                    ],
                ],
            ],
        ];

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/tantangan', $payload);

        $response->assertRedirect('/pintu-uji-rahasia/tantangan');
        $response->assertSessionHas('success');

        // Verifikasi di tabel challenges
        $this->assertDatabaseHas('challenges', [
            'id' => $challengeId,
            'title' => 'Tantangan Injeksi SQL Pengujian',
            'base_points' => 100,
            'status' => 'draft',
        ]);

        // Verifikasi di tabel tasks
        $this->assertDatabaseHas('tasks', [
            'id' => $challengeId.'-t1',
            'challenge_id' => $challengeId,
            'base_points' => 30,
        ]);
        $this->assertDatabaseHas('tasks', [
            'id' => $challengeId.'-t2',
            'challenge_id' => $challengeId,
            'base_points' => 70,
        ]);

        // Verifikasi di tabel hints
        $this->assertDatabaseHas('hints', [
            'id' => $challengeId.'-t1-h1',
            'challenge_id' => $challengeId,
            'hint_level' => 1,
            'deduction_percent' => 10,
        ]);

        // Verifikasi audit log
        $audit = AdminAudit::where('action', 'create_challenge')->where('target_id', $challengeId)->first();
        $this->assertNotNull($audit);

        // Ekspor YAML
        $resYaml = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->get("/pintu-uji-rahasia/tantangan/{$challengeId}/export-yaml");
        $resYaml->assertStatus(200);
        $resYaml->assertHeader('Content-Type', 'text/yaml; charset=utf-8');
        $this->assertStringContainsString($challengeId, $resYaml->getContent());

        // Hapus tantangan
        $resDelete = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post("/pintu-uji-rahasia/tantangan/{$challengeId}/delete");
        $resDelete->assertRedirect('/pintu-uji-rahasia/tantangan');
        $this->assertDatabaseMissing('challenges', ['id' => $challengeId]);
        $this->assertDatabaseMissing('tasks', ['challenge_id' => $challengeId]);
        $this->assertDatabaseMissing('hints', ['challenge_id' => $challengeId]);
    }
}
