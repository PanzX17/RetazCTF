<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ChallengeStatusPolicy;
use PHPUnit\Framework\TestCase;

class ChallengeStatusPolicyTest extends TestCase
{
    public function test_an_admin_can_publish_a_non_token_challenge_directly(): void
    {
        $this->assertNull(ChallengeStatusPolicy::check('draft', 'published', classToken: false, creatorIsAdmin: true));
        $this->assertNull(ChallengeStatusPolicy::check('new', 'published', classToken: false, creatorIsAdmin: true));
    }

    public function test_a_class_token_challenge_cannot_go_live_without_review(): void
    {
        foreach (['new', 'draft', 'archived', 'review'] as $from) {
            $this->assertIsString(ChallengeStatusPolicy::check($from, 'published', classToken: true, creatorIsAdmin: true), "dari $from");
        }
    }

    public function test_a_class_token_challenge_goes_live_only_from_review_through_the_review_page(): void
    {
        $this->assertNull(ChallengeStatusPolicy::check('review', 'published', classToken: true, creatorIsAdmin: true, viaReview: true));
        $this->assertIsString(ChallengeStatusPolicy::check('draft', 'published', classToken: true, creatorIsAdmin: true, viaReview: true));
    }

    public function test_a_lecturer_challenge_is_draft_first_even_without_a_class_token(): void
    {
        $this->assertIsString(ChallengeStatusPolicy::check('draft', 'published', classToken: false, creatorIsAdmin: false));
        $this->assertNull(ChallengeStatusPolicy::check('review', 'published', classToken: false, creatorIsAdmin: false, viaReview: true));
    }

    public function test_review_draft_and_archive_are_always_reachable(): void
    {
        foreach ([true, false] as $token) {
            foreach (['review', 'draft', 'archived'] as $to) {
                $this->assertNull(ChallengeStatusPolicy::check('draft', $to, classToken: $token, creatorIsAdmin: false));
            }
        }
    }

    public function test_an_unknown_status_is_refused(): void
    {
        $this->assertIsString(ChallengeStatusPolicy::check('draft', 'live', classToken: false, creatorIsAdmin: true));
    }
}
