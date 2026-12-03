<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminOperationalMode
{
    /**
     * Pastikan status mode operasional ('harian' atau 'darurat') tersedia di request dan view.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $mode = (string) $request->session()->get('admin_operational_mode', 'harian');
        if (! in_array($mode, ['harian', 'darurat'], true)) {
            $mode = 'harian';
            $request->session()->put('admin_operational_mode', 'harian');
        }

        $request->attributes->set('admin_operational_mode', $mode);
        view()->share('adminOperationalMode', $mode);

        return $next($request);
    }
}
