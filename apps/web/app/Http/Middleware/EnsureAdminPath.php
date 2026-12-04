<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\AdminLoginPath;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/** The admin area exists only under ADMIN_LOGIN_PATH; any other first segment is not found. */
class EnsureAdminPath
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(AdminLoginPath::matches((string) $request->route('adminPath')), 404);

        // route('admin.*') needs the prefix filled in.
        URL::defaults(['adminPath' => AdminLoginPath::path()]);

        // Controllers receive their own parameters only.
        $request->route()->forgetParameter('adminPath');

        return $next($request);
    }
}
