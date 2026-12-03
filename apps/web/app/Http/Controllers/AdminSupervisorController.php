<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AppErrorException;
use App\Services\SupervisorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Admin screen of the Pengawas. Every route sits behind the admin middleware group (owner, TOTP, short session). */
class AdminSupervisorController extends Controller
{
    public function __construct(private readonly SupervisorService $supervisor) {}

    public function index(Request $request): View
    {
        return view('admin.pengawas', [
            'overview' => $this->supervisor->overview(),
            'adminUser' => $request->attributes->get('admin_user'),
            'adminOperationalMode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
        ]);
    }

    public function scan(Request $request): RedirectResponse
    {
        $result = $this->supervisor->scan($this->actor($request), $this->mode($request), (string) Str::uuid());

        return back()->with('info', 'Pindai selesai: '.$result['proposals'].' usulan baru dari '.$result['cohort'].' mahasiswa aktif.');
    }

    public function status(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'string', 'in:ditinjau,diabaikan']]);
        try {
            $this->supervisor->setStatus($id, $data['status'], $this->actor($request)['id']);
        } catch (AppErrorException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('info', 'Status usulan diperbarui.');
    }

    public function identity(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->guarded(fn (): array => $this->supervisor->revealIdentity($id, $data['reason'], $this->actor($request), $this->ctx($request)));
    }

    public function conversation(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->guarded(fn (): array => ['messages' => $this->supervisor->emergencyConversation($id, $data['reason'], $this->actor($request), $this->ctx($request))]);
    }

    /** @param callable(): array<string, mixed> $fn */
    private function guarded(callable $fn): JsonResponse
    {
        try {
            return response()->json(['ok' => true] + $fn());
        } catch (AppErrorException $e) {
            return response()->json(['ok' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], $e->statusCode);
        }
    }

    /** @return array{id: string, email: string} */
    private function actor(Request $request): array
    {
        $u = $request->attributes->get('admin_user');

        return ['id' => (string) ($u['id'] ?? ''), 'email' => (string) ($u['email'] ?? '')];
    }

    private function mode(Request $request): string
    {
        return (string) $request->session()->get('admin_operational_mode', 'harian');
    }

    /** @return array{ip: string, userAgent: string, mode: string, correlationId: string} */
    private function ctx(Request $request): array
    {
        return ['ip' => $request->ip() ?? '127.0.0.1', 'userAgent' => $request->userAgent() ?? 'Unknown', 'mode' => $this->mode($request), 'correlationId' => (string) Str::uuid()];
    }
}
