<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AuthService;
use App\Support\AdminOwner;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminOwner
{
    public function __construct(
        protected AuthService $auth
    ) {}

    /**
     * Kunci akses hanya untuk satu email pemilik dari env (ADMIN_OWNER_EMAIL).
     * Akun biasa, peran selain admin, atau email tidak cocok akan menerima 404 (endpoint cloaking).
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Fail closed: without a configured owner the admin area does not exist.
        if (AdminOwner::email() === null) {
            abort(404);
        }

        $ownerEmail = (string) AdminOwner::email();

        $ctx = $this->auth->getSessionFromRequest($request);
        $user = $ctx['user'] ?? null;

        // Mendukung testing bila request memakai actingAs atau custom attribute
        if ($user === null && $request->user() !== null) {
            $u = $request->user();
            $user = [
                'id' => (string) $u->id,
                'email' => (string) $u->email,
                'role' => (string) $u->role,
                'status' => (string) $u->status,
            ];
            $ctx = ['user' => $user, 'mfaVerified' => (bool) ($u->mfa_verified ?? false)];
        }

        if ($user === null) {
            abort(404);
        }

        if (($user['role'] ?? '') !== 'admin' || strtolower((string) ($user['email'] ?? '')) !== strtolower($ownerEmail)) {
            abort(404);
        }

        // Simpan admin context di request attribute agar controller dan middleware lain mudah mengakses
        $request->attributes->set('admin_user', $user);
        $request->attributes->set('admin_session_ctx', $ctx);

        return $next($request);
    }
}
