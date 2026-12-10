<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\PlacementService;
use App\Services\SecurityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** JSON endpoints of the placement flow. The signed-in user is the only owner of an attempt (no id in the URL). */
class PlacementController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly PlacementService $placement,
        private readonly SecurityLogService $securityLog
    ) {}

    private function run(Request $request, callable $action): JsonResponse
    {
        $header = $request->header('x-correlation-id');
        $corr = $this->securityLog->ensureCorrelationId(is_string($header) ? $header : null);
        try {
            $ctx = $this->auth->requireRole($this->auth->getSessionFromRequest($request), ['mahasiswa', 'asisten', 'dosen', 'admin']);

            return response()->json($action((string) $ctx['user']['id'], $corr) + ['correlationId' => $corr], 200, ['x-correlation-id' => $corr]);
        } catch (AppErrorException $e) {
            return response()->json(['ok' => false, 'code' => $e->errorCode, 'message' => $e->getMessage(), 'correlationId' => $corr], $e->statusCode, ['x-correlation-id' => $corr]);
        }
    }

    public function state(Request $request): JsonResponse
    {
        return $this->run($request, fn (string $uid) => $this->placement->state($uid));
    }

    public function start(Request $request): JsonResponse
    {
        return $this->run($request, fn (string $uid) => $this->placement->start($uid));
    }

    public function answer(Request $request): JsonResponse
    {
        $id = $request->input('questionId');
        $value = $request->input('answer');
        if (! is_string($id) || ! is_string($value) || $value === '' || mb_strlen($value) > 400) {
            return response()->json(['ok' => false, 'code' => 'INVALID_INPUT', 'message' => 'Jawaban tidak valid untuk pertanyaan ini.'], 422);
        }

        return $this->run($request, fn (string $uid, string $corr) => $this->placement->answer($uid, $id, $value, $corr));
    }

    public function choose(Request $request): JsonResponse
    {
        $level = $request->json('level');
        if (! is_int($level)) {
            return response()->json(['ok' => false, 'code' => 'INVALID_INPUT', 'message' => 'Tingkat tidak valid.'], 422);
        }

        return $this->run($request, fn (string $uid, string $corr) => $this->placement->choose($uid, $level, $corr));
    }

    public function skip(Request $request): JsonResponse
    {
        return $this->run($request, fn (string $uid, string $corr) => $this->placement->skip($uid, $corr));
    }
}
