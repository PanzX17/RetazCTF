<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Ai\AiGatewayService;
use App\Services\Ai\AiQuotaService;
use App\Services\AppealService;
use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\ChallengeScoringService;
use App\Services\ClassService;
use App\Services\CryptoService;
use App\Services\DashboardSummaryService;
use App\Services\LandingPartnerService;
use App\Services\LearningPathService;
use App\Services\LecturerReportingService;
use App\Services\MetricsService;
use App\Services\ModulProgressService;
use App\Services\ThreatIntelligenceService;
use App\Services\TrustProxyService;
use App\Support\AdminLoginPath;
use App\Support\DevAdminMock;
use App\Support\PublicChallengeCard;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PageController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly ClassService $classes,
        private readonly ChallengeScoringService $challenges,
        private readonly AiGatewayService $aiGateway,
        private readonly AiQuotaService $quotaService,
        private readonly TrustProxyService $trustProxy,
        private readonly AppealService $appeals,
        private readonly MetricsService $metrics,
        private readonly LecturerReportingService $reporting,
        private readonly ThreatIntelligenceService $threatIntel,
        private readonly CryptoService $crypto,
        private readonly ModulProgressService $modulProgress,
        private readonly LearningPathService $learningPath,
        private readonly LandingPartnerService $partners,
        private readonly DashboardSummaryService $dashboardSummary
    ) {}

    public function root(Request $request): RedirectResponse|View
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return view('landing', [
                'tantangan' => PublicChallengeCard::fromDescriptors($this->challenges->listAllDescriptors()),
                'partners' => $this->partners->getActivePartners(),
                'partnerSection' => $this->partners->getSectionSettings(),
            ]);
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['role'] === 'admin' && empty($ctx['mfaVerified'])) {
            return redirect('/masuk/mfa');
        }
        if ($ctx['user']['role'] === 'admin') {
            // The admin sidebar links here ("Ke Beranda Platform"). Show the public landing instead of
            // bouncing back to /admin, with a way back to the dashboard in the navbar. Checked before
            // the student onboarding: Aturan Main is the students' consent, not the owner admin's.
            return view('landing', [
                'tantangan' => PublicChallengeCard::fromDescriptors($this->challenges->listAllDescriptors()),
                'partners' => $this->partners->getActivePartners(),
                'partnerSection' => $this->partners->getSectionSettings(),
                'sesiAdmin' => true,
            ]);
        }

        if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
            return redirect('/aturan-main');
        }
        if ($ctx['user']['role'] === 'dosen') {
            return redirect('/dosen');
        }

        $userId = (string) $ctx['user']['id'];
        $challengesList = $this->challenges->listPublishedChallengesForUser($userId);
        $activeInstance = DB::table('lab_instances')
            ->where('user_id', $userId)
            ->where('state', 'running')
            ->where('expires_at', '>', now()->utc())
            ->orderByDesc('created_at')
            ->first();

        $overview = $this->classes->getStudentOverviewForUser($ctx, $userId, (string) $ctx['correlationId']);

        $recommendation = null;
        if ($ctx['user']['role'] === 'mahasiswa') {
            try {
                $recommendation = $this->learningPath->recommendFor($userId);
                if ($recommendation !== null) {
                    $this->learningPath->logShown($userId, $recommendation, (string) $ctx['correlationId']);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $activeTitle = null;
        if ($activeInstance !== null) {
            foreach ($challengesList as $item) {
                if (($item['id'] ?? null) === (string) $activeInstance->challenge_id) {
                    $activeTitle = (string) $item['title'];
                    break;
                }
            }
        }

        return view('landing', [
            'recommendation' => $recommendation,
            'user' => $ctx['user'],
            'overview' => $overview,
            'activeInstance' => $activeInstance,
            'bilikAktif' => $activeInstance === null ? null : [
                'challengeId' => (string) $activeInstance->challenge_id,
                'judul' => $activeTitle,
                'sisaMenit' => $activeInstance->expires_at
                    ? max(1, (int) ceil(now()->utc()->diffInSeconds(CarbonImmutable::parse($activeInstance->expires_at), false) / 60))
                    : 30,
            ],
            'ringkasan' => $this->dashboardSummary->forStudent($userId, (string) $ctx['user']['role'], $challengesList),
            'threats' => $this->threatIntel->getRecentThreatAdvisories(),
        ]);
    }

    public function belajar(Request $request): View|RedirectResponse
    {
        // Learning material is for signed in users only.
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/?masuk=1');
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['role'] === 'admin' && empty($ctx['mfaVerified'])) {
            return redirect('/masuk/mfa');
        }
        if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
            return redirect('/aturan-main');
        }

        return view('belajar', [
            'user' => $ctx['user'],
            'challenges' => $this->challenges->listAllDescriptors(),
        ]);
    }

    public function masuk(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx !== null) {
            if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
                return redirect('/banding');
            }
            if ($ctx['user']['role'] === 'admin' && empty($ctx['mfaVerified'])) {
                return redirect('/masuk/mfa');
            }
            if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
                return redirect('/aturan-main');
            }

            return redirect($ctx['user']['role'] === 'dosen' ? '/dosen' : '/');
        }

        $querySuffix = $request->has('error') ? '&error='.rawurlencode((string) $request->query('error')) : '';
        // Carried over from the sign-up redirect (/masuk?verifikasi=1) so the landing page can
        // tell the student their account was created and a verification link was emailed.
        if ($request->query('verifikasi') === '1') {
            $querySuffix .= '&verifikasi=1';
        }

        return redirect('/?masuk=1'.$querySuffix);
    }

    public function dosenMasuk(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx !== null) {
            if ($ctx['user']['role'] === 'dosen') {
                return redirect('/dosen');
            }
            if ($ctx['user']['role'] === 'admin') {
                return redirect(AdminLoginPath::to());
            }

            return redirect('/');
        }

        $allowDevMock = DevAdminMock::enabled($request);
        $initialError = $request->query('error');

        return view('dosen-masuk', [
            'allowDevMock' => $allowDevMock,
            'initialError' => is_string($initialError) ? $initialError : null,
        ]);
    }

    public function mfa(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/?masuk=1');
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['role'] !== 'admin') {
            return redirect($ctx['user']['role'] === 'dosen' ? '/dosen' : '/');
        }
        if (! empty($ctx['mfaVerified'])) {
            if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
                return redirect('/aturan-main');
            }

            return redirect(AdminLoginPath::to());
        }

        $allowDevMock = DevAdminMock::enabled($request);
        $devTotpCode = null;
        $devSecret = null;
        if ($allowDevMock) {
            $rows = DB::select('SELECT mfa_secret_encrypted FROM users WHERE id = ?', [(string) $ctx['user']['id']]);
            $encrypted = $rows[0]->mfa_secret_encrypted ?? null;
            if (is_string($encrypted) && $encrypted !== '') {
                $devSecret = $this->crypto->decryptMfaSecret($encrypted);
                $devTotpCode = $this->crypto->generateTotpCode($devSecret);
            }
        }

        return view('mfa', [
            'user' => $ctx['user'],
            'allowDevMock' => $allowDevMock,
            'devTotpCode' => $devTotpCode,
            'devSecret' => $devSecret,
        ]);
    }

    public function daftar(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx !== null && $ctx['user']['status'] === 'active' && $ctx['user']['tosAcceptedAt'] !== null) {
            return redirect($ctx['user']['role'] === 'dosen' ? '/dosen' : '/');
        }

        $allowDevMock = DevAdminMock::enabled($request);
        $initialToken = $request->query('token');
        $initialError = $request->query('error');

        return view('daftar', [
            'allowDevMock' => $allowDevMock,
            'initialToken' => is_string($initialToken) ? $initialToken : '',
            'initialError' => is_string($initialError) ? $initialError : null,
        ]);
    }

    public function aturanMain(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/?masuk=1');
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['role'] === 'admin' && empty($ctx['mfaVerified'])) {
            return redirect('/masuk/mfa');
        }

        $hasAccepted = ! empty($ctx['user']['tosAcceptedAt']) && ($ctx['user']['status'] ?? '') !== 'pending_onboarding';
        if ($hasAccepted) {
            return redirect($ctx['user']['role'] === 'admin'
                ? AdminLoginPath::to()
                : ($ctx['user']['role'] === 'dosen' ? '/dosen' : '/'));
        }

        return view('aturan-main', [
            'user' => $ctx['user'],
            'defaultRedirect' => '/',
        ]);
    }

    public function beranda(Request $request): RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/?masuk=1');
        }

        return redirect('/');
    }

    public function tantanganIndex(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/?masuk=1');
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['role'] === 'admin' && empty($ctx['mfaVerified'])) {
            return redirect('/masuk/mfa');
        }
        if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
            return redirect('/aturan-main');
        }

        $challengesList = $this->challenges->listPublishedChallengesForUser((string) $ctx['user']['id']);
        $totalScore = 0;
        $solvedCount = 0;
        foreach ($challengesList as $item) {
            if (! empty($item['solved'])) {
                $solvedCount++;
                $totalScore += (int) ($item['finalScore'] ?? 0);
            }
        }

        $progress = $this->modulProgress->forUser((string) $ctx['user']['id'], array_column($challengesList, 'id'));
        // The one primary button is the same suggestion the home page shows; without one, the first unfinished row.
        $recommended = $this->learningPath->recommendFor((string) $ctx['user']['id']);
        $primaryId = $recommended['challengeId'] ?? null;
        if ($primaryId === null) {
            foreach ($challengesList as $item) {
                if (! ($progress[$item['id']]['done'] ?? false)) {
                    $primaryId = $item['id'];
                    break;
                }
            }
        }

        return view('tantangan-index', [
            'user' => $ctx['user'],
            'challenges' => $challengesList,
            'totalScore' => $totalScore,
            'solvedCount' => $solvedCount,
            'progress' => $progress,
            'primaryId' => $primaryId,
            'userLevel' => (string) ($ctx['user']['skillLevel'] ?? 'Pemula'),
        ]);
    }

    public function tantanganShow(Request $request, string $challengeId): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/?masuk=1');
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['role'] === 'admin' && empty($ctx['mfaVerified'])) {
            return redirect('/masuk/mfa');
        }
        if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
            return redirect('/aturan-main');
        }

        $challenge = $this->challenges->getChallengeDetailForUser((string) $ctx['user']['id'], $challengeId);

        return view('tantangan-show', [
            'user' => $ctx['user'],
            'challenge' => $challenge,
        ]);
    }

    public function dosen(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/dosen/masuk');
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
            return redirect('/aturan-main');
        }
        if ($ctx['user']['role'] !== 'dosen') {
            return redirect('/');
        }

        $classesList = $this->classes->getLecturerDashboardData($ctx);

        // Fetch initial class details for the first class if available
        $firstClassOverview = null;
        $firstClassSignals = [];
        $firstClassAppeals = [];
        if (! empty($classesList)) {
            $firstClassId = (string) $classesList[0]['id'];
            try {
                $firstClassOverview = $this->reporting->getClassOverview($firstClassId, (string) $ctx['user']['id'], 'dosen');
                $firstClassSignals = $this->reporting->getIntegrityReviewSignals($firstClassId, (string) $ctx['user']['id'], 'dosen');
                $firstClassAppeals = $this->appeals->listAppeals($firstClassId);
            } catch (\Throwable) {
                // Graceful fallback
            }
        }

        return view('dosen', [
            'user' => $ctx['user'],
            'initialClasses' => $classesList,
            'initialOverview' => $firstClassOverview,
            'initialSignals' => $firstClassSignals,
            'initialAppeals' => $firstClassAppeals,
        ]);
    }

    public function bilik(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/?masuk=1');
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['role'] === 'admin' && empty($ctx['mfaVerified'])) {
            return redirect('/masuk/mfa');
        }
        if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
            return redirect('/aturan-main');
        }

        $backHref = $ctx['user']['role'] === 'dosen' ? '/dosen' : '/';

        return view('bilik', [
            'user' => $ctx['user'],
            'backHref' => $backHref,
        ]);
    }

    public function placementQuiz(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/?masuk=1');
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['role'] === 'admin' && empty($ctx['mfaVerified'])) {
            return redirect('/masuk/mfa');
        }
        if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
            return redirect('/aturan-main');
        }

        return view('placement-quiz', [
            'user' => $ctx['user'],
        ]);
    }

    public function ruangTanya(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/?masuk=1');
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['role'] === 'admin' && empty($ctx['mfaVerified'])) {
            return redirect('/masuk/mfa');
        }
        if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
            return redirect('/aturan-main');
        }

        $userId = (string) $ctx['user']['id'];
        $messages = $this->aiGateway->getConversationMessages($userId, null, 'ruang_tanya');
        $quotaStatus = $this->quotaService->checkAndEnforceQuota($userId);

        return view('ruang-tanya', [
            'user' => $ctx['user'],
            'initialMessages' => $messages,
            'quotaStatus' => $quotaStatus,
            'currentPath' => 'ruang-tanya',
        ]);
    }

    public function banding(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            // A guest may open the form only through the one-time link mailed to the account.
            // Nothing about the account is shown, and the token is validated on submit.
            $token = trim((string) $request->query('token', ''));
            if ($token === '' || strlen($token) > 128) {
                return redirect('/?masuk=1');
            }

            return view('banding', [
                'user' => null,
                'appealToken' => $token,
                'suspensionReason' => '',
                'suspendedUntil' => null,
                'status' => 'suspended',
                'pendingAppeal' => null,
            ]);
        }
        $userId = (string) $ctx['user']['id'];
        $userRow = DB::table('users')->where('id', $userId)->first();
        $pendingAppeal = DB::table('account_appeals')
            ->where('user_id', $userId)
            ->where('status', 'pending')
            ->first();

        return view('banding', [
            'user' => $ctx['user'],
            'suspensionReason' => $userRow !== null ? (string) ($userRow->suspension_reason ?? 'Terdeteksi pelanggaran kebijakan platform.') : '',
            'suspendedUntil' => $userRow !== null && $userRow->suspended_until !== null ? (string) $userRow->suspended_until : null,
            'status' => $userRow !== null ? (string) $userRow->status : 'active',
            'pendingAppeal' => $pendingAppeal !== null ? [
                'id' => (string) $pendingAppeal->id,
                'reason' => (string) $pendingAppeal->reason,
                'createdAt' => (string) $pendingAppeal->created_at,
            ] : null,
        ]);
    }

    /** Opening the link changes nothing; verification happens when the button posts the token. */
    public function verifikasiEmail(Request $request): View|RedirectResponse
    {
        $token = trim((string) $request->query('token', ''));
        if ($token === '' || strlen($token) > 128) {
            return redirect('/');
        }

        return view('verifikasi-email', ['token' => $token]);
    }

    public function leaderboard(Request $request): RedirectResponse
    {
        return redirect('/profil?tab=leaderboard');
    }

    public function dosenPenjelasan(Request $request, string $classId): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/dosen/masuk');
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
            return redirect('/aturan-main');
        }
        if (! in_array($ctx['user']['role'], ['dosen', 'admin'], true)) {
            return redirect('/');
        }

        // The class must belong to this lecturer (admins may open any); the text itself is fetched by the API.
        try {
            $class = $this->reporting->verifyClassAccess($classId, (string) $ctx['user']['id'], (string) $ctx['user']['role']);
        } catch (AppErrorException $e) {
            abort($e->statusCode);
        }

        return view('dosen-penjelasan', ['user' => $ctx['user'], 'classId' => $classId, 'className' => (string) $class->name]);
    }

    public function dosenRingkasan(Request $request, string $classId): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/dosen/masuk');
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
            return redirect('/aturan-main');
        }
        if (! in_array($ctx['user']['role'], ['dosen', 'admin'], true)) {
            return redirect('/');
        }

        try {
            $class = $this->reporting->verifyClassAccess($classId, (string) $ctx['user']['id'], (string) $ctx['user']['role']);
        } catch (AppErrorException $e) {
            abort($e->statusCode);
        }

        return view('dosen-ringkasan', ['user' => $ctx['user'], 'classId' => $classId, 'className' => (string) $class->name]);
    }

    public function classLeaderboard(Request $request, string $classId): RedirectResponse
    {
        return redirect('/profil?tab=leaderboard');
    }

    public function progres(Request $request): RedirectResponse
    {
        return redirect('/profil?tab=progres');
    }

    public function profil(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/?masuk=1');
        }
        if (($ctx['user']['status'] ?? '') === 'suspended' || ($ctx['user']['status'] ?? '') === 'banned') {
            return redirect('/banding');
        }
        if ($ctx['user']['role'] === 'admin' && empty($ctx['mfaVerified'])) {
            return redirect('/masuk/mfa');
        }
        if ($ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null) {
            return redirect('/aturan-main');
        }

        $userId = (string) $ctx['user']['id'];

        $scores = DB::table('user_scores as us')
            ->join('challenges as c', 'us.challenge_id', '=', 'c.id')
            ->where('us.user_id', $userId)
            ->select([
                'c.id as challenge_id',
                'c.title',
                'c.owasp_category',
                'c.skill_level',
                'us.base_points',
                'us.highest_hint_level',
                'us.hint_deduction_ratio',
                'us.code_analysis_points',
                'us.final_score',
                'us.solved_at',
            ])
            ->orderBy('us.solved_at', 'desc')
            ->get();

        $badges = DB::table('user_badges')
            ->where('user_id', $userId)
            ->orderBy('awarded_at', 'desc')
            ->get();

        $totalScore = (int) $scores->sum('final_score');

        $membership = DB::table('class_memberships as cm')
            ->join('classes as cl', 'cm.class_id', '=', 'cl.id')
            ->where('cm.user_id', $userId)
            ->select([
                'cl.id as class_id',
                'cl.name as class_name',
                'cl.lecturer_id',
                'cm.role_in_class',
                'cm.created_at as joined_at',
            ])
            ->first();

        $leaderboardData = null;
        if ($membership !== null) {
            try {
                $leaderboardData = $this->reporting->getClassLeaderboard(
                    (string) $membership->class_id,
                    $userId,
                    (string) $ctx['user']['role']
                );
            } catch (\Throwable) {
                $leaderboardData = null;
            }
        }

        $userRow = DB::table('users')->where('id', $userId)->first();

        return view('profil', [
            'user' => $ctx['user'],
            'userRow' => $userRow,
            'scores' => $scores,
            'badges' => $badges,
            'totalScore' => $totalScore,
            'membership' => $membership,
            'leaderboardData' => $leaderboardData,
            'activeTab' => (string) $request->query('tab', 'identitas'),
        ]);
    }
}
