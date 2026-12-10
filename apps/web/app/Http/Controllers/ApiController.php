<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AdminAuditService;
use App\Services\AdminTrustedDevice;
use App\Services\Ai\AiGatewayService;
use App\Services\Ai\ContextBuilder;
use App\Services\AppealService;
use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\AutoBanService;
use App\Services\ChallengeScoringService;
use App\Services\ClassService;
use App\Services\ClassSummaryService;
use App\Services\CryptoService;
use App\Services\ExamIntegrityService;
use App\Services\ExplanationReviewService;
use App\Services\JelaskanService;
use App\Services\LearningPathService;
use App\Services\LecturerReportingService;
use App\Services\MaintenanceMode;
use App\Services\MetricsService;
use App\Services\ModulService;
use App\Services\RateLimitService;
use App\Services\SecurityLogService;
use App\Services\TaskProgressService;
use App\Services\ThreatIntelligenceService;
use App\Services\TrustProxyService;
use App\Support\AdminDoor;
use App\Support\AdminLoginPath;
use App\Support\AdminMfaSession;
use App\Support\AdminOwner;
use App\Support\DevAdminMock;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ApiController extends Controller
{
    private const OWNER_REJECTED = 'Akun ini ditolak.';

    public function __construct(
        private readonly AuthService $auth,
        private readonly ClassService $classes,
        private readonly ChallengeScoringService $challenges,
        private readonly CryptoService $crypto,
        private readonly RateLimitService $rateLimit,
        private readonly SecurityLogService $securityLog,
        private readonly AiGatewayService $aiGateway,
        private readonly TrustProxyService $trustProxy,
        private readonly AutoBanService $autoBan,
        private readonly AppealService $appeals,
        private readonly MetricsService $metrics,
        private readonly LecturerReportingService $reporting,
        private readonly ThreatIntelligenceService $threatIntel,
        private readonly TaskProgressService $tasks,
        private readonly ModulService $modul,
        private readonly JelaskanService $jelaskan,
        private readonly ExplanationReviewService $explanationReview,
        private readonly LearningPathService $learningPath,
        private readonly ClassSummaryService $classSummary,
        private readonly ExamIntegrityService $examIntegrity
    ) {}

    private function extractClientIp(Request $request): string
    {
        return $this->trustProxy->getVerifiedClientIp($request);
    }

    private function extractClientIpHash(Request $request): string
    {
        return $this->crypto->hashClientIp($this->extractClientIp($request));
    }

    private function getCorrelationId(Request $request): string
    {
        $header = $request->header('x-correlation-id');

        return $this->securityLog->ensureCorrelationId(is_string($header) ? $header : null);
    }

    /**
     * @param  array<string, list<string>>  $rules
     * @return array<string, mixed>
     */
    private function validated(Request $request, array $rules): array
    {
        return $request->validate($rules, [
            'prompt.required' => 'Pesan (prompt) wajib diisi.',
            'prompt.string' => 'Pesan (prompt) harus berupa teks.',
            'prompt.max' => 'Pesan (prompt) maksimal '.ContextBuilder::MAX_PROMPT_CHARS.' karakter.',
            'untrustedBilikContent.string' => 'Konten bilik yang ditempel harus berupa teks.',
            'untrustedBilikContent.max' => 'Konten bilik yang ditempel maksimal '.ContextBuilder::MAX_UNTRUSTED_CHARS.' karakter.',
            'level.required' => 'Tingkat petunjuk wajib diisi.',
            'level.integer' => 'Tingkat petunjuk harus berupa angka 1, 2, atau 3.',
            'level.in' => 'Tingkat petunjuk harus 1, 2, atau 3.',
            'flag.required' => 'Flag wajib diisi.',
            'flag.string' => 'Flag harus berupa teks.',
            'flag.max' => 'Flag maksimal 160 karakter.',
            'submission_type.in' => 'Jenis pengiriman harus patch atau line_explanation.',
            'target_file.required' => 'Berkas target wajib ditentukan.',
            'target_file.max' => 'Nama berkas target maksimal 255 karakter.',
            'vulnerable_line.integer' => 'Nomor baris rentan harus berupa angka.',
            'vulnerable_line.min' => 'Nomor baris rentan harus bernilai positif.',
            'explanation.max' => 'Penjelasan maksimal 2000 karakter.',
            'patch_diff.max' => 'Ukuran diff melebihi batas maksimal 10 KB.',
        ]);
    }

    private function jsonError(AppErrorException|\Throwable $err, string $correlationId, ?int $retryAfter = null): JsonResponse
    {
        if ($err instanceof ValidationException) {
            return response()->json([
                'ok' => false,
                'code' => 'INVALID_INPUT',
                'message' => (string) collect($err->errors())->flatten()->first(),
                'fields' => array_keys($err->errors()),
                'correlationId' => $correlationId,
            ], 422, ['x-correlation-id' => $correlationId]);
        }

        if (! ($err instanceof AppErrorException)) {
            // A query error message embeds its bindings, which can hold tickets or other secrets.
            // Log only the driver message, never the bound values.
            $logged = $err instanceof QueryException
                ? 'Query failed: '.($err->getPrevious()?->getMessage() ?? 'SQLSTATE '.$err->getCode())
                : $err->getMessage();
            Log::error('API Internal Error: '.$logged, ['trace' => $err->getTraceAsString()]);
        }
        $status = $err instanceof AppErrorException ? $err->statusCode : 500;
        $code = $err instanceof AppErrorException ? $err->errorCode : 'INTERNAL_ERROR';
        $message = $err instanceof AppErrorException
            ? $err->getMessage()
            : 'Terjadi kesalahan internal pada peladen. Silakan coba lagi.';

        $headers = ['x-correlation-id' => $correlationId];
        if ($retryAfter !== null) {
            $headers['Retry-After'] = (string) $retryAfter;
        }

        return response()->json([
            'ok' => false,
            'code' => $code,
            'message' => $message,
            'correlationId' => $correlationId,
        ], $status, $headers);
    }

    public function registerToken(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        $ipHash = $this->extractClientIpHash($request);

        try {
            $rl = $this->rateLimit->consumeRateLimit([
                'action' => 'register',
                'subjectKey' => $ipHash,
                'correlationId' => $correlationId,
                'ipHash' => $ipHash,
            ]);

            if (! $rl['allowed']) {
                return response()->json([
                    'ok' => false,
                    'code' => 'RATE_LIMIT_EXCEEDED',
                    'message' => $this->rateLimit->formatRateLimitErrorMessage('register', $rl['retryAfterSeconds']),
                    'correlationId' => $correlationId,
                ], 429, [
                    'x-correlation-id' => $correlationId,
                    'Retry-After' => (string) $rl['retryAfterSeconds'],
                ]);
            }

            $verified = $this->classes->validateJoinTokenForRegistration(
                $request->all(),
                $correlationId,
                $ipHash
            );

            $cookie = $this->auth->makeCookie(
                AuthService::PENDING_JOIN_COOKIE_NAME,
                (string) $verified['id'],
                600
            );

            return response()->json([
                'ok' => true,
                'verified' => $verified,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId])->withCookie($cookie);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function publicRegister(Request $request): Response
    {
        $correlationId = $this->getCorrelationId($request);
        $ipHash = $this->extractClientIpHash($request);

        $rl = $this->rateLimit->consumeRateLimit([
            'action' => 'register',
            'subjectKey' => $ipHash,
            'correlationId' => $correlationId,
            'ipHash' => $ipHash,
        ]);

        if (! $rl['allowed']) {
            return $this->jsonError(
                new AppErrorException(429, 'RATE_LIMIT_EXCEEDED', $this->rateLimit->formatRateLimitErrorMessage('register', $rl['retryAfterSeconds'])),
                $correlationId,
                $rl['retryAfterSeconds']
            );
        }

        try {
            $outcome = $this->auth->registerPublicAccount([
                'fullName' => (string) $request->input('fullName', ''),
                'email' => (string) $request->input('email', ''),
                'password' => (string) $request->input('password', ''),
                'profession' => (string) $request->input('profession', 'Umum'),
                'joinToken' => $request->input('joinToken') !== null ? (string) $request->input('joinToken') : null,
                'correlationId' => $correlationId,
                'ipHash' => $ipHash,
            ]);

            if (empty($outcome['ok'])) {
                return response()->json([
                    'ok' => false,
                    'code' => $outcome['code'] ?? 'REGISTER_FAILED',
                    'message' => $outcome['message'] ?? 'Gagal mendaftar akun.',
                    'correlationId' => $correlationId,
                ], $outcome['statusCode'] ?? 400, ['x-correlation-id' => $correlationId]);
            }

            // No session is issued here: the address must be verified first (K1 = B).
            return response()->json([
                'ok' => true,
                'requiresVerification' => true,
                'message' => $outcome['message'] ?? 'Kami mengirim tautan verifikasi ke email Anda.',
                'user' => $outcome['user'],
                'redirectTo' => $outcome['redirectTo'] ?? '/masuk?verifikasi=1',
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ipHash = $this->extractClientIpHash($request);
            $this->assertAppealRateLimit('email_verify', $ipHash, $ipHash, $correlationId);
            $token = trim((string) $request->input('token', ''));
            if ($token === '' || strlen($token) > 128) {
                throw new AppErrorException(400, 'VERIFICATION_TOKEN_INVALID', 'Tautan verifikasi tidak valid atau sudah kedaluwarsa.');
            }
            $this->auth->verifyEmailToken($token);

            return response()->json(['ok' => true, 'message' => 'Email terverifikasi.', 'correlationId' => $correlationId], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ipHash = $this->extractClientIpHash($request);
            $email = strtolower(trim((string) $request->input('email', '')));
            $this->assertAppealRateLimit('verification_resend', $ipHash, $ipHash, $correlationId);
            $this->assertAppealRateLimit('verification_resend_email', hash('sha256', $email), $ipHash, $correlationId);
            $this->auth->resendEmailVerification($email);

            // Same answer for every address: nothing about registered emails leaks.
            return response()->json([
                'ok' => true,
                'message' => 'Jika alamat itu terdaftar dan belum terverifikasi, tautan verifikasi baru telah dikirim.',
                'correlationId' => $correlationId,
            ], 202, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function joinClassByToken(Request $request): Response
    {
        $correlationId = $this->getCorrelationId($request);
        $ipHash = $this->extractClientIpHash($request);

        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return $this->jsonError(
                new AppErrorException(401, 'UNAUTHORIZED', 'Sesi tidak sah. Silakan masuk terlebih dahulu.'),
                $correlationId
            );
        }

        try {
            $joinToken = (string) $request->input('joinToken', '');
            $result = $this->classes->joinClassWithToken($ctx, $joinToken, $correlationId, $ipHash);

            return response()->json([
                'ok' => true,
                ...$result,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function updateProfile(Request $request): Response
    {
        $correlationId = $this->getCorrelationId($request);

        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return $this->jsonError(
                new AppErrorException(401, 'UNAUTHORIZED', 'Sesi tidak sah. Silakan masuk terlebih dahulu.'),
                $correlationId
            );
        }

        $userId = (string) $ctx['user']['id'];
        $fullName = trim((string) $request->input('fullName', ''));
        $profession = trim((string) $request->input('profession', ''));
        $researchConsent = $request->has('researchConsent') ? (bool) $request->input('researchConsent') : null;

        if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
            return $this->jsonError(
                new AppErrorException(400, 'INVALID_NAME', 'Nama lengkap wajib diisi antara 2 sampai 100 karakter.'),
                $correlationId
            );
        }

        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        $updates = [
            'full_name' => $fullName,
            'updated_at' => $nowStr,
        ];

        if ($profession !== '') {
            $updates['profession'] = $profession;
        }

        if ($researchConsent !== null) {
            $updates['research_consent'] = $researchConsent ? 1 : 0;
            $updates['research_consent_at'] = $nowStr;
        }

        DB::table('users')->where('id', $userId)->update($updates);

        return response()->json([
            'ok' => true,
            'message' => 'Profil berhasil diperbarui.',
            'user' => [
                'id' => $userId,
                'fullName' => $fullName,
                'profession' => $profession,
                'researchConsent' => $researchConsent,
            ],
            'correlationId' => $correlationId,
        ], 200, ['x-correlation-id' => $correlationId]);
    }

    public function googleStart(Request $request): Response
    {
        $correlationId = $this->getCorrelationId($request);
        $ipHash = $this->extractClientIpHash($request);

        $rl = $this->rateLimit->consumeRateLimit([
            'action' => 'login',
            'subjectKey' => $ipHash,
            'correlationId' => $correlationId,
            'ipHash' => $ipHash,
        ]);

        if (! $rl['allowed']) {
            return $this->jsonError(
                new AppErrorException(429, 'RATE_LIMIT_EXCEEDED', $this->rateLimit->formatRateLimitErrorMessage('login', $rl['retryAfterSeconds'])),
                $correlationId,
                $rl['retryAfterSeconds']
            );
        }

        $state = $this->crypto->generateRandomToken(24);
        $codeVerifier = $this->crypto->generateRandomToken(32);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        $clientId = (string) env('GOOGLE_CLIENT_ID', 'dev-google-client-id');
        $redirectUri = (string) env('GOOGLE_REDIRECT_URI', 'http://localhost:3000/api/auth/google/callback');

        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'scope' => 'openid email profile',
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]);

        $authUrl = "https://accounts.google.com/o/oauth2/v2/auth?{$query}";

        $door = AdminDoor::bind($request, $this->auth, $state);
        $response = redirect()->away($authUrl);
        if ($door !== null) {
            $response->withCookie($door);
        }

        return $response
            ->header('x-correlation-id', $correlationId)
            ->withCookie($this->auth->makeCookie(AuthService::OAUTH_STATE_COOKIE_NAME, $state, 600))
            ->withCookie($this->auth->makeCookie(AuthService::OAUTH_VERIFIER_COOKIE_NAME, $codeVerifier, 600));
    }

    public function googleCallback(Request $request): RedirectResponse
    {
        $correlationId = $this->getCorrelationId($request);
        $code = $request->query('code');
        $state = $request->query('state');
        $storedState = $request->cookie(AuthService::OAUTH_STATE_COOKIE_NAME);
        $codeVerifier = $request->cookie(AuthService::OAUTH_VERIFIER_COOKIE_NAME);

        if (! is_string($code) || ! is_string($state) || ! is_string($storedState) || ! is_string($codeVerifier) || $state !== $storedState) {
            return redirect('/masuk?error='.rawurlencode('Sesi otentikasi OAuth tidak valid atau telah kedaluwarsa.'));
        }

        $clientId = (string) env('GOOGLE_CLIENT_ID');
        $clientSecret = (string) env('GOOGLE_CLIENT_SECRET');
        $redirectUri = (string) env('GOOGLE_REDIRECT_URI', 'http://127.0.0.1:8001/auth/google/callback');

        try {
            $tokenRes = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'code' => $code,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
                'code_verifier' => $codeVerifier,
            ]);

            if ($tokenRes->failed()) {
                $err = $tokenRes->json('error_description') ?? $tokenRes->json('error') ?? 'Gagal pertukaran token Google.';

                return redirect('/masuk?error='.rawurlencode('Google OAuth gagal: '.$err));
            }

            $tokenData = $tokenRes->json();
            $accessToken = $tokenData['access_token'] ?? null;

            if (! is_string($accessToken)) {
                return redirect('/masuk?error='.rawurlencode('Token akses Google tidak valid.'));
            }

            $userInfoRes = Http::withToken($accessToken)->timeout(10)->get('https://openidconnect.googleapis.com/v1/userinfo');
            if ($userInfoRes->failed()) {
                return redirect('/masuk?error='.rawurlencode('Gagal mengambil profil akun dari Google.'));
            }

            $userInfo = $userInfoRes->json();
            $email = strtolower(trim((string) ($userInfo['email'] ?? '')));
            $fullName = trim((string) ($userInfo['name'] ?? '')) ?: explode('@', $email)[0];
            $googleSub = (string) ($userInfo['sub'] ?? '');

            if ($email === '' || $googleSub === '') {
                return redirect('/masuk?error='.rawurlencode('Data akun Google tidak lengkap (email tidak ditemukan).'));
            }

            // The owner signs in only from the secret page, and that page signs in nobody else.
            $fromAdminPage = AdminDoor::startedHere($request, $state);
            if (AdminOwner::isOwner($email) && ! $fromAdminPage) {
                return $this->rejectOwnerOnPublicSignIn();
            }
            if ($fromAdminPage && ! AdminOwner::isOwner($email)) {
                return redirect(AdminLoginPath::url('Akun ini bukan akun pemilik sistem.'));
            }

            if (app(MaintenanceMode::class)->isActive() && ! AdminOwner::isOwner($email)) {
                return redirect('/');
            }

            $ipHash = $this->extractClientIpHash($request);
            $pendingCookie = $request->cookie(AuthService::PENDING_JOIN_COOKIE_NAME);
            $pendingJoinTokenId = (is_string($pendingCookie) && trim($pendingCookie) !== '') ? trim($pendingCookie) : null;

            $outcome = $this->auth->authenticateWithGoogleIdentity([
                'email' => $email,
                'emailVerified' => ! empty($userInfo['email_verified']),
                'fullName' => $fullName,
                'googleSub' => $googleSub,
                'pendingJoinTokenId' => $pendingJoinTokenId,
                'correlationId' => $correlationId,
                'ipHash' => $ipHash,
            ]);

            if (empty($outcome['ok'])) {
                $targetPath = ($outcome['code'] ?? '') === 'TOKEN_REQUIRED' ? '/daftar' : '/masuk';

                return redirect($targetPath.'?error='.rawurlencode((string) $outcome['message']));
            }

            $redirectTo = '/';
            if (! empty($outcome['requiresBanding']) || ($outcome['user']['status'] ?? '') === 'suspended') {
                $redirectTo = '/banding';
            } elseif (! empty($outcome['requiresMfa']) || ($outcome['user']['role'] ?? '') === 'admin') {
                $redirectTo = AdminLoginPath::to('mfa');
            } elseif (! empty($outcome['requiresOnboarding']) || empty($outcome['user']['tosAcceptedAt'])) {
                $redirectTo = '/aturan-main';
            } elseif (($outcome['user']['role'] ?? '') === 'dosen') {
                $redirectTo = '/dosen';
            }

            $sessionCookie = $this->auth->makeCookie(
                AuthService::SESSION_COOKIE_NAME,
                (string) $outcome['sessionToken'],
                AuthService::SESSION_TTL_SECONDS
            );
            $clearPendingCookie = $this->auth->makeCookie(AuthService::PENDING_JOIN_COOKIE_NAME, '', 0);

            // A trusted browser goes straight in; every other one is asked for the code.
            $trusted = app(AdminTrustedDevice::class);
            if ($redirectTo === AdminLoginPath::to('mfa') && $trusted->isTrusted($request, (string) $outcome['user']['id'])) {
                $this->completeTrustedAdminSignIn($request, (string) $outcome['sessionToken'], $correlationId);
                $redirectTo = AdminLoginPath::to();
            }

            // Signed in and heading to a dashboard: the next page plays the short RetazCTF transition.
            if ($redirectTo === '/' || $redirectTo === '/dosen') {
                $request->session()->flash('retaz_masuk', true);
            }

            return redirect($redirectTo, 303)
                ->header('x-correlation-id', $correlationId)
                ->withCookie($sessionCookie)
                ->withCookie($clearPendingCookie);

        } catch (\Throwable $e) {
            // The exception text is logged, never shown: it can carry provider details.
            report($e);

            return redirect('/masuk?error='.rawurlencode('Terjadi kendala saat masuk dengan Google. Coba lagi beberapa saat. Kode: '.$this->getCorrelationId($request)));
        }
    }

    private function rejectOwnerOnPublicSignIn(): RedirectResponse
    {
        return redirect('/?masuk=1')->with('auth_error', self::OWNER_REJECTED);
    }

    private function completeTrustedAdminSignIn(Request $request, string $sessionToken, string $correlationId): void
    {
        $row = DB::table('sessions')->where('token_hash', app(CryptoService::class)->sha256Hex($sessionToken))->first();
        DB::table('sessions')->where('id', $row->id)->update(['mfa_verified' => 1]);
        AdminMfaSession::markVerified($request);

        app(AdminAuditService::class)->record([
            'actor_id' => (string) $row->user_id,
            'actor_email' => (string) AdminOwner::email(),
            'action' => 'admin_login_success',
            'target_type' => 'auth',
            'target_id' => (string) $row->user_id,
            'details' => ['method' => 'trusted_device'],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
            'correlation_id' => $correlationId,
        ]);
    }

    public function passwordLogin(Request $request): Response
    {
        $correlationId = $this->getCorrelationId($request);
        $ipHash = $this->extractClientIpHash($request);
        $isForm = ! str_contains((string) $request->header('content-type', ''), 'application/json');
        // $error is an AppErrorException: its message is written for the user, unlike a raw \Throwable.
        $fail = function (AppErrorException $error, ?int $retryAfter = null) use ($isForm, $correlationId): Response {
            if ($isForm) {
                return redirect('/masuk?error='.rawurlencode($error->getMessage()));
            }

            return $this->jsonError($error, $correlationId, $retryAfter);
        };

        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
            return $fail(new AppErrorException(400, 'INVALID_INPUT', 'Format alamat email tidak valid.'));
        }
        if (trim($password) === '') {
            return $fail(new AppErrorException(400, 'PASSWORD_REQUIRED', 'Kata sandi wajib diisi.'));
        }

        // Every attempt counts against the address and against the client address.
        foreach ([['password_login_ip', $ipHash], ['login_email', hash('sha256', $email)]] as [$action, $subject]) {
            $rl = $this->rateLimit->consumeRateLimit([
                'action' => $action,
                'subjectKey' => $subject,
                'correlationId' => $correlationId,
                'ipHash' => $ipHash,
            ]);
            if (! $rl['allowed']) {
                return $fail(
                    new AppErrorException(429, 'RATE_LIMIT_EXCEEDED', $this->rateLimit->formatRateLimitErrorMessage('login_email', $rl['retryAfterSeconds'])),
                    $rl['retryAfterSeconds']
                );
            }
        }

        $pendingCookie = $request->cookie(AuthService::PENDING_JOIN_COOKIE_NAME);
        $outcome = $this->auth->authenticateWithPassword([
            'email' => $email,
            'password' => $password,
            'pendingJoinTokenId' => is_string($pendingCookie) && trim($pendingCookie) !== '' ? trim($pendingCookie) : null,
            'correlationId' => $correlationId,
            'ipHash' => $ipHash,
        ]);

        if (empty($outcome['ok'])) {
            return $fail(new AppErrorException((int) $outcome['statusCode'], (string) $outcome['code'], (string) $outcome['message']));
        }

        $redirectTo = '/';
        if (! empty($outcome['requiresBanding']) || ($outcome['user']['status'] ?? '') === 'suspended') {
            $redirectTo = '/banding';
        } elseif (! empty($outcome['requiresOnboarding']) || empty($outcome['user']['tosAcceptedAt'])) {
            $redirectTo = '/aturan-main';
        } elseif (($outcome['user']['role'] ?? '') === 'dosen') {
            $redirectTo = '/dosen';
        }

        $cookie = $this->auth->makeCookie(
            AuthService::SESSION_COOKIE_NAME,
            (string) $outcome['sessionToken'],
            AuthService::SESSION_TTL_SECONDS
        );

        if ($isForm) {
            return redirect($redirectTo)->withCookie($cookie);
        }

        return response()->json([
            'ok' => true,
            'user' => $outcome['user'],
            'redirectTo' => $redirectTo,
            'correlationId' => $correlationId,
        ], 200, ['x-correlation-id' => $correlationId])->withCookie($cookie);
    }

    public function devCallback(Request $request): Response
    {
        $correlationId = $this->getCorrelationId($request);
        $ipHash = $this->extractClientIpHash($request);
        $allowDevMock = DevAdminMock::enabled($request);

        if (! $allowDevMock) {
            return $this->jsonError(
                new AppErrorException(403, 'DEV_MOCK_DISABLED', 'Jalur simulasi OAuth pengembangan tidak diaktifkan.'),
                $correlationId
            );
        }

        $contentType = (string) $request->header('content-type', '');
        $isFormSubmit = ! str_contains($contentType, 'application/json');

        $rl = $this->rateLimit->consumeRateLimit([
            'action' => 'login',
            'subjectKey' => $ipHash,
            'correlationId' => $correlationId,
            'ipHash' => $ipHash,
        ]);

        if (! $rl['allowed']) {
            $msg = $this->rateLimit->formatRateLimitErrorMessage('login', $rl['retryAfterSeconds']);
            if ($isFormSubmit) {
                return redirect('/masuk?error='.rawurlencode($msg));
            }

            return $this->jsonError(
                new AppErrorException(429, 'RATE_LIMIT_EXCEEDED', $msg),
                $correlationId,
                $rl['retryAfterSeconds']
            );
        }

        $email = trim((string) $request->input('email', ''));
        $fullName = trim((string) $request->input('fullName', ''));
        $joinTokenIdInput = $request->input('joinTokenId');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $msg = 'Format alamat email tidak valid.';
            if ($isFormSubmit) {
                return redirect('/masuk?error='.rawurlencode($msg));
            }

            return $this->jsonError(new AppErrorException(400, 'INVALID_INPUT', $msg), $correlationId);
        }

        if (AdminOwner::isOwner($email)) {
            return $isFormSubmit
                ? $this->rejectOwnerOnPublicSignIn()
                : $this->jsonError(new AppErrorException(403, 'ADMIN_ACCOUNT_REJECTED', self::OWNER_REJECTED), $correlationId);
        }

        $password = (string) $request->input('password', '');
        $userRow = DB::table('users')->where('email', strtolower($email))->first();
        if ($userRow !== null && ! empty($userRow->password_hash)) {
            // An account with a password always has to prove it: an empty password never skips the
            // check, and an address that was never verified cannot be taken over through this shortcut.
            if ($userRow->email_verified_at === null || $password === '' || ! password_verify($password, (string) $userRow->password_hash)) {
                $msg = 'Kata sandi salah. Silakan coba kembali.';
                if ($isFormSubmit) {
                    return redirect('/?masuk=1&error='.rawurlencode($msg));
                }

                return response()->json([
                    'ok' => false,
                    'code' => 'INVALID_PASSWORD',
                    'message' => $msg,
                    'correlationId' => $correlationId,
                ], 401, ['x-correlation-id' => $correlationId]);
            }
        }

        $pendingCookie = $request->cookie(AuthService::PENDING_JOIN_COOKIE_NAME);
        $pendingJoinTokenId = is_string($joinTokenIdInput) && trim($joinTokenIdInput) !== ''
            ? trim($joinTokenIdInput)
            : (is_string($pendingCookie) && trim($pendingCookie) !== '' ? trim($pendingCookie) : null);

        $outcome = $this->auth->authenticateWithGoogleIdentity([
            'email' => $email,
            'emailVerified' => true,
            'fullName' => $fullName !== '' ? $fullName : explode('@', $email)[0],
            'googleSub' => 'dev-sub-'.strtolower($email),
            'pendingJoinTokenId' => $pendingJoinTokenId,
            'correlationId' => $correlationId,
            'ipHash' => $ipHash,
        ]);

        if (empty($outcome['ok'])) {
            if ($isFormSubmit) {
                $targetPath = ($outcome['code'] ?? '') === 'TOKEN_REQUIRED' ? '/daftar' : '/masuk';

                return redirect($targetPath.'?error='.rawurlencode((string) $outcome['message']));
            }

            return response()->json([
                'ok' => false,
                'code' => $outcome['code'],
                'message' => $outcome['message'],
                'correlationId' => $correlationId,
            ], (int) $outcome['statusCode'], ['x-correlation-id' => $correlationId]);
        }

        $redirectTo = '/';
        if (! empty($outcome['requiresBanding']) || ($outcome['user']['status'] ?? '') === 'suspended') {
            $redirectTo = '/banding';
        } elseif (! empty($outcome['requiresMfa'])) {
            $redirectTo = '/masuk/mfa';
        } elseif (! empty($outcome['requiresOnboarding']) || empty($outcome['user']['tosAcceptedAt'])) {
            $redirectTo = '/aturan-main';
        } elseif (($outcome['user']['role'] ?? '') === 'dosen') {
            $redirectTo = '/dosen';
        } elseif (($outcome['user']['role'] ?? '') === 'admin') {
            $redirectTo = AdminLoginPath::to();
        }

        $sessionCookie = $this->auth->makeCookie(
            AuthService::SESSION_COOKIE_NAME,
            (string) $outcome['sessionToken'],
            AuthService::SESSION_TTL_SECONDS
        );
        $clearPendingCookie = $this->auth->makeCookie(AuthService::PENDING_JOIN_COOKIE_NAME, '', 0);

        if ($isFormSubmit) {
            return redirect($redirectTo, 303)
                ->header('x-correlation-id', $correlationId)
                ->withCookie($sessionCookie)
                ->withCookie($clearPendingCookie);
        }

        return response()->json([
            'ok' => true,
            'redirectTo' => $redirectTo,
            'user' => $outcome['user'],
            'correlationId' => $correlationId,
        ], 200, ['x-correlation-id' => $correlationId])
            ->withCookie($sessionCookie)
            ->withCookie($clearPendingCookie);
    }

    public function logout(Request $request): RedirectResponse
    {
        $rawToken = $request->cookie(AuthService::SESSION_COOKIE_NAME);
        if (is_string($rawToken)) {
            $this->auth->revokeSessionByToken($rawToken);
        }

        return redirect('/', 303)
            ->withCookie($this->auth->makeCookie(AuthService::SESSION_COOKIE_NAME, '', 0));
    }

    public function verifyMfa(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        $ipHash = $this->extractClientIpHash($request);

        try {
            $ctx = $this->auth->getSessionFromRequest($request);
            if ($ctx === null) {
                return $this->jsonError(
                    new AppErrorException(401, 'UNAUTHENTICATED', 'Sesi Anda telah berakhir. Silakan masuk kembali.'),
                    $correlationId
                );
            }

            $limit = $this->rateLimit->consumeForSessionAndIp(
                'admin_mfa',
                (string) ($ctx['sessionId'] ?? ''),
                $ipHash,
                $correlationId,
                (string) ($ctx['user']['id'] ?? '')
            );
            if (! $limit['allowed']) {
                return $this->jsonError(
                    new AppErrorException(429, 'RATE_LIMIT_EXCEEDED', $this->rateLimit->formatRateLimitErrorMessage('admin_mfa', $limit['retryAfterSeconds'])),
                    $correlationId,
                    $limit['retryAfterSeconds']
                );
            }

            $verified = $this->auth->verifyAdminMfaForSession(
                $ctx,
                $request->all(),
                $correlationId,
                $ipHash
            );

            if (! $verified) {
                return response()->json([
                    'ok' => false,
                    'code' => 'INVALID_TOTP',
                    'message' => 'Kode autentikator tidak sesuai. Periksa aplikasi TOTP Anda dan coba kembali.',
                    'correlationId' => $correlationId,
                ], 403, ['x-correlation-id' => $correlationId]);
            }

            $redirectTo = $ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null
                ? '/aturan-main'
                : (($ctx['user']['role'] ?? '') === 'admin' ? AdminLoginPath::to() : '/beranda');

            return response()->json([
                'ok' => true,
                'redirectTo' => $redirectTo,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function saveConsent(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);

        try {
            $ctx = $this->auth->getSessionFromRequest($request);
            $verifiedCtx = $this->auth->requireRole(
                $ctx,
                ['mahasiswa', 'dosen', 'asisten', 'admin'],
                false
            );

            $updatedUser = $this->auth->saveOnboardingConsent(
                $verifiedCtx,
                $request->all(),
                $correlationId
            );

            $redirectTo = $updatedUser['role'] === 'dosen' ? '/dosen' : '/';

            return response()->json([
                'ok' => true,
                'user' => $updatedUser,
                'redirectTo' => $redirectTo,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function listClasses(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->getSessionFromRequest($request);
            $classesList = $this->classes->getLecturerDashboardData($ctx);

            return response()->json([
                'ok' => true,
                'classes' => $classesList,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function createClass(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->getSessionFromRequest($request);
            $created = $this->classes->createClassForLecturer($ctx, $request->all(), $correlationId);

            return response()->json([
                'ok' => true,
                'class' => $created,
                'correlationId' => $correlationId,
            ], 201, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function createToken(Request $request, string $classId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        $ipHash = $this->extractClientIpHash($request);
        try {
            $ctx = $this->auth->getSessionFromRequest($request);
            $payload = array_merge($request->all(), ['classId' => $classId]);
            $created = $this->classes->createJoinTokenForClass($ctx, $payload, $correlationId, $ipHash);

            return response()->json([
                'ok' => true,
                'rawToken' => $created['rawToken'],
                'token' => $created['token'],
                'correlationId' => $correlationId,
            ], 201, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function revokeToken(Request $request, string $classId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->getSessionFromRequest($request);
            $tokenId = trim((string) $request->query('tokenId', ''));
            if ($tokenId === '') {
                return response()->json([
                    'ok' => false,
                    'code' => 'MISSING_TOKEN_ID',
                    'message' => 'Parameter tokenId wajib disertakan.',
                    'correlationId' => $correlationId,
                ], 400, ['x-correlation-id' => $correlationId]);
            }

            $this->classes->revokeJoinTokenForClass($ctx, $classId, $tokenId, $correlationId);

            return response()->json([
                'ok' => true,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function studentOverview(Request $request, string $userId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        $ipHash = $this->extractClientIpHash($request);
        try {
            $ctx = $this->auth->getSessionFromRequest($request);
            $overview = $this->classes->getStudentOverviewForUser($ctx, $userId, $correlationId, $ipHash);

            return response()->json([
                'ok' => true,
                'overview' => $overview,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function listChallenges(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $items = $this->challenges->listPublishedChallengesForUser((string) $ctx['user']['id']);

            return response()->json([
                'ok' => true,
                'challenges' => $items,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function getChallenge(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $detail = $this->challenges->getChallengeDetailForUser((string) $ctx['user']['id'], $challengeId);

            return response()->json([
                'ok' => true,
                'challenge' => $detail,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function spawnChallengeInstance(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $input = $request->validate(['kotak' => ['sometimes', 'boolean']]);
            $instance = $this->challenges->spawnInstance($ctx, $challengeId, $correlationId, (bool) ($input['kotak'] ?? false));

            return response()->json([
                'ok' => true,
                'instance' => $instance,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function extendChallengeInstance(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $result = $this->challenges->extendInstance($ctx, $challengeId, $correlationId);

            return response()->json([
                'ok' => true,
                ...$result,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function resetChallengeInstance(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $result = $this->challenges->killInstance($ctx, $challengeId, 'user_requested', $correlationId);

            return response()->json([
                'ok' => true,
                ...$result,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function statusChallengeInstance(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $result = $this->challenges->getInstanceStatus($ctx, $challengeId, $correlationId);

            return response()->json([
                'ok' => true,
                ...$result,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function unlockChallengeHint(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $level = (int) $this->validated($request, ['level' => ['required', 'integer', 'in:1,2,3']])['level'];
            $unlocked = $this->challenges->unlockHint($ctx, $challengeId, $level, $correlationId);

            return response()->json([
                'ok' => true,
                'hint' => $unlocked,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function listChallengeTasks(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $result = $this->tasks->listTasks($ctx, $challengeId, $correlationId);

            return response()->json(array_merge($result, ['correlationId' => $correlationId]), 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function unlockTaskHint(Request $request, string $challengeId, string $taskId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $level = (int) $this->validated($request, ['level' => ['required', 'integer', 'in:1,2,3']])['level'];
            $hint = $this->tasks->unlockHint($ctx, $challengeId, $taskId, $level, $correlationId);

            return response()->json(['ok' => true, 'hint' => $hint, 'correlationId' => $correlationId], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function answerTask(Request $request, string $challengeId, string $taskId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        $ipHash = $this->crypto->hashClientIp($this->extractClientIp($request));
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $answer = (string) $this->validated($request, ['answer' => ['required', 'string', 'max:160']])['answer'];
            $outcome = $this->tasks->answer($ctx, $challengeId, $taskId, $answer, $ipHash, $correlationId);

            $headers = ['x-correlation-id' => $correlationId];
            if (isset($outcome['retryAfterSeconds'])) {
                $headers['Retry-After'] = (string) $outcome['retryAfterSeconds'];
            }

            return response()->json(array_merge($outcome, ['correlationId' => $correlationId]), (int) $outcome['statusCode'], $headers);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function saveExplanation(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        $ipHash = $this->crypto->hashClientIp($this->extractClientIp($request));
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $text = (string) $this->validated($request, ['explanation' => ['required', 'string', 'max:2000']])['explanation'];
            $outcome = $this->jelaskan->save((string) $ctx['user']['id'], $challengeId, $text, $ipHash, $correlationId);

            $headers = ['x-correlation-id' => $correlationId];
            if (isset($outcome['retryAfterSeconds'])) {
                $headers['Retry-After'] = (string) $outcome['retryAfterSeconds'];
            }

            return response()->json(array_merge($outcome, ['correlationId' => $correlationId]), (int) $outcome['statusCode'], $headers);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function suggestExplanation(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $input = $this->validated($request, ['version' => ['nullable', 'integer', 'min:1', 'max:'.JelaskanService::MAX_VERSIONS]]);
            $userId = (string) $ctx['user']['id'];

            $explanation = $this->jelaskan->findOwned($userId, $challengeId, isset($input['version']) ? (int) $input['version'] : null);
            if ($explanation === null) {
                throw new AppErrorException(404, 'EXPLANATION_NOT_FOUND', 'Penjelasan belum ada. Simpan penjelasan Anda lebih dulu.');
            }

            $result = $this->aiGateway->evaluateExplanation($userId, $challengeId, $explanation, $correlationId);

            return response()->json(array_merge($result, ['correlationId' => $correlationId]), 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function explainPatchFailure(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole($this->auth->getSessionFromRequest($request), ['mahasiswa', 'dosen', 'asisten', 'admin']);
            $result = $this->aiGateway->explainPatchFailure((string) $ctx['user']['id'], $challengeId, $correlationId);

            return response()->json(array_merge($result, ['correlationId' => $correlationId]), 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function recommendationClick(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole($this->auth->getSessionFromRequest($request), ['mahasiswa', 'dosen', 'asisten', 'admin']);
            $input = $this->validated($request, [
                'challengeId' => ['required', 'string', 'max:64'],
                'method' => ['required', 'string', 'in:aturan,elo'],
            ]);
            $this->learningPath->logClicked((string) $ctx['user']['id'], (string) $input['challengeId'], (string) $input['method'], $correlationId);

            return response()->json(['ok' => true, 'correlationId' => $correlationId], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function finishModulAnimation(Request $request, string $challengeId, string $stage): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $input = $this->validated($request, [
                'steps' => ['required', 'integer', 'min:1', 'max:50'],
                'durationSeconds' => ['required', 'integer', 'min:0', 'max:3600'],
            ]);
            $result = $this->modul->finishAnimation(
                (string) $ctx['user']['id'],
                $challengeId,
                (int) $input['steps'],
                (int) $input['durationSeconds'],
                $correlationId,
                $stage
            );

            return response()->json(array_merge($result, ['correlationId' => $correlationId]), 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function submitChallengeFlag(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        $clientIp = $this->extractClientIp($request);
        $ipHash = $this->crypto->hashClientIp($clientIp);

        // Apply tarpit delay if IP is experiencing progressive throttle
        $tarpitMs = $this->autoBan->getTarpitDelayMs($clientIp, 'flag_submission');
        if ($tarpitMs > 0) {
            usleep($tarpitMs * 1000);
        }

        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $flag = (string) $this->validated($request, ['flag' => ['required', 'string', 'max:160']])['flag'];
            $outcome = $this->challenges->submitFlag($ctx, $challengeId, $flag, $ipHash, $correlationId);

            if (($outcome['verdict'] ?? '') === 'foreign_flag') {
                $this->autoBan->recordFailedAttempt(
                    'foreign_flag',
                    (string) $ctx['user']['id'],
                    $clientIp,
                    $correlationId,
                    ['challenge_id' => $challengeId]
                );
            }

            $headers = ['x-correlation-id' => $correlationId];
            if (isset($outcome['retryAfterSeconds'])) {
                $headers['Retry-After'] = (string) $outcome['retryAfterSeconds'];
            }

            return response()->json(
                array_merge($outcome, ['correlationId' => $correlationId]),
                (int) $outcome['statusCode'],
                $headers
            );
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function getAnalysisFiles(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $result = $this->challenges->getAnalysisFiles($ctx, $challengeId, $correlationId);

            return response()->json(
                array_merge($result, ['correlationId' => $correlationId]),
                200,
                ['x-correlation-id' => $correlationId]
            );
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function submitCodeAnalysis(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $submission = $this->validated($request, [
                'submission_type' => ['nullable', 'string', 'in:patch,line_explanation'],
                'target_file' => ['required', 'string', 'max:255'],
                'vulnerable_line' => ['nullable', 'integer', 'min:1'],
                'explanation' => ['nullable', 'string', 'max:2000'],
                'patch_diff' => ['nullable', 'string', 'max:10240'],
            ]);

            $outcome = $this->challenges->submitCodeAnalysis($ctx, $challengeId, $submission, $correlationId);
            $statusCode = isset($outcome['statusCode']) ? (int) $outcome['statusCode'] : ($outcome['ok'] ? 200 : 400);
            $headers = ['x-correlation-id' => $correlationId];
            if (isset($outcome['retryAfterSeconds'])) {
                $headers['Retry-After'] = (string) $outcome['retryAfterSeconds'];
            }

            return response()->json(
                array_merge($outcome, ['correlationId' => $correlationId]),
                $statusCode,
                $headers
            );
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function getChallengeChatMessages(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $userId = (string) $ctx['user']['id'];
            $messages = $this->aiGateway->getConversationMessages($userId, $challengeId, 'tantangan');

            return response()->json([
                'ok' => true,
                'messages' => $messages,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function sendChallengeChatMessage(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $input = $this->validated($request, ['prompt' => ['required', 'string', 'max:'.ContextBuilder::MAX_PROMPT_CHARS], 'untrustedBilikContent' => ['nullable', 'string', 'max:'.ContextBuilder::MAX_UNTRUSTED_CHARS]]);
            $prompt = (string) $input['prompt'];
            $untrusted = $input['untrustedBilikContent'] ?? null;

            $result = $this->aiGateway->sendMessage($ctx, [
                'prompt' => $prompt,
                'challengeId' => $challengeId,
                'mode' => 'tantangan',
                'untrustedBilikContent' => is_string($untrusted) ? $untrusted : null,
            ], $correlationId);

            return response()->json(
                array_merge($result, ['correlationId' => $correlationId]),
                200,
                ['x-correlation-id' => $correlationId]
            );
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function requestHintGuidance(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $level = (int) $this->validated($request, ['level' => ['required', 'integer', 'in:1,2,3']])['level'];

            $result = $this->aiGateway->requestHintGuidance($ctx, $challengeId, $level, $correlationId);

            return response()->json(
                array_merge($result, ['correlationId' => $correlationId]),
                200,
                ['x-correlation-id' => $correlationId]
            );
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function getRuangTanyaChatMessages(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $userId = (string) $ctx['user']['id'];
            $messages = $this->aiGateway->getConversationMessages($userId, null, 'ruang_tanya');

            return response()->json([
                'ok' => true,
                'messages' => $messages,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function sendRuangTanyaChatMessage(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $input = $this->validated($request, ['prompt' => ['required', 'string', 'max:'.ContextBuilder::MAX_PROMPT_CHARS], 'untrustedBilikContent' => ['nullable', 'string', 'max:'.ContextBuilder::MAX_UNTRUSTED_CHARS]]);
            $prompt = (string) $input['prompt'];
            $untrusted = $input['untrustedBilikContent'] ?? null;

            $result = $this->aiGateway->sendMessage($ctx, [
                'prompt' => $prompt,
                'challengeId' => null,
                'mode' => 'ruang_tanya',
                'untrustedBilikContent' => is_string($untrusted) ? $untrusted : null,
            ], $correlationId);

            return response()->json(
                array_merge($result, ['correlationId' => $correlationId]),
                200,
                ['x-correlation-id' => $correlationId]
            );
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function classProgress(Request $request, string $classId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['dosen', 'asisten', 'admin']
            );
            $overview = $this->reporting->getClassOverview($classId, (string) $ctx['user']['id'], (string) $ctx['user']['role']);

            return response()->json([
                'ok' => true,
                ...$overview,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    /**
     * One proxy signal from a student's browser during a class-token (exam) challenge. Anything else is refused,
     * so behaviour is never collected outside an exam.
     */
    public function integrityEvent(Request $request, string $challengeId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole($this->auth->getSessionFromRequest($request), ['mahasiswa']);
            $userId = (string) $ctx['user']['id'];

            if (! \Illuminate\Support\Facades\DB::table('challenges')->where('id', $challengeId)->exists()) {
                throw new AppErrorException(404, 'CHALLENGE_NOT_FOUND', 'Tantangan tidak ditemukan.');
            }
            if (! $this->examIntegrity->isExam($challengeId)) {
                throw new AppErrorException(409, 'NOT_EXAM_MODE', 'Tantangan ini bukan mode ujian, jadi tidak ada data perilaku yang dicatat.');
            }
            if (! $this->examIntegrity->studentInExam($userId, $challengeId)) {
                throw new AppErrorException(403, 'NOT_IN_EXAM_CLASS', 'Anda tidak terdaftar pada kelas yang mengerjakan tantangan ini.');
            }

            $data = $this->validated($request, [
                'kind' => ['required', 'string', 'in:'.implode(',', ExamIntegrityService::KINDS)],
                'durationMs' => ['nullable', 'integer', 'min:0', 'max:86400000'],
                'target' => ['nullable', 'string', 'in:soal'],
            ]);
            if ($data['kind'] === 'fullscreen_exit' && ! $this->examIntegrity->requiresFullscreen($challengeId)) {
                throw new AppErrorException(422, 'FULLSCREEN_NOT_REQUIRED', 'Tantangan ini tidak mewajibkan layar penuh.');
            }

            $recorded = $this->examIntegrity->record(
                $userId,
                $challengeId,
                (string) $data['kind'],
                isset($data['durationMs']) ? (int) $data['durationMs'] : null,
                $data['kind'] === 'copy_task' ? ['target' => (string) ($data['target'] ?? 'soal')] : null
            );

            return response()->json(['ok' => true, 'recorded' => $recorded, 'correlationId' => $correlationId], 202, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    /** Raw exam signals of one class, for the class lecturer. No verdicts. */
    public function classExamIntegrity(Request $request, string $classId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole($this->auth->getSessionFromRequest($request), ['dosen', 'asisten', 'admin']);
            $role = (string) $ctx['user']['role'];
            $this->reporting->verifyClassAccess($classId, (string) $ctx['user']['id'], $role);

            return response()->json([
                'ok' => true,
                'note' => 'Data mentah untuk ditinjau dosen, bukan vonis.',
                'challenges' => $this->examIntegrity->summaryForClass($classId, $role === 'asisten'),
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function classIntegritySignals(Request $request, string $classId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['dosen', 'asisten', 'admin']
            );
            $signals = $this->reporting->getIntegrityReviewSignals($classId, (string) $ctx['user']['id'], (string) $ctx['user']['role']);

            return response()->json([
                'ok' => true,
                'signals' => $signals,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function classExplanations(Request $request, string $classId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole($this->auth->getSessionFromRequest($request), ['dosen', 'asisten', 'admin']);
            $items = $this->explanationReview->listForClass($classId, (string) $ctx['user']['id'], (string) $ctx['user']['role'], $correlationId);

            return response()->json(['ok' => true, 'items' => $items, 'correlationId' => $correlationId], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function classExplanationKappa(Request $request, string $classId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole($this->auth->getSessionFromRequest($request), ['dosen', 'asisten', 'admin']);
            $result = $this->explanationReview->kappaForClass($classId, (string) $ctx['user']['id'], (string) $ctx['user']['role']);

            return response()->json(array_merge($result, ['correlationId' => $correlationId]), 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function decideExplanation(Request $request, string $evaluationId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole($this->auth->getSessionFromRequest($request), ['dosen', 'admin']);
            $input = $this->validated($request, [
                'konsep' => ['required', 'integer', 'between:0,2'],
                'dampak' => ['required', 'integer', 'between:0,2'],
                'mitigasi' => ['required', 'integer', 'between:0,2'],
            ]);
            $this->explanationReview->decide($evaluationId, [
                'konsep' => (int) $input['konsep'], 'dampak' => (int) $input['dampak'], 'mitigasi' => (int) $input['mitigasi'],
            ], (string) $ctx['user']['id'], (string) $ctx['user']['role'], $correlationId);

            return response()->json(['ok' => true, 'correlationId' => $correlationId], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function classSummaryShow(Request $request, string $classId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole($this->auth->getSessionFromRequest($request), ['dosen', 'admin']);
            $data = $this->classSummary->latest($classId, (string) $ctx['user']['id'], (string) $ctx['user']['role']);

            return response()->json(['ok' => true] + $data + ['correlationId' => $correlationId], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function classSummaryCreate(Request $request, string $classId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole($this->auth->getSessionFromRequest($request), ['dosen', 'admin']);
            $data = $this->classSummary->generate($classId, (string) $ctx['user']['id'], (string) $ctx['user']['role'], $correlationId);

            return response()->json($data + ['correlationId' => $correlationId], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function decideFeedbackDraft(Request $request, string $draftId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole($this->auth->getSessionFromRequest($request), ['dosen', 'admin']);
            $input = $this->validated($request, ['keputusan' => ['required', 'string', 'in:setuju,tolak']]);
            $this->classSummary->decideDraft($draftId, (string) $input['keputusan'], (string) $ctx['user']['id'], (string) $ctx['user']['role'], $correlationId);

            return response()->json(['ok' => true, 'correlationId' => $correlationId], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function toggleLeaderboard(Request $request, string $classId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['dosen', 'admin']
            );
            $enabled = $this->reporting->toggleLeaderboard($classId, (string) $ctx['user']['id']);

            return response()->json([
                'ok' => true,
                'leaderboardEnabled' => $enabled,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function exportResearchData(Request $request, string $classId): Response
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['dosen', 'admin']
            );
            $csv = $this->reporting->exportResearchCsv($classId, (string) $ctx['user']['id'], (string) $ctx['user']['role']);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => sprintf('attachment; filename="kancil-riset-%s.csv"', $classId),
                'x-correlation-id' => $correlationId,
            ]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function exportGrades(Request $request, string $classId): Response
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole($this->auth->getSessionFromRequest($request), ['dosen']);
            $csv = $this->reporting->exportGradesCsv($classId, (string) $ctx['user']['id'], $correlationId);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => sprintf('attachment; filename="retazctf-nilai-%s.csv"', $classId),
                'Cache-Control' => 'no-store',
                'x-correlation-id' => $correlationId,
            ]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function classLeaderboardData(Request $request, string $classId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            // A session is required; the service then checks the relation to this class.
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );
            $data = $this->reporting->getClassLeaderboard($classId, (string) $ctx['user']['id'], (string) $ctx['user']['role']);

            return response()->json([
                'ok' => true,
                ...$data,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    private function assertAppealRateLimit(string $action, string $subjectKey, string $ipHash, string $correlationId): void
    {
        $rl = $this->rateLimit->consumeRateLimit([
            'action' => $action,
            'subjectKey' => $subjectKey,
            'correlationId' => $correlationId,
            'ipHash' => $ipHash,
        ]);
        if (! $rl['allowed']) {
            throw new AppErrorException(429, 'RATE_LIMIT_EXCEEDED', $this->rateLimit->formatRateLimitErrorMessage($action, $rl['retryAfterSeconds']));
        }
    }

    public function submitAppeal(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->getSessionFromRequest($request);
            $reason = (string) $request->input('reason', '');

            if ($ctx !== null) {
                // Signed-in (possibly suspended) account: appeal for itself.
                $appeal = $this->appeals->submitAppeal((string) $ctx['user']['id'], $reason, $correlationId);
            } else {
                $ipHash = $this->extractClientIpHash($request);
                $token = trim((string) $request->input('token', ''));
                $email = trim((string) $request->input('email', ''));

                if ($token !== '') {
                    $this->assertAppealRateLimit('appeal_token', $ipHash, $ipHash, $correlationId);
                    $appeal = $this->appeals->submitAppealWithToken($token, $reason, $correlationId);
                } elseif ($email !== '') {
                    // Same answer for every address: nothing about registered emails leaks.
                    $this->assertAppealRateLimit('appeal_request', $ipHash, $ipHash, $correlationId);
                    $this->assertAppealRateLimit('appeal_request_email', hash('sha256', strtolower($email)), $ipHash, $correlationId);
                    $this->appeals->requestAppealLink($email, $correlationId);

                    return response()->json([
                        'ok' => true,
                        'message' => 'Jika alamat email itu terdaftar dengan akun yang ditangguhkan, tautan banding telah dikirim.',
                        'correlationId' => $correlationId,
                    ], 202, ['x-correlation-id' => $correlationId]);
                } else {
                    throw new AppErrorException(401, 'UNAUTHENTICATED', 'Masuk atau gunakan tautan banding yang dikirim ke email Anda.');
                }
            }

            return response()->json([
                'ok' => true,
                'appeal' => $appeal,
                'correlationId' => $correlationId,
            ], 201, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function listAppeals(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['dosen', 'asisten', 'admin']
            );
            $role = (string) $ctx['user']['role'];
            $classId = $request->query('classId');
            $status = $request->query('status');
            $maskPii = ($role === 'asisten');

            $list = $this->appeals->listAppeals(
                is_string($classId) ? $classId : null,
                is_string($status) ? $status : null,
                $maskPii
            );

            return response()->json([
                'ok' => true,
                'appeals' => $list,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function reviewAppeal(Request $request, string $appealId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['dosen', 'admin']
            );
            $decision = (string) $request->input('decision', '');
            $notes = $request->input('resolutionNotes');

            $result = $this->appeals->reviewAppeal(
                $appealId,
                (string) $ctx['user']['id'],
                $decision,
                is_string($notes) ? $notes : null,
                $correlationId
            );

            return response()->json([
                'ok' => true,
                ...$result,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function socSummary(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['admin']
            );
            $clientIp = $this->extractClientIp($request);
            if (! $this->trustProxy->isIpAllowlisted($clientIp)) {
                $this->securityLog->recordSecurityEvent([
                    'correlationId' => $correlationId,
                    'eventType' => 'soc_access_denied_ip',
                    'source' => 'soc',
                    'severity' => 'high',
                    'userId' => (string) $ctx['user']['id'],
                    'metadata' => ['client_ip' => $clientIp],
                ]);
                throw new AppErrorException(403, 'SOC_IP_FORBIDDEN', 'Akses ke dashboard SOC dibatasi pada IP administrator yang diizinkan.');
            }

            $summary = $this->metrics->getSocSummary();

            return response()->json([
                'ok' => true,
                ...$summary,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function submitPlacementQuiz(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->requireRole(
                $this->auth->getSessionFromRequest($request),
                ['mahasiswa', 'dosen', 'asisten', 'admin']
            );

            $userId = (string) $ctx['user']['id'];
            $answers = (array) $request->input('answers', []);

            $key = [
                'q1' => 'A', // GET
                'q2' => 'A', // 404 Not Found
                'q3' => 'A', // SQLi Concatenation
                'q4' => 'A', // htmlspecialchars
                'q5' => 'A', // MD5 Weakness
            ];

            $score = 0;
            foreach ($key as $q => $correct) {
                if (isset($answers[$q]) && strtoupper((string) $answers[$q]) === $correct) {
                    $score++;
                }
            }

            $isAdvanced = $score >= 4;
            $skillLevel = $isAdvanced ? 'Dasar' : 'Pemula';
            $redirectTo = $isAdvanced ? '/tantangan' : '/tantangan/00-pengenalan-http';
            $explanation = $isAdvanced
                ? "Selamat! Anda menguasai konsep dasar keamanan web dengan baik ({$score}/5). Anda ditempatkan pada Tingkat Dasar dan dapat langsung mengerjakan tantangan di katalog, atau mempelajari Tingkat 0 sebagai penyegaran."
                : "Hasil quiz menunjukkan Anda akan sangat terbantu dengan memulai dari Tingkat 0: Pengenalan ({$score}/5). Anda akan dipandu memahami alur kerja laboratorium ".config('identitas.nama').'.';

            $buttonText = $isAdvanced ? 'Buka Katalog Tantangan' : 'Mulai Tantangan 0 (Pengenalan)';

            DB::table('users')->where('id', $userId)->update([
                'skill_level' => $skillLevel,
                'updated_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
            ]);

            return response()->json([
                'ok' => true,
                'score' => $score,
                'total' => count($key),
                'skillLevel' => $skillLevel,
                'explanation' => $explanation,
                'redirectTo' => $redirectTo,
                'buttonText' => $buttonText,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }

    public function threatIntelligence(Request $request): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            // Public and read-only: it only serves the cache. Refreshing the feed (an outbound fetch)
            // is done by the scheduled `kancil:refresh-threat-intel` command, never by a visitor.
            $items = $this->threatIntel->getRecentThreatAdvisories();

            return response()->json([
                'ok' => true,
                'items' => $items,
                'updated_at' => CarbonImmutable::now('UTC')->toIso8601String(),
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
        } catch (\Throwable $e) {
            return $this->jsonError($e, $correlationId);
        }
    }
}
