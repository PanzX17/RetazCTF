<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\CryptoService;
use App\Services\OrchestratorClient;
use App\Support\RequiredEnv;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-04: no default secrets in code, and fail-closed when required env is empty.
 */
class RequiredSecretsTest extends IsolatedTestCase
{
    use SyncsBundledChallenges;
    private const DEFAULT_TOTP = 'JBSWY3DPEHPK3PXP';

    /** @var array<string, string|null> */
    private array $saved = [];

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            if ($value === null) {
                Env::getRepository()->clear($name);
                putenv($name);
            } else {
                Env::getRepository()->set($name, $value);
                putenv("{$name}={$value}");
            }
        }
        parent::tearDown();
    }

    private function unsetEnv(string $name): void
    {
        $this->saved[$name] ??= Env::getRepository()->get($name);
        Env::getRepository()->clear($name);
        putenv($name);
        unset($_ENV[$name], $_SERVER[$name]);
    }

    public function test_crypto_secrets_have_no_built_in_default(): void
    {
        $crypto = app(CryptoService::class);

        foreach ([
            'IP_HASH_SECRET' => fn () => $crypto->hashClientIp('203.0.113.7'),
            'RESEARCH_PSEUDONYM_SECRET' => fn () => $crypto->deriveResearchPseudonym('user-1'),
            'MFA_ENCRYPTION_KEY' => fn () => $crypto->encryptMfaSecret('ABCDEFGHIJKLMNOP'),
        ] as $name => $call) {
            $this->unsetEnv($name);
            $thrown = null;
            try {
                $call();
            } catch (\RuntimeException $e) {
                $thrown = $e;
            }
            $this->assertNotNull($thrown, "{$name} kosong seharusnya menggagalkan operasi.");
            $this->assertStringContainsString($name, $thrown->getMessage());
        }
    }

    public function test_orchestrator_api_secret_has_no_built_in_default(): void
    {
        $this->unsetEnv('ORCHESTRATOR_API_SECRET');

        $thrown = null;
        try {
            app(OrchestratorClient::class)->getApiSecret();
        } catch (\RuntimeException $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown, 'ORCHESTRATOR_API_SECRET kosong seharusnya menggagalkan operasi.');
        $this->assertStringContainsString('ORCHESTRATOR_API_SECRET', $thrown->getMessage());
        $this->assertStringNotContainsString('e1e2e3e4', $thrown->getMessage());
    }

    public function test_application_refuses_to_boot_outside_testing_when_required_env_is_empty(): void
    {
        $script = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
try {
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    echo "BOOTED env=" . $app->environment() . " console=" . var_export($app->runningInConsole(), true);
} catch (Throwable $e) {
    echo "REFUSED: " . $e->getMessage();
}
PHP;
        // proc_open() drops empty-valued variables, so /usr/bin/env sets them for the child.
        $command = [
            '/usr/bin/env',
            'APP_ENV=production',
            'APP_RUNNING_IN_CONSOLE=false',
            'IP_HASH_SECRET=',
            'RESEARCH_PSEUDONYM_SECRET=',
            'MFA_ENCRYPTION_KEY=',
            'ORCHESTRATOR_API_SECRET=',
            'SECRET_SENTINEL_VALUE=nilai-rahasia-uji',
            PHP_BINARY,
            '-r',
            $script,
        ];

        $proc = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);

        $this->assertStringStartsWith('REFUSED:', $out, 'Aplikasi harus menolak boot. Keluaran: '.$out);
        foreach (['IP_HASH_SECRET', 'RESEARCH_PSEUDONYM_SECRET', 'MFA_ENCRYPTION_KEY', 'ORCHESTRATOR_API_SECRET'] as $name) {
            $this->assertStringContainsString($name, $out);
        }
        $this->assertStringNotContainsString('nilai-rahasia-uji', $out);
    }

    public function test_seeders_do_not_contain_the_default_totp_secret(): void
    {
        $offenders = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(database_path('seeders'))) as $file) {
            if ($file->isFile() && str_contains((string) file_get_contents($file->getPathname()), self::DEFAULT_TOTP)) {
                $offenders[] = $file->getFilename();
            }
        }
        $this->assertSame([], $offenders);
    }

    public function test_demo_seeder_generates_a_random_admin_totp_secret(): void
    {
        $this->seed(DemoSeeder::class);

        $row = DB::table('users')->where('google_sub', 'google-sub-admin-soc')->first();
        $this->assertNotNull($row);
        $secret = app(CryptoService::class)->decryptMfaSecret((string) $row->mfa_secret_encrypted);

        $this->assertNotSame(self::DEFAULT_TOTP, $secret);
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
    }

    public function test_database_seeder_generates_a_random_admin_totp_secret(): void
    {
        $this->seed(DatabaseSeeder::class);

        $row = DB::table('users')->where('google_sub', 'google-sub-admin-bima')->first();
        $this->assertNotNull($row);
        $secret = app(CryptoService::class)->decryptMfaSecret((string) $row->mfa_secret_encrypted);

        $this->assertNotSame(self::DEFAULT_TOTP, $secret);
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
    }

    public function test_env_example_lists_every_required_secret_without_a_value(): void
    {
        $example = (string) file_get_contents(base_path('../../.env.example'));
        $names = array_merge(RequiredEnv::PLATFORM, [
            'LAB_PROXY_HMAC_SECRET',
            'TELEMETRY_HMAC_SECRET',
            'BACKUP_ENCRYPTION_KEY',
            'PATCH_RUNNER_IMAGE',
        ]);

        foreach ($names as $name) {
            $this->assertMatchesRegularExpression('/^'.preg_quote($name, '/').'=\s*$/m', $example, "{$name} harus ada dan kosong di .env.example");
        }
        $this->assertDoesNotMatchRegularExpression('/^[A-Z_]*(SECRET|KEY|TOKEN)[A-Z_]*=[0-9a-fA-F]{32,}$/m', $example);
    }

    public function test_flag_secret_is_only_in_the_orchestrator_env_example(): void
    {
        $platform = (string) file_get_contents(base_path('../../.env.example'));
        $orchestrator = (string) file_get_contents(base_path('../../services/orchestrator/.env.example'));

        // Principle 4: the flag HMAC secret never lives on the platform.
        $this->assertDoesNotMatchRegularExpression('/^FLAG_HMAC_SECRET=/m', $platform);
        foreach (['FLAG_HMAC_SECRET', 'ORCHESTRATOR_API_SECRET', 'LAB_PROXY_HMAC_SECRET', 'TELEMETRY_HMAC_SECRET'] as $name) {
            $this->assertMatchesRegularExpression('/^'.$name.'=\s*$/m', $orchestrator, "{$name} harus ada dan kosong di services/orchestrator/.env.example");
        }
        $this->assertDoesNotMatchRegularExpression('/^[A-Z_]*(SECRET|KEY|TOKEN)[A-Z_]*=[0-9a-fA-F]{32,}$/m', $orchestrator);
    }
}
