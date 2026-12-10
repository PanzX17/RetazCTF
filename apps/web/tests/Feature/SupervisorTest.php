<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Models\User;
use App\Services\AdminAuditService;
use App\Services\Ai\AiGatewayService;
use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeAiProvider;
use Tests\IsolatedTestCase;

/**
 * P5 sub-stage 5.4: the Pengawas (role 6). It proposes from pseudonymised counts and never acts; identity and
 * conversation access need a reason, leave a hash-chained audit row, and conversations need a fresh authenticator code.
 */
class SupervisorTest extends IsolatedTestCase
{
    protected string $ownerEmail = 'admin.pengawas@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => $this->ownerEmail, 'admin.session_ttl_minutes' => 30]);
    }

    /** @return array{token: string, user: User} */
    private function admin(): array
    {
        $user = $this->ensureOwnerAdmin($this->ownerEmail);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $user->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token), 'mfa_verified' => 1,
            'expires_at' => now()->addHours(8), 'created_at' => now(),
        ]);
        $this->withSession($this->adminMfaSession());

        return ['token' => $token, 'user' => $user];
    }

    private function student(): User
    {
        $id = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $id, 'correlation_id' => (string) Str::uuid(), 'email' => 'mhs.pgw.'.Str::random(8).'@mhs.kampus.ac.id',
            'full_name' => 'Rahasia Nama '.Str::random(5), 'role' => 'mahasiswa', 'status' => 'active',
            'research_pseudonym' => app(CryptoService::class)->deriveResearchPseudonym($id),
        ]);

        return User::findOrFail($id);
    }

    private function events(User $u, int $n, string $type = 'jawaban_dikirim'): void
    {
        for ($i = 0; $i < $n; $i++) {
            DB::table('learning_events')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $u->id, 'research_pseudonym' => (string) $u->research_pseudonym,
                'event_type' => $type, 'challenge_id' => null, 'payload_json' => json_encode(['verdict' => 'incorrect']),
                'correlation_id' => (string) Str::uuid(), 'created_at' => now('UTC')->format('Y-m-d H:i:s.v'),
            ]);
        }
    }

    private function provider(?FakeAiProvider $p = null): FakeAiProvider
    {
        $p ??= new FakeAiProvider('{"ringkasan":"Satu pseudonim mengirim jauh lebih banyak dari kelompoknya."}');
        $gw = app(AiGatewayService::class);
        $gw->setProviders($p, new FakeAiProvider('{}', name: 'fake-fallback', fail: true));
        $this->app->instance(AiGatewayService::class, $gw);

        return $p;
    }

    private function postAs(array $a, string $url, array $body = []): TestResponse
    {
        return $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $a['token'])->post($url, $body, ['Accept' => 'application/json']);
    }

    private function proposalFor(User $u): ?object
    {
        return DB::table('supervisor_proposals')->where('user_id', $u->id)->first();
    }

    public function test_only_the_owner_admin_can_open_the_pages(): void
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->flushSession();
        $this->get('/pintu-uji-rahasia/pengawas')->assertStatus(404);
        $this->actingAs($this->student())->get('/pintu-uji-rahasia/pengawas')->assertStatus(404);
        $this->postAs(['token' => 'x'], '/pintu-uji-rahasia/pengawas/pindai')->assertStatus(404);

        $a = $this->admin();
        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $a['token'])->get('/pintu-uji-rahasia/pengawas')->assertOk()->assertSee('hanya mengusulkan');
    }

    public function test_a_scan_proposes_without_acting_and_sends_no_identity_to_the_model(): void
    {
        $a = $this->admin();
        $busy = $this->student();
        $this->events($busy, 45);
        $p = $this->provider();

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $a['token'])->post('/pintu-uji-rahasia/pengawas/pindai')->assertRedirect();

        $proposal = $this->proposalFor($busy);
        $this->assertNotNull($proposal);
        $this->assertSame('lonjakan_kiriman', $proposal->kind);
        $this->assertSame('baru', $proposal->status);
        $this->assertSame('active', DB::table('users')->where('id', $busy->id)->value('status'));
        $this->assertSame(0, DB::table('cases')->where('user_id', $busy->id)->count());

        $prompt = json_encode($p->payloads[0], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString((string) $busy->research_pseudonym, $prompt);
        $this->assertStringNotContainsString($busy->full_name, $prompt);
        $this->assertStringNotContainsString($busy->email, $prompt);
        $this->assertStringNotContainsString($busy->id, $prompt);

        $page = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $a['token'])->get('/pintu-uji-rahasia/pengawas')->assertOk();
        $page->assertSee((string) $busy->research_pseudonym)->assertDontSee($busy->full_name)->assertDontSee($busy->email);
        $this->assertSame('clean', DB::table('ai_queries')->where('role', 'pengawas')->where('user_id', $a['user']->id)->orderByDesc('created_at')->value('guard_result'));
        $this->assertSame(1, DB::table('learning_events')->where('user_id', $a['user']->id)->where('event_type', 'pengawas_pindai')->count());
    }

    public function test_the_scan_still_works_when_the_model_fails_and_does_not_repeat_open_proposals(): void
    {
        $a = $this->admin();
        $busy = $this->student();
        $this->events($busy, 45);
        $this->provider(new FakeAiProvider('x', fail: true));

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $a['token'])->post('/pintu-uji-rahasia/pengawas/pindai')->assertRedirect();
        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $a['token'])->post('/pintu-uji-rahasia/pengawas/pindai')->assertRedirect();

        $this->assertSame(1, DB::table('supervisor_proposals')->where('user_id', $busy->id)->count());
        $this->assertNull(DB::table('supervisor_scans')->orderByDesc('created_at')->value('narrative'));
    }

    public function test_a_guard_flag_leak_in_the_narrative_is_dropped_but_the_proposal_stays(): void
    {
        $a = $this->admin();
        $busy = $this->student();
        $this->events($busy, 45);
        $this->provider(new FakeAiProvider('{"ringkasan":"Contoh KANCIL{abcdef1234567890abcdef}"}'));

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $a['token'])->post('/pintu-uji-rahasia/pengawas/pindai')->assertRedirect();

        $this->assertNotNull($this->proposalFor($busy));
        $this->assertNull(DB::table('supervisor_scans')->orderByDesc('created_at')->value('narrative'));
        $this->assertSame('intercepted', DB::table('ai_queries')->where('role', 'pengawas')->where('user_id', $a['user']->id)->orderByDesc('created_at')->value('guard_result'));
    }

    public function test_revealing_an_identity_needs_a_reason_and_leaves_an_audit_row(): void
    {
        $a = $this->admin();
        $busy = $this->student();
        $this->events($busy, 45);
        $this->provider();
        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $a['token'])->post('/pintu-uji-rahasia/pengawas/pindai');
        $id = $this->proposalFor($busy)->id;
        $before = AdminAudit::on('mysql_audit')->where('action', 'supervisor_reveal_identity')->count();

        $r = $this->postAs($a, "/pintu-uji-rahasia/pengawas/$id/identitas", ['reason' => 'singkat']);
        $r->assertStatus(422);
        $this->assertSame($before, AdminAudit::on('mysql_audit')->where('action', 'supervisor_reveal_identity')->count());

        $this->postAs($a, "/pintu-uji-rahasia/pengawas/$id/identitas", ['reason' => 'Memeriksa lonjakan kiriman jawaban'])
            ->assertOk()->assertJsonPath('email', $busy->email)->assertJsonPath('name', $busy->full_name);
        $row = AdminAudit::on('mysql_audit')->where('action', 'supervisor_reveal_identity')->where('target_id', $id)->first();
        $this->assertNotNull($row);
        $this->assertSame('Memeriksa lonjakan kiriman jawaban', $row->details_sanitized['reason']);
        $this->assertTrue(app(AdminAuditService::class)->verifyChain()['valid']);
    }

    public function test_conversation_text_needs_a_fresh_code_and_never_enters_the_audit(): void
    {
        $busy = $this->student();
        $this->events($busy, 45);
        $this->provider();
        $a = $this->admin();
        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $a['token'])->post('/pintu-uji-rahasia/pengawas/pindai');
        $id = $this->proposalFor($busy)->id;

        $convId = (string) Str::uuid();
        $now = now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('ai_conversations')->insert(['id' => $convId, 'user_id' => $busy->id, 'mode' => 'ruang_tanya', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('ai_messages')->insert(['id' => (string) Str::uuid(), 'conversation_id' => $convId, 'user_id' => $busy->id, 'role' => 'user', 'content' => 'isi-percakapan-unik-12345', 'created_at' => $now]);

        $url = "/pintu-uji-rahasia/pengawas/$id/percakapan";
        $reason = 'Alasan yang cukup panjang untuk uji';

        // A valid admin session alone is not enough.
        $this->postAs($a, $url, ['reason' => $reason])->assertStatus(403)->assertJsonPath('code', 'TOTP_INVALID');
        $this->postAs($a, $url, ['reason' => $reason, 'totp_code' => '000000'])->assertStatus(403);

        $code = app(CryptoService::class)->generateTotpCode(self::TEST_TOTP_SECRET);
        $this->postAs($a, $url, ['reason' => 'terlalu pendek', 'totp_code' => $code])->assertStatus(422);
        $this->postAs($a, $url, ['reason' => $reason, 'totp_code' => $code])
            ->assertOk()->assertJsonPath('messages.0.content', 'isi-percakapan-unik-12345');
        // One code opens one conversation.
        $this->postAs($a, $url, ['reason' => $reason, 'totp_code' => $code])->assertStatus(403);

        $row = AdminAudit::on('mysql_audit')->where('action', 'supervisor_read_conversation')->where('target_id', $id)->first();
        $this->assertNotNull($row);
        $this->assertSame(1, $row->details_sanitized['message_count']);
        $this->assertStringNotContainsString('isi-percakapan-unik-12345', json_encode($row->details_sanitized));
    }

    public function test_the_admin_decides_a_proposal_once_and_nothing_else_changes(): void
    {
        $a = $this->admin();
        $busy = $this->student();
        $this->events($busy, 45);
        $this->provider();
        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $a['token'])->post('/pintu-uji-rahasia/pengawas/pindai');
        $id = $this->proposalFor($busy)->id;

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $a['token'])->post("/pintu-uji-rahasia/pengawas/$id/status", ['status' => 'ditinjau'])->assertRedirect();
        $this->assertSame('ditinjau', $this->proposalFor($busy)->status);
        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $a['token'])->post("/pintu-uji-rahasia/pengawas/$id/status", ['status' => 'diabaikan']);
        $this->assertSame('ditinjau', $this->proposalFor($busy)->status);
        $this->assertSame('active', DB::table('users')->where('id', $busy->id)->value('status'));
    }
}
