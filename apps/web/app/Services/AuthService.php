<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\EmailVerificationMail;
use App\Models\User;
use App\Support\AdminOwner;
use App\Support\SafeMail;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

class AuthService
{
    public const SESSION_COOKIE_NAME = 'kancil_session';

    public const PENDING_JOIN_COOKIE_NAME = 'kancil_pending_join';

    public const OAUTH_STATE_COOKIE_NAME = 'kancil_oauth_state';

    public const OAUTH_VERIFIER_COOKIE_NAME = 'kancil_oauth_verifier';

    public const SESSION_TTL_SECONDS = 28800; // 8 jam

    public function __construct(
        private readonly CryptoService $crypto,
        private readonly SecurityLogService $securityLog,
        private readonly TotpService $totp
    ) {}

    /**
     * @return list<string>
     */
    private function splitCsv(?string $raw, array $default = []): array
    {
        if ($raw === null || trim($raw) === '') {
            return $default;
        }
        $items = array_map(
            static fn (string $s): string => strtolower(trim($s)),
            explode(',', $raw)
        );
        $filtered = array_values(array_filter($items, static fn (string $s): bool => $s !== ''));

        return count($filtered) > 0 ? $filtered : $default;
    }

    private function getEnvVar(string $key, string $default = ''): string
    {
        $fromGetenv = getenv($key);
        if (is_string($fromGetenv) && $fromGetenv !== '') {
            return $fromGetenv;
        }
        $fromEnv = env($key, $default);

        return is_scalar($fromEnv) ? (string) $fromEnv : $default;
    }

    /**
     * @return list<string>
     */
    public function getAllowedEmailDomains(): array
    {
        return $this->splitCsv(
            $this->getEnvVar('ALLOWED_EMAIL_DOMAINS', '*'),
            ['*']
        );
    }

    public function isAllowedEmailDomain(string $email): bool
    {
        $normalized = strtolower(trim($email));
        $atIndex = strrpos($normalized, '@');
        if ($atIndex === false || $atIndex === strlen($normalized) - 1) {
            return false;
        }
        $domain = substr($normalized, $atIndex + 1);

        $allowed = $this->getAllowedEmailDomains();
        if (in_array('*', $allowed, true) || empty($allowed)) {
            return true;
        }

        return in_array($domain, $allowed, true);
    }

    /**
     * Cookies are Secure everywhere except APP_ENV=local, where COOKIE_SECURE may relax it
     * so that plain-HTTP development keeps working.
     */
    private function cookiesAreSecure(): bool
    {
        if (app()->environment('local')) {
            return filter_var(env('COOKIE_SECURE', false), FILTER_VALIDATE_BOOLEAN);
        }

        return true;
    }

    public function serializeSessionCookie(string $rawToken, int $maxAge = self::SESSION_TTL_SECONDS, bool $forceSecure = true): string
    {
        $secure = $forceSecure ? true : $this->cookiesAreSecure();
        $parts = [
            self::SESSION_COOKIE_NAME.'='.rawurlencode($rawToken),
            'Path=/',
            "Max-Age={$maxAge}",
            'HttpOnly',
            'SameSite=Lax',
        ];
        if ($secure) {
            $parts[] = 'Secure';
        }

        return implode('; ', $parts);
    }

    public function makeCookie(string $name, string $value, int $maxAgeSeconds): Cookie
    {
        $secure = $this->cookiesAreSecure();
        $expires = $maxAgeSeconds <= 0 ? time() - 3600 : time() + $maxAgeSeconds;

        return new Cookie(
            name: $name,
            value: $value,
            expire: $expires,
            path: '/',
            domain: null,
            secure: $secure,
            httpOnly: true,
            raw: false,
            sameSite: Cookie::SAMESITE_LAX
        );
    }

    /**
     * @param  array{userId: string, correlationId?: ?string, mfaVerified?: bool, ipHash?: ?string}  $params
     * @return array{rawToken: string, sessionId: string, expiresAt: CarbonImmutable}
     */
    public function createSession(array $params): array
    {
        $sessionId = (string) Str::uuid();
        $correlationId = $this->securityLog->ensureCorrelationId($params['correlationId'] ?? null);
        $rawToken = $this->crypto->generateRandomToken(32);
        $tokenHash = $this->crypto->sha256Hex($rawToken);
        $expiresAt = CarbonImmutable::now('UTC')->addSeconds(self::SESSION_TTL_SECONDS);

        DB::table('sessions')->insert([
            'id' => $sessionId,
            'token_hash' => $tokenHash,
            'user_id' => $params['userId'],
            'mfa_verified' => ! empty($params['mfaVerified']) ? 1 : 0,
            'ip_hash' => $params['ipHash'] ?? null,
            'expires_at' => $expiresAt->format('Y-m-d H:i:s.v'),
            'correlation_id' => $correlationId,
            'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
        ]);

        return [
            'rawToken' => $rawToken,
            'sessionId' => $sessionId,
            'expiresAt' => $expiresAt,
        ];
    }

