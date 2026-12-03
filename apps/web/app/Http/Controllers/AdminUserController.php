<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AdminAuditService;
use App\Services\AdminMfaService;
use App\Services\CryptoService;
use App\Services\DummyUserService;
use App\Services\RateLimitService;
use App\Support\AdminOwner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function __construct(
        protected AdminAuditService $auditService,
        protected CryptoService $crypto,
        protected AdminMfaService $mfa,
        protected RateLimitService $rateLimit,
        protected DummyUserService $dummyUsers
    ) {}

    /**
     * Tampilkan daftar seluruh pengguna dengan filter dan pencarian.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $roleFilter = trim((string) $request->query('role', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        // Statistik Cepat
        $stats = [
            'total_users' => User::count(),
            'active_students' => User::where('role', 'mahasiswa')->where('status', 'active')->count(),
            'active_lecturers' => User::where('role', 'dosen')->where('status', 'active')->count(),
            'suspended_users' => User::whereIn('status', ['suspended', 'banned'])->count(),
        ];

        $query = User::query();

        // Filter Pencarian (Nama / Email)
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Filter Peran
        if ($roleFilter !== '' && in_array($roleFilter, ['mahasiswa', 'dosen', 'asisten', 'admin'], true)) {
            $query->where('role', $roleFilter);
        }

        // Filter Status Akun
        if ($statusFilter !== '' && in_array($statusFilter, ['active', 'pending_onboarding', 'suspended', 'banned'], true)) {
            $query->where('status', $statusFilter);
        }

        $users = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        $adminUser = $request->attributes->get('admin_user');
        $adminOperationalMode = (string) $request->session()->get('admin_operational_mode', 'harian');

        return view('admin.users.index', [
            'users' => $users,
            'stats' => $stats,
            'search' => $search,
            'roleFilter' => $roleFilter,
            'statusFilter' => $statusFilter,
            'adminUser' => $adminUser,
            'adminOperationalMode' => $adminOperationalMode,
            'ownerEmail' => (string) AdminOwner::email(),
        ]);
    }

    /**
     * Tambah pengguna baru secara manual (Dosen / Mahasiswa / Asisten).
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'full_name' => 'required|string|max:100',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|max:100',
            // Admin is never grantable here: the owner is the only admin (docs/KEPUTUSAN.md #18).
            'role' => 'required|string|in:mahasiswa,dosen,asisten',
            'profession' => 'nullable|string|max:60',
            'skill_level' => 'nullable|string|in:Pemula,Dasar,Menengah,Mahir,Ahli',
        ]);

        $userId = (string) Str::uuid();
        $correlationId = (string) Str::uuid();
        $passwordHash = password_hash($validated['password'], PASSWORD_BCRYPT);
        $role = $validated['role'];
        $profession = ! empty($validated['profession'])
            ? strip_tags(trim($validated['profession']))
            : ($role === 'dosen' ? 'Dosen' : 'Mahasiswa');
        $skillLevel = ! empty($validated['skill_level']) ? $validated['skill_level'] : 'Pemula';

        // forceCreate: role, status and password_hash are deliberately not mass-assignable.
        $user = User::forceCreate([
            'id' => $userId,
            'correlation_id' => $correlationId,
            'email' => strtolower(trim($validated['email'])),
            'email_verified_at' => now()->utc()->format('Y-m-d H:i:s.v'), // vouched for by the admin
            'password_hash' => $passwordHash,
            'full_name' => strip_tags(trim($validated['full_name'])),
            'role' => $role,
            'profession' => $profession,
            'status' => 'active',
            'skill_level' => $skillLevel,
            'google_sub' => 'admin-pwd-'.$userId,
            'tos_accepted_at' => now(),
            'research_pseudonym' => $this->crypto->deriveResearchPseudonym($userId),
        ]);

        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) auth()->id(),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
        ];

        $this->auditService->record([
            'actor_id' => $adminUser['id'],
            'actor_email' => $adminUser['email'],
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
            'action' => 'create_user',
            'target_type' => 'user',
            'target_id' => $userId,
            'details' => [
                'full_name' => $user->full_name,
                'email' => $user->email,
                'role' => $user->role,
                'profession' => $user->profession,
                'status' => $user->status,
            ],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return redirect()->route('admin.users.index')
            ->with('success', "Pengguna '{$user->full_name}' ({$user->email}) dengan peran '{$user->role}' berhasil didaftarkan.");
    }

    /**
     * Impor massal pengguna dari berkas CSV.
     */
    public function importCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:2048',
        ]);

        $file = $request->file('csv_file');
        if (! $file || ! $file->isValid()) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Berkas CSV tidak valid atau gagal diunggah.');
        }

        $path = $file->getRealPath();
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Gagal membaca berkas CSV.');
        }

        $importedCount = 0;
        $skippedCount = 0;
        $rowNumber = 0;
        $maxRows = 500; // Batas wajar per batch

        // Baca header baris pertama
        $header = fgetcsv($handle, 1000, ',');
        if ($header === false) {
            fclose($handle);

            return redirect()->route('admin.users.index')
                ->with('error', 'Berkas CSV kosong.');
        }

        // Normalisasi header (huruf kecil)
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);

        // Petakan indeks kolom
        $findCol = function (array $candidates) use ($header) {
            foreach ($candidates as $c) {
                $idx = array_search($c, $header, true);
                if ($idx !== false) {
                    return $idx;
                }
            }

            return false;
        };

        $nameIdx = $findCol(['nama_lengkap', 'full_name', 'nama', 'name']);
        $emailIdx = $findCol(['email', 'surel', 'mail']);
        $roleIdx = $findCol(['peran', 'role']);
        $passwordIdx = $findCol(['kata_sandi', 'password', 'sandi', 'pass']);

        if ($emailIdx === false || $nameIdx === false) {
            fclose($handle);

            return redirect()->route('admin.users.index')
                ->with('error', 'Format CSV wajib memuat minimal kolom: nama (atau full_name), email.');
        }

        while (($row = fgetcsv($handle, 1000, ',')) !== false) {
            $rowNumber++;
            if ($rowNumber > $maxRows) {
                break;
            }

            $fullName = isset($row[$nameIdx]) ? strip_tags(trim($row[$nameIdx])) : '';
            $email = isset($row[$emailIdx]) ? strtolower(trim($row[$emailIdx])) : '';
            $role = isset($row[$roleIdx]) ? strtolower(trim($row[$roleIdx])) : 'mahasiswa';
            $password = (isset($row[$passwordIdx]) && strlen(trim($row[$passwordIdx])) >= 8)
                ? trim($row[$passwordIdx])
                : 'KancilLab@'.Str::random(6);

            // Validasi baris
            if ($fullName === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skippedCount++;

                continue;
            }

            if (! in_array($role, ['mahasiswa', 'dosen', 'asisten'], true)) {
                $role = 'mahasiswa';
            }

            // Lewati jika email sudah terdaftar
            if (User::where('email', $email)->exists()) {
                $skippedCount++;

                continue;
            }

            $userId = (string) Str::uuid();
            $correlationId = (string) Str::uuid();

            User::forceCreate([
                'id' => $userId,
                'correlation_id' => $correlationId,
                'email' => $email,
                'email_verified_at' => now()->utc()->format('Y-m-d H:i:s.v'), // vouched for by the admin
                'password_hash' => password_hash($password, PASSWORD_BCRYPT),
                'full_name' => $fullName,
                'role' => $role,
                'profession' => ($role === 'dosen') ? 'Dosen' : 'Mahasiswa',
                'status' => 'active',
                'skill_level' => 'Pemula',
                'google_sub' => 'csv-import-'.$userId,
                'tos_accepted_at' => now(),
                'research_pseudonym' => $this->crypto->deriveResearchPseudonym($userId),
            ]);

            $importedCount++;
        }

        fclose($handle);

        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) auth()->id(),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
        ];

        $this->auditService->record([
            'actor_id' => $adminUser['id'],
            'actor_email' => $adminUser['email'],
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
            'action' => 'bulk_import_users',
            'target_type' => 'user_batch',
            'target_id' => 'csv-upload',
            'details' => [
                'imported_count' => $importedCount,
                'skipped_count' => $skippedCount,
                'total_rows_processed' => $rowNumber,
            ],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return redirect()->route('admin.users.index')
            ->with('success', "Impor CSV selesai: {$importedCount} akun berhasil didaftarkan, {$skippedCount} baris dilewati (duplikat/tidak valid).");
    }

    /**
     * Perbarui data profil dan peran pengguna.
     */
    public function update(Request $request, string $id): RedirectResponse
    {
        $user = User::find($id);
        if ($user === null) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Data pengguna tidak ditemukan.');
        }

        $ownerEmail = (string) AdminOwner::email();

        $isOwner = strtolower($user->email) === strtolower($ownerEmail);

        $validated = $request->validate([
            'full_name' => 'required|string|max:100',
            'role' => 'required|string|in:mahasiswa,dosen,asisten,admin',
            'profession' => 'nullable|string|max:60',
            'skill_level' => 'nullable|string|in:Pemula,Dasar,Menengah,Mahir,Ahli',
        ]);

        // Pencegahan Self-Lockout: Admin pemilik tidak boleh diturunkan perannya
        if ($isOwner && $validated['role'] !== 'admin') {
            return redirect()->route('admin.users.index')
                ->with('error', 'Perlindungan Kuncian: Peran akun pemilik sistem utama tidak dapat diubah menjadi non-admin.');
        }

        // Only the owner row carries the admin role; nobody else can be promoted to it.
        if (! $isOwner && $validated['role'] === 'admin') {
            throw ValidationException::withMessages([
                'role' => 'Peran admin hanya dimiliki pemilik sistem dan tidak dapat diberikan.',
            ]);
        }

        $oldRole = $user->role;
        $user->full_name = strip_tags(trim($validated['full_name']));
        $user->role = $validated['role'];
        if (isset($validated['profession'])) {
            $user->profession = strip_tags(trim($validated['profession']));
        }
        if (! empty($validated['skill_level'])) {
            $user->skill_level = $validated['skill_level'];
        }
        $user->save();

        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) auth()->id(),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
        ];

        $this->auditService->record([
            'actor_id' => $adminUser['id'],
            'actor_email' => $adminUser['email'],
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
            'action' => 'update_user',
            'target_type' => 'user',
            'target_id' => $user->id,
            'details' => [
                'full_name' => $user->full_name,
                'old_role' => $oldRole,
                'new_role' => $user->role,
                'profession' => $user->profession,
                'skill_level' => $user->skill_level,
            ],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return redirect()->route('admin.users.index')
            ->with('success', "Data pengguna '{$user->full_name}' berhasil diperbarui.");
    }

    /**
     * Ubah status akun pengguna (aktifkan, tangguhkan/suspend, atau banned).
     * Jika akun dibekukan, seluruh sesi aktif otomatis dicabut seketika.
     */
    public function updateStatus(Request $request, string $id): RedirectResponse
    {
        $user = User::find($id);
        if ($user === null) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Data pengguna tidak ditemukan.');
        }

        $ownerEmail = (string) AdminOwner::email();

        $validated = $request->validate([
            'status' => 'required|string|in:active,pending_onboarding,suspended,banned',
            'reason' => 'nullable|string|max:255',
        ]);

        $newStatus = $validated['status'];

        // Pencegahan Self-Lockout: Admin pemilik tidak boleh dinonaktifkan
        if (strtolower($user->email) === strtolower($ownerEmail) && in_array($newStatus, ['suspended', 'banned'], true)) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Perlindungan Kuncian: Akun pemilik sistem utama tidak dapat dibekukan atau dinonaktifkan.');
        }

        $oldStatus = $user->status;
        $user->status = $newStatus;
        $user->save();

        // Pencabutan Sesi Seketika (Instant Session Revocation)
        $revokedSessions = 0;
        if (in_array($newStatus, ['suspended', 'banned'], true)) {
            $revokedSessions = DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) auth()->id(),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
        ];

        $this->auditService->record([
            'actor_id' => $adminUser['id'],
            'actor_email' => $adminUser['email'],
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
            'action' => 'update_user_status',
            'target_type' => 'user',
            'target_id' => $user->id,
            'details' => [
                'user_email' => $user->email,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'reason' => $validated['reason'] ?? 'Diubah melalui panel admin.',
                'revoked_sessions_count' => $revokedSessions,
            ],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        $statusLabels = [
            'active' => 'diaktifkan',
            'suspended' => 'ditangguhkan (sesi dicabut)',
            'banned' => 'diblokir permanen (sesi dicabut)',
            'pending_onboarding' => 'ditetapkan onboarding',
        ];

        $statusText = $statusLabels[$newStatus] ?? $newStatus;

        return redirect()->route('admin.users.index')
            ->with('success', "Status akun '{$user->full_name}' berhasil diubah menjadi {$statusText}.");
    }

    /**
     * Tetapkan kata sandi sementara baru untuk pengguna dan cabut sesi aktif.
     */
    public function resetPassword(Request $request, string $id): RedirectResponse
    {
        $user = User::find($id);
        if ($user === null) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Data pengguna tidak ditemukan.');
        }

        $validated = $request->validate([
            'new_password' => 'required|string|min:8|max:100',
        ]);

        $user->password_hash = password_hash($validated['new_password'], PASSWORD_BCRYPT);
        $user->save();

        // Cabut seluruh sesi aktif agar wajib login ulang dengan kata sandi baru
        DB::table('sessions')->where('user_id', $user->id)->delete();

        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) auth()->id(),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
        ];

        $this->auditService->record([
            'actor_id' => $adminUser['id'],
            'actor_email' => $adminUser['email'],
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
            'action' => 'reset_user_password',
            'target_type' => 'user',
            'target_id' => $user->id,
            'details' => [
                'user_email' => $user->email,
                'action_note' => 'Kata sandi pengguna direset oleh admin. Sesi aktif telah dicabut.',
            ],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return redirect()->route('admin.users.index')
            ->with('success', "Kata sandi untuk '{$user->full_name}' ({$user->email}) berhasil diperbarui dan sesi aktif telah dicabut.");
    }

    /**
     * Bersihkan akun dummy hasil pengujian otomatis untuk menjaga kerapian basis data.
     */
    public function purgeDummy(Request $request): RedirectResponse
    {
        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) (auth()->user()?->id ?? 'system'),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
        ];

        // A destructive action needs a fresh second factor, on top of the admin session.
        $limit = $this->rateLimit->consumeForSessionAndIp(
            'admin_mfa',
            (string) ($request->attributes->get('admin_session_ctx')['sessionId'] ?? ''),
            $this->crypto->hashClientIp($request->ip()),
            null,
            (string) ($adminUser['id'] ?? '')
        );
        if (! $limit['allowed']) {
            abort(429, $this->rateLimit->formatRateLimitErrorMessage('admin_mfa', $limit['retryAfterSeconds']), ['Retry-After' => (string) $limit['retryAfterSeconds']]);
        }

        $totp = trim((string) $request->input('totp_code', ''));
        if (preg_match('/^\d{6}$/', $totp) !== 1 || $this->mfa->verifyTotp((string) $adminUser['id'], $totp) === null) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Kode TOTP (6 angka) yang sah wajib dimasukkan untuk membersihkan akun dummy.');
        }

        $dummyUserIds = $this->dummyUsers->dummyUserIds();

        $count = count($dummyUserIds);

        if ($count === 0) {
            return redirect()->route('admin.users.index')
                ->with('success', 'Tidak ada akun dummy (alamat @example.test) untuk dibersihkan.');
        }

        $this->dummyUsers->purge($dummyUserIds);

        $this->auditService->record([
            'actor_id' => $adminUser['id'],
            'actor_email' => $adminUser['email'],
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
            'action' => 'purge_dummy_users',
            'target_type' => 'user_management',
            'target_id' => 'batch',
            'details' => [
                'purged_count' => $count,
                'executed_by' => $adminUser['email'],
            ],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return redirect()->route('admin.users.index')
            ->with('success', "Berhasil membersihkan {$count} akun dummy dari basis data. Pengguna yang tersisa kini rapi.");
    }
}
