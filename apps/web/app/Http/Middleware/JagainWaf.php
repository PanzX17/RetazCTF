<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\AdminLoginPath;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Sends visitor traffic to the jagain.id WAF, which tracks visitors, rejects attacks and
 * returns the page to show to blocked visitors.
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

    /**
     * This is a security learning platform: here students and lecturers write attack payloads on
     * purpose. The visit is still tracked, but its content is not sent, so nobody is blocked for
     * doing the exercise.
     */
    private const PAYLOADS_EXPECTED = [
        'tantangan/*', 'api/challenges/*', 'ruang-tanya*', 'api/ruang-tanya/*', 'banding*', 'api/appeals*',
        'dosen/kuis*', 'api/penjelasan/*', 'api/umpan-balik/*', 'api/classes/*/ringkasan',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $cfg = config('services.jagain');
        if (! ($cfg['enabled'] ?? false) || empty($cfg['key']) || empty($cfg['url']) || $this->skipPath($request)) {
            return $next($request);
        }

        $expected = $request->is(...self::PAYLOADS_EXPECTED);
        $query = $expected ? '' : trim((string) preg_replace('/(^|&)jagain_owner=[^&]*/', '', (string) $request->server->get('QUERY_STRING', '')), '&');

        // Cookie pengenal perangkat: yang diblokir hanya pelaku, bukan semua orang di Wi-Fi yang sama.
        $device = (string) $request->cookies->get('jagain_device', '');
        $link = (string) $request->query->get('jagain_owner', '');
        $owner = $link !== '' ? $link : (string) $request->cookies->get('jagain_owner', '');
        $cookies = array_filter(['jagain_device' => $device === '' ? bin2hex(random_bytes(16)) : '', 'jagain_owner' => $link]);
        $remember = function (Response $response) use ($request, $cookies): Response {
            foreach ($cookies as $name => $value) {
                $response->headers->setCookie(cookie($name, $value, 525600, '/', null, $request->isSecure(), true, false, 'lax'));
            }

            return $response;
        };

        try {
            $response = Http::timeout(2)->connectTimeout(1)
                ->withHeaders(['X-API-Key' => $cfg['key']])
                ->acceptJson()
                ->post(rtrim((string) $cfg['url'], '/').'/api/v1/inspect-traffic', [
                    'url' => $request->getSchemeAndHttpHost().$request->getPathInfo(),
                    'method' => $request->getMethod(),
                    'query_params' => $query,
                    'body' => $expected ? '' : $this->cleanBody($request),
                    'ip_address' => (string) $request->ip(),
                    'track' => true,
                    'device_id' => $device,
                    'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                    'owner_token' => $owner,
                ]);

            if ($response->status() !== 200) {
                Log::warning('WAF jagain: respons tidak berhasil, request diteruskan.', ['status' => $response->status()]);
            } elseif ($response->json('decoy')) {
                $this->decoy($request); // the app answers "wrong password" itself; the payload never reaches it
            } elseif ($response->json('page')) {
                return $remember(response((string) $response->json('page'), (int) $response->json('page_status', 403))
                    ->header('Content-Type', 'text/html; charset=utf-8'));
            } elseif ($response->json('action') === 'BLOCKED') {
                return $remember(response('Permintaan diblokir. Kode insiden: #'.$response->json('log_id'), 403)
                    ->header('Content-Type', 'text/plain; charset=utf-8'));
            }
        } catch (Throwable $e) {
            Log::warning('WAF jagain tidak terjangkau, request diteruskan.', ['error' => $e::class]);
        }

        return $remember($next($request));
    }

    private function decoy(Request $request): void
    {
        $fields = $request->isJson() ? $request->json() : $request->request;
        foreach (array_keys($fields->all()) as $name) {
            if (! preg_match('/token|csrf|_method|remember/i', (string) $name)) {
                $fields->set($name, bin2hex(random_bytes(8)).(stripos((string) $name, 'mail') !== false ? '@example.invalid' : ''));
            }
        }
        $request->query->replace([]);
    }

    private function skipPath(Request $request): bool
    {
        $path = '/'.ltrim($request->getPathInfo(), '/');

        // The admin area is left alone: its forms hold payloads and its owner must never be locked out.
        $admin = AdminLoginPath::path();

        return $path === '/up' || str_starts_with($path, '/build/') || str_starts_with($path, '/assets/')
            || ($admin !== null && ($path === "/$admin" || str_starts_with($path, "/$admin/")));
    }

    private function cleanBody(Request $request): string
    {
        // Parsed fields, not the raw stream: PHP leaves the raw body empty for multipart forms.
        $data = str_contains((string) $request->header('Content-Type'), 'json')
            ? json_decode((string) $request->getContent(), true)
            : $request->request->all();
        $data = is_array($data) ? $this->strip($data) : [];

        return $data === [] ? '' : (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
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
