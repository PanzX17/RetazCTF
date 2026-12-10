<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/**
 * T-13: the class leaderboard needs a session and a relation to that class.
 */
class ClassLeaderboardAccessTest extends IsolatedTestCase
{
    use CreatesStudentSession;

    private function get_(string $classId, ?string $token)
    {
        $req = $this->withCredentials();
        if ($token !== null) {
            $req = $req->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token);
        }

        return $req->getJson("/api/classes/{$classId}/leaderboard");
    }

    public function test_guest_gets_401_and_no_student_data(): void
    {
        $a = $this->createStudentSession('lbA');

        $res = $this->get_($a['classId'], null);

        $res->assertStatus(401);
        $this->assertStringNotContainsString('Mahasiswa Uji', (string) $res->getContent());
        $this->assertStringNotContainsString($a['userId'], (string) $res->getContent());
    }

    public function test_student_of_another_class_gets_403_and_no_student_data(): void
    {
        $a = $this->createStudentSession('lbB1');
        $b = $this->createStudentSession('lbB2');

        $res = $this->get_($a['classId'], $b['token']);

        $res->assertStatus(403);
        $this->assertStringNotContainsString($a['userId'], (string) $res->getContent());
    }

    public function test_member_student_and_owning_lecturer_can_read_it(): void
    {
        $a = $this->createStudentSession('lbC');

        $asStudent = $this->get_($a['classId'], $a['token']);
        $asStudent->assertStatus(200);
        $asStudent->assertJsonPath('enabled', true);
        $this->assertNotEmpty($asStudent->json('students'));

        $this->get_($a['classId'], $a['lecturerToken'])->assertStatus(200);
    }

    public function test_another_lecturer_gets_403(): void
    {
        $a = $this->createStudentSession('lbD1');
        $b = $this->createStudentSession('lbD2');

        $this->get_($a['classId'], $b['lecturerToken'])->assertStatus(403);
    }

    public function test_unknown_class_gets_404_for_a_signed_in_user(): void
    {
        $a = $this->createStudentSession('lbE');

        $this->get_('00000000-0000-4000-8000-000000000000', $a['token'])->assertStatus(404);
    }
}
