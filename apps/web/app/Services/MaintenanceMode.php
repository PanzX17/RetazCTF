<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The site-wide maintenance switch, stored in site_settings so every request sees it at once. */
class MaintenanceMode
{
    private const KEY = 'maintenance_mode';

    public function isActive(): bool
    {
        return DB::table('site_settings')->where('setting_key', self::KEY)->value('setting_value') === '1';
    }

    public function set(bool $active): void
    {
        DB::table('site_settings')->updateOrInsert(
            ['setting_key' => self::KEY],
            ['setting_value' => $active ? '1' : '0', 'updated_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v')]
        );
    }
}
