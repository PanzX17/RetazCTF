<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AuthService;
use App\Services\MaintenanceMode;
use App\Support\AdminLoginPath;
use App\Support\AdminOwner;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While maintenance is on, only the owner gets in. The paths needed to sign in as the owner stay
 * open; the Google callback refuses every other account before creating anything.
 */
class BlockDuringMaintenance
{
    private const OPEN_PATHS = ['admin', 'admin/*', 'api/auth/google/*', 'auth/google/*', 'api/auth/logout'];

    public function __construct(
        private readonly MaintenanceMode $maintenance,
        private readonly AuthService $auth
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->maintenance->isActive() || $request->is(...self::OPEN_PATHS) || AdminLoginPath::matches($request->path())) {
            return $next($request);
        }

        $user = $this->auth->getSessionFromRequest($request)['user'] ?? null;
        if (($user['role'] ?? '') === 'admin' && AdminOwner::isOwner($user['email'] ?? null)) {
            return $next($request);
        }

        $message = 'RetazCTF sedang dalam pemeliharaan. Silakan coba lagi nanti.';
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['ok' => false, 'code' => 'MAINTENANCE', 'message' => $message], 503);
        }

        return response()->view('pemeliharaan', [], 503);
    }
}
