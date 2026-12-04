<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AdminAuditService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminAuditMiddleware
{
    /** GET routes whose use exposes personal data and must leave an audit row. */
    private const AUDITED_READ_ROUTES = ['admin.users.index'];

    public function __construct(
        protected AdminAuditService $auditService
    ) {}

    /**
     * Catat aksi mutasi administratif ke dalam tabel admin_audit berantai hash.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->attributes->get('admin_user');
        // The secret prefix stays out of the audit trail.
        $path = 'admin/'.preg_replace('#^[^/]+/?#', '', $request->path());

        // Reads of personal data are recorded too (docs/KEPUTUSAN.md #19).
        if ($request->isMethod('GET') && $user !== null && in_array($request->route()?->getName(), self::AUDITED_READ_ROUTES, true)) {
            $this->auditService->record([
                'actor_id' => $user['id'],
                'actor_email' => $user['email'],
                'action' => 'view_user_list',
                'target_type' => 'user_management',
                'target_id' => 'list',
                'details' => ['filters' => $request->only(['q', 'role', 'status', 'page'])],
                'ip_address' => $request->ip() ?? '127.0.0.1',
                'user_agent' => $request->userAgent() ?? 'Unknown',
            ]);

            return $response;
        }

        // A controller that already recorded a specific action (create_user, ...) is not logged twice.
        if ($request->attributes->get('admin_audit_recorded') === true) {
            return $response;
        }

        // Hanya catat mutasi HTTP (POST, PUT, PATCH, DELETE) atau aksi autentikasi
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            if ($user !== null) {
                $actionName = $request->route()?->getName() ?? strtolower($request->method()).':'.$path;

                $this->auditService->record([
                    'actor_id' => $user['id'],
                    'actor_email' => $user['email'],
                    'action' => $actionName,
                    'target_type' => 'admin_route',
                    'target_id' => $path,
                    'details' => [
                        'method' => $request->method(),
                        'path' => $path,
                        'status_code' => $response->getStatusCode(),
                        'input' => $request->except(['_token', 'password', 'totp_code', 'secret']),
                    ],
                    'ip_address' => $request->ip() ?? '127.0.0.1',
                    'user_agent' => $request->userAgent() ?? 'Unknown',
                ]);
            }
        }

        return $response;
    }
}