    /**
     * @return ?array<string, mixed>
     */
    public function validateSessionToken(?string $rawToken): ?array
    {
        if ($rawToken === null || strlen(trim($rawToken)) < 16) {
            return null;
        }
        $tokenHash = $this->crypto->sha256Hex(trim($rawToken));
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');

        $rows = DB::select(
            'SELECT
                s.id AS session_id,
                s.mfa_verified,
                s.expires_at,
                s.correlation_id AS session_correlation_id,
                u.id AS user_id,
                u.email,
                u.full_name,
                u.role,
                u.status,
                u.skill_level,
                u.tos_accepted_at,
                u.research_consent,
                u.research_consent_at,
                u.research_pseudonym,
                u.mfa_enabled,
                u.suspension_reason,
                u.suspended_until
             FROM sessions s
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.token_hash = ? AND s.expires_at > ?',
            [$tokenHash, $nowStr]
        );

        $row = $rows[0] ?? null;
        if ($row === null) {
            return null;
        }
        if ((string) $row->status === 'banned') {
            return null;
        }

        if ((string) $row->status === 'suspended') {
            $now = CarbonImmutable::now();
            if ($row->suspended_until !== null && CarbonImmutable::parse((string) $row->suspended_until)->isPast()) {
                DB::table('users')->where('id', $row->user_id)->update([
                    'status' => 'active',
                    'suspension_reason' => null,
                    'suspended_until' => null,
                    'updated_at' => $now->format('Y-m-d H:i:s.v'),
                ]);
                $row->status = 'active';
                $row->suspension_reason = null;
                $row->suspended_until = null;
            }
        }

        return [
            'sessionId' => (string) $row->session_id,
            'mfaVerified' => (bool) $row->mfa_verified,
            'expiresAt' => (string) $row->expires_at,
            'correlationId' => (string) $row->session_correlation_id,
            'user' => [
                'id' => (string) $row->user_id,
                'email' => (string) $row->email,
                'fullName' => (string) $row->full_name,
                'role' => (string) $row->role,
                'status' => (string) $row->status,
                'skillLevel' => (string) $row->skill_level,
                'tosAcceptedAt' => $row->tos_accepted_at !== null ? (string) $row->tos_accepted_at : null,
                'researchConsent' => $row->research_consent !== null ? (bool) $row->research_consent : null,
                'researchConsentAt' => $row->research_consent_at !== null ? (string) $row->research_consent_at : null,
                'researchPseudonym' => $row->research_pseudonym !== null ? (string) $row->research_pseudonym : null,
                'mfaEnabled' => (bool) $row->mfa_enabled,
                'suspensionReason' => $row->suspension_reason !== null ? (string) $row->suspension_reason : null,
                'suspendedUntil' => $row->suspended_until !== null ? (string) $row->suspended_until : null,
            ],
        ];
    }

    /**
     * @return ?array<string, mixed>
     */
    public function getSessionFromRequest(Request $request): ?array
    {
        $rawToken = $request->cookie(self::SESSION_COOKIE_NAME);
        if (! is_string($rawToken)) {
            return null;
        }

        return $this->validateSessionToken($rawToken);
    }

    public function revokeSessionByToken(?string $rawToken): void
    {
        if ($rawToken === null || trim($rawToken) === '') {
            return;
        }
        $tokenHash = $this->crypto->sha256Hex(trim($rawToken));
        DB::table('sessions')->where('token_hash', $tokenHash)->delete();
    }

    /**
     * @param  ?array<string, mixed>  $ctx
     * @param  list<string>  $allowedRoles
     * @return array<string, mixed>
     */
    public function requireRole(?array $ctx, array $allowedRoles, bool $requireActiveOnboarding = true): array
    {
        if ($ctx === null) {
            throw new AppErrorException(401, 'UNAUTHENTICATED', 'Sesi Anda tidak ditemukan atau telah berakhir. Silakan masuk kembali.');
        }

        $role = (string) ($ctx['user']['role'] ?? '');
        if (! in_array($role, $allowedRoles, true)) {
            throw new AppErrorException(403, 'ROLE_FORBIDDEN', 'Peran akun Anda tidak diizinkan mengakses halaman atau tindakan ini.');
        }

        // The owner is the only admin; an admin row that is not the owner never passes.
        if ($role === 'admin') {
            $ownerEmail = AdminOwner::email();
            $email = strtolower((string) ($ctx['user']['email'] ?? ''));
            if ($ownerEmail === null || $email === '' || $email !== strtolower((string) $ownerEmail)) {
                throw new AppErrorException(403, 'ROLE_FORBIDDEN', 'Peran akun Anda tidak diizinkan mengakses halaman atau tindakan ini.');
            }
        }

        if ($role === 'admin' && empty($ctx['mfaVerified'])) {
            throw new AppErrorException(403, 'MFA_REQUIRED', 'Peran admin wajib menyelesaikan verifikasi MFA sebelum melanjutkan.');
        }

        $status = (string) ($ctx['user']['status'] ?? '');
        if ($status === 'suspended') {
            $reason = (string) ($ctx['user']['suspensionReason'] ?? 'Terdeteksi aktivitas mencurigakan pada akun Anda.');
            throw new AppErrorException(403, 'ACCOUNT_SUSPENDED', 'Akun Anda ditangguhkan sementara: '.$reason);
        }
        if ($status === 'banned') {
            throw new AppErrorException(403, 'ACCOUNT_BANNED', 'Akun Anda dinonaktifkan.');
        }

        $tosAcceptedAt = $ctx['user']['tosAcceptedAt'] ?? null;
        if ($requireActiveOnboarding && ($status === 'pending_onboarding' || $tosAcceptedAt === null)) {
            throw new AppErrorException(403, 'ONBOARDING_REQUIRED', 'Anda wajib menyetujui Aturan Main terlebih dahulu.');
        }

        return $ctx;
    }

