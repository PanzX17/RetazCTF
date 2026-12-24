<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * KEPUTUSAN butir 30: the Kotak Serang on the platform side. The platform asks the orchestrator
 * for a desktop, never stores its address, and only redirects a student to their own desktop.
 */
class KotakSerangTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const OFFERED = '04-masuk-tanpa-sandi-sqli';

    private const NOT_OFFERED = '01-berkas-cadangan-terlupa';

    /** @var list<array<string, mixed>> */
    private array $spawnBodies = [];

    private int $statusCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['kotak.aktif' => true]);
    }

    /** Fake orchestrator: spawn (with or without desktop), status with a fresh desktop link, kill. */
    private function fakeOrchestrator(?array $spawnError = null): void
    {
        $this->spawnBodies = [];
        $this->statusCalls = 0;
        Http::fake(function (Request $request) use ($spawnError) {
            $url = $request->url();
            if (str_ends_with($url, '/api/v1/instances/spawn')) {
                $body = json_decode((string) $request->body(), true) ?: [];
                $this->spawnBodies[] = $body;
                if ($spawnError !== null) {
                    return Http::response($spawnError, 429);
                }
                $id = (string) Str::uuid();

                return Http::response([
                    'ok' => true,
                    'instance' => [
                        'id' => $id,
                        'state' => 'running',
                        'flagHash' => str_repeat('a', 64),
                        'expiresAt' => now()->utc()->addMinutes(60)->toISOString(),
                        'kotakContainerId' => ($body['kotak'] ?? false) ? 'cnt-kotak' : null,
                        'kotakIp' => ($body['kotak'] ?? false) ? '172.30.0.3' : null,
                    ],
                    'labUrl' => "http://127.0.0.1:4200/lab/{$id}?ticket=uji",
                    'kotakUrl' => ($body['kotak'] ?? false) ? "http://127.0.0.1:4300/kotak/{$id}/?ticket=awal" : null,
                    'remainingMinutes' => 60,
                    'estimatedSpawnSeconds' => 12,
                ], 201);
            }
            if (preg_match('#/api/v1/instances/([a-f0-9-]{36})/status$#', $url, $m) === 1) {
                $this->statusCalls++;

                return Http::response([
                    'ok' => true,
                    'instance' => ['id' => $m[1], 'state' => 'running'],
                    'kotakUrl' => "http://127.0.0.1:4300/kotak/{$m[1]}/?ticket=baru.123abc",
                ]);
            }
            if (str_contains($url, '/kill')) {
                return Http::response(['ok' => true, 'instance' => ['state' => 'killed']]);
            }

            return Http::response(['error' => 'tidak dikenal'], 404);
        });
    }

    private function spawn(string $token, string $challengeId, array $body): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)
            ->postJson('/api/challenges/'.$challengeId.'/instance', $body);
    }

    private function events(string $userId, string $type): array
    {
        return DB::table('learning_events')->where('user_id', $userId)->where('event_type', $type)->get()->all();
    }

    public function test_the_lab_screen_offers_the_desktop_only_where_the_descriptor_does(): void
    {
        $s = $this->createStudentSession('ks1');
        $offered = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->get('/tantangan/'.self::OFFERED.'/lab')->assertOk()->getContent();
        $this->assertStringContainsString('data-pakai-kotak', $offered);
        $this->assertStringContainsString('http://sasaran:8080', $offered);
        $this->assertStringContainsString('/tantangan/'.self::OFFERED.'/kotak', $offered);

        $notOffered = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->get('/tantangan/'.self::NOT_OFFERED.'/lab')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-pakai-kotak', $notOffered);
        $this->assertStringNotContainsString('/kotak', $notOffered);
    }

    public function test_the_desktop_is_off_by_default(): void
    {
        $this->assertFalse((require config_path('kotak.php'))['aktif']);

        config(['kotak.aktif' => false]);
        $this->fakeOrchestrator();
        $s = $this->createStudentSession('ks0');

        $page = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->get('/tantangan/'.self::OFFERED.'/lab')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-pakai-kotak', $page);
        $this->assertStringNotContainsString('/tantangan/'.self::OFFERED.'/kotak', $page);

        $this->spawn($s['token'], self::OFFERED, ['kotak' => true])
            ->assertStatus(422)->assertJsonFragment(['KOTAK_TIDAK_TERSEDIA']);
        $this->assertSame([], $this->spawnBodies);

        // The booth itself still starts.
        $this->spawn($s['token'], self::OFFERED, ['kotak' => false])->assertOk();
        $this->assertCount(1, $this->spawnBodies);
    }

    public function test_spawning_with_the_desktop_asks_the_orchestrator_and_records_it(): void
    {
        $this->fakeOrchestrator();
        $s = $this->createStudentSession('ks2');

        $res = $this->spawn($s['token'], self::OFFERED, ['kotak' => true])->assertOk();
        $this->assertTrue($res->json('instance.kotak'));
        $this->assertSame(true, $this->spawnBodies[0]['kotak'] ?? null);

        // The desktop address and its ticket never reach the browser or the database.
        $this->assertStringNotContainsString('4300', (string) $res->getContent());
        $this->assertStringNotContainsString('172.30.0.3', (string) $res->getContent());
        $row = DB::table('lab_instances')->where('user_id', $s['userId'])->first();
        $this->assertSame(1, (int) $row->kotak);
        $this->assertStringNotContainsString('4300', json_encode($row));

        $this->assertCount(1, $this->events($s['userId'], 'kotak_mulai'));
    }

    public function test_a_booth_without_the_desktop_sends_no_kotak_flag(): void
    {
        $this->fakeOrchestrator();
        $s = $this->createStudentSession('ks3');
        $this->spawn($s['token'], self::OFFERED, [])->assertOk()->assertJsonPath('instance.kotak', false);
        $this->assertArrayNotHasKey('kotak', $this->spawnBodies[0]);
        $this->assertSame([], $this->events($s['userId'], 'kotak_mulai'));
    }

    public function test_the_desktop_is_refused_for_a_challenge_that_does_not_offer_it(): void
    {
        $this->fakeOrchestrator();
        $s = $this->createStudentSession('ks4');
        $this->spawn($s['token'], self::NOT_OFFERED, ['kotak' => true])
            ->assertStatus(422)->assertJsonPath('code', 'KOTAK_TIDAK_TERSEDIA');
        $this->assertSame([], $this->spawnBodies);
    }

    public function test_the_kotak_flag_is_validated(): void
    {
        $this->fakeOrchestrator();
        $s = $this->createStudentSession('ks5');
        $this->spawn($s['token'], self::OFFERED, ['kotak' => 'ya'])->assertStatus(422);
        $this->assertSame([], $this->spawnBodies);
    }

    public function test_a_full_node_is_explained_and_recorded(): void
    {
        $this->fakeOrchestrator(['error' => 'Kotak Serang sedang penuh.', 'code' => 'KOTAK_PENUH']);
        $s = $this->createStudentSession('ks6');
        $this->spawn($s['token'], self::OFFERED, ['kotak' => true])
            ->assertStatus(429)->assertJsonPath('code', 'KOTAK_PENUH');

        $events = $this->events($s['userId'], 'kotak_ditolak');
        $this->assertCount(1, $events);
        $this->assertSame(['alasan' => 'penuh'], json_decode((string) $events[0]->payload_json, true));
        $this->assertSame(0, DB::table('lab_instances')->where('user_id', $s['userId'])->count());
    }

    public function test_opening_the_desktop_redirects_the_owner_to_a_fresh_link_only(): void
    {
        $this->fakeOrchestrator();
        $owner = $this->createStudentSession('ks7');
        $other = $this->createStudentSession('ks8');
        $this->spawn($owner['token'], self::OFFERED, ['kotak' => true])->assertOk();

        $res = $this->withCredentials()->withUnencryptedCookie('kancil_session', $owner['token'])
            ->get('/tantangan/'.self::OFFERED.'/kotak');
        $res->assertStatus(303);
        $this->assertStringContainsString('ticket=baru.123abc', (string) $res->headers->get('Location'));
        // The global policy only ever sends the origin cross-site, never the path with the ticket.
        $this->assertSame('strict-origin-when-cross-origin', $res->headers->get('Referrer-Policy'));
        $this->assertCount(1, $this->events($owner['userId'], 'kotak_dibuka'));

        // Another student has no booth here: back to the Lab screen, and the orchestrator is not asked.
        $calls = $this->statusCalls;
        $this->withCredentials()->withUnencryptedCookie('kancil_session', $other['token'])
            ->get('/tantangan/'.self::OFFERED.'/kotak')
            ->assertRedirect('/tantangan/'.self::OFFERED.'/lab?kotak=tidak-aktif');
        $this->assertSame($calls, $this->statusCalls);

        // Without a session there is no redirect to any desktop.
        $anon = $this->get('/tantangan/'.self::OFFERED.'/kotak');
        $this->assertStringNotContainsString('4300', (string) $anon->headers->get('Location'));
    }

    public function test_ending_the_booth_records_that_the_desktop_stopped(): void
    {
        $this->fakeOrchestrator();
        $s = $this->createStudentSession('ks9');
        $this->spawn($s['token'], self::OFFERED, ['kotak' => true])->assertOk();

        $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->postJson('/api/challenges/'.self::OFFERED.'/instance/reset')->assertOk();

        $events = $this->events($s['userId'], 'kotak_berhenti');
        $this->assertCount(1, $events);
        $this->assertSame('diakhiri', json_decode((string) $events[0]->payload_json, true)['alasan']);
    }
}
