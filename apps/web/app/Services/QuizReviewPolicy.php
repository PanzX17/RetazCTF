<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Whether lecturer quizzes need an admin review before students see them (KEPUTUSAN 40). */
class QuizReviewPolicy
{
    private const KEY = 'quiz_review_required';

    /** Review stays required unless the owner explicitly switched it off. */
    public function isRequired(): bool
    {
        return DB::table('site_settings')->where('setting_key', self::KEY)->value('setting_value') !== '0';
    }

    public function set(bool $required): void
    {
        DB::table('site_settings')->updateOrInsert(
            ['setting_key' => self::KEY],
            ['setting_value' => $required ? '1' : '0', 'updated_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v')]
        );
    }

    /** The status a lecturer's "submit" ends in. */
    public function submittedStatus(): string
    {
        return $this->isRequired() ? 'review' : 'published';
    }
}
