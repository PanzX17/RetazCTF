<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\ChallengeScoringService;
use App\Services\JelaskanService;
use App\Services\LabService;
use App\Services\ModulProgressService;
use App\Services\ModulService;
use App\Services\PerbaikiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Module screens of a challenge (Pahami, Briefing, Lab, Perbaiki, Jelaskan), one screen per class
 * method. Each screen applies the same session rules as the challenge page.
 */
class ModulController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly ModulService $modul,
        private readonly LabService $lab,
        private readonly PerbaikiService $perbaiki,
        private readonly JelaskanService $jelaskan,
        private readonly ModulProgressService $progress
    ) {}

    /**
     * The same session rules as the challenge page. Returns the session context, or the redirect to send.
     *
     * @return array<string, mixed>|RedirectResponse
     */
    private function sessionOrRedirect(Request $request): array|RedirectResponse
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

        return $ctx;
    }

    public function pahami(Request $request, string $challengeId): View|RedirectResponse
    {
        $ctx = $this->sessionOrRedirect($request);
        if ($ctx instanceof RedirectResponse) {
            return $ctx;
        }

        try {
            $content = $this->modul->pahami((string) $ctx['user']['id'], $challengeId, (string) Str::uuid());
        } catch (AppErrorException $e) {
            abort($e->statusCode, $e->getMessage());
        }

        return view('modul.pahami', ['user' => $ctx['user'], 'modul' => $content]);
    }

    public function briefing(Request $request, string $challengeId): View|RedirectResponse
    {
        $ctx = $this->sessionOrRedirect($request);
        if ($ctx instanceof RedirectResponse) {
            return $ctx;
        }

        try {
            $content = $this->modul->briefing((string) $ctx['user']['id'], $challengeId, (string) Str::uuid());
        } catch (AppErrorException $e) {
            abort($e->statusCode, $e->getMessage());
        }

        return view('modul.briefing', ['user' => $ctx['user'], 'modul' => $content]);
    }

    public function lab(Request $request, string $challengeId): View|RedirectResponse
    {
        $ctx = $this->sessionOrRedirect($request);
        if ($ctx instanceof RedirectResponse) {
            return $ctx;
        }

        try {
            $content = $this->lab->lab((string) $ctx['user']['id'], $challengeId, (string) Str::uuid());
        } catch (AppErrorException $e) {
            abort($e->statusCode, $e->getMessage());
        }

        return view('modul.lab', ['user' => $ctx['user'], 'lab' => $content]);
    }

    /**
     * Opens the student's own Kotak Serang: asks the orchestrator for a fresh one-minute link and
     * redirects to it. Without a running desktop the student goes back to the Lab screen.
     */
    public function kotak(Request $request, string $challengeId, ChallengeScoringService $challenges): RedirectResponse
    {
        $ctx = $this->sessionOrRedirect($request);
        if ($ctx instanceof RedirectResponse) {
            return $ctx;
        }
        $lab = '/tantangan/'.rawurlencode($challengeId).'/lab';

        try {
            $url = $challenges->kotakLink($ctx, $challengeId, (string) Str::uuid());
        } catch (AppErrorException) {
            $url = null;
        }
        if ($url === null) {
            return redirect($lab.'?kotak=tidak-aktif');
        }

        return redirect()->away($url, 303)->header('Cache-Control', 'no-store');
    }

    public function perbaiki(Request $request, string $challengeId): View|RedirectResponse
    {
        $ctx = $this->sessionOrRedirect($request);
        if ($ctx instanceof RedirectResponse) {
            return $ctx;
        }

        $file = $request->query('berkas');
        try {
            $content = $this->perbaiki->perbaiki(
                (string) $ctx['user']['id'],
                $challengeId,
                is_string($file) ? $file : null,
                (string) Str::uuid()
            );
        } catch (AppErrorException $e) {
            // The flag comes first: send the student back to the Lab instead of showing an error.
            if ($e->errorCode === 'FLAG_NOT_SOLVED') {
                return redirect('/tantangan/'.rawurlencode($challengeId).'/lab');
            }
            abort($e->statusCode, $e->getMessage());
        }

        return view('modul.perbaiki', ['user' => $ctx['user'], 'pb' => $content]);
    }

    public function jelaskan(Request $request, string $challengeId): View|RedirectResponse
    {
        $ctx = $this->sessionOrRedirect($request);
        if ($ctx instanceof RedirectResponse) {
            return $ctx;
        }

        try {
            $content = $this->jelaskan->jelaskan((string) $ctx['user']['id'], $challengeId, (string) Str::uuid());
        } catch (AppErrorException $e) {
            // Finish the challenge first: send the student back to the Lab instead of showing an error.
            if ($e->errorCode === 'NOT_FINISHED') {
                return redirect('/tantangan/'.rawurlencode($challengeId).'/lab');
            }
            abort($e->statusCode, $e->getMessage());
        }

        return view('modul.jelaskan', ['user' => $ctx['user'], 'jl' => $content]);
    }

    /** The old address of a challenge: it now enters the module flow. */
    public function masuk(string $challengeId): RedirectResponse
    {
        return redirect('/tantangan/'.rawurlencode($challengeId).'/lanjut');
    }

    /** The single entry into the flow: opens the screen the student should see next. */
    public function lanjut(Request $request, string $challengeId): RedirectResponse
    {
        $ctx = $this->sessionOrRedirect($request);
        if ($ctx instanceof RedirectResponse) {
            return $ctx;
        }

        try {
            $state = $this->progress->forChallenge((string) $ctx['user']['id'], $challengeId);
        } catch (AppErrorException $e) {
            abort($e->statusCode, $e->getMessage());
        }

        return redirect($state['url']);
    }
}
