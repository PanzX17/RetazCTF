<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Test-only helper: stores a challenge through the real admin form so tasks, hints and the
 * descriptor are written exactly as in production.
 */
trait CreatesAdminChallenge
{
    protected function storeAdminChallenge(array $payload, string $ownerEmail = 'admin.tasks@kampus.ac.id'): TestResponse
    {
        config(['admin.owner_email' => $ownerEmail, 'admin.session_ttl_minutes' => 30]);
        $admin = $this->ensureOwnerAdmin($ownerEmail);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $admin->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token),
            'mfa_verified' => 1,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);
        $this->withSession($this->adminMfaSession());

        return $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->post('/pintu-uji-rahasia/tantangan', $payload);
    }

    /**
     * Three "teks" tasks (answers alpha, bravo, charlie), 30/30/40 points, hints 10/25/40 each.
     *
     * @return array<string, mixed>
     */
    protected function threeTaskPayload(string $id, string $status = 'published'): array
    {
        $hints = static fn (string $t): array => [
            ['content' => "{$t} petunjuk satu yang cukup panjang.", 'deduction_percent' => 10],
            ['content' => "{$t} petunjuk dua yang cukup panjang.", 'deduction_percent' => 25],
            ['content' => "{$t} petunjuk tiga yang cukup panjang.", 'deduction_percent' => 40],
        ];

        return [
            'id' => $id,
            'title' => 'Tantangan Tiga Tugas Uji',
            'summary' => 'Tantangan konten dengan tiga tugas berurutan untuk menguji alur mahasiswa.',
            'owasp_category' => 'A03:2021-Injection',
            'skill_level' => 'Dasar',
            'estimated_minutes' => 20,
            'container_template' => 'node-express-sqlite',
            'status' => $status,
            'nav_teaser' => 'Satu kalimat pemancing tanpa bocoran.',
            'story' => 'Sebuah portal akademik diduga rentan terhadap manipulasi parameter nama pengguna.',
            'target' => 'Portal Nilai Mahasiswa',
            'celah' => 'String concatenation pada query SQL',
            'cara_kerja' => 'Menyisipkan tanda kutip dan OR 1=1',
            'keuntungan' => 'Akses bypass login tanpa kata sandi',
            'pertahanan' => 'Gunakan parameterized queries',
            'tasks' => [
                ['question' => 'Pertanyaan tugas pertama?', 'type' => 'teks', 'base_points' => 30, 'expected_answer' => 'alpha', 'hints' => $hints('Satu')],
                ['question' => 'Pertanyaan tugas kedua?', 'type' => 'teks', 'base_points' => 30, 'expected_answer' => 'bravo', 'hints' => $hints('Dua')],
                ['question' => 'Pertanyaan tugas ketiga?', 'type' => 'teks', 'base_points' => 40, 'expected_answer' => 'charlie', 'hints' => $hints('Tiga')],
            ],
        ];
    }
}
