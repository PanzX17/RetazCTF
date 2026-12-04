<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Foundation\Testing\TestCase;

class SessionDriverDefaultTest extends TestCase
{
    public function test_session_driver_falls_back_to_cookie(): void
    {
        // The `sessions` table belongs to AuthService, so Laravel's database driver cannot use it.
        $env = $_ENV['SESSION_DRIVER'] ?? null;
        $server = $_SERVER['SESSION_DRIVER'] ?? null;
        $process = getenv('SESSION_DRIVER');
        unset($_ENV['SESSION_DRIVER'], $_SERVER['SESSION_DRIVER']);
        putenv('SESSION_DRIVER');

        try {
            $config = require config_path('session.php');

            $this->assertSame('cookie', $config['driver']);
        } finally {
            if ($env !== null) {
                $_ENV['SESSION_DRIVER'] = $env;
            }
            if ($server !== null) {
                $_SERVER['SESSION_DRIVER'] = $server;
            }
            if ($process !== false) {
                putenv("SESSION_DRIVER={$process}");
            }
        }
    }
}