    /**
     * @param array{
     *   email: string,
     *   emailVerified: bool,
     *   fullName: string,
     *   googleSub: string,
     *   pendingJoinTokenId?: ?string,
     *   correlationId?: ?string,
     *   ipHash?: ?string
     * } $params
     * @return array<string, mixed>
     */
    public function authenticateWithGoogleIdentity(array $params): array
    {
        $correlationId = $this->securityLog->ensureCorrelationId($params['correlationId'] ?? null);
        $normalizedEmail = strtolower(trim($params['email']));

        if (empty($params['emailVerified'])) {
            $this->securityLog->recordSecurityEvent([
                'correlationId' => $correlationId,
                'eventType' => 'login_failed_unverified_email',
                'source' => 'auth',
                'severity' => 'medium',
                'ipHash' => $params['ipHash'] ?? null,
                'metadata' => ['email' => $normalizedEmail],
            ]);

            return [
                'ok' => false,
                'statusCode' => 403,
                'code' => 'EMAIL_UNVERIFIED',
                'message' => 'Alamat email Google Anda belum terverifikasi.',
            ];
        }

        $existingRows = DB::select(
            'SELECT id, email, full_name, role, status, skill_level,
                    tos_accepted_at, research_consent, research_consent_at,
                    research_pseudonym, mfa_enabled, suspension_reason, suspended_until,
                    email_verified_at, password_hash
             FROM users
             WHERE email = ?',
            [$normalizedEmail]
        );
        $existingUser = $existingRows[0] ?? null;

        if ($existingUser === null && ! $this->isAllowedEmailDomain($normalizedEmail) && ! AdminOwner::isOwner($normalizedEmail)) {
            $parts = explode('@', $normalizedEmail);
            $this->securityLog->recordSecurityEvent([
                'correlationId' => $correlationId,
                'eventType' => 'login_failed_domain',
                'source' => 'auth',
                'severity' => 'medium',
                'ipHash' => $params['ipHash'] ?? null,
                'metadata' => ['emailDomain' => $parts[1] ?? 'unknown'],
            ]);

            return [
                'ok' => false,
                'statusCode' => 403,
                'code' => 'DOMAIN_NOT_ALLOWED',
                'message' => 'Alamat email berada di luar domain yang diizinkan.',
            ];
        }

        if ($existingUser !== null) {
            if ((string) $existingUser->status === 'banned') {
                $this->securityLog->recordSecurityEvent([
                    'correlationId' => $correlationId,
                    'eventType' => 'login_blocked_banned_user',
                    'source' => 'auth',
                    'severity' => 'high',
                    'userId' => (string) $existingUser->id,
                    'ipHash' => $params['ipHash'] ?? null,
                ]);

                return [
                    'ok' => false,
                    'statusCode' => 403,
                    'code' => 'ACCOUNT_BANNED',
                    'message' => 'Akun Anda telah dinonaktifkan secara permanen.',
                ];
            }

            if ((string) $existingUser->status === 'suspended') {
                $now = CarbonImmutable::now();
                if ($existingUser->suspended_until !== null && CarbonImmutable::parse((string) $existingUser->suspended_until)->isPast()) {
                    DB::table('users')->where('id', $existingUser->id)->update([
                        'status' => 'active',
                        'suspension_reason' => null,
                        'suspended_until' => null,
                        'updated_at' => $now->format('Y-m-d H:i:s.v'),
                    ]);
                    $existingUser->status = 'active';
                    $existingUser->suspension_reason = null;
                    $existingUser->suspended_until = null;
                }
            }

            // Google has verified this address. If the account was registered earlier with a password
            // and never verified, whoever set that password did not prove they own the address, so
            // the real owner takes the account over and the password is dropped.
            if ($existingUser->email_verified_at === null) {
                DB::table('users')->where('id', $existingUser->id)->update([
                    'email_verified_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
                    'password_hash' => null,
                ]);
                DB::table('email_verification_tokens')->where('user_id', $existingUser->id)->whereNull('used_at')
                    ->update(['used_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v')]);
            }

            $pendingJoinTokenId = $params['pendingJoinTokenId'] ?? null;
            if ($pendingJoinTokenId !== null && (string) $existingUser->role === 'mahasiswa') {
                DB::transaction(function () use ($pendingJoinTokenId, $existingUser, $correlationId): void {
                    $tokenRows = DB::select(
                        'SELECT id, class_id, expires_at, max_uses, used_count, revoked_at
                         FROM class_join_tokens
                         WHERE id = ?
                         FOR UPDATE',
                        [$pendingJoinTokenId]
                    );
                    $tokenRow = $tokenRows[0] ?? null;
                    $now = CarbonImmutable::now('UTC');

                    if (
                        $tokenRow !== null &&
                        $tokenRow->revoked_at === null &&
                        CarbonImmutable::parse((string) $tokenRow->expires_at, 'UTC')->greaterThan($now) &&
                        ($tokenRow->max_uses === null || (int) $tokenRow->used_count < (int) $tokenRow->max_uses)
                    ) {
                        $affected = DB::affectingStatement(
                            "INSERT IGNORE INTO class_memberships (
                                id, user_id, class_id, role_in_class, joined_via_token_id, correlation_id
                             ) VALUES (?, ?, ?, 'mahasiswa', ?, ?)",
                            [
                                (string) Str::uuid(),
                                (string) $existingUser->id,
                                (string) $tokenRow->class_id,
                                (string) $tokenRow->id,
                                $correlationId,
                            ]
                        );
                        if ($affected > 0) {
                            DB::update(
                                'UPDATE class_join_tokens SET used_count = used_count + 1 WHERE id = ?',
                                [(string) $tokenRow->id]
                            );
                        }
                    }
                });
            }

            $session = $this->createSession([
                'userId' => (string) $existingUser->id,
                'correlationId' => $correlationId,
                'ipHash' => $params['ipHash'] ?? null,
                'mfaVerified' => false,
            ]);

