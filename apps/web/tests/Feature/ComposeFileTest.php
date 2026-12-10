<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\IsolatedTestCase;

/** T-34: the compose file matches the stack that is actually used, and carries no password. */
class ComposeFileTest extends IsolatedTestCase
{
    private function compose(): string
    {
        return (string) file_get_contents(base_path('../../docker-compose.yml'));
    }

    public function test_the_platform_database_is_mariadb_and_redis_is_gone(): void
    {
        $this->assertMatchesRegularExpression('/^\s{2}mariadb:/m', $this->compose());
        $this->assertDoesNotMatchRegularExpression('/^\s{2}redis:/m', $this->compose());
        $this->assertStringNotContainsString('redis', strtolower($this->compose()));
    }

    public function test_postgres_stays_only_as_the_orchestrator_store(): void
    {
        $this->assertMatchesRegularExpression('/^\s{2}postgres-orchestrator:/m', $this->compose());
        $this->assertDoesNotMatchRegularExpression('/^\s{2}postgres:/m', $this->compose());
    }

    public function test_no_password_is_written_in_the_file_or_the_env_example(): void
    {
        $this->assertStringNotContainsString('kancil_dev_local_only', $this->compose());
        $this->assertStringNotContainsString('kancil_dev_local_only', (string) file_get_contents(base_path('../../.env.example')));
        $this->assertMatchesRegularExpression('/\$\{[A-Z_]*PASSWORD:\?/', $this->compose());
    }

    public function test_every_published_port_is_bound_to_localhost(): void
    {
        preg_match_all('/^\s*-\s*"([^"]+:\d+:\d+)"/m', $this->compose(), $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $mapping) {
            $this->assertStringStartsWith('127.0.0.1:', $mapping);
        }
    }
}
