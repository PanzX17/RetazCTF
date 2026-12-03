<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\AdminMfaSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminTotp
{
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

            return redirect('/admin/mfa');
        }

        return $next($request);
    }
}
