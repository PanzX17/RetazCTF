<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AdminAudit;
use App\Services\AdminAuditService;
use App\Services\AdminMfaService;
use App\Services\Ai\AiGatewayService;
use App\Services\AuthService;
use App\Services\CryptoService;
use App\Services\RateLimitService;
use App\Support\AdminLoginPath;
use App\Support\AdminMfaSession;
use App\Support\AdminOwner;
use App\Support\DevAdminMock;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function __construct(
        protected AuthService $auth,
        protected AdminAuditService $auditService,
        protected CryptoService $crypto,
        protected AdminMfaService $mfa,
        protected AiGatewayService $aiGateway,
        protected RateLimitService $rateLimit
    ) {}

    /**
     * Halaman masuk admin di alamat rahasia ADMIN_LOGIN_PATH.
     */
    public function masuk(Request $request, string $adminLoginPath): View|RedirectResponse
    {
        if (AdminOwner::email() === null || ! AdminLoginPath::matches($adminLoginPath)) {
            abort(404);
        }

        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx !== null) {
            $user = $ctx['user'];
            $ownerEmail = (string) AdminOwner::email();
            if (($user['role'] ?? '') === 'admin' && strtolower($user['email']) === strtolower($ownerEmail)) {
                if (AdminMfaSession::isFresh($request)) {
                    return redirect('/admin');
                }

                return redirect('/admin/mfa');
            }
        }

        $allowDevMock = DevAdminMock::enabled($request);

        return view('admin.masuk', [
            'allowDevMock' => $allowDevMock,
            'initialError' => $request->query('error'),
        ]);
    }

    /**
     * Simulasi Masuk Pengembang Khusus Pemilik Admin.
     */
    public function devLogin(Request $request): RedirectResponse
    {
        if (AdminOwner::email() === null) {
            abort(404);
        }

        $allowDevMock = DevAdminMock::enabled($request);
        if (! $allowDevMock) {
            abort(404);
        }

        $ownerEmail = (string) AdminOwner::email();
        $email = trim((string) $request->input('email', ''));

        // The form carries no email (the page must not print the owner's address); an explicit one must still match.
        if ($email !== '' && strtolower($email) !== strtolower($ownerEmail)) {
            return redirect(AdminLoginPath::url('Akses administratif ditolak. Hanya email pemilik yang diizinkan.'));
        }

        $outcome = $this->auth->authenticateWithGoogleIdentity([
            'email' => $ownerEmail,
            'emailVerified' => true,
            'fullName' => 'Admin Operasional SOC',
            'googleSub' => 'dev-admin-sub-'.strtolower($ownerEmail),
            'pendingJoinTokenId' => null,
            'correlationId' => (string) Str::uuid(),
            'ipHash' => hash('sha256', $request->ip() ?? '127.0.0.1'),
        ]);

        if (empty($outcome['ok'])) {
            return redirect(AdminLoginPath::url((string) $outcome['message']));
        }

        $sessionCookie = $this->auth->makeCookie(
            AuthService::SESSION_COOKIE_NAME,
            (string) $outcome['sessionToken'],
            AuthService::SESSION_TTL_SECONDS
        );

        return redirect('/admin/mfa')
            ->withCookie($sessionCookie);
    }

    /**
     * Halaman Verifikasi TOTP (2FA) Admin.
     */
    public function mfa(Request $request): View|RedirectResponse
    {
        if (AdminOwner::email() === null) {
            abort(404);
        }

        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            abort(404);
        }

        $ownerEmail = (string) AdminOwner::email();
        if (($ctx['user']['role'] ?? '') !== 'admin' || strtolower($ctx['user']['email']) !== strtolower($ownerEmail)) {
            abort(404);
        }

        if (AdminMfaSession::isFresh($request)) {
            return redirect('/admin');
        }

        $allowDevMock = DevAdminMock::enabled($request);
        $devTotpCode = null;
        $devSecret = null;

        if ($allowDevMock) {
            $rows = DB::select('SELECT mfa_secret_encrypted FROM users WHERE id = ?', [(string) $ctx['user']['id']]);
            $encrypted = $rows[0]->mfa_secret_encrypted ?? null;
            if (! is_string($encrypted) || $encrypted === '') {
                $newSecret = $this->crypto->generateMfaSecret();
                $encrypted = $this->crypto->encryptMfaSecret($newSecret);
                DB::table('users')->where('id', (string) $ctx['user']['id'])->update([
                    'mfa_secret_encrypted' => $encrypted,
                    'mfa_enabled' => 1,
                ]);
            }
            if (is_string($encrypted) && $encrypted !== '') {
                $devSecret = $this->crypto->decryptMfaSecret($encrypted);
                $devTotpCode = $this->crypto->generateTotpCode($devSecret);
            }
        }

        return view('admin.mfa', [
            'user' => $ctx['user'],
            'allowDevMock' => $allowDevMock,
            'devTotpCode' => $devTotpCode,
            'devSecret' => $devSecret,
        ]);
    }

    /**
     * Proses Verifikasi TOTP Admin.
     */
    public function verifyMfa(Request $request): JsonResponse|RedirectResponse
    {
        if (AdminOwner::email() === null) {
            abort(404);
        }

        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            abort(404);
        }

        $ownerEmail = (string) AdminOwner::email();
        if (($ctx['user']['role'] ?? '') !== 'admin' || strtolower($ctx['user']['email']) !== strtolower($ownerEmail)) {
            abort(404);
        }

        $userId = (string) $ctx['user']['id'];
        $code = trim((string) $request->input('code', ''));
        $isTotpShape = preg_match('/^\d{6}$/', $code) === 1;
        $isRecoveryShape = strlen($this->crypto->normalizeRecoveryCode($code)) === 16;

        if (! $isTotpShape && ! $isRecoveryShape) {
            return $this->mfaRejected($request, 'Masukkan kode TOTP 6 angka atau satu kode pemulihan.', 422);
        }

        // Throttle guesses per admin account, independent of the client address.
        $throttleKey = 'admin-mfa:'.$userId;
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $this->recordAdminEvent($request, $ctx, 'admin_mfa_locked', ['retry_after' => RateLimiter::availableIn($throttleKey)]);

            return $this->mfaRejected($request, 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.', 429);
        }

        $method = $this->mfa->verify($userId, $code);
        if ($method === null) {
            RateLimiter::hit($throttleKey, 900);
            $this->recordAdminEvent($request, $ctx, 'admin_mfa_failed', ['shape' => $isTotpShape ? 'totp' : 'recovery']);

            return $this->mfaRejected($request, 'Kode tidak valid atau telah kedaluwarsa.', 403);
        }

        RateLimiter::clear($throttleKey);

        // Only the session that just passed the second factor becomes verified.
        DB::table('sessions')
            ->where('id', (string) ($ctx['sessionId'] ?? ''))
            ->where('user_id', $userId)
            ->update(['mfa_verified' => 1]);

        AdminMfaSession::markVerified($request);

        $this->recordAdminEvent($request, $ctx, 'admin_login_success', [
            'method' => match ($method) {
                'recovery' => 'recovery_code',
                'device' => 'totp_second_device',
                default => 'totp_verified',
            },
            'recovery_codes_left' => $method === 'recovery' ? $this->mfa->remainingRecoveryCodes($userId) : null,
        ]);

        // The second factor passed: the dashboard plays the short RetazCTF transition once.
        $request->session()->flash('retaz_masuk', true);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'redirectTo' => '/admin']);
        }

        return redirect('/admin');
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $details
     */
    private function recordAdminEvent(Request $request, array $ctx, string $action, array $details): void
    {
        $this->auditService->record([
            'actor_id' => $ctx['user']['id'],
            'actor_email' => $ctx['user']['email'],
            'operational_mode' => 'harian',
            'action' => $action,
            'target_type' => 'auth',
            'target_id' => (string) $ctx['user']['id'],
            'details' => $details,
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);
    }

    private function mfaRejected(Request $request, string $message, int $status): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], $status);
        }

        return back()->withErrors(['code' => $message]);
    }

    /**
     * Beranda Dashboard Admin.
     */
    public function index(Request $request): View
    {
        $user = $request->attributes->get('admin_user');
        $mode = (string) $request->session()->get('admin_operational_mode', 'harian');

        $stats = [
            'total_users' => DB::table('users')->count(),
            'active_students' => DB::table('users')->where('role', 'mahasiswa')->where('status', 'active')->count(),
            'total_challenges' => DB::table('challenges')->count(),
            'active_instances' => DB::table('lab_instances')->where('state', 'running')->count(),
            'total_audit_logs' => AdminAudit::on('mysql_audit')->count(),
        ];

        $latestAudits = AdminAudit::on('mysql_audit')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $sessionTtl = AdminMfaSession::ttlMinutes();
        $lastActivity = (int) $request->session()->get('admin_last_activity', now()->timestamp);
        $remainingSeconds = max(0, ($lastActivity + ($sessionTtl * 60)) - now()->timestamp);

        $aiCircuitBreaker = $this->aiGateway->isCircuitBreakerActive();
        $todayStart = CarbonImmutable::now('UTC')->startOfDay()->format('Y-m-d H:i:s.v');
        $aiStats = [
            'circuit_breaker' => $aiCircuitBreaker,
            'messages_today' => DB::table('ai_messages')->where('created_at', '>=', $todayStart)->count(),
            'rejections_today' => DB::table('ai_messages')->where('created_at', '>=', $todayStart)->where('rejected_by_guardrail', 1)->count(),
            'provider' => strtolower((string) env('AI_PRIMARY_PROVIDER', 'mock')),
        ];

        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        $sessionStats = [
            'active' => DB::table('sessions')->where('expires_at', '>', $nowStr)->count(),
            'expired' => DB::table('sessions')->where('expires_at', '<=', $nowStr)->count(),
        ];

        return view('admin.index', [
            'user' => $user,
            'operationalMode' => $mode,
            'stats' => $stats,
            'latestAudits' => $latestAudits,
            'sessionTtlMinutes' => $sessionTtl,
            'remainingSeconds' => $remainingSeconds,
            'aiStats' => $aiStats,
            'sessionStats' => $sessionStats,
        ]);
    }

    /**
     * Beralih status saklar darurat AI (Circuit Breaker).
     */
    public function toggleAiCircuitBreaker(Request $request): RedirectResponse
    {
        $current = $this->aiGateway->isCircuitBreakerActive();
        $target = ! $current;
        $this->aiGateway->setCircuitBreaker($target);

        $user = $request->attributes->get('admin_user');
        if ($user !== null) {
            $this->auditService->record([
                'actor_id' => $user['id'],
                'actor_email' => $user['email'],
                'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
                'action' => 'admin_ai_circuit_breaker_toggled',
                'target_type' => 'setting',
                'target_id' => 'ai_circuit_breaker',
                'details' => ['circuit_breaker_active' => $target],
                'ip_address' => $request->ip() ?? '127.0.0.1',
                'user_agent' => $request->userAgent() ?? 'Unknown',
            ]);
        }

        $msg = $target
            ? 'Saklar darurat AI diaktifkan. Seluruh interaksi Pemandu AI dibekukan sementara demi keamanan.'
            : 'Saklar darurat AI dinonaktifkan. Layanan Pemandu AI telah kembali beroperasi normal.';

        return redirect('/admin')->with('success', $msg);
    }

    /**
     * Pembersihan sesi kedaluwarsa dari tabel sessions (System Hygiene).
     */
    public function pruneExpiredSessions(Request $request): RedirectResponse
    {
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        $deleted = DB::table('sessions')->where('expires_at', '<=', $nowStr)->delete();

        $user = $request->attributes->get('admin_user');
        if ($user !== null) {
            $this->auditService->record([
                'actor_id' => $user['id'],
                'actor_email' => $user['email'],
                'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
                'action' => 'admin_sessions_pruned',
                'target_type' => 'system_maintenance',
                'target_id' => 'sessions',
                'details' => ['deleted_count' => $deleted],
                'ip_address' => $request->ip() ?? '127.0.0.1',
                'user_agent' => $request->userAgent() ?? 'Unknown',
            ]);
        }

        return redirect('/admin')->with('success', "Pembersihan selesai: {$deleted} sesi kedaluwarsa berhasil dihapus dari sistem.");
    }

    /**
     * Halaman Log Audit Berantai Hash.
     */
    public function auditIndex(Request $request): View
    {
        $user = $request->attributes->get('admin_user');
        $mode = (string) $request->session()->get('admin_operational_mode', 'harian');

        $query = AdminAudit::on('mysql_audit')->orderByDesc('id');

        if ($request->filled('action')) {
            $query->where('action', 'like', '%'.trim((string) $request->query('action')).'%');
        }
        if ($request->filled('mode')) {
            $query->where('operational_mode', trim((string) $request->query('mode')));
        }

        $logs = $query->paginate(20)->withQueryString();

        $verifyResult = $this->auditService->verifyChain();

        return view('admin.audit', [
            'user' => $user,
            'operationalMode' => $mode,
            'logs' => $logs,
            'verifyResult' => $verifyResult,
            'filters' => [
                'action' => $request->query('action', ''),
                'mode' => $request->query('mode', ''),
            ],
        ]);
    }

    /**
     * API Verifikasi Integritas Rantai Hash.
     */
    public function auditVerifyApi(Request $request): JsonResponse
    {
        $res = $this->auditService->verifyChain();

        return response()->json($res);
    }

    /**
     * Beralih Mode Operasional (Harian <-> Darurat).
     */
    public function modeSwitch(Request $request): RedirectResponse
    {
        $user = $request->attributes->get('admin_user');

        // Every attempt counts, per session and per IP, so the re-auth code cannot be guessed.
        $limit = $this->rateLimit->consumeForSessionAndIp(
            'admin_mode_switch',
            (string) ($request->attributes->get('admin_session_ctx')['sessionId'] ?? ''),
            $this->crypto->hashClientIp($request->ip()),
            null,
            (string) ($user['id'] ?? '')
        );
        if (! $limit['allowed']) {
            abort(
                429,
                $this->rateLimit->formatRateLimitErrorMessage('admin_mode_switch', $limit['retryAfterSeconds']),
                ['Retry-After' => (string) $limit['retryAfterSeconds']]
            );
        }

        $targetMode = (string) $request->input('target_mode', 'harian');

        if (! in_array($targetMode, ['harian', 'darurat'], true)) {
            return back()->with('error', 'Mode operasional tidak valid.');
        }

        $currentMode = (string) $request->session()->get('admin_operational_mode', 'harian');

        if ($targetMode === $currentMode) {
            return back()->with('info', "Sistem sudah berada dalam Mode {$targetMode}.");
        }

        // Beralih ke Darurat mewajibkan alasan tertulis dan autentikasi ulang TOTP
        if ($targetMode === 'darurat') {
            $reason = trim((string) $request->input('reason', ''));
            $totpCode = trim((string) $request->input('totp_code', ''));

            if (strlen($reason) < 15) {
                return back()->with('error', 'Alasan pengaktifan Mode Darurat wajib diisi minimal 15 karakter.');
            }

            if (preg_match('/^\d{6}$/', $totpCode) !== 1) {
                return back()->with('error', 'Kode TOTP autentikasi ulang (6 angka) wajib dimasukkan.');
            }

            if ($this->mfa->verifyTotp((string) $user['id'], $totpCode) === null) {
                return back()->with('error', 'Kode TOTP autentikasi ulang salah atau telah kedaluwarsa.');
            }

            $request->session()->put('admin_operational_mode', 'darurat');

            $this->auditService->record([
                'actor_id' => $user['id'],
                'actor_email' => $user['email'],
                'operational_mode' => 'darurat',
                'action' => 'switch_to_emergency_mode',
                'target_type' => 'system_mode',
                'target_id' => 'darurat',
                'details' => [
                    'from' => 'harian',
                    'to' => 'darurat',
                    'reason' => $reason,
                ],
                'ip_address' => $request->ip() ?? '127.0.0.1',
                'user_agent' => $request->userAgent() ?? 'Unknown',
            ]);

            return back()->with('success', 'Mode Darurat berhasil diaktifkan. Seluruh tindakan destruktif dicatat khusus.');
        }

        // Kembali ke Mode Harian
        $request->session()->put('admin_operational_mode', 'harian');

        $this->auditService->record([
            'actor_id' => $user['id'],
            'actor_email' => $user['email'],
            'operational_mode' => 'harian',
            'action' => 'switch_to_daily_mode',
            'target_type' => 'system_mode',
            'target_id' => 'harian',
            'details' => [
                'from' => 'darurat',
                'to' => 'harian',
                'reason' => (string) $request->input('reason', 'Operasi darurat selesai.'),
            ],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return back()->with('success', 'Sistem kembali ke Mode Harian normal.');
    }

    /**
     * Keluar dari Sesi Administratif.
     */
    public function logout(Request $request): RedirectResponse
    {
        $user = $request->attributes->get('admin_user');
        if ($user !== null) {
            $this->auditService->record([
                'actor_id' => $user['id'],
                'actor_email' => $user['email'],
                'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
                'action' => 'admin_logout',
                'target_type' => 'session',
                'target_id' => null,
                'details' => ['reason' => 'user_initiated_logout'],
                'ip_address' => $request->ip() ?? '127.0.0.1',
                'user_agent' => $request->userAgent() ?? 'Unknown',
            ]);
        }

        $rawToken = $request->cookie(AuthService::SESSION_COOKIE_NAME);
        $this->auth->revokeSessionByToken($rawToken);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $clearSessionCookie = $this->auth->makeCookie(AuthService::SESSION_COOKIE_NAME, '', 0);

        return redirect('/')
            ->withCookie($clearSessionCookie);
    }
}
