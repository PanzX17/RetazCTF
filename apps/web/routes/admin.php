<?php

declare(strict_types=1);

use App\Http\Controllers\AdminChallengeController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminSupervisorController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\PartnerManagementController;
use App\Http\Controllers\SocCaseController;
use App\Support\AdminLoginPath;
use Illuminate\Support\Facades\Route;

// Rute Administratif (Domain Tunggal - Terisolasi Lewat Kebijakan Pemilik & MFA)
Route::group(['middleware' => ['web']], function () {

    // 1. Rute Verifikasi MFA Khusus Admin. Halaman masuk ada di akhir berkas ini.
    Route::post('/admin/dev-login', [AdminDashboardController::class, 'devLogin'])->name('admin.dev-login');
    Route::get('/admin/mfa', [AdminDashboardController::class, 'mfa'])->name('admin.mfa');
    Route::post('/admin/mfa', [AdminDashboardController::class, 'verifyMfa'])->name('admin.mfa.verify');

    // 2. Rute Dashboard Admin Terlindungi Penuh
    // Wajib: Pemilik Tunggal Sah + TOTP Lolos + Sesi Pendek + Mode Operasional + Log Audit Rantai Hash
    // Pengguna biasa atau yang belum login MFA otomatis menerima 404 Not Found (Endpoint Cloaking)
    Route::group([
        'middleware' => [
            'admin.owner',
            'admin.totp',
            'admin.short_session',
            'admin.mode',
            'admin.audit',
        ],
    ], function () {
        Route::get('/admin', [AdminDashboardController::class, 'index'])->name('admin.dashboard');
        Route::get('/admin/soc', [SocCaseController::class, 'dashboard'])->name('admin.soc.dashboard');
        Route::get('/admin/soc/kasus', [SocCaseController::class, 'index'])->name('admin.soc.cases');
        Route::get('/admin/soc/kasus/{id}', [SocCaseController::class, 'show'])->name('admin.soc.cases.show');
        Route::post('/admin/soc/kasus/{id}/status', [SocCaseController::class, 'updateStatus'])->name('admin.soc.cases.status');
        Route::get('/admin/pengawas', [AdminSupervisorController::class, 'index'])->name('admin.supervisor.index');
        Route::post('/admin/pengawas/pindai', [AdminSupervisorController::class, 'scan'])->name('admin.supervisor.scan');
        Route::post('/admin/pengawas/{id}/status', [AdminSupervisorController::class, 'status'])->name('admin.supervisor.status');
        Route::post('/admin/pengawas/{id}/identitas', [AdminSupervisorController::class, 'identity'])->name('admin.supervisor.identity');
        Route::post('/admin/pengawas/{id}/percakapan', [AdminSupervisorController::class, 'conversation'])->name('admin.supervisor.conversation');
        Route::get('/admin/pengguna', [AdminUserController::class, 'index'])->name('admin.users.index');
        Route::post('/admin/pengguna', [AdminUserController::class, 'store'])->name('admin.users.store');
        Route::post('/admin/pengguna/import-csv', [AdminUserController::class, 'importCsv'])->name('admin.users.import');
        Route::post('/admin/pengguna/{id}/update', [AdminUserController::class, 'update'])->name('admin.users.update');
        Route::post('/admin/pengguna/{id}/status', [AdminUserController::class, 'updateStatus'])->name('admin.users.status');
        Route::post('/admin/pengguna/{id}/reset-password', [AdminUserController::class, 'resetPassword'])->name('admin.users.reset-password');
        Route::post('/admin/pengguna/purge-dummy', [AdminUserController::class, 'purgeDummy'])->name('admin.users.purge-dummy');
        Route::get('/admin/tantangan', [AdminChallengeController::class, 'index'])->name('admin.challenges.index');
        Route::get('/admin/tantangan/buat', [AdminChallengeController::class, 'create'])->name('admin.challenges.create');
        Route::post('/admin/tantangan/generate-ai', [AdminChallengeController::class, 'generateAi'])->name('admin.challenges.generate-ai');
        Route::post('/admin/tantangan', [AdminChallengeController::class, 'store'])->name('admin.challenges.store');
        Route::post('/admin/tantangan/{id}/delete', [AdminChallengeController::class, 'destroy'])->name('admin.challenges.delete');
        Route::get('/admin/tantangan/{id}/export-yaml', [AdminChallengeController::class, 'exportYaml'])->name('admin.challenges.export-yaml');
        Route::get('/admin/tampilan/mitra', [PartnerManagementController::class, 'index'])->name('admin.partners.index');
        Route::post('/admin/tampilan/mitra/section', [PartnerManagementController::class, 'updateSection'])->name('admin.partners.section');
        Route::post('/admin/tampilan/mitra', [PartnerManagementController::class, 'store'])->name('admin.partners.store');
        Route::post('/admin/tampilan/mitra/{id}/update', [PartnerManagementController::class, 'update'])->name('admin.partners.update');
        Route::post('/admin/tampilan/mitra/{id}/toggle', [PartnerManagementController::class, 'toggleStatus'])->name('admin.partners.toggle');
        Route::post('/admin/tampilan/mitra/{id}/delete', [PartnerManagementController::class, 'destroy'])->name('admin.partners.delete');
        Route::get('/admin/audit', [AdminDashboardController::class, 'auditIndex'])->name('admin.audit');
        Route::post('/admin/audit/verify', [AdminDashboardController::class, 'auditVerifyApi'])->name('admin.audit.verify');
        Route::post('/admin/mode/switch', [AdminDashboardController::class, 'modeSwitch'])->name('admin.mode.switch');
        Route::post('/admin/ai/circuit-breaker', [AdminDashboardController::class, 'toggleAiCircuitBreaker'])->name('admin.ai.circuit-breaker');
        Route::post('/admin/system/prune-sessions', [AdminDashboardController::class, 'pruneExpiredSessions'])->name('admin.system.prune-sessions');
        Route::post('/admin/logout', [AdminDashboardController::class, 'logout'])->name('admin.logout');
    });

});

// The sign-in page lives at ADMIN_LOGIN_PATH. The address is compared at request time so that it
// never ends up in the route cache. Keep this route last: every explicit route must win over it.
Route::get('/{adminLoginPath}', [AdminDashboardController::class, 'masuk'])
    ->where('adminLoginPath', AdminLoginPath::PATTERN)
    ->name('admin.secret-login');
