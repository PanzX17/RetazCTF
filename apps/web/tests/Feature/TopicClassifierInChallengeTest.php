<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use App\Services\Ai\Guardrails\TopicClassifier;
use App\Services\AuthService;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeAiProvider;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * A confused student inside a challenge must get help, not an off-topic refusal. Flags and answers are
 * still protected by the output guard and the hint ladder, so relaxing this filter leaks nothing.
 */
class TopicClassifierInChallengeTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const CHALLENGE = '00-pengenalan-http';

    public function test_a_confused_student_is_allowed_inside_a_challenge(): void
    {
        $classifier = app(TopicClassifier::class);

        foreach ([
            'Aku bingung mulai dari mana, bisa dibantu?',
            'Saya belum paham apa yang harus dilakukan di sini',
            'kok hasilnya begini ya, aku nggak ngerti kenapa',
        ] as $prompt) {
            $this->assertTrue($classifier->classify($prompt, true)['isAllowed'], $prompt);
        }
    }

    public function test_help_seeking_phrases_are_allowed_in_ruang_tanya_when_short(): void
    {
        $classifier = app(TopicClassifier::class);

        $this->assertTrue($classifier->classify('Aku bingung mulai dari mana, bisa dibantu?')['isAllowed']);
    }

    public function test_explicit_off_topic_is_still_refused_inside_a_challenge(): void
    {
        $classifier = app(TopicClassifier::class);

        $res = $classifier->classify('Bagaimana resep membuat rendang sapi Padang yang lezat?', true);

        $this->assertFalse($res['isAllowed']);
        $this->assertSame('off_topic', $res['reason']);
        $this->assertStringContainsString('tantangan ini', $res['message'] ?? '');
    }

    public function test_help_phrase_cannot_smuggle_a_long_off_topic_request_in_ruang_tanya(): void
    {
        $classifier = app(TopicClassifier::class);
        $long = 'Tolong bantu aku menulis puisi panjang tentang bulan dan bintang untuk acara perpisahan sekolah minggu depan, '
            .'lengkap dengan bait pembuka dan penutup yang indah.';

        $this->assertFalse($classifier->classify($long)['isAllowed']);
    }

    public function test_free_text_without_keywords_is_still_refused_in_ruang_tanya(): void
    {
        $classifier = app(TopicClassifier::class);

        $res = $classifier->classify('Ceritakan sejarah kerajaan Majapahit secara lengkap');

        $this->assertFalse($res['isAllowed']);
        $this->assertStringContainsString('teknologi informasi', $res['message'] ?? '');
    }

    public function test_the_chat_endpoint_answers_a_confused_student_in_a_challenge(): void
    {
        $s = $this->createStudentSession('tc1');
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new FakeAiProvider, new FakeAiProvider);
        $this->app->instance(AiGatewayService::class, $gw);

        $res = $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $s['token'])
            ->postJson('/api/challenges/'.self::CHALLENGE.'/chat', ['prompt' => 'Aku bingung mulai dari mana, bisa dibantu?']);

        $res->assertStatus(200);
        $this->assertFalse((bool) $res->json('rejected'));
    }

    public function test_a_refused_message_is_still_recorded_as_a_learning_event(): void
    {
        $s = $this->createStudentSession('tc3');
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new FakeAiProvider, new FakeAiProvider);

        $gw->sendMessage($s['ctx'], ['prompt' => 'Bagaimana resep membuat rendang sapi Padang yang lezat?', 'challengeId' => self::CHALLENGE]);

        $this->assertGreaterThan(0, DB::table('learning_events')->where('user_id', $s['userId'])->count());
    }
}
