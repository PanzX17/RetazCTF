<?php

declare(strict_types=1);

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/** D3: the student dashboard in identity v2 shows only the signed-in user's own numbers, in three blocks. */
class DashboardV2Test extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private function home(string $token): string
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->get('/')->assertOk()->getContent();
    }

    private function score(string $userId, string $challengeId, int $finalScore): void
    {
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => $challengeId, 'base_points' => $finalScore,
            'highest_hint_level' => 0, 'hint_deduction_ratio' => 0, 'code_analysis_points' => 0, 'final_score' => $finalScore,
            'solved_at' => $now, 'correlation_id' => (string) Str::uuid(), 'updated_at' => $now,
        ]);
    }

    private function badge(string $userId): void
    {
        DB::table('user_badges')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'badge_code' => 'uji-'.Str::random(6), 'badge_name' => 'Lencana Uji',
            'challenge_id' => null, 'correlation_id' => (string) Str::uuid(), 'awarded_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
        ]);
    }

    public function test_the_sidebar_lists_only_real_routes_and_is_operable(): void
    {
        $s = $this->createStudentSession('dv2a');
        $html = $this->home($s['token']);

        preg_match_all('/<a href="([^"]+)" class="v2-side__link"/', $html, $m);
        $this->assertSame(['/', '/tantangan', '/belajar', '/ruang-tanya', '/profil'], $m[1]);
        foreach (['/leaderboard', 'Sertifikat', 'Komunitas', 'Ctrl K', 'streak'] as $absent) {
            $this->assertStringNotContainsString($absent, $html, "Konten tanpa dasar: {$absent}");
        }
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertStringContainsString('data-side-toggle', $html);
        $this->assertStringContainsString('aria-controls="v2-side-nav"', $html);
        $this->assertStringNotContainsString('role="switch"', $html);
        $this->assertStringContainsString('onclick="window.openJoinTokenModal()"', $html);
        $this->assertStringContainsString('Selamat Datang Kembali, Mahasiswa Uji', $html);
    }

    public function test_the_dashboard_has_exactly_three_content_blocks(): void
    {
        $s = $this->createStudentSession('dv2b');
        $html = $this->home($s['token']);

        $this->assertSame(3, substr_count($html, 'data-dash-block'));
        $this->assertStringContainsString('id="threat-feed-container"', $html);
        $this->assertStringContainsString('id="refresh-threats-btn"', $html);
    }

    public function test_the_numbers_are_the_users_own_and_never_another_students(): void
    {
        $a = $this->createStudentSession('dv2c');
        $b = $this->createStudentSession('dv2d');
        $this->score($a['userId'], '03-dokumen-idor', 60);
        $this->score($a['userId'], '02-pencarian-pantul-xss', 40);
        $this->badge($a['userId']);
        $this->score($b['userId'], '03-dokumen-idor', 4321);

        $html = $this->home($a['token']);

        $this->assertStringContainsString('data-kpi="selesai">2<', $html);
        $this->assertStringContainsString('data-kpi="skor">100<', $html);
        $this->assertStringContainsString('data-kpi="lencana">1<', $html);
        $this->assertStringNotContainsString('4321', $html, 'Skor mahasiswa lain bocor ke dashboard.');
    }

    public function test_the_class_rank_shows_only_the_users_position_and_the_class_size(): void
    {
        $a = $this->createStudentSession('dv2e');
        $b = $this->createStudentSession('dv2f');
        DB::table('class_memberships')->where('user_id', $b['userId'])->update(['class_id' => $a['classId']]);
        $this->score($a['userId'], '03-dokumen-idor', 100);
        $this->score($b['userId'], '03-dokumen-idor', 4321);

        $html = $this->home($a['token']);

        $this->assertStringContainsString('data-kpi="peringkat">2<', $html);
        $this->assertStringContainsString('dari 2 mahasiswa', $html);
        $this->assertStringNotContainsString('4321', $html);
    }

    public function test_there_is_no_rank_card_without_a_class_or_when_the_lecturer_turned_the_board_off(): void
    {
        $a = $this->createStudentSession('dv2g');
        DB::table('classes')->where('id', $a['classId'])->update(['leaderboard_enabled' => 0]);
        $this->assertStringNotContainsString('data-kpi="peringkat"', $this->home($a['token']));

        DB::table('classes')->where('id', $a['classId'])->update(['leaderboard_enabled' => 1]);
        $this->assertStringContainsString('data-kpi="peringkat"', $this->home($a['token']));

        DB::table('class_memberships')->where('user_id', $a['userId'])->delete();
        $this->assertStringNotContainsString('data-kpi="peringkat"', $this->home($a['token']));
    }

    public function test_the_recommendation_keeps_its_hooks_for_the_click_log(): void
    {
        $s = $this->createStudentSession('dv2h');
        $html = $this->home($s['token']);

        if (str_contains($html, 'data-rekomendasi')) {
            $this->assertStringContainsString('data-rekomendasi-buka', $html);
            $this->assertStringContainsString('/js/rekomendasi.js', $html);
        } else {
            $this->assertStringContainsString('Buka katalog', $html);
        }
    }

    public function test_stylesheets_are_loaded_only_where_they_belong(): void
    {
        $s = $this->createStudentSession('dv2i');
        $student = $this->home($s['token']);

        $this->assertStringContainsString('/css/dashboard-v2.css', $student);
        $this->assertStringContainsString('/js/dashboard-v2.js', $student);
        $this->assertStringNotContainsString('/css/landing-v2.css', $student);

        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $guest = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('dashboard-v2', $guest);
    }

    public function test_the_script_keeps_only_a_boolean_flag_and_nothing_sensitive_in_the_browser(): void
    {
        $js = (string) file_get_contents(public_path('js/dashboard-v2.js'));

        $this->assertDoesNotMatchRegularExpression('/sessionStorage|document\.cookie/', $js);
        $this->assertSame(1, preg_match_all('/localStorage\.setItem\(/', $js));
        $this->assertStringContainsString('localStorage.setItem(KEY, collapsed ? "1" : "0")', $js);
        $this->assertSame(2, substr_count($js, 'catch (e)'), 'Setiap akses localStorage harus dalam try/catch.');
        $this->assertStringContainsString('"Escape"', $js);
        $this->assertStringContainsString('aria-checked', $js);
    }

    public function test_the_bulletin_severity_badges_no_longer_carry_inline_colours(): void
    {
        foreach (['resources/views/landing/ancaman.blade.php', 'resources/views/landing/ancaman-script.blade.php'] as $file) {
            $source = (string) file_get_contents(base_path($file));
            $this->assertDoesNotMatchRegularExpression('/#f87171|#fbbf24|#34d399/i', $source, $file);
            $this->assertStringContainsString('v2-sev--kritis', $source, $file);
            $this->assertStringContainsString('v2-sev--tinggi', $source, $file);
        }
    }
}
