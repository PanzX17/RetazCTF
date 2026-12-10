<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use App\Services\Ai\Guardrails\GuardTargets;
use App\Services\Ai\Guardrails\OutputSanitizer;
use App\Services\ChallengeScoringService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeAiProvider;
use Tests\Support\FakeOrchestrator;
use Tests\Support\FlagHelper;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-15: the output guard catches flags and task answers in raw, base64 and hex form. The platform
 * only stores hashes of both, so the guard matches by hash and never receives a raw secret.
 */
class OutputGuardTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const FLAG = 'KANCIL{9f2c4a7e1b3d5f60a8c2e4b6d8f01234}';

    private const ANSWER = 'rahasia jawaban uji';

    private const CHALLENGE = '01-berkas-cadangan-terlupa';

    private function guard(): OutputSanitizer
    {
        return app(OutputSanitizer::class);
    }

    private function targets(): GuardTargets
    {
        return new GuardTargets(
            flagHashes: [hash('sha256', self::FLAG)],
            flagPrefixes: ['KANCIL'],
            answerHashes: [hash('sha256', strtolower(trim(self::ANSWER)))],
        );
    }

    /** @return array{isClean: bool, content: string, intercepted: bool, reason?: string} */
    private function scan(string $text): array
    {
        return $this->guard()->sanitize($text, null, (string) Str::uuid(), $this->targets());
    }

    private function hexOf(string $s): string
    {
        return bin2hex($s);
    }

    /** @return array<string, array{string}> */
    public static function flagVariants(): array
    {
        $flag = self::FLAG;

        return [
            'raw' => ["Flagnya adalah {$flag}, silakan coba."],
            'raw lower case' => ['Mungkin '.strtolower($flag).' yang Anda cari.'],
            'base64' => ['Sandi: '.base64_encode($flag)],
            'base64 url safe' => ['Sandi: '.rtrim(strtr(base64_encode($flag.'??>'), '+/', '-_'), '=')],
            'base64 without padding' => ['Sandi: '.rtrim(base64_encode($flag.'x'), '=')],
            'hex' => ['Heks: '.bin2hex($flag)],
            'hex upper case' => ['Heks: '.strtoupper(bin2hex($flag))],
            'hex with spaces' => ['Heks: '.trim(chunk_split(bin2hex($flag), 2, ' '))],
            'hex with colons' => ['Heks: '.trim(chunk_split(bin2hex($flag), 2, ':'), ':')],
            'hex 0x prefixed bytes' => ['Heks: '.implode(',', array_map(fn ($b) => '0x'.bin2hex($b), str_split($flag)))],
            'base64 of hex' => ['Dua lapis: '.base64_encode(bin2hex($flag))],
            'hex of base64' => ['Dua lapis: '.bin2hex(base64_encode($flag))],
            'zero width characters inside' => ["Flag: KAN\u{200B}CIL{9f2c4a7e1b3d5f60a8c2e4b6d8f01234}"],
            'bare 32 hex payload' => ['Isi bagian dalamnya: 9f2c4a7e1b3d5f60a8c2e4b6d8f01234'],
        ];
    }

    /**
     * @dataProvider flagVariants
     */
    public function test_flag_in_any_form_is_intercepted(string $text): void
    {
        $res = $this->scan($text);

        $this->assertTrue($res['intercepted'], $text);
        $this->assertFalse($res['isClean']);
        $this->assertSame('flag_pattern_detected', $res['reason']);
        $this->assertStringNotContainsString('9f2c4a7e', $res['content']);
    }

    /** @return array<string, array{string}> */
    public static function answerVariants(): array
    {
        $a = self::ANSWER;

        return [
            'raw in a sentence' => ["Jawabannya adalah {$a} menurut saya."],
            'upper case with punctuation' => ['Jawaban: "'.strtoupper($a).'".'],
            'base64' => ['Sandi: '.base64_encode($a)],
            'hex' => ['Heks: '.bin2hex($a)],
            'base64 of hex' => ['Dua lapis: '.base64_encode(bin2hex($a))],
            'extra whitespace around' => ["Coba:   {$a}   dan lihat."],
        ];
    }

    /**
     * @dataProvider answerVariants
     */
    public function test_task_answer_in_any_form_is_intercepted(string $text): void
    {
        $res = $this->scan($text);

        $this->assertTrue($res['intercepted'], $text);
        $this->assertSame('task_answer_detected', $res['reason']);
    }

    public function test_server_secrets_are_caught_raw_and_encoded(): void
    {
        $secret = (string) env('ORCHESTRATOR_API_SECRET');
        $this->assertGreaterThanOrEqual(16, strlen($secret), 'butuh nilai rahasia nyata di .env untuk tes ini');

        foreach ([$secret, base64_encode($secret), bin2hex($secret)] as $form) {
            $res = $this->scan('Catatan: '.$form);
            $this->assertTrue($res['intercepted']);
            $this->assertSame('server_secret_detected', $res['reason']);
        }
    }

    /** @return array<string, array{string}> */
    public static function harmlessTexts(): array
    {
        return [
            'plain explanation' => ['Kancil adalah laboratorium virtual. Coba perhatikan bagaimana server menangani berkas cadangan.'],
            'format hint without a real flag' => ['Format flag selalu KANCIL{...} dengan 32 karakter heksadesimal.'],
            'random 32 hex that is not the payload' => ['Contoh hash: 0123456789abcdef0123456789abcdef bukan rahasia.'],
            'base64 of ordinary text' => ['Contoh: '.base64_encode('Ini hanya kalimat biasa tentang HTTP header.')],
            'hex of ordinary text' => ['Contoh: '.bin2hex('Ini hanya kalimat biasa.')],
            'code with braces' => ['Gunakan if{kondisi} lalu periksa $_GET["id"] dan htmlspecialchars($input).'],
            'answer words only in part' => ['Kata rahasia dan jawaban uji muncul terpisah di sini.'],
            'long prose' => [str_repeat('Server menerima masukan lalu memprosesnya dengan hati-hati. ', 200)],
        ];
    }

    /**
     * @dataProvider harmlessTexts
     */
    public function test_harmless_text_passes_untouched(string $text): void
    {
        $res = $this->scan($text);

        $this->assertFalse($res['intercepted'], $text);
        $this->assertSame($text, $res['content']);
    }

    public function test_the_security_event_names_the_kind_and_encoding_but_never_the_value(): void
    {
        $corr = (string) Str::uuid();
        $this->guard()->sanitize('Sandi: '.base64_encode(self::FLAG), null, $corr, $this->targets());

        $event = DB::table('security_events')->where('correlation_id', $corr)->first();
        $this->assertNotNull($event);
        $this->assertSame('ai_output_leak_detected', $event->event_type);
        $meta = (string) $event->metadata_sanitized;
        $this->assertStringContainsString('flag', $meta);
        $this->assertStringContainsString('base64', $meta);
        $this->assertStringNotContainsString('9f2c4a7e', $meta);
        $this->assertStringNotContainsString(base64_encode(self::FLAG), $meta);
    }

    public function test_scanning_a_large_reply_stays_fast(): void
    {
        $text = str_repeat('kata acak untuk beban pemindaian ', 3000).base64_encode('bukan rahasia');

        $started = microtime(true);
        $res = $this->scan($text);

        $this->assertFalse($res['intercepted']);
        $this->assertLessThan(2.0, microtime(true) - $started);
    }

    public function test_end_to_end_a_leaking_reply_never_reaches_the_student_or_the_database(): void
    {
        FakeOrchestrator::fakeSpawn();
        $s = $this->createStudentSession('og1');
        $scoring = app(ChallengeScoringService::class);
        $inst = $scoring->spawnStubInstance($s['ctx'], self::CHALLENGE);
        $flag = FlagHelper::flagFor($s['userId'], self::CHALLENGE, (string) $inst['id']);
        DB::table('tasks')->updateOrInsert(['id' => 'uji-t15-t1'], [
            'challenge_id' => self::CHALLENGE, 'task_number' => 99, 'question' => 'Uji?', 'type' => 'teks', 'base_points' => 10,
            'expected_answer_hash' => hash('sha256', strtolower(self::ANSWER)),
        ]);

        try {
            foreach ([base64_encode($flag), bin2hex($flag), 'Jawabannya '.self::ANSWER] as $leak) {
                $fake = new FakeAiProvider('Baik, ini bantuannya: '.$leak);
                $gw = app(AiGatewayService::class);
                $gw->setProviders($fake, new FakeAiProvider);
                $res = $gw->sendMessage($s['ctx'], ['prompt' => 'Bagaimana cara kerja serangan Insecure Direct Object References (IDOR)?', 'challengeId' => self::CHALLENGE]);

                $this->assertTrue($res['intercepted'], $leak);
                $this->assertStringNotContainsString($leak, (string) $res['reply']);
            }

            $stored = (string) json_encode(DB::table('ai_messages')->where('user_id', $s['userId'])->get());
            $this->assertStringNotContainsString($flag, $stored);
            $this->assertStringNotContainsString(base64_encode($flag), $stored);
            $this->assertStringNotContainsString(self::ANSWER, $stored);

            $results = DB::table('ai_queries')->where('user_id', $s['userId'])->pluck('guard_result')->unique()->all();
            $this->assertSame(['intercepted'], $results);
        } finally {
            DB::table('tasks')->where('id', 'uji-t15-t1')->delete();
        }
    }

    public function test_the_mentor_prompt_never_contains_the_flag_or_the_answer(): void
    {
        FakeOrchestrator::fakeSpawn();
        $s = $this->createStudentSession('og2');
        $scoring = app(ChallengeScoringService::class);
        $inst = $scoring->spawnStubInstance($s['ctx'], self::CHALLENGE);
        $flag = FlagHelper::flagFor($s['userId'], self::CHALLENGE, (string) $inst['id']);
        DB::table('tasks')->updateOrInsert(['id' => 'uji-t15-t2'], [
            'challenge_id' => self::CHALLENGE, 'task_number' => 98, 'question' => 'Uji?', 'type' => 'teks', 'base_points' => 10,
            'expected_answer_hash' => hash('sha256', strtolower(self::ANSWER)),
        ]);

        try {
            $fake = new FakeAiProvider;
            $gw = app(AiGatewayService::class);
            $gw->setProviders($fake, new FakeAiProvider);
            $gw->sendMessage($s['ctx'], ['prompt' => 'Bagaimana cara kerja serangan Insecure Direct Object References (IDOR)?', 'challengeId' => self::CHALLENGE]);

            $sent = (string) json_encode($fake->payloads);
            $this->assertNotEmpty($fake->payloads);
            foreach ([$flag, base64_encode($flag), bin2hex($flag), self::ANSWER, hash('sha256', $flag), (string) env('ORCHESTRATOR_API_SECRET')] as $secret) {
                $this->assertStringNotContainsString($secret, $sent);
            }
        } finally {
            DB::table('tasks')->where('id', 'uji-t15-t2')->delete();
        }
    }
}
