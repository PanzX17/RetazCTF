<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\ChallengeDescriptorService;
use App\Services\ChallengeScoringService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-18: one canonical schema and one source of truth, so a challenge an admin creates can be
 * opened by a student the same way a repository challenge can.
 */
class UnifiedChallengeSourceTest extends IsolatedTestCase
{
    use SyncsBundledChallenges;
    private string $ownerEmail = 'admin.unified@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => $this->ownerEmail]);
        config(['admin.session_ttl_minutes' => 30]);
    }

    /** @return array{token: string} */
    private function adminSession(): array
    {
        $admin = $this->ensureOwnerAdmin($this->ownerEmail);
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

        return ['token' => $token];
    }

    /** @return array<string, mixed> */
    private function payload(string $id, string $status = 'published'): array
    {
        return [
            'id' => $id,
            'title' => 'Tantangan Buatan Admin Uji',
            'summary' => 'Tantangan konten yang dibuat admin dan harus bisa dibuka mahasiswa.',
            'nav_teaser' => 'Satu kalimat pemancing tanpa bocoran.',
            'owasp_category' => 'A03:2021-Injection',
            'skill_level' => 'Dasar',
            'estimated_minutes' => 20,
            'container_template' => 'node-express-sqlite',
            'status' => $status,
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
                    'expected_answer' => 'jawabanrahasiaadmin',
                    'hints' => [
                        ['content' => 'Periksa atribut name pada tag input formulir.', 'deduction_percent' => 10],
                        ['content' => 'Fokus pada kolom yang menerima kredensial akun.', 'deduction_percent' => 25],
                        ['content' => 'Parameter masukan langsung digabung ke kueri.', 'deduction_percent' => 40],
                    ],
                ],
            ],
        ];
    }

    private function storeChallenge(string $id, string $status = 'published'): void
    {
        $auth = $this->adminSession();
        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/tantangan', $this->payload($id, $status))
            ->assertRedirect('/pintu-uji-rahasia/tantangan');
    }

    public function test_student_can_open_a_published_challenge_created_by_an_admin(): void
    {
        $id = 'uji-admin-'.bin2hex(random_bytes(3));
        $this->storeChallenge($id);

        $detail = app(ChallengeScoringService::class)->getChallengeDetailForUser('00000000-0000-4000-8000-000000000001', $id);

        $this->assertSame($id, $detail['id']);
        $this->assertSame('Tantangan Buatan Admin Uji', $detail['title']);
        $this->assertSame('Dasar', $detail['skillLevel']);
        $this->assertFalse($detail['hasBilik']);
    }

    public function test_detail_of_an_admin_challenge_never_carries_answers_or_hint_text(): void
    {
        $id = 'uji-admin-'.bin2hex(random_bytes(3));
        $this->storeChallenge($id);

        $json = json_encode(
            app(ChallengeScoringService::class)->getChallengeDetailForUser('00000000-0000-4000-8000-000000000001', $id),
            JSON_UNESCAPED_UNICODE
        );

        $this->assertStringNotContainsString('jawabanrahasiaadmin', (string) $json);
        $this->assertStringNotContainsString(hash('sha256', 'jawabanrahasiaadmin'), (string) $json);
        $this->assertStringNotContainsString('Periksa atribut name', (string) $json);
        $this->assertStringNotContainsString('Parameter masukan langsung', (string) $json);
    }

    public function test_the_stored_descriptor_hash_is_the_hash_of_the_stored_descriptor(): void
    {
        $id = 'uji-admin-'.bin2hex(random_bytes(3));
        $this->storeChallenge($id);

        $row = DB::table('challenges')->where('id', $id)->first();
        $this->assertNotNull($row->descriptor_json);
        $this->assertSame(hash('sha256', (string) $row->descriptor_json), $row->descriptor_hash);

        $stored = json_decode((string) $row->descriptor_json, true);
        $this->assertStringNotContainsString('jawabanrahasiaadmin', (string) $row->descriptor_json);
        $this->assertSame($id, $stored['id']);
        $this->assertSame('A03:2021 - Injection', $stored['owaspCategory']);
        $this->assertSame('content', $stored['mode']);
    }

    public function test_draft_admin_challenges_are_not_readable_by_students(): void
    {
        foreach (['draft'] as $status) {
            $id = 'uji-'.$status.'-'.bin2hex(random_bytes(3));
            $this->storeChallenge($id, $status);

            try {
                app(ChallengeScoringService::class)->getChallengeDetailForUser('00000000-0000-4000-8000-000000000001', $id);
                $this->fail("Tantangan berstatus {$status} seharusnya tidak bisa dibuka mahasiswa.");
            } catch (AppErrorException $e) {
                $this->assertSame(404, $e->statusCode);
            }
        }
    }

    public function test_admin_cannot_reuse_the_id_of_a_repository_challenge(): void
    {
        $auth = $this->adminSession();

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/tantangan', $this->payload('00-pengenalan-http'))
            ->assertStatus(422)->assertSee('ID ini sudah dipakai tantangan bawaan');

        $this->assertSame(0, DB::table('challenges')->where('id', '00-pengenalan-http')->where('title', 'Tantangan Buatan Admin Uji')->count());
    }

    public function test_one_validator_covers_every_repository_descriptor_and_the_admin_descriptor(): void
    {
        $service = app(ChallengeDescriptorService::class);

        $this->assertGreaterThanOrEqual(6, count($service->loadAllDescriptors()));

        $content = [
            'id' => 'uji-konten',
            'version' => '1.0.0',
            'mode' => 'content',
            'title' => 'Tantangan Konten Uji',
            'summary' => 'Ringkasan tantangan konten yang cukup panjang.',
            'nav_teaser' => 'Satu kalimat pemancing tanpa bocoran.',
            'description' => 'Deskripsi tantangan konten yang lebih dari tiga puluh karakter.',
            'owaspCategory' => 'A03:2021 - Injection',
            'skillLevel' => 'Dasar',
        ];
        $this->assertSame([], $service->validateDescriptor($content, null, false)['errors']);

        // The same payload without mode "content" is a lab challenge and must keep every lab requirement.
        unset($content['mode']);
        $errors = implode(' | ', $service->validateDescriptor($content, null, false)['errors']);
        $this->assertStringContainsString('image:', $errors);
        $this->assertStringContainsString('referenceSolution', $errors);
    }

    public function test_the_unused_second_validator_is_gone(): void
    {
        $this->assertFileDoesNotExist(app_path('Services/Learning/ChallengeYamlValidator.php'));
    }

    public function test_spawning_a_content_challenge_is_refused_without_calling_the_orchestrator(): void
    {
        $id = 'uji-admin-'.bin2hex(random_bytes(3));
        $this->storeChallenge($id);

        try {
            app(ChallengeScoringService::class)->spawnInstance(
                ['user' => ['id' => '00000000-0000-4000-8000-000000000001'], 'correlationId' => (string) Str::uuid()],
                $id
            );
            $this->fail('Tantangan konten tidak punya bilik dan tidak boleh di-spawn.');
        } catch (AppErrorException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertSame('CHALLENGE_HAS_NO_BILIK', $e->errorCode);
        }
    }

    public function test_unlocking_a_hint_that_the_challenge_does_not_have_is_refused(): void
    {
        $id = 'uji-admin-'.bin2hex(random_bytes(3));
        $this->storeChallenge($id);

        try {
            app(ChallengeScoringService::class)->unlockHint(
                ['user' => ['id' => '00000000-0000-4000-8000-000000000001'], 'correlationId' => (string) Str::uuid()],
                $id,
                1
            );
            $this->fail('Petunjuk yang tidak ada tidak boleh dibuka.');
        } catch (AppErrorException $e) {
            $this->assertSame(404, $e->statusCode);
        }

        $this->assertSame(0, DB::table('hint_unlocks')->where('challenge_id', $id)->count());
    }
}
