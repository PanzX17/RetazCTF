<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Csp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers for every response. The strict, nonce-based CSP is used for the admin
 * dashboard (requests that passed the owner gate); every other page gets the origin-restricted one.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

        $isAdminDashboard = $request->attributes->has('admin_user');
        $response->headers->set(
            'Content-Security-Policy',
            $isAdminDashboard ? Csp::admin(Csp::nonce()) : Csp::publicPages()
        );

        // HSTS only makes sense over HTTPS and must not stick to a development host.
        if ($request->isSecure() && ! app()->environment(['local', 'testing'])) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
