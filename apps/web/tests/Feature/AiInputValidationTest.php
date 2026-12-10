<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use App\Services\Ai\ContextBuilder;
use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeAiProvider;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-27: API input is validated with schemas and length limits, internal error text never reaches
 * the client, and the prompt bar no longer builds HTML from file names.
 */
class AiInputValidationTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const CHALLENGE = '01-berkas-cadangan-terlupa';

    private const OK_PROMPT = 'Jelaskan konsep IDOR secara singkat.';

    private function post_(string $token, string $path, array $body): TestResponse
    {
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new FakeAiProvider, new FakeAiProvider);
        $this->app->instance(AiGatewayService::class, $gw);

        return $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)->postJson($path, $body);
    }

    /** @return array<string, array{string}> */
    public static function chatEndpoints(): array
    {
        return ['challenge chat' => ['/api/challenges/01-berkas-cadangan-terlupa/chat'], 'ruang tanya' => ['/api/ruang-tanya/chat']];
    }

    /**
     * @dataProvider chatEndpoints
     */
    public function test_chat_prompts_are_validated(string $path): void
    {
        $s = $this->createStudentSession('iv1');

        $ok = $this->post_($s['token'], $path, ['prompt' => self::OK_PROMPT]);
        $this->assertSame(200, $ok->getStatusCode(), $path);

        foreach ([
            'missing' => [],
            'empty' => ['prompt' => ''],
            'only spaces' => ['prompt' => '    '],
            'array' => ['prompt' => ['a', 'b']],
            'number' => ['prompt' => 12345],
            'too long' => ['prompt' => str_repeat('a', 2001)],
        ] as $label => $body) {
            $res = $this->post_($s['token'], $path, $body);
            $this->assertSame(422, $res->getStatusCode(), "{$path}: {$label}");
            $res->assertJsonPath('ok', false);
            $res->assertJsonPath('code', 'INVALID_INPUT');
            $this->assertNotEmpty($res->json('correlationId'));
            $this->assertMatchesRegularExpression('/prompt|pertanyaan/i', (string) $res->json('message'));
            $this->assertStringNotContainsString('validation.', (string) $res->json('message'), 'pesan harus berbahasa Indonesia');
        }
    }

    /**
     * @dataProvider chatEndpoints
     */
    public function test_untrusted_bilik_content_has_a_length_limit_and_a_type(string $path): void
    {
        $s = $this->createStudentSession('iv2');

        $this->assertSame(200, $this->post_($s['token'], $path, ['prompt' => self::OK_PROMPT, 'untrustedBilikContent' => str_repeat('x', 8000)])->getStatusCode());
        $this->assertSame(422, $this->post_($s['token'], $path, ['prompt' => self::OK_PROMPT, 'untrustedBilikContent' => str_repeat('x', 8001)])->getStatusCode());
        $this->assertSame(422, $this->post_($s['token'], $path, ['prompt' => self::OK_PROMPT, 'untrustedBilikContent' => ['a']])->getStatusCode());
    }

    public function test_hint_levels_are_validated_on_both_hint_endpoints(): void
    {
        $s = $this->createStudentSession('iv3');

        foreach (['/api/challenges/'.self::CHALLENGE.'/hints/unlock', '/api/challenges/'.self::CHALLENGE.'/hints/guidance'] as $path) {
            foreach ([0, 4, -1, 'abc', [1]] as $bad) {
                $this->assertSame(422, $this->post_($s['token'], $path, ['level' => $bad])->getStatusCode(), $path.' '.json_encode($bad));
            }
            $this->assertSame(200, $this->post_($s['token'], $path, ['level' => 1])->getStatusCode(), $path);
        }
    }

    public function test_flag_and_code_analysis_inputs_are_validated(): void
    {
        $s = $this->createStudentSession('iv4');
        $flagPath = '/api/challenges/'.self::CHALLENGE.'/submit-flag';

        foreach ([[], ['flag' => ''], ['flag' => ['x']], ['flag' => str_repeat('a', 161)]] as $body) {
            $this->assertSame(422, $this->post_($s['token'], $flagPath, $body)->getStatusCode(), json_encode($body));
        }
        $this->assertContains($this->post_($s['token'], $flagPath, ['flag' => 'KANCIL{tidak-ada}'])->getStatusCode(), [400, 403, 404]);

        $analysisPath = '/api/challenges/'.self::CHALLENGE.'/analysis/submit';
        foreach ([
            ['submission_type' => 'bukan-tipe', 'target_file' => 'a'],
            ['submission_type' => 'patch', 'target_file' => str_repeat('a', 256)],
            ['submission_type' => 'line_explanation', 'target_file' => 'a', 'vulnerable_line' => 'abc'],
            ['submission_type' => 'line_explanation', 'target_file' => 'a', 'vulnerable_line' => 0],
            ['submission_type' => 'patch', 'target_file' => 'a', 'patch_diff' => str_repeat('x', 10241)],
            ['submission_type' => 'line_explanation', 'target_file' => 'a', 'explanation' => str_repeat('x', 2001)],
            ['submission_type' => ['patch'], 'target_file' => 'a'],
        ] as $body) {
            $this->assertSame(422, $this->post_($s['token'], $analysisPath, $body)->getStatusCode(), json_encode($body));
        }
    }

    public function test_the_context_builder_enforces_the_limits_even_when_called_directly(): void
    {
        $s = $this->createStudentSession('iv5');
        $ctx = app(ContextBuilder::class)->build([
            'mode' => 'tantangan', 'userId' => $s['userId'], 'challengeId' => self::CHALLENGE,
            'userPrompt' => str_repeat('Ж', 50000), 'untrustedBilikContent' => str_repeat('Щ', 90000),
        ]);

        $userMessage = (string) end($ctx['messages'])['content'];
        $this->assertLessThan(2000 + 8000 + 400, mb_strlen($userMessage));
        $this->assertSame(2000, mb_substr_count($userMessage, 'Ж'));
        $this->assertSame(8000, mb_substr_count($userMessage, 'Щ'));
    }

    public function test_the_challenge_composer_does_not_echo_internal_error_text(): void
    {
        config(['admin.owner_email' => 'admin.soc@kampus.ac.id', 'admin.session_ttl_minutes' => 30]);
        $owner = $this->ensureOwnerAdmin('admin.soc@kampus.ac.id');
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $owner->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token), 'mfa_verified' => 1,
            'expires_at' => now()->addHours(8), 'created_at' => now(),
        ]);
        $this->mock(AiGatewayService::class, fn ($m) => $m->shouldReceive('composeChallenge')
            ->andThrow(new \RuntimeException('SQLSTATE[HY000] [1045] Access denied for user rahasia@localhost')));

        $res = $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)->withSession($this->adminMfaSession())
            ->postJson('/pintu-uji-rahasia/tantangan/generate-ai', [
                'owaspCategory' => 'A03:2021-Injection', 'skillLevel' => 'Dasar', 'systemTarget' => 'Linux', 'technique' => 'SQLi', 'whatToGet' => 'Flag',
            ]);

        $res->assertStatus(500);
        $this->assertStringNotContainsString('SQLSTATE', (string) $res->getContent());
        $this->assertStringNotContainsString('rahasia@', (string) $res->getContent());
        $this->assertNotEmpty($res->json('correlationId'));
    }

    public function test_no_controller_puts_a_raw_exception_message_in_a_response(): void
    {
        foreach (['ApiController.php', 'AdminChallengeController.php'] as $file) {
            $src = (string) file_get_contents(app_path('Http/Controllers/'.$file));
            $this->assertDoesNotMatchRegularExpression("/['\"][^'\"]*['\"]\s*\.\s*\\\$e->getMessage\(\)/", $src, $file.': pesan pengecualian mentah digabung ke respons');
            $this->assertDoesNotMatchRegularExpression('/rawurlencode\(\$e->getMessage\(\)\)/', $src, $file);
        }
    }

    public function test_the_prompt_bar_never_builds_html_from_user_text(): void
    {
        $js = (string) file_get_contents(public_path('js/prompt-bar.js'));

        // File names and the typed query are user controlled: they must reach the DOM as text, not as markup.
        $this->assertStringNotContainsString('${file}', $js);
        $this->assertStringNotContainsString('${query}', $js);
        $this->assertStringNotContainsString('${item.name}', $js);
        $this->assertStringNotContainsString('${item.description', $js);
        $this->assertStringContainsString('prompt-bar__chip-name', $js);
        $this->assertMatchesRegularExpression('/chipName\.textContent\s*=\s*file/', $js);
        $this->assertMatchesRegularExpression('/setAttribute\(\s*[\'"]aria-label[\'"]\s*,\s*[\'"]Hapus [\'"]\s*\+\s*file\s*\)/', $js);
    }
}
