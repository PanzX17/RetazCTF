<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-01: the real dynamic flag must never reach the browser.
 */
class FlagLeakTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const CHALLENGE_ID = '01-berkas-cadangan-terlupa';

    private function assertNoFlagLeak(string $body, string $where): void
    {
        // Real flag shape: PREFIX{32 hex}. The UI format hint "KANCIL{...}" is not a flag.
        $this->assertDoesNotMatchRegularExpression('/[A-Z]+\{[0-9a-f]{32}\}/', $body, "Pola flag bocor di {$where}");
        $this->assertStringNotContainsString('stubSimulatedFlag', $body, "Kunci stubSimulatedFlag ada di {$where}");
        $this->assertStringNotContainsString('dynamicFlagForTesting', $body, "Kunci dynamicFlagForTesting ada di {$where}");
    }

    public function test_spawn_response_does_not_expose_flag(): void
    {
        $s = $this->createStudentSession('leak1');

        $res = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->postJson('/api/challenges/'.self::CHALLENGE_ID.'/instance');

        $res->assertStatus(200);
        $this->assertNoFlagLeak($res->getContent(), 'respons spawn');
    }

    public function test_challenge_detail_json_with_active_instance_does_not_expose_flag(): void
    {
        $s = $this->createStudentSession('leak2');
        $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->postJson('/api/challenges/'.self::CHALLENGE_ID.'/instance')->assertStatus(200);

        $res = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->getJson('/api/challenges/'.self::CHALLENGE_ID);

        $res->assertStatus(200);
        $this->assertNotNull($res->json('challenge.activeInstance'), 'Bilik aktif harus ada agar tes bermakna');
        $this->assertNoFlagLeak($res->getContent(), 'GET /api/challenges/{id}');
    }

    public function test_challenge_page_html_with_active_instance_does_not_expose_flag(): void
    {
        $s = $this->createStudentSession('leak3');
        $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->postJson('/api/challenges/'.self::CHALLENGE_ID.'/instance')->assertStatus(200);

        $res = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->get('/tantangan/'.self::CHALLENGE_ID.'/lama');

        $res->assertStatus(200);
        $this->assertNoFlagLeak($res->getContent(), 'HTML /tantangan/{id}');
        $this->assertStringNotContainsString('use-stub-flag-btn', $res->getContent());
    }
}
