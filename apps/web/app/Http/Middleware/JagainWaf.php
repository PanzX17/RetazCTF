<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Sends each request that carries a query string or body to the jagain.id WAF.
 * Fail-open: if the WAF is unreachable or errors, the request continues.
 * Never logs the API key or request content.
 */
class JagainWaf
{
    /** Fields removed from the body before it leaves the server (secrets, flags, one-time codes). */
    private const SENSITIVE = [
        'password', 'password_confirmation', 'current_password', '_token', 'csrf', 'token', 'secret',
        'flag', 'answer', 'jawaban', 'otp', 'totp', 'code',
        'nik', 'card_number', 'nomor_kartu', 'cc_number', 'cvv', 'cvc',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $cfg = config('services.jagain');
        if (! ($cfg['enabled'] ?? false) || empty($cfg['key']) || empty($cfg['url']) || $this->skipPath($request)) {
            return $next($request);
        }

        $query = (string) $request->server->get('QUERY_STRING', '');
        $raw = (string) $request->getContent();
        if ($query === '' && $raw === '') {
            return $next($request);
        }

        try {
            $body = $this->cleanBody($request, $raw);
            $response = Http::timeout(2)->connectTimeout(1)
                ->withHeaders(['X-API-Key' => $cfg['key']])
                ->acceptJson()
                ->post(rtrim((string) $cfg['url'], '/').'/api/v1/inspect-traffic', [
                    'url' => $request->getSchemeAndHttpHost().$request->getPathInfo(),
                    'method' => $request->getMethod(),
                    'query_params' => $query,
                    'body' => $body,
                    'ip_address' => (string) $request->ip(),
                ]);

            if ($response->status() === 200 && $response->json('action') === 'BLOCKED') {
                $id = (string) $response->json('log_id');

                return response('Permintaan diblokir. Kode insiden: #'.$id, 403)
                    ->header('Content-Type', 'text/plain; charset=utf-8');
            }
            if ($response->status() !== 200) {
                Log::warning('WAF jagain: respons tidak berhasil, request diteruskan.', ['status' => $response->status()]);
            }
        } catch (Throwable $e) {
            Log::warning('WAF jagain tidak terjangkau, request diteruskan.', ['error' => $e::class]);
        }

        return $next($request);
    }

    private function skipPath(Request $request): bool
    {
        $path = '/'.ltrim($request->getPathInfo(), '/');

        return $path === '/up' || str_starts_with($path, '/build/') || str_starts_with($path, '/assets/');
    }

    private function cleanBody(Request $request, string $raw): string
    {
        if ($raw === '') {
            return '';
        }
        $data = str_contains((string) $request->header('Content-Type'), 'json')
            ? (json_decode($raw, true) ?: [])
            : $request->request->all();

        return (string) json_encode($this->strip(is_array($data) ? $data : []), JSON_UNESCAPED_UNICODE);
    }

    /** @param array<mixed> $data */
    private function strip(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), self::SENSITIVE, true)) {
                unset($data[$k]);
            } elseif (is_array($v)) {
                $data[$k] = $this->strip($v);
            }
        }

        return $data;
    }
}
