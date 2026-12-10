<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AppErrorException;
use App\Services\OrchestratorClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Http;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-06: the platform never fakes a lab and never holds the flag secret.
 */
class OrchestratorFallbackTest extends IsolatedTestCase
{
    use SyncsBundledChallenges;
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

    private function setEnv(string $name, ?string $value): void
    {
        $this->saved[$name] ??= Env::getRepository()->get($name);
        if ($value === null) {
            Env::getRepository()->clear($name);
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        } else {
            Env::getRepository()->set($name, $value);
            putenv("{$name}={$value}");
        }
    }

    private function orchestratorDown(): void
    {
        Http::fake(static function () {
            throw new ConnectionException('cURL error 7: Failed to connect to 127.0.0.1 port 4100');
        });
    }

    private function assertGenericUnavailable(): void
    {
        $thrown = null;
        try {
            app(OrchestratorClient::class)->spawn('01-berkas-cadangan-terlupa', 'user-1');
        } catch (AppErrorException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'Spawn harus gagal, bukan memalsukan bilik.');
        $this->assertSame(503, $thrown->statusCode);
        $this->assertStringNotContainsString('127.0.0.1', $thrown->getMessage());
        $this->assertStringNotContainsString('cURL', $thrown->getMessage());
    }

    public function test_unreachable_orchestrator_in_production_returns_generic_503(): void
    {
        $this->setEnv('ORCHESTRATOR_FALLBACK', '1'); // opt-in alone must not be enough
        $this->app['env'] = 'production';
        $this->orchestratorDown();

        $this->assertGenericUnavailable();
    }

    public function test_unreachable_orchestrator_in_staging_returns_generic_503(): void
    {
        $this->setEnv('ORCHESTRATOR_FALLBACK', '1');
        $this->app['env'] = 'staging';
        $this->orchestratorDown();

        $this->assertGenericUnavailable();
    }

    public function test_fallback_requires_explicit_opt_in_even_in_testing(): void
    {
        $this->setEnv('ORCHESTRATOR_FALLBACK', null);
        $this->orchestratorDown();

        $this->assertGenericUnavailable();
    }

    public function test_fallback_with_opt_in_in_testing_returns_a_hash_but_never_a_flag(): void
    {
        $this->setEnv('ORCHESTRATOR_FALLBACK', '1');
        $this->setEnv('FLAG_HMAC_SECRET', null); // the platform must not need the flag secret
        $this->orchestratorDown();

        $client = app(OrchestratorClient::class);
        $a = $client->spawn('01-berkas-cadangan-terlupa', 'user-1');
        $b = $client->spawn('01-berkas-cadangan-terlupa', 'user-1');

        $this->assertTrue($a['ok']);
        $this->assertArrayNotHasKey('dynamicFlagForTesting', $a);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $a['instance']['flagHash']);
        $this->assertNotSame($a['instance']['flagHash'], $b['instance']['flagHash']);
    }

    public function test_platform_code_holds_no_flag_secret_and_cannot_build_flags(): void
    {
        $offenders = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path())) as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $src = (string) file_get_contents($file->getPathname());
            foreach (['FLAG_HMAC_SECRET', 'generateDynamicFlag'] as $needle) {
                if (str_contains($src, $needle)) {
                    $offenders[] = $file->getFilename().' memuat '.$needle;
                }
            }
        }

        $this->assertSame([], $offenders);
    }
}
