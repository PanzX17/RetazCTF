<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use Tests\IsolatedTestCase;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;

/** A2: Ruang Tanya and Profil use the student shell, shared components and no page-owned inline styles or colours. */
class StudentPagesShellTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private function get_(string $path): TestResponse
    {
        $s = $this->createStudentSession('shl');

        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])->get($path)->assertOk();
    }

    /** The main column without the data-driven styles that the embedded widgets (reflective card, prompt bar) own. */
    private function ownMarkup(string $html): string
    {
        $start = (int) strpos($html, 'id="main-content"');
        $main = substr($html, $start, (int) strpos($html, '</main>') - $start);

        return (string) preg_replace('/ style="[^"]*(--rc-|left:|--pb-)[^"]*"/', '', $main);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function pages(): array
    {
        return [
            'ruang tanya' => ['/ruang-tanya', 'ruang-tanya'],
            'profil' => ['/profil', 'profil'],
            'profil progres' => ['/profil?tab=progres', 'profil'],
            'profil peringkat' => ['/profil?tab=leaderboard', 'profil'],
        ];
    }

    /** @dataProvider pages */
    public function test_the_page_uses_the_sidebar_shell_and_marks_its_menu_item(string $path, string $key): void
    {
        $html = $this->get_($path)->getContent();

        $this->assertStringContainsString('v2-side', $html);
        $this->assertStringNotContainsString('launch-header', $html);
        $this->assertMatchesRegularExpression('#href="/'.$key.'"[^>]*aria-current="page"#', $html);
        $this->assertSame(1, substr_count($html, 'id="main-content"'));
    }

    /** @dataProvider pages */
    public function test_the_page_has_no_inline_styles_style_tags_or_blue_of_its_own(string $path): void
    {
        $html = $this->get_($path)->getContent();
        $own = $this->ownMarkup($html);

        preg_match_all('/ style="[^"]{0,80}/', $own, $left);
        $this->assertSame([], $left[0], 'use component classes instead of style attributes');
        $this->assertStringNotContainsString('<style', $html);
        $this->assertDoesNotMatchRegularExpression('/59,\s*130,\s*246|#3b82f6|#0ea5e9/i', $html);
    }

    public function test_ruang_tanya_keeps_its_hooks_and_loads_the_script_from_a_file(): void
    {
        $html = $this->get_('/ruang-tanya')->getContent();

        foreach (['ruang-tanya-messages', 'ruang-tanya-error', 'quota-badge', 'ruang-tanya-prompt-bar', 'ruang-tanya-input', 'ruang-tanya-send-btn', 'messages-count-label'] as $hook) {
            $this->assertStringContainsString($hook, $html);
        }
        $this->assertStringContainsString('/js/ruang-tanya.js', $html);
        $this->assertStringNotContainsString('fetch("/api/ruang-tanya/chat"', $html);
    }

    public function test_profil_keeps_its_tabs_form_and_headings(): void
    {
        $html = $this->get_('/profil')->getContent();

        foreach (['tab-btn-identitas', 'tab-btn-progres', 'tab-btn-leaderboard', 'tab-pane-identitas', 'tab-pane-progres', 'tab-pane-leaderboard', 'profile-update-form', 'prof-fullname', 'prof-profession', 'prof-consent', 'profile-save-btn', 'profile-feedback-box'] as $hook) {
            $this->assertStringContainsString($hook, $html);
        }
        $this->assertStringContainsString('/js/profil.js', $html);
        $this->assertStringNotContainsString('function switchProfileTab', $html);
    }

    public function test_only_the_active_profil_tab_is_visible(): void
    {
        $html = $this->get_('/profil?tab=progres')->getContent();

        $this->assertMatchesRegularExpression('#id="tab-pane-identitas"[^>]*\bhidden\b#', $html);
        $this->assertDoesNotMatchRegularExpression('#id="tab-pane-progres"[^>]*\bhidden\b#', $html);
        $this->assertMatchesRegularExpression('#id="tab-pane-leaderboard"[^>]*\bhidden\b#', $html);
    }

    public function test_the_join_token_dialog_has_no_inline_styles_and_loads_its_own_files(): void
    {
        $html = $this->get_('/profil')->getContent();
        $start = (int) strpos($html, 'id="quick-join-token-modal"');
        $dialog = substr($html, $start, (int) strpos($html, 'tk-aksi', $start) + 500 - $start);

        $this->assertStringNotContainsString(' style="', $dialog);
        $this->assertStringNotContainsString('onclick=', $dialog);
        $this->assertStringContainsString('/css/token-kelas.css', $html);
        $this->assertStringContainsString('/js/token-kelas.js', $html);
        $this->assertStringNotContainsString('!', strip_tags($dialog));

        $js = (string) file_get_contents(public_path('js/token-kelas.js'));
        $this->assertStringContainsString('window.openJoinTokenModal', $js);
        $this->assertDoesNotMatchRegularExpression('/"[^"]*!\s*[^"=]*"/', (string) preg_replace('/!==?|!\w|!\(/', '', $js));
    }
}
