<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AuthService;
use App\Services\ChallengeAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Guards every route that takes a {challengeId}, so a new route cannot forget the check. */
class EnforceChallengeAccess
{
    public function __construct(
        private readonly ChallengeAccess $access,
        private readonly AuthService $auth
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $challengeId = $request->route('challengeId');
        if (! is_string($challengeId)) {
            return $next($request);
        }

        // The session is only read for class quizzes; everything else is left to the controller.
        if ($this->access->canOpen(null, $challengeId)
            || $this->access->canOpen($this->auth->getSessionFromRequest($request)['user']['id'] ?? null, $challengeId)) {
            return $next($request);
        }

        // Same answer as a challenge that does not exist.
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['ok' => false, 'code' => 'CHALLENGE_NOT_FOUND', 'message' => 'Tantangan yang diminta tidak ditemukan.'], 404);
        }

        abort(404);
    }
}
