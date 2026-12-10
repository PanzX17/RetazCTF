<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/** T-38: signing out lands on the public home page, not on the sign-in modal route. */
class LogoutRedirectTest extends IsolatedTestCase
{
    use CreatesStudentSession;

    public function test_logout_redirects_to_the_home_page_and_ends_the_session(): void
    {
        $s = $this->createStudentSession('lo1');

        $res = $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $s['token'])->post('/api/auth/logout');

        $res->assertStatus(303)->assertRedirect('/');
        $this->assertNull(app(AuthService::class)->validateSessionToken($s['token']));
    }
}
