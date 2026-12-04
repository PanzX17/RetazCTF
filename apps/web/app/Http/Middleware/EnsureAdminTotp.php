<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AdminTrustedDevice;
use App\Services\AuthService;
use App\Support\AdminLoginPath;
use App\Support\AdminMfaSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminTotp
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AdminTrustedDevice $trustedDevice
    ) {}

    /**
     * Wajibkan verifikasi TOTP (2FA) untuk setiap akses rute admin.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Only a recent second-factor check counts. sessions.mfa_verified lives as long as the
        // login cookie (8 hours) and must never satisfy this check on its own.
        if (! AdminMfaSession::isFresh($request)) {
            AdminMfaSession::forget($request);

            if ($request->expectsJson() || $request->is('api/*') || $request->is('admin/api/*')) {
                return response()->json([
                    'ok' => false,
                    'code' => 'MFA_REQUIRED',
                    'message' => 'Verifikasi dua faktor (TOTP) diperlukan sebelum mengakses antarmuka administratif.',
                ], 403);
            }

            // On a trusted browser the short session still ends; signing in again is one Google click.
            $userId = (string) ($request->attributes->get('admin_user')['id'] ?? '');
            if ($this->trustedDevice->isTrusted($request, $userId)) {
                $this->auth->revokeSessionByToken($request->cookie(AuthService::SESSION_COOKIE_NAME));

                return redirect(AdminLoginPath::url('Sesi admin berakhir. Masuk dengan Google untuk melanjutkan.'))
                    ->withCookie($this->auth->makeCookie(AuthService::SESSION_COOKIE_NAME, '', 0));
            }

            return redirect(AdminLoginPath::to('mfa'));
        }

        return $next($request);
    }
}
