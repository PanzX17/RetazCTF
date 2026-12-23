<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeAiProvider;

/** A question and its answer are stored with the same timestamp; the question must still be read first. */
class ChatHistoryOrderTest extends IsolatedTestCase
{
    use CreatesStudentSession;

    public function test_the_question_comes_before_its_answer(): void
    {
        $s = $this->createStudentSession('urut');
        $gw = app(AiGatewayService::class);
        $conversation = $gw->getOrCreateConversation($s['userId'], null, 'ruang_tanya');

        // The answer is inserted first and has the smaller id, so nothing but the role can order them.
        foreach ([['00000000-0000-4000-8000-000000000001', 'assistant'], ['ffffffff-ffff-4fff-8fff-ffffffffffff', 'user']] as [$id, $role]) {
            DB::table('ai_messages')->insert([
                'id' => $id, 'conversation_id' => $conversation['id'], 'user_id' => $s['userId'],
                'role' => $role, 'content' => $role, 'created_at' => '2026-12-23 14:14:00.000',
            ]);
        }

        $this->assertSame(['user', 'assistant'], array_column($gw->getConversationMessages($s['userId'], null, 'ruang_tanya'), 'role'));
    }

    public function test_the_guide_is_given_the_ten_most_recent_messages(): void
    {
        $s = $this->createStudentSession('baru');
        $gw = app(AiGatewayService::class);
        $model = new FakeAiProvider('Jawaban.');
        $gw->setProviders($model, new FakeAiProvider);
        $conversation = $gw->getOrCreateConversation($s['userId'], null, 'ruang_tanya');

        // Seven exchanges, each question and answer sharing one timestamp.
        for ($n = 1; $n <= 14; $n++) {
            DB::table('ai_messages')->insert([
                'id' => (string) Str::uuid(), 'conversation_id' => $conversation['id'], 'user_id' => $s['userId'],
                'role' => $n % 2 === 1 ? 'user' : 'assistant', 'content' => sprintf('riwayat-%02d', $n),
                'created_at' => sprintf('2026-12-23 14:%02d:00.000', intdiv($n + 1, 2)),
            ]);
        }

        $gw->sendMessage($s['ctx'], ['prompt' => 'Jelaskan konsep IDOR secara singkat.', 'mode' => 'ruang_tanya']);

        preg_match_all('/riwayat-\d\d/', (string) json_encode($model->payloads[0]['messages']), $sent);
        $this->assertSame(array_map(static fn (int $n): string => sprintf('riwayat-%02d', $n), range(5, 14)), $sent[0]);
    }
}
