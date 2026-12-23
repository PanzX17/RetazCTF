<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Public URL of a script or stylesheet with a hash of its content, so a browser fetches it again exactly when a
 * deploy changed it. The project has no asset build step; Blade views use it as @aset('/js/name.js').
 */
class AssetVersion
{
    /** @var array<string, string> */
    private static array $urls = [];

    public static function url(string $path): string
    {
        return self::$urls[$path] ??= is_file($file = public_path($path))
            ? $path.'?v='.substr((string) hash_file('sha256', $file), 0, 10)
            : $path;
    }
}