            return [
                'ok' => true,
                'sessionToken' => $session['rawToken'],
                'user' => [
                    'id' => (string) $existingUser->id,
                    'email' => (string) $existingUser->email,
                    'fullName' => (string) $existingUser->full_name,
                    'role' => (string) $existingUser->role,
                    'status' => (string) $existingUser->status,
                    'skillLevel' => (string) $existingUser->skill_level,
                    'tosAcceptedAt' => $existingUser->tos_accepted_at !== null ? (string) $existingUser->tos_accepted_at : null,
                    'researchConsent' => $existingUser->research_consent !== null ? (bool) $existingUser->research_consent : null,
                    'researchConsentAt' => $existingUser->research_consent_at !== null ? (string) $existingUser->research_consent_at : null,
                    'researchPseudonym' => $existingUser->research_pseudonym !== null ? (string) $existingUser->research_pseudonym : null,
                    'mfaEnabled' => (bool) $existingUser->mfa_enabled,
                    'suspensionReason' => $existingUser->suspension_reason !== null ? (string) $existingUser->suspension_reason : null,
                    'suspendedUntil' => $existingUser->suspended_until !== null ? (string) $existingUser->suspended_until : null,
                ],
                'requiresMfa' => (string) $existingUser->role === 'admin',
                'requiresOnboarding' => (string) $existingUser->status === 'pending_onboarding' || $existingUser->tos_accepted_at === null,
                'requiresBanding' => (string) $existingUser->status === 'suspended',
            ];
        }

        // Cek bootstrap staf
        $bootstrapLecturers = $this->splitCsv($this->getEnvVar('BOOTSTRAP_LECTURER_EMAILS', ''));
        $bootstrapAssistants = $this->splitCsv($this->getEnvVar('BOOTSTRAP_ASSISTANT_EMAILS', ''));

        // The admin is never taken from a list: only the configured owner can be bootstrapped.
        $isBootstrapAdmin = AdminOwner::isOwner($normalizedEmail);
        $isBootstrapLecturer = in_array($normalizedEmail, $bootstrapLecturers, true);
        $isBootstrapAssistant = in_array($normalizedEmail, $bootstrapAssistants, true);

        if ($isBootstrapAdmin || $isBootstrapLecturer || $isBootstrapAssistant) {
            $assignedRole = $isBootstrapAdmin ? 'admin' : ($isBootstrapLecturer ? 'dosen' : 'asisten');
            // No TOTP secret is created here. The owner enrolls one on the server with `php artisan admin:recover`.
            $mfaEncrypted = null;
            $staffId = (string) Str::uuid();
            $fullName = trim($params['fullName']) !== '' ? trim($params['fullName']) : explode('@', $normalizedEmail)[0];
            $pseudonym = $this->crypto->deriveResearchPseudonym($staffId);
            $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');

            DB::table('users')->insert([
                'id' => $staffId,
                'email' => $normalizedEmail,
                'email_verified_at' => $nowStr,
                'full_name' => $fullName,
                'google_sub' => $params['googleSub'],
                'role' => $assignedRole,
                'status' => 'pending_onboarding',
                'skill_level' => 'Pemula',
                'research_pseudonym' => $pseudonym,
                'mfa_secret_encrypted' => $mfaEncrypted,
                'mfa_enabled' => 0,
                'correlation_id' => $correlationId,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            $session = $this->createSession([
                'userId' => $staffId,
                'correlationId' => $correlationId,
                'ipHash' => $params['ipHash'] ?? null,
                'mfaVerified' => false,
            ]);

            return [
                'ok' => true,
                'sessionToken' => $session['rawToken'],
                'user' => [
                    'id' => $staffId,
                    'email' => $normalizedEmail,
                    'fullName' => $fullName,
                    'role' => $assignedRole,
                    'status' => 'pending_onboarding',
                    'skillLevel' => 'Pemula',
                    'tosAcceptedAt' => null,
                    'researchConsent' => null,
                    'researchConsentAt' => null,
                    'researchPseudonym' => $pseudonym,
                    'mfaEnabled' => false,
                ],
                'requiresMfa' => $assignedRole === 'admin',
                'requiresOnboarding' => true,
            ];
        }

        // Mahasiswa baru / pendaftaran pengguna baru
        $pendingJoinTokenId = $params['pendingJoinTokenId'] ?? null;
        $requireClassToken = filter_var($this->getEnvVar('REQUIRE_CLASS_TOKEN_FOR_SIGNUP', 'false'), FILTER_VALIDATE_BOOLEAN);

        if ($pendingJoinTokenId === null || trim($pendingJoinTokenId) === '') {
            if ($requireClassToken) {
                $this->securityLog->recordSecurityEvent([
                    'correlationId' => $correlationId,
                    'eventType' => 'register_rejected_missing_token',
                    'source' => 'auth',
                    'severity' => 'low',
                    'ipHash' => $params['ipHash'] ?? null,
                    'metadata' => ['email' => $normalizedEmail],
                ]);

                return [
                    'ok' => false,
                    'statusCode' => 403,
                    'code' => 'TOKEN_REQUIRED',
                    'message' => 'Akun belum terdaftar. Pendaftaran akun baru memerlukan token kelas.',
                ];
            }

            // Pendaftaran terbuka (tanpa token kelas)
            $now = CarbonImmutable::now('UTC');
            $newUserId = (string) Str::uuid();
            $fullName = trim((string) ($params['fullName'] ?? '')) !== '' ? trim((string) $params['fullName']) : explode('@', $normalizedEmail)[0];
            $pseudonym = $this->crypto->deriveResearchPseudonym($newUserId);
            $nowStr = $now->format('Y-m-d H:i:s.v');

            DB::table('users')->insert([
                'id' => $newUserId,
                'email' => $normalizedEmail,
                'email_verified_at' => $nowStr,
                'full_name' => $fullName,
                'google_sub' => $params['googleSub'],
                'role' => 'mahasiswa',
                'status' => 'pending_onboarding',
                'skill_level' => 'Pemula',
                'tos_accepted_at' => null,
                'research_consent' => 0,
                'research_consent_at' => null,
                'research_pseudonym' => $pseudonym,
                'mfa_enabled' => 0,
                'correlation_id' => $correlationId,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            $session = $this->createSession([
                'userId' => $newUserId,
                'correlationId' => $correlationId,
                'ipHash' => $params['ipHash'] ?? null,
                'mfaVerified' => false,
            ]);

            $cookie = $this->serializeSessionCookie($session['rawToken']);

            $this->securityLog->recordSecurityEvent([
                'correlationId' => $correlationId,
                'eventType' => 'register_public_google_success',
                'source' => 'auth',
                'severity' => 'low',
                'userId' => $newUserId,
                'ipHash' => $params['ipHash'] ?? null,
                'metadata' => ['email' => $normalizedEmail, 'role' => 'mahasiswa'],
            ]);

            return [
                'ok' => true,
                'sessionToken' => $session['rawToken'],
                'sessionCookie' => $cookie,
                'user' => [
                    'id' => $newUserId,
                    'email' => $normalizedEmail,
                    'fullName' => $fullName,
                    'role' => 'mahasiswa',
                    'status' => 'pending_onboarding',
                    'skillLevel' => 'Pemula',
                    'tosAcceptedAt' => null,
                    'researchConsent' => false,
                    'researchConsentAt' => null,
                    'researchPseudonym' => $pseudonym,
                    'mfaEnabled' => false,
                ],
                'requiresMfa' => false,
                'requiresOnboarding' => true,
                'redirectTo' => '/aturan-main',
            ];
        }

        $registrationOutcome = DB::transaction(function () use ($pendingJoinTokenId, $normalizedEmail, $params, $correlationId): array {
            $tokenRows = DB::select(
                'SELECT id, class_id, expires_at, max_uses, used_count, revoked_at
                 FROM class_join_tokens
                 WHERE id = ?
                 FOR UPDATE',
                [$pendingJoinTokenId]
            );
            $tokenRow = $tokenRows[0] ?? null;
            $now = CarbonImmutable::now('UTC');

            if (
                $tokenRow === null ||
                $tokenRow->revoked_at !== null ||
                CarbonImmutable::parse((string) $tokenRow->expires_at, 'UTC')->lessThanOrEqualTo($now) ||
                ($tokenRow->max_uses !== null && (int) $tokenRow->used_count >= (int) $tokenRow->max_uses)
            ) {
                return [
                    'ok' => false,
                    'message' => 'Token kelas tidak valid, sudah kedaluwarsa, atau kuotanya telah penuh.',
                ];
            }

            $newUserId = (string) Str::uuid();
            $fullName = trim($params['fullName']) !== '' ? trim($params['fullName']) : explode('@', $normalizedEmail)[0];
            $pseudonym = $this->crypto->deriveResearchPseudonym($newUserId);
            $nowStr = $now->format('Y-m-d H:i:s.v');

            DB::table('users')->insert([
                'id' => $newUserId,
                'email' => $normalizedEmail,
                'email_verified_at' => $nowStr,
                'full_name' => $fullName,
                'google_sub' => $params['googleSub'],
                'role' => 'mahasiswa',
                'status' => 'pending_onboarding',
                'skill_level' => 'Pemula',
                'research_pseudonym' => $pseudonym,
                'mfa_enabled' => 0,
                'correlation_id' => $correlationId,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            DB::table('class_memberships')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $newUserId,
                'class_id' => (string) $tokenRow->class_id,
                'role_in_class' => 'mahasiswa',
                'joined_via_token_id' => (string) $tokenRow->id,
                'correlation_id' => $correlationId,
                'created_at' => $nowStr,
            ]);

            DB::update(
                'UPDATE class_join_tokens SET used_count = used_count + 1 WHERE id = ?',
                [(string) $tokenRow->id]
            );

            return [
                'ok' => true,
                'user' => [
                    'id' => $newUserId,
                    'email' => $normalizedEmail,
                    'fullName' => $fullName,
                    'role' => 'mahasiswa',
                    'status' => 'pending_onboarding',
                    'skillLevel' => 'Pemula',
                    'tosAcceptedAt' => null,
                    'researchConsent' => null,
                    'researchConsentAt' => null,
                    'researchPseudonym' => $pseudonym,
                    'mfaEnabled' => false,
                ],
            ];
        });

        if (empty($registrationOutcome['ok'])) {
            $this->securityLog->recordSecurityEvent([
                'correlationId' => $correlationId,
                'eventType' => 'register_invalid_token',
                'source' => 'auth',
                'severity' => 'low',
                'ipHash' => $params['ipHash'] ?? null,
                'metadata' => ['email' => $normalizedEmail],
            ]);

            return [
                'ok' => false,
                'statusCode' => 403,
                'code' => 'INVALID_TOKEN',
                'message' => (string) $registrationOutcome['message'],
            ];
        }

        $createdUser = $registrationOutcome['user'];
        $session = $this->createSession([
            'userId' => (string) $createdUser['id'],
            'correlationId' => $correlationId,
            'ipHash' => $params['ipHash'] ?? null,
            'mfaVerified' => false,
        ]);

        return [
            'ok' => true,
            'sessionToken' => $session['rawToken'],
            'user' => $createdUser,
            'requiresMfa' => false,
            'requiresOnboarding' => true,
        ];
    }

    /**
     * Registrasi akun baru untuk umum (mahasiswa, siswa, pengajar, umum).
     * Token kelas bersifat opsional.
     *
     * @param array{
     *     fullName: string,
     *     email: string,
     *     password: string,
     *     profession?: ?string,
     *     joinToken?: ?string,
     *     correlationId?: ?string,
     *     ipHash?: ?string
     * } $params
     * @return array{
     *     ok: bool,
     *     statusCode?: int,
     *     code?: string,
     *     message?: string,
     *     sessionToken?: string,
     *     user?: array<string, mixed>,
     *     redirectTo?: string
     * }
     */
    public function registerPublicAccount(array $params): array
    {
        $correlationId = $this->securityLog->ensureCorrelationId($params['correlationId'] ?? null);
        $normalizedEmail = strtolower(trim($params['email']));
        $fullName = trim($params['fullName']);
        $password = (string) ($params['password'] ?? '');
        $profession = trim((string) ($params['profession'] ?? 'Umum'));
        $joinToken = trim((string) ($params['joinToken'] ?? ''));

        if (! filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
            return [
                'ok' => false,
                'statusCode' => 400,
                'code' => 'INVALID_EMAIL',
                'message' => 'Format alamat email tidak valid.',
            ];
        }

        if (strlen($fullName) < 2 || strlen($fullName) > 100) {
            return [
                'ok' => false,
                'statusCode' => 400,
                'code' => 'INVALID_NAME',
                'message' => 'Nama lengkap harus terdiri dari 2 hingga 100 karakter.',
            ];
        }

        // bcrypt only reads the first 72 bytes, so a longer password would be silently truncated.
        if (strlen($password) > 72) {
            return [
                'ok' => false,
                'statusCode' => 400,
                'code' => 'PASSWORD_TOO_LONG',
                'message' => 'Kata sandi maksimal 72 karakter.',
            ];
        }

        if (strlen($password) < 8) {
            return [
                'ok' => false,
                'statusCode' => 400,
                'code' => 'PASSWORD_TOO_SHORT',
                'message' => 'Kata sandi minimal harus 8 karakter.',
            ];
        }

        if (! in_array($profession, User::PROFESSIONS, true)) {
            $profession = 'Umum';
        }

        // The owner and staff addresses are claimed only through Google sign-in, never here.
        if ($this->isReservedEmail($normalizedEmail)) {
            return [
                'ok' => false,
                'statusCode' => 403,
                'code' => 'EMAIL_RESERVED',
                'message' => 'Alamat email ini tidak dapat dipakai untuk pendaftaran umum. Masuk dengan akun Google Anda.',
            ];
        }

        // An account without a way to verify its address would be stuck, so refuse up front.
        if (! SafeMail::canSendTokens()) {
            return [
                'ok' => false,
                'statusCode' => 503,
                'code' => 'EMAIL_UNAVAILABLE',
                'message' => 'Pendaftaran belum dapat dilakukan karena pengiriman email belum tersedia. Coba lagi nanti.',
            ];
        }

        // Cek apakah email sudah terdaftar
        $existing = DB::table('users')->where('email', $normalizedEmail)->first();
        if ($existing !== null) {
            return [
                'ok' => false,
                'statusCode' => 409,
                'code' => 'EMAIL_EXISTS',
                'message' => 'Alamat email ini sudah terdaftar. Silakan langsung masuk melalui jendela masuk.',
            ];
        }

        $passwordHash = password_hash($password, PASSWORD_BCRYPT);
        $role = 'mahasiswa';
        $now = CarbonImmutable::now('UTC');
        $nowStr = $now->format('Y-m-d H:i:s.v');
        $newUserId = (string) Str::uuid();
        $pseudonym = $this->crypto->deriveResearchPseudonym($newUserId);

        return DB::transaction(function () use (
            $newUserId,
            $normalizedEmail,
            $fullName,
            $passwordHash,
            $role,
            $profession,
            $pseudonym,
            $nowStr,
            $correlationId,
            $joinToken,
            $params
        ): array {
            // Simpan akun user baru dengan status pending onboarding
            DB::table('users')->insert([
                'id' => $newUserId,
                'email' => $normalizedEmail,
                'password_hash' => $passwordHash,
                'full_name' => $fullName,
                'google_sub' => 'pwd-sub-'.$newUserId,
                'role' => $role,
                'profession' => $profession,
                'status' => 'pending_onboarding',
                'skill_level' => 'Pemula',
                'tos_accepted_at' => null,
                'research_consent' => 0,
                'research_consent_at' => null,
                'research_pseudonym' => $pseudonym,
                'mfa_enabled' => 0,
                'correlation_id' => $correlationId,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            // Jika ada token kelas yang diisi, tautkan ke kelas
            $joinedClassId = null;
            if ($joinToken !== '') {
                $normalizedToken = strtoupper($joinToken);
                $tokenHash = $this->crypto->sha256Hex($normalizedToken);
                $tokenRows = DB::select(
                    'SELECT id, class_id, expires_at, max_uses, used_count, revoked_at
                     FROM class_join_tokens
                     WHERE token_hash = ?
                     FOR UPDATE',
                    [$tokenHash]
                );
                $tokenRow = $tokenRows[0] ?? null;
                $nowUtc = CarbonImmutable::now('UTC');

                if (
                    $tokenRow !== null &&
                    $tokenRow->revoked_at === null &&
                    CarbonImmutable::parse((string) $tokenRow->expires_at, 'UTC')->greaterThan($nowUtc) &&
                    ($tokenRow->max_uses === null || (int) $tokenRow->used_count < (int) $tokenRow->max_uses)
                ) {
                    DB::table('class_memberships')->insert([
                        'id' => (string) Str::uuid(),
                        'user_id' => $newUserId,
                        'class_id' => (string) $tokenRow->class_id,
                        'role_in_class' => 'mahasiswa',
                        'joined_via_token_id' => (string) $tokenRow->id,
                        'correlation_id' => $correlationId,
                        'created_at' => $nowStr,
                    ]);

                    DB::update(
                        'UPDATE class_join_tokens SET used_count = used_count + 1 WHERE id = ?',
                        [(string) $tokenRow->id]
                    );

                    $joinedClassId = (string) $tokenRow->class_id;
                }
            }

            // No session until the address is verified (K1 = B): only the owner of the mailbox can continue.
            $this->issueEmailVerification($newUserId, $normalizedEmail);

            $this->securityLog->recordSecurityEvent([
                'correlationId' => $correlationId,
                'eventType' => 'public_user_registered',
                'source' => 'auth',
                'severity' => 'low',
                'userId' => $newUserId,
                'ipHash' => $params['ipHash'] ?? null,
                'metadata' => [
                    'email' => $normalizedEmail,
                    'role' => $role,
                    'profession' => $profession,
                    'joinedClassId' => $joinedClassId,
                ],
            ]);

            return [
                'ok' => true,
                'requiresVerification' => true,
                'message' => 'Kami mengirim tautan verifikasi ke email Anda. Buka tautan itu untuk mengaktifkan akun.',
                'user' => [
                    'id' => $newUserId,
                    'email' => $normalizedEmail,
                    'fullName' => $fullName,
                    'role' => $role,
                    'profession' => $profession,
                    'status' => 'pending_onboarding',
                    'skillLevel' => 'Pemula',
                    'tosAcceptedAt' => null,
                    'researchConsent' => false,
                    'researchConsentAt' => null,
                ],
                'requiresOnboarding' => true,
                'redirectTo' => '/masuk?verifikasi=1',
            ];
        });
    }

    private static ?string $dummyPasswordHash = null;

    /**
     * Password login. password_verify always runs (against a dummy hash when the account does not
     * exist or has no password) so timing does not reveal whether an address is registered, and
     * every credential failure returns the same answer.
     *
     * @param  array{email: string, password: string, pendingJoinTokenId?: ?string, correlationId?: ?string, ipHash?: ?string}  $params
     * @return array<string, mixed>
     */
    public function authenticateWithPassword(array $params): array
    {
        $correlationId = $this->securityLog->ensureCorrelationId($params['correlationId'] ?? null);
        $email = strtolower(trim($params['email']));
        $password = (string) $params['password'];

        $user = $email !== '' && strlen($email) <= 255 ? DB::table('users')->where('email', $email)->first() : null;

        self::$dummyPasswordHash ??= password_hash('kancil-dummy-password', PASSWORD_BCRYPT);
        $hash = ($user !== null && ! empty($user->password_hash)) ? (string) $user->password_hash : self::$dummyPasswordHash;
        $passwordOk = password_verify($password, $hash);

        $valid = $passwordOk
            && $user !== null
            && ! empty($user->password_hash)
            && trim($password) !== ''
            && strlen($password) <= 72
            && (string) $user->role !== 'admin'; // the owner signs in with Google and TOTP only

        if (! $valid) {
            $this->securityLog->recordSecurityEvent([
                'correlationId' => $correlationId,
                'eventType' => 'login_failed_password',
                'source' => 'auth',
                'severity' => 'low',
                'userId' => $user !== null ? (string) $user->id : null,
                'ipHash' => $params['ipHash'] ?? null,
            ]);

            return [
                'ok' => false,
                'statusCode' => 401,
                'code' => 'INVALID_CREDENTIALS',
                'message' => 'Email atau kata sandi salah.',
            ];
        }

        if ($user->email_verified_at === null) {
            return [
                'ok' => false,
                'statusCode' => 403,
                'code' => 'EMAIL_NOT_VERIFIED',
                'message' => 'Email Anda belum diverifikasi. Buka tautan verifikasi yang kami kirim, atau minta tautan baru.',
            ];
        }

        if (password_needs_rehash((string) $user->password_hash, PASSWORD_BCRYPT)) {
            DB::table('users')->where('id', $user->id)->update(['password_hash' => password_hash($password, PASSWORD_BCRYPT)]);
        }

        // The account exists and is verified, so the shared sign-in path builds the session and
        // applies the same banned/suspended/onboarding rules as every other login.
        return $this->authenticateWithGoogleIdentity([
            'email' => (string) $user->email,
            'emailVerified' => true,
            'fullName' => (string) $user->full_name,
            'googleSub' => (string) $user->google_sub,
            'pendingJoinTokenId' => $params['pendingJoinTokenId'] ?? null,
            'correlationId' => $correlationId,
            'ipHash' => $params['ipHash'] ?? null,
        ]);
    }

    public const EMAIL_VERIFICATION_VALID_MINUTES = 1440;

    /** Owner and staff addresses (from env) can only be claimed through Google sign-in. */
    public function isReservedEmail(string $email): bool
    {
        $email = strtolower(trim($email));
        if (AdminOwner::isOwner($email)) {
            return true;
        }

        $staff = array_merge(
            $this->splitCsv($this->getEnvVar('BOOTSTRAP_LECTURER_EMAILS', '')),
            $this->splitCsv($this->getEnvVar('BOOTSTRAP_ASSISTANT_EMAILS', ''))
        );

        return in_array($email, array_map('strtolower', $staff), true);
    }

    /** Stores the hashed token and mails the link. The raw token exists only inside the email. */
    private function issueEmailVerification(string $userId, string $email): void
    {
        $rawToken = $this->crypto->generateRandomToken(32);
        $now = CarbonImmutable::now('UTC');

        DB::table('email_verification_tokens')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'token_hash' => $this->crypto->sha256Hex($rawToken),
            'expires_at' => $now->addMinutes(self::EMAIL_VERIFICATION_VALID_MINUTES)->format('Y-m-d H:i:s.v'),
            'created_at' => $now->format('Y-m-d H:i:s.v'),
        ]);

        try {
            SafeMail::sendToken(
                $email,
                new EmailVerificationMail(url('/verifikasi-email?token='.$rawToken), self::EMAIL_VERIFICATION_VALID_MINUTES)
            );
        } catch (\Throwable $e) {
            // Only the class is logged: the message can carry the mail host, and nothing here may carry the token.
            Log::warning('Email verification could not be sent', ['exception' => $e::class]);

            // Inside the registration transaction this rolls the new account back, so nobody is left
            // with an account they cannot verify.
            throw new AppErrorException(
                503,
                'EMAIL_UNAVAILABLE',
                'Email verifikasi belum dapat dikirim saat ini, sehingga akun belum dibuat. Coba lagi beberapa saat lagi, atau hubungi dosen atau admin bila masalah berlanjut.'
            );
        }
    }

    /** Consumes a verification token exactly once and marks the address verified. */
    public function verifyEmailToken(string $rawToken): void
    {
        DB::transaction(function () use ($rawToken): void {
            $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
            $hash = $this->crypto->sha256Hex($rawToken);

            $consumed = DB::update(
                'UPDATE email_verification_tokens SET used_at = ? WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?',
                [$now, $hash, $now]
            );
            if ($consumed !== 1) {
                throw new AppErrorException(400, 'VERIFICATION_TOKEN_INVALID', 'Tautan verifikasi tidak valid atau sudah kedaluwarsa.');
            }

            $userId = (string) DB::table('email_verification_tokens')->where('token_hash', $hash)->value('user_id');
            DB::table('users')->where('id', $userId)->whereNull('email_verified_at')->update(['email_verified_at' => $now]);
        });
    }

    /** Sends a fresh link to an unverified password account. Silent otherwise (same answer for every address). */
    public function resendEmailVerification(string $email): void
    {
        $email = strtolower(trim($email));
        if ($email === '' || strlen($email) > 255 || ! SafeMail::canSendTokens()) {
            return;
        }

        $user = DB::table('users')->where('email', $email)->first();
        if ($user === null || $user->email_verified_at !== null || empty($user->password_hash)) {
            return;
        }

        try {
            $this->issueEmailVerification((string) $user->id, $email);
        } catch (AppErrorException $e) {
            // The answer must stay the same for every address, so a mail outage is not reported here.
            if ($e->errorCode !== 'EMAIL_UNAVAILABLE') {
                throw $e;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $rawInput
     * @return array<string, mixed>
     */
    public function saveOnboardingConsent(array $ctx, array $rawInput, ?string $correlationId = null): array
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        if (empty($rawInput['tosAccepted']) || $rawInput['tosAccepted'] !== true) {
            throw new AppErrorException(403, 'INVALID_CONSENT', 'Anda wajib menyetujui Aturan Main untuk menggunakan '.config('identitas.nama').'.');
        }
        if (! array_key_exists('researchConsent', $rawInput) || ! is_bool($rawInput['researchConsent'])) {
            throw new AppErrorException(403, 'INVALID_CONSENT', 'Pilihan consent riset tidak valid.');
        }

        $researchConsent = $rawInput['researchConsent'];
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        $userId = (string) $ctx['user']['id'];

        DB::update(
            "UPDATE users
             SET status = 'active',
                 tos_accepted_at = COALESCE(tos_accepted_at, ?),
                 research_consent = ?,
                 research_consent_at = ?,
                 correlation_id = ?,
                 updated_at = ?
             WHERE id = ?",
            [$nowStr, $researchConsent ? 1 : 0, $nowStr, $corrId, $nowStr, $userId]
        );

        $rows = DB::select(
            'SELECT id, email, full_name, role, status, skill_level,
                    tos_accepted_at, research_consent, research_consent_at,
                    research_pseudonym, mfa_enabled
             FROM users
             WHERE id = ?',
            [$userId]
        );
        $row = $rows[0];

        return [
            'id' => (string) $row->id,
            'email' => (string) $row->email,
            'fullName' => (string) $row->full_name,
            'role' => (string) $row->role,
            'status' => (string) $row->status,
            'skillLevel' => (string) $row->skill_level,
            'tosAcceptedAt' => (string) $row->tos_accepted_at,
            'researchConsent' => (bool) $row->research_consent,
            'researchConsentAt' => (string) $row->research_consent_at,
            'researchPseudonym' => $row->research_pseudonym !== null ? (string) $row->research_pseudonym : null,
            'mfaEnabled' => (bool) $row->mfa_enabled,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $rawInput
     */
    public function verifyAdminMfaForSession(array $ctx, array $rawInput, ?string $correlationId = null, ?string $ipHash = null): bool
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        if ((string) ($ctx['user']['role'] ?? '') !== 'admin') {
            throw new AppErrorException(403, 'FORBIDDEN', 'Hanya peran admin yang memerlukan verifikasi MFA ini.');
        }

        $code = isset($rawInput['code']) ? trim((string) $rawInput['code']) : '';
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            throw new AppErrorException(403, 'INVALID_MFA_CODE', 'Kode MFA harus terdiri dari 6 angka.');
        }

        $userId = (string) $ctx['user']['id'];
        $rows = DB::select('SELECT mfa_secret_encrypted FROM users WHERE id = ?', [$userId]);
        $encrypted = $rows[0]->mfa_secret_encrypted ?? null;

        if (! is_string($encrypted) || $encrypted === '') {
            throw new AppErrorException(403, 'FORBIDDEN', 'Rahasia MFA untuk akun admin belum dikonfigurasi.');
        }

        $base32Secret = $this->crypto->decryptMfaSecret($encrypted);
        $isValid = $this->totp->verifyOnce($userId, $base32Secret, $code);

        if (! $isValid) {
            $this->securityLog->recordSecurityEvent([
                'correlationId' => $corrId,
                'eventType' => 'mfa_failed',
                'source' => 'auth',
                'severity' => 'high',
                'userId' => $userId,
                'ipHash' => $ipHash,
            ]);

            return false;
        }

        $sessionId = (string) $ctx['sessionId'];
        DB::update(
            'UPDATE sessions SET mfa_verified = 1, correlation_id = ? WHERE id = ?',
            [$corrId, $sessionId]
        );

        $this->securityLog->recordAdminAuditLog([
            'correlationId' => $corrId,
            'actorId' => $userId,
            'action' => 'admin_mfa_verified',
            'targetType' => 'session',
            'targetId' => $sessionId,
            'details' => ['method' => 'totp'],
        ]);

        return true;
    }
}
