<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeAiProvider;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * The website never talks about tokens, budgets or cost: no message, no API field, no dashboard tile.
 */
class AiNoBillingMentionsTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const FORBIDDEN = '/token|biaya|anggaran|tagihan|harga|usd|dolar|\$/i';

    public function test_chat_responses_carry_no_token_or_cost_fields(): void
    {
        $s = $this->createStudentSession('nb1');
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new FakeAiProvider, new FakeAiProvider);
        $this->app->instance(AiGatewayService::class, $gw);

        $res = $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $s['token'])
            ->postJson('/api/challenges/01-berkas-cadangan-terlupa/chat', ['prompt' => 'Jelaskan konsep IDOR secara singkat.']);

        $res->assertStatus(200);
        foreach (array_keys($res->json()) as $key) {
            $this->assertDoesNotMatchRegularExpression('/token|cost|biaya/i', (string) $key, "Kunci respons: {$key}");
        }
    }

    public function test_every_quota_refusal_message_is_free_of_billing_words(): void
    {
        $s = $this->createStudentSession('nb2');
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new FakeAiProvider, new FakeAiProvider);

        $messages = [];
        foreach (['AI_DAILY_USER_MESSAGE_QUOTA' => '1', 'AI_DAILY_USER_TOKEN_QUOTA' => '1', 'AI_GLOBAL_DAILY_BUDGET_TOKENS' => '1'] as $name => $value) {
            putenv("{$name}={$value}");
            try {
                $gw->sendMessage($s['ctx'], ['prompt' => 'Jelaskan konsep IDOR secara singkat.', 'challengeId' => '01-berkas-cadangan-terlupa']);
                $gw->sendMessage($s['ctx'], ['prompt' => 'Jelaskan konsep IDOR secara singkat.', 'challengeId' => '01-berkas-cadangan-terlupa']);
            } catch (AppErrorException $e) {
                $messages[$name] = $e->getMessage();
            } finally {
                putenv($name);
            }
            DB::table('ai_quotas')->where('user_id', $s['userId'])->delete();
        }

        $this->assertCount(3, $messages, 'Ketiga batas harus menolak');
        foreach ($messages as $name => $message) {
            $this->assertDoesNotMatchRegularExpression(self::FORBIDDEN, $message, "{$name}: {$message}");
        }
    }

    public function test_the_admin_dashboard_shows_no_token_statistic(): void
    {
        config(['admin.owner_email' => 'admin.soc@kampus.ac.id', 'admin.session_ttl_minutes' => 30]);
        $owner = $this->ensureOwnerAdmin('admin.soc@kampus.ac.id');
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $owner->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token), 'mfa_verified' => 1,
            'expires_at' => now()->addHours(8), 'created_at' => now(),
        ]);

        $res = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)->withSession($this->adminMfaSession())->get('/pintu-uji-rahasia/dasbor');

        $res->assertStatus(200);
        $res->assertDontSee('Token Terpakai');
        $res->assertSee('Pesan Hari Ini');
    }

    public function test_no_cost_setting_or_column_exists(): void
    {
        $this->assertFileDoesNotExist(config_path('ai.php'));
        $example = (string) file_get_contents(base_path('../../.env.example'));
        $this->assertStringNotContainsString('AI_COST', $example);
        foreach (DB::select('SHOW COLUMNS FROM ai_queries') as $column) {
            $this->assertStringNotContainsString('cost', strtolower($column->Field));
        }
    }
}
