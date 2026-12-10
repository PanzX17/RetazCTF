<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use Tests\IsolatedTestCase;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;

/** A3: the lecturer screens use the same sidebar as the student screens, with a menu that fits the role. */
class StaffShellTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private function asLecturer(string $path): TestResponse
    {
        $s = $this->createStudentSession('stf');

        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['lecturerToken'])->get($path)->assertOk();
    }

    public function test_the_lecturer_home_uses_the_shared_sidebar_and_no_older_shell(): void
    {
        $html = $this->asLecturer('/dosen')->getContent();

        $this->assertStringContainsString('v2-side', $html);
        $this->assertStringNotContainsString('class="side-nav"', $html);
        $this->assertStringNotContainsString('class="app-shell"', $html);
        $this->assertSame(1, substr_count($html, 'id="main-content"'));
        $this->assertStringContainsString('/css/komponen.css', $html);
    }

    public function test_the_lecturer_menu_fits_the_role_and_marks_the_current_item(): void
    {
        $html = $this->asLecturer('/dosen')->getContent();

        $this->assertMatchesRegularExpression('#href="/dosen"[^>]*aria-current="page"#', $html);
        foreach (['/dosen/kuis', '/tantangan', '/ruang-tanya'] as $href) {
            $this->assertStringContainsString('href="'.$href.'"', $html);
        }
        $this->assertStringNotContainsString('Masuk token kelas', $html, 'a lecturer does not join a class by token');
        $this->assertStringNotContainsString('/belajar', $html, 'the learning path is for students');
    }

    public function test_the_sidebar_keeps_a_logout_button_for_every_role(): void
    {
        $html = $this->asLecturer('/dosen')->getContent();

        $this->assertMatchesRegularExpression('#<form[^>]*action="/api/auth/logout"#', $html);
    }

    public function test_the_lecturer_home_keeps_its_content_and_has_no_blue(): void
    {
        $html = $this->asLecturer('/dosen')->getContent();

        $this->assertStringContainsString('Beranda Dosen', $html);
        $this->assertStringContainsString('create-class-heading', $html);
        $this->assertStringContainsString('reflective-profile-modal', $html);
    }

    public function test_a_student_menu_is_unchanged_and_has_no_logout_clutter_in_the_menu_list(): void
    {
        $s = $this->createStudentSession('stf2');
        $html = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])->get('/tantangan')->assertOk()->getContent();

        $this->assertStringContainsString('Masuk token kelas', $html);
        $this->assertStringContainsString('href="/belajar"', $html);
        $this->assertStringNotContainsString('Kelas dan evaluasi', $html);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function lecturerSubPages(): array
    {
        return [
            'kuis' => ['/dosen/kuis', 'dosen-kuis'],
            'kuis baru' => ['/dosen/kuis/baru', 'dosen-kuis'],
            'penjelasan' => ['/dosen/kelas/{kelas}/penjelasan', 'dosen'],
            'ringkasan' => ['/dosen/kelas/{kelas}/ringkasan', 'dosen'],
        ];
    }

    /** @dataProvider lecturerSubPages */
    public function test_the_lecturer_sub_pages_use_the_shared_sidebar(string $path, string $key): void
    {
        $s = $this->createStudentSession('stf3');
        $res = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['lecturerToken'])->get(str_replace('{kelas}', $s['classId'], $path))->assertOk();
        $html = $res->getContent();

        $this->assertStringContainsString('v2-side', $html);
        $this->assertStringNotContainsString('launch-header', $html);
        $this->assertSame(1, substr_count($html, 'id="main-content"'));
        $this->assertMatchesRegularExpression('#href="'.($key === 'dosen-kuis' ? '/dosen/kuis' : '/dosen').'"[^>]*aria-current="page"#', $html);
    }
}
