<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AdminAuditService;
use App\Support\AdminLoginPath;
use App\Support\AdminMfaSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceAdminShortSession
{
    public function __construct(
        protected AdminAuditService $auditService
    ) {}

    /**
     * Batasi masa tidak aktif sesi administratif; TTL dibaca dari AdminMfaSession (config admin).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $ttlMinutes = AdminMfaSession::ttlMinutes();
        $ttlSeconds = $ttlMinutes * 60;
        $now = now()->timestamp;

        $lastActivity = $request->session()->get('admin_last_activity');

        if ($lastActivity !== null && is_numeric($lastActivity)) {
            $elapsed = $now - (int) $lastActivity;
            if ($elapsed > $ttlSeconds) {
                $user = $request->attributes->get('admin_user');

                // Catat audit sesi kedaluwarsa
                if ($user !== null) {
                    $this->auditService->record([
                        'actor_id' => $user['id'],
                        'actor_email' => $user['email'],
                        'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
                        'action' => 'admin_session_timeout',
                        'target_type' => 'session',
                        'target_id' => null,
                        'details' => ['inactivity_seconds' => $elapsed, 'ttl_seconds' => $ttlSeconds],
                        'ip_address' => $request->ip() ?? '127.0.0.1',
                        'user_agent' => $request->userAgent() ?? 'Unknown',
                    ]);
                }

                AdminMfaSession::forget($request);

                if ($request->expectsJson() || $request->is('api/*') || $request->is('admin/api/*')) {
                    return response()->json([
                        'ok' => false,
                        'code' => 'SESSION_EXPIRED',
                        'message' => 'Sesi administratif telah kedaluwarsa demi keamanan. Silakan masuk kembali.',
                    ], 401);
                }

                return redirect(AdminLoginPath::url('Sesi administratif telah kedaluwarsa demi keamanan (batas '.$ttlMinutes.' menit). Silakan masuk kembali.'));
            }
        }

        // Perbarui timestamp aktivitas terakhir
        $request->session()->put('admin_last_activity', $now);

        return $next($request);
    }
}
