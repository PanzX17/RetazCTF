<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\IsolatedTestCase;

/**
 * After sign-up the student is sent to /masuk?verifikasi=1 so the login page can tell them
 * to check their email. PageController::masuk used to redirect guests straight to "/?masuk=1"
 * and drop that flag, so no notice ever appeared.
 */
class SignUpVerificationNoticeTest extends IsolatedTestCase
{
    public function test_masuk_carries_the_verification_flag_to_the_landing_page(): void
    {
        $response = $this->get('/masuk?verifikasi=1');

        $response->assertRedirect();
        $this->assertStringContainsString('masuk=1', (string) $response->headers->get('Location'));
        $this->assertStringContainsString('verifikasi=1', (string) $response->headers->get('Location'));
    }

    public function test_masuk_without_the_flag_does_not_add_one(): void
    {
        $response = $this->get('/masuk');

        $response->assertRedirect('/?masuk=1');
    }

    public function test_landing_page_shows_the_verification_notice_markup_when_asked(): void
    {
        $response = $this->get('/?masuk=1&verifikasi=1');

        $response->assertOk();
        $response->assertSee('modal-verify-notice', false);
        $response->assertSee('Akun berhasil dibuat', false);
    }
}
