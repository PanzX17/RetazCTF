<?php

declare(strict_types=1);

use App\Http\Middleware\AdminAuditMiddleware;
use App\Http\Middleware\BlockDuringMaintenance;
use App\Http\Middleware\EnforceAdminShortSession;
use App\Http\Middleware\EnforceChallengeAccess;
use App\Http\Middleware\EnsureAdminOwner;
use App\Http\Middleware\EnsureAdminPath;
use App\Http\Middleware\EnsureAdminSubdomain;
use App\Http\Middleware\EnsureAdminTotp;
use App\Http\Middleware\JagainWaf;
use App\Http\Middleware\SecurityHeaders;
use App\Services\AuthService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $rawProxies = (string) env('TRUSTED_PROXIES', '127.0.0.1,::1');
        $trustedList = array_values(array_filter(array_map('trim', explode(',', $rawProxies))));
        $middleware->trustProxies(at: $trustedList);

        $middleware->encryptCookies(except: [
            AuthService::SESSION_COOKIE_NAME,
            AuthService::PENDING_JOIN_COOKIE_NAME,
            AuthService::OAUTH_STATE_COOKIE_NAME,
            AuthService::OAUTH_VERIFIER_COOKIE_NAME,
        ]);

        $middleware->web(prepend: [
            JagainWaf::class,
        ]);

        $middleware->web(append: [
            SecurityHeaders::class,
            BlockDuringMaintenance::class,
            EnforceChallengeAccess::class,
        ]);

        $middleware->alias([
            'admin.subdomain' => EnsureAdminSubdomain::class,
            'admin.path' => EnsureAdminPath::class,
            'admin.owner' => EnsureAdminOwner::class,
            'admin.totp' => EnsureAdminTotp::class,
            'admin.short_session' => EnforceAdminShortSession::class,
            'admin.audit' => AdminAuditMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

$app->useEnvironmentPath(realpath($app->basePath().'/../../') ?: dirname(__DIR__, 3));

return $app;
