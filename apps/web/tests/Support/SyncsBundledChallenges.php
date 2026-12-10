<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\ChallengeDescriptorService;

/**
 * Puts the bundled challenges (challenges/*) into the database for a test that names one of them.
 *
 * The app only syncs them when the challenges table is empty, so a test that relied on that worked only
 * after an earlier test had left the table empty and synced, and failed in any other order. The sync is an
 * upsert, so calling it again is harmless. Laravel runs setUp{TraitName} when the test boots its traits,
 * which is after RefreshDatabase has started its transaction, so the rows disappear with that test.
 */
trait SyncsBundledChallenges
{
    protected function setUpSyncsBundledChallenges(): void
    {
        app(ChallengeDescriptorService::class)->syncDescriptorsToDatabase();
    }
}
