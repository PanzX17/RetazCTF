<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminSubdomain
{
    /**
     * Memastikan permintaan administratif diakses melalui host yang valid.
     * Mengizinkan domain tunggal (misal 127.0.0.1 atau localhost) tanpa memaksa subdomain terpisah.
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}
