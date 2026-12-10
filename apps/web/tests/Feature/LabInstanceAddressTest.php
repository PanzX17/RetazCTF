<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * A real booth address carries a signed ticket of about 300 characters. It used to overflow
 * VARCHAR(255), so every real student failed to start a booth, and the failing query was logged
 * with the ticket in it.
 */
class LabInstanceAddressTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private function fakeSpawnWithTicketOfLength(int $ticketLength): void
    {
        Http::fake([
            '*/api/v1/instances/spawn' => static function () use ($ticketLength) {
                $id = (string) Str::uuid();

                return Http::response([
                    'ok' => true,
                    'instance' => [
                        'id' => $id,
                        'state' => 'running',
                        'flagHash' => str_repeat('b', 64),
                        'expiresAt' => now()->utc()->addMinutes(60)->toISOString(),
                    ],
                    'labUrl' => "http://127.0.0.1:4200/lab/{$id}?ticket=".str_repeat('T', $ticketLength),
                    'remainingMinutes' => 60,
                    'estimatedSpawnSeconds' => 1,
                ], 201);
            },
        ]);
    }

    public function test_a_real_length_booth_address_is_stored(): void
    {
        $this->fakeSpawnWithTicketOfLength(320);
        $s = $this->createStudentSession('addr1');

        $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->postJson('/api/challenges/01-berkas-cadangan-terlupa/instance')
            ->assertOk()->assertJsonPath('instance.state', 'running');

        $stored = (string) DB::table('lab_instances')->where('user_id', $s['userId'])->value('fake_address');
        $this->assertGreaterThan(320, strlen($stored));
    }

    public function test_a_failed_query_is_logged_without_its_bound_values(): void
    {
        // Longer than any column allows: the insert fails, and the ticket must not reach the log.
        $this->fakeSpawnWithTicketOfLength(2000);
        $s = $this->createStudentSession('addr2');
        $logged = [];
        Log::listen(static function ($event) use (&$logged): void {
            $logged[] = $event->message.json_encode($event->context);
        });

        $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->postJson('/api/challenges/01-berkas-cadangan-terlupa/instance')
            ->assertStatus(500);

        $all = implode("\n", $logged);
        $this->assertStringContainsString('Query failed', $all);
        $this->assertStringNotContainsString(str_repeat('T', 40), $all);
        $this->assertStringNotContainsString($s['userId'], $all);
    }
}
