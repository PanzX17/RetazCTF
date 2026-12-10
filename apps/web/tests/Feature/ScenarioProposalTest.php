<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use App\Services\Ai\Contracts\AiProviderInterface;
use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\ChallengeScoringService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesAdminChallenge;
use Tests\IsolatedTestCase;

/**
 * Sub-feature 2a: three AI scenario drafts, then a backend-computed recommendation. No real AI is called.
 */
class ScenarioProposalTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;

    private const URL = '/pintu-uji-rahasia/tantangan/skenario';

    private const CATEGORY = 'A03:2021 - Injection';

    /** @return array<string, mixed> */
    private function spec(array $over = []): array
    {
        return $over + ['owaspCategory' => self::CATEGORY, 'skillLevel' => 'Dasar', 'storyContext' => 'Portal nilai kampus.'];
    }

    private function fakeProvider(string $content, array &$seen = []): AiProviderInterface
    {
        return new class($content, $seen) implements AiProviderInterface
        {
            public function __construct(private string $content, private array &$seen) {}

            public function generateResponse(array $payload, array $options = []): array
            {
                $this->seen[] = $payload;

                return ['content' => $this->content, 'promptTokens' => 10, 'completionTokens' => 10, 'totalTokens' => 20, 'model' => 'fake', 'provider' => 'fake'];
            }

            public function isHealthy(): bool
            {
                return true;
            }

            public function getName(): string
            {
                return 'fake';
            }
        };
    }

    private function threeJson(): string
    {
        $o = fn (string $n, string $k, int $s): array => ['judul' => "Skenario $n", 'pola' => "Pola $n.", 'kesulitan' => $k, 'langkahRantai' => $s];

        return (string) json_encode(['opsi' => [$o('1', 'sulit', 5), $o('2', 'mudah', 2), $o('3', 'sedang', 3)]]);
    }

    /** @return array{user: array<string, mixed>, role: string} */
    private function adminCtx(string $role = 'admin'): array
    {
        $user = $this->ensureOwnerAdmin('admin.skenario@kampus.ac.id');

        return ['user' => ['id' => (string) $user->id, 'email' => 'admin.skenario@kampus.ac.id', 'role' => $role], 'correlationId' => (string) Str::uuid()];
    }

    private function seedHistory(int $attempted, int $solved): void
    {
        $this->storeAdminChallenge($this->threeTaskPayload('soal-riwayat'))->assertRedirect();
        for ($i = 0; $i < $attempted; $i++) {
            $uid = (string) Str::uuid();
            DB::table('users')->insert([
                'id' => $uid, 'correlation_id' => (string) Str::uuid(), 'email' => "mhs{$i}.riwayat@kampus.ac.id",
                'full_name' => "Mhs $i", 'role' => 'mahasiswa', 'status' => 'active', 'google_sub' => "sub-riwayat-$i",
            ]);
            DB::table('task_progress')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $uid, 'task_id' => 'soal-riwayat-t1', 'challenge_id' => 'soal-riwayat',
                'status' => 'pending', 'attempts_count' => 1, 'awarded_points' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($i < $solved) {
                DB::table('user_scores')->insert([
                    'id' => (string) Str::uuid(), 'user_id' => $uid, 'challenge_id' => 'soal-riwayat', 'base_points' => 100,
                    'final_score' => 100, 'correlation_id' => (string) Str::uuid(),
                ]);
            }
        }
    }

    public function test_the_gateway_sends_the_category_and_level_and_returns_three_options(): void
    {
        $seen = [];
        $gateway = app(AiGatewayService::class);
        $gateway->setProviders($this->fakeProvider($this->threeJson(), $seen));

        $result = $gateway->proposeScenarios($this->adminCtx(), $this->spec());

        $this->assertTrue($result['ok']);
        $this->assertCount(3, $result['options']);
        $this->assertCount(1, $seen);
        $this->assertStringContainsString('PERAN: PENYUSUN SKENARIO', $seen[0]['systemPrompt']);
        $this->assertStringContainsString(self::CATEGORY, $seen[0]['messages'][0]['content']);
        $this->assertStringContainsString('Dasar', $seen[0]['messages'][0]['content']);
        $this->assertStringContainsString('Portal nilai kampus.', $seen[0]['messages'][0]['content']);
    }

    public function test_exactly_one_option_is_recommended_and_the_reason_is_backend_made(): void
    {
        $gateway = app(AiGatewayService::class);
        $gateway->setProviders($this->fakeProvider($this->threeJson()));

        $options = $gateway->proposeScenarios($this->adminCtx(), $this->spec())['options'];

        $chosen = array_values(array_filter($options, static fn (array $o): bool => $o['direkomendasikan']));
        $this->assertCount(1, $chosen);
        $this->assertSame('Skenario 2', $chosen[0]['judul']); // no history yet: fewest steps
        $this->assertStringContainsString('belum ada data historis', $chosen[0]['alasanRekomendasi']);
    }

    public function test_history_for_the_same_category_and_level_drives_the_recommendation(): void
    {
        $this->seedHistory(10, 9);

        $gateway = app(AiGatewayService::class);
        $gateway->setProviders($this->fakeProvider($this->threeJson()));
        $options = $gateway->proposeScenarios($this->adminCtx(), $this->spec(['owaspCategory' => 'A03:2021-Injection']))['options'];

        $chosen = array_values(array_filter($options, static fn (array $o): bool => $o['direkomendasikan']));
        $this->assertSame('Skenario 1', $chosen[0]['judul']); // 90% solved: the harder one
        $this->assertStringContainsString('90%', $chosen[0]['alasanRekomendasi']);
    }

    public function test_solve_rate_counts_only_the_same_category_and_level(): void
    {
        $this->seedHistory(6, 3);
        $scoring = app(ChallengeScoringService::class);

        $this->assertSame(['attempted' => 6, 'solved' => 3], $scoring->solveRateFor('A03:2021 - Injection', 'Dasar'));
        $this->assertNull($scoring->solveRateFor('A03:2021 - Injection', 'Mahir'));
        $this->assertNull($scoring->solveRateFor('A01:2021 - Broken Access Control', 'Dasar'));
    }

    public function test_a_student_cannot_ask_for_scenarios(): void
    {
        $this->expectException(AppErrorException::class);

        app(AiGatewayService::class)->proposeScenarios($this->adminCtx('mahasiswa'), $this->spec());
    }

    public function test_an_answer_that_is_not_exactly_three_options_is_an_error_not_a_guess(): void
    {
        $gateway = app(AiGatewayService::class);
        $gateway->setProviders($this->fakeProvider((string) json_encode(['opsi' => [['judul' => 'x']]])));

        $result = $gateway->proposeScenarios($this->adminCtx(), $this->spec());

        $this->assertFalse($result['ok']);
        $this->assertArrayNotHasKey('options', $result);
    }

    public function test_output_carrying_a_real_flag_is_held_back(): void
    {
        $flag = 'KANCIL{abcdef0123456789abcdef0123456789}';
        $this->storeAdminChallenge($this->threeTaskPayload('soal-bocor'))->assertRedirect();
        $owner = $this->ensureOwnerAdmin('admin.skenario@kampus.ac.id');
        DB::table('lab_instances')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $owner->id, 'challenge_id' => 'soal-bocor', 'state' => 'running',
            'node_id' => 'stub-node-local', 'fake_address' => 'http://127.0.0.1:1', 'flag_hash' => hash('sha256', $flag),
            'expires_at' => now()->addHour(), 'correlation_id' => (string) Str::uuid(),
        ]);

        $gateway = app(AiGatewayService::class);
        $gateway->setProviders($this->fakeProvider(str_replace('Pola 1.', 'Flag-nya '.$flag, $this->threeJson())));

        $result = $gateway->proposeScenarios($this->adminCtx(), $this->spec());

        $this->assertFalse($result['ok']);
        $this->assertStringNotContainsString('abcdef0123456789', json_encode($result));
    }

    public function test_the_endpoint_returns_three_options_for_the_admin_with_the_built_in_simulator(): void
    {
        $response = $this->postAsAdmin(self::URL, $this->spec());

        $response->assertOk()->assertJsonPath('ok', true);
        $options = $response->json('options');
        $this->assertCount(3, $options);
        $this->assertCount(1, array_filter($options, static fn (array $o): bool => $o['direkomendasikan']));
        $this->assertTrue((bool) $response->json('simulated'));
    }

    public function test_the_endpoint_validates_its_input_on_the_server(): void
    {
        $this->postAsAdmin(self::URL, $this->spec(['skillLevel' => 'Dewa']))->assertStatus(422);
        $this->postAsAdmin(self::URL, $this->spec(['owaspCategory' => '']))->assertStatus(422);
        $this->postAsAdmin(self::URL, $this->spec(['storyContext' => str_repeat('a', 1001)]))->assertStatus(422);
        $this->postAsAdmin(self::URL, $this->spec(['sebelumnya' => ['a', 'b', 'c', 'd']]))->assertStatus(422);
    }

    public function test_the_endpoint_does_not_exist_for_guests(): void
    {
        $this->postJson(self::URL, $this->spec())->assertStatus(404);
    }

    public function test_the_create_page_offers_the_scenario_step(): void
    {
        $owner = 'admin.skenario@kampus.ac.id';
        config(['admin.owner_email' => $owner, 'admin.session_ttl_minutes' => 30]);
        $admin = $this->ensureOwnerAdmin($owner);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $admin->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token), 'mfa_verified' => 1,
            'expires_at' => now()->addHours(8), 'created_at' => now(),
        ]);
        $this->withSession($this->adminMfaSession());

        $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->get('/pintu-uji-rahasia/tantangan/buat')->assertOk()
            ->assertSee('id="btnScenarios"', false)
            ->assertSee('Coba lagi')
            ->assertSee(self::URL, false);
    }

    private function postAsAdmin(string $url, array $payload): \Illuminate\Testing\TestResponse
    {
        $owner = 'admin.skenario@kampus.ac.id';
        config(['admin.owner_email' => $owner, 'admin.session_ttl_minutes' => 30]);
        $admin = $this->ensureOwnerAdmin($owner);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $admin->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token), 'mfa_verified' => 1,
            'expires_at' => now()->addHours(8), 'created_at' => now(),
        ]);
        $this->withSession($this->adminMfaSession());

        return $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)->postJson($url, $payload);
    }
}
