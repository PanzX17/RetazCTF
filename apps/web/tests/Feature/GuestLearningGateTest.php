<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Learning pages need a session; the public landing opens the sign-in dialog instead. */
class GuestLearningGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_sign_in_from_learning_pages(): void
    {
        foreach (['/belajar', '/tantangan', '/placement-quiz', '/ruang-tanya'] as $path) {
            $this->get($path)->assertRedirect('/?masuk=1');
        }
    }

    public function test_every_learning_link_on_the_public_landing_opens_the_sign_in_dialog(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        preg_match_all('#<a\s[^>]*href="/(?:belajar|tantangan|placement-quiz)[^"]*"[^>]*>#', $html, $links);
        $this->assertNotEmpty($links[0]);
        foreach ($links[0] as $link) {
            $this->assertStringContainsString('data-open-auth-modal', $link);
        }
    }
}
