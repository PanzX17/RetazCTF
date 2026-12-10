<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

class EvaluatorLecturerPageTest extends IsolatedTestCase
{
    use CreatesStudentSession;

    private function get_(string $token, string $classId): TestResponse
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->get('/dosen/kelas/'.$classId.'/penjelasan');
    }

    public function test_the_owner_sees_the_page_with_local_assets_and_no_student_text(): void
    {
        $s = $this->createStudentSession('lp1');

        $html = $this->get_($s['lecturerToken'], $s['classId'])->assertOk()->getContent();

        $this->assertStringContainsString('/js/dosen-penjelasan.js', $html);
        $this->assertStringContainsString('hanya saran', $html);
        $this->assertFileExists(public_path('js/dosen-penjelasan.js'));
        $this->assertStringNotContainsString('innerHTML', (string) file_get_contents(public_path('js/dosen-penjelasan.js')));
    }

    public function test_other_lecturers_students_and_guests_are_kept_out(): void
    {
        $s = $this->createStudentSession('lp2');
        $other = $this->createStudentSession('lp2b');

        $this->get_($other['lecturerToken'], $s['classId'])->assertStatus(403);
        $this->get_($s['token'], $s['classId'])->assertRedirect('/');
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->get('/dosen/kelas/'.$s['classId'].'/penjelasan')->assertRedirect('/dosen/masuk');
    }
}
