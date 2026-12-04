<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Request;

/** A fresh authenticator code for a single sensitive admin action, on top of the admin session. */
class AdminReauthService
{
    public function __construct(
        private readonly AdminMfaService $mfa,
        private readonly RateLimitService $rateLimit,
        private readonly CryptoService $crypto
    ) {}

    /** @throws AppErrorException */
    public function assertTotp(Request $request): void
    {
        $userId = (string) ($request->attributes->get('admin_user')['id'] ?? '');

        // Every attempt counts, per session and per IP, so the code cannot be guessed.
        $limit = $this->rateLimit->consumeForSessionAndIp(
            'admin_reauth',
            (string) ($request->attributes->get('admin_session_ctx')['sessionId'] ?? ''),
            $this->crypto->hashClientIp($request->ip()),
            null,
            $userId
        );
        if (! $limit['allowed']) {
            abort(
                429,
                $this->rateLimit->formatRateLimitErrorMessage('admin_reauth', $limit['retryAfterSeconds']),
                ['Retry-After' => (string) $limit['retryAfterSeconds']]
            );
        }

        $code = trim((string) $request->input('totp_code', ''));
        if (preg_match('/^\d{6}$/D', $code) !== 1 || $this->mfa->verifyTotp($userId, $code) === null) {
            throw new AppErrorException(403, 'TOTP_INVALID', 'Kode autentikator salah, kedaluwarsa, atau sudah pernah dipakai. Gunakan kode terbaru.');
        }
    }
}
