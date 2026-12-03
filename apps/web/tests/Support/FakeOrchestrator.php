<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Test-only stand-in for the orchestrator spawn endpoint. Like the real orchestrator it
 * returns only a flag HASH; the test recomputes the flag with FlagHelper to submit it.
 */
final class FakeOrchestrator
{
    public static function fakeSpawn(): void
    {
        Http::fake([
            '*/api/v1/instances/spawn' => static function ($request) {
                $body = json_decode((string) $request->body(), true) ?: [];
                $userId = (string) ($body['user_id'] ?? '');
                $challengeId = (string) ($body['challenge_id'] ?? '');
                $instanceId = (string) Str::uuid();
                $flag = FlagHelper::flagFor($userId, $challengeId, $instanceId);

                return Http::response([
                    'ok' => true,
                    'instance' => [
                        'id' => $instanceId,
                        'userId' => $userId,
                        'challengeId' => $challengeId,
                        'state' => 'running',
                        'flagHash' => hash('sha256', $flag),
                        'ttlMinutes' => 60,
                        'expiresAt' => now()->utc()->addMinutes(60)->toISOString(),
                    ],
                    'labUrl' => "http://127.0.0.1:4200/lab/{$instanceId}?ticket=uji",
                    'remainingMinutes' => 60,
                    'estimatedSpawnSeconds' => 1,
                ], 201);
            },
        ]);
    }
}
