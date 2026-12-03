<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\SocCase;
use App\Models\User;
use App\Services\AdminAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SocCaseController extends Controller
{
    public function __construct(
        protected AdminAuditService $auditService
    ) {}

    /**
     * Tampilkan Ruang Kontrol Operasi Siber (SOC Visual Dashboard).
     */
    public function dashboard(Request $request): View
    {
        $openCasesCount = SocCase::where('status', 'open')->count();
        $investigatingCount = SocCase::where('status', 'investigating')->count();

        $totalEvents24h = DB::table('security_events')
            ->where('created_at', '>=', now()->subHours(24))
            ->count();

        $anomalies24h = DB::table('security_events')
            ->where('created_at', '>=', now()->subHours(24))
            ->whereIn('severity', ['high', 'critical'])
            ->count();

        $activeBilikCount = DB::table('lab_instances')
            ->where('state', 'running')
            ->count();

        $recentLogs = DB::table('security_events')
            ->leftJoin('users', 'security_events.user_id', '=', 'users.id')
            ->select(
                'security_events.id',
                'security_events.created_at',
                'security_events.event_type',
                'security_events.severity',
                'security_events.source',
                'security_events.ip_hash',
                'security_events.metadata_sanitized',
                'users.email as user_email',
                'users.full_name as user_name'
            )
            ->orderByDesc('security_events.created_at')
            ->limit(15)
            ->get();

        $adminUser = $request->attributes->get('admin_user');
        $adminOperationalMode = (string) $request->session()->get('admin_operational_mode', 'harian');

        return view('admin.soc.index', [
            'metrics' => [
                'open_cases' => $openCasesCount,
                'investigating_cases' => $investigatingCount,
                'total_events_24h' => $totalEvents24h,
                'anomalies_24h' => $anomalies24h,
                'active_bilik' => $activeBilikCount,
                'system_health' => 'optimal',
            ],
            'recentLogs' => $recentLogs,
            'adminUser' => $adminUser,
            'adminOperationalMode' => $adminOperationalMode,
        ]);
    }

    /**
     * Tampilkan dasbor daftar kasus SOC dengan filter dan ringkasan metrik.
     */
    public function index(Request $request): View
    {
        $statusFilter = (string) $request->query('status', 'all');
        $severityFilter = (string) $request->query('severity', 'all');
        $typeFilter = (string) $request->query('type', 'all');
        $search = trim((string) $request->query('q', ''));

        // Metrik Ringkasan untuk Kartu Indikator
        $metrics = [
            'open' => SocCase::where('status', 'open')->count(),
            'investigating' => SocCase::where('status', 'investigating')->count(),
            'resolved' => SocCase::where('status', 'resolved')->count(),
            'banned' => SocCase::where('status', 'banned')->count(),
            'total' => SocCase::count(),
        ];

        // Query Kasus dengan Relasi
        $query = SocCase::with(['user', 'resolver'])
            ->orderByDesc('created_at');

        if (in_array($statusFilter, ['open', 'investigating', 'resolved', 'banned'], true)) {
            $query->where('status', $statusFilter);
        }

        if (in_array($severityFilter, ['low', 'medium', 'high', 'critical'], true)) {
            $query->where('severity', $severityFilter);
        }

        if ($typeFilter !== 'all' && $typeFilter !== '') {
            $query->where('type', $typeFilter);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('case_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('full_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $cases = $query->paginate(15)->withQueryString();

        $adminUser = $request->attributes->get('admin_user');
        $adminOperationalMode = (string) $request->session()->get('admin_operational_mode', 'harian');

        return view('admin.soc.cases', [
            'cases' => $cases,
            'metrics' => $metrics,
            'statusFilter' => $statusFilter,
            'severityFilter' => $severityFilter,
            'typeFilter' => $typeFilter,
            'search' => $search,
            'adminUser' => $adminUser,
            'adminOperationalMode' => $adminOperationalMode,
        ]);
    }

    /**
     * Tampilkan detail kasus tunggal beserta catatan dan data bukti.
     */
    public function show(Request $request, string $id): View|RedirectResponse
    {
        $case = SocCase::with(['user', 'resolver'])->find($id);

        if ($case === null) {
            return redirect()->route('admin.soc.cases')->with('error', 'Kasus tidak ditemukan.');
        }

        $relatedEvents = DB::table('security_events')
            ->where(function ($q) use ($case) {
                $q->where('case_id', $case->id)
                    ->orWhere('user_id', $case->user_id);
            })
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        $adminUser = $request->attributes->get('admin_user');
        $adminOperationalMode = (string) $request->session()->get('admin_operational_mode', 'harian');

        return view('admin.soc.case-detail', [
            'case' => $case,
            'relatedEvents' => $relatedEvents,
            'adminUser' => $adminUser,
            'adminOperationalMode' => $adminOperationalMode,
        ]);
    }

    /**
     * Perbarui status penanganan kasus dan terapkan sanksi jika status adalah banned.
     */
    public function updateStatus(Request $request, string $id): RedirectResponse
    {
        $case = SocCase::with('user')->find($id);

        if ($case === null) {
            return back()->with('error', 'Kasus tidak ditemukan.');
        }

        $validated = $request->validate([
            'status' => 'required|string|in:open,investigating,resolved,banned',
            'admin_notes' => 'required|string|min:5|max:2000',
            'ban_duration_days' => 'nullable|integer|min:1|max:365',
        ]);

        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) auth()->id(),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
        ];

        $oldStatus = $case->status;
        $newStatus = $validated['status'];
        $notes = $validated['admin_notes'];
        $operationalMode = (string) $request->session()->get('admin_operational_mode', 'harian');

        DB::transaction(function () use ($case, $newStatus, $notes, $adminUser, $oldStatus, $validated, $operationalMode, $request): void {
            $case->status = $newStatus;
            $case->admin_notes = $notes;

            if ($newStatus === 'resolved') {
                $case->resolved_by = $adminUser['id'];
                $case->resolved_at = now();
            }

            // Jika status adalah banned: Bekukan akun mahasiswa dan cabut seluruh sesi aktif
            if ($newStatus === 'banned') {
                $targetUser = User::find($case->user_id);
                if ($targetUser !== null) {
                    $banDays = isset($validated['ban_duration_days']) ? (int) $validated['ban_duration_days'] : 30;
                    $targetUser->status = 'suspended';
                    $targetUser->suspended_until = now()->addDays($banDays);
                    $targetUser->suspension_reason = $notes;
                    $targetUser->save();

                    // Cabut seluruh sesi aktif mahasiswa
                    DB::table('sessions')->where('user_id', $targetUser->id)->delete();
                }
            }

            $case->save();

            // Catat ke admin_audit berantai hash
            $this->auditService->record([
                'actor_id' => $adminUser['id'],
                'actor_email' => $adminUser['email'],
                'operational_mode' => $operationalMode,
                'action' => $newStatus === 'banned' ? 'soc_case_ban_user' : 'soc_case_update_status',
                'target_type' => 'case',
                'target_id' => $case->id,
                'details' => [
                    'case_number' => $case->case_number,
                    'case_type' => $case->type,
                    'target_user_id' => $case->user_id,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'admin_notes' => $notes,
                    'ban_duration_days' => $validated['ban_duration_days'] ?? null,
                ],
                'ip_address' => $request->ip() ?? '127.0.0.1',
                'user_agent' => $request->userAgent() ?? 'Unknown',
            ]);
        });

        $message = "Status kasus {$case->case_number} berhasil diperbarui menjadi '{$newStatus}'.";
        if ($newStatus === 'banned') {
            $message .= ' Akun mahasiswa telah ditangguhkan dan seluruh sesi aktif telah dicabut.';
        }

        return back()->with('success', $message);
    }
}
