<?php

declare(strict_types=1);

use App\Http\Controllers\AdminChallengeController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminQuizReviewController;
use App\Http\Controllers\AdminSupervisorController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\PartnerManagementController;
use App\Http\Controllers\SocCaseController;
use App\Support\AdminLoginPath;
use Illuminate\Support\Facades\Route;

// Rute Administratif (Domain Tunggal - Terisolasi Lewat Kebijakan Pemilik & MFA)
// Everything lives under ADMIN_LOGIN_PATH, compared at request time by admin.path.
Route::group(['prefix' => '{adminPath}', 'where' => ['adminPath' => AdminLoginPath::PATTERN], 'middleware' => ['web', 'admin.path']], function () {

    // 1. Rute Verifikasi MFA Khusus Admin. Halaman masuk ada di akhir berkas ini.
    Route::post('/dev-login', [AdminDashboardController::class, 'devLogin'])->name('admin.dev-login');
    Route::get('/mfa', [AdminDashboardController::class, 'mfa'])->name('admin.mfa');
    Route::post('/mfa', [AdminDashboardController::class, 'verifyMfa'])->name('admin.mfa.verify');

    // 2. Rute Dashboard Admin Terlindungi Penuh
    // Wajib: Pemilik Tunggal Sah + TOTP Lolos + Sesi Pendek + Log Audit Rantai Hash
    // Pengguna biasa atau yang belum login MFA otomatis menerima 404 Not Found (Endpoint Cloaking)
    Route::group([
        'middleware' => [
            'admin.owner',
            'admin.totp',
            'admin.short_session',
            'admin.audit',
        ],
    ], function () {
        Route::get('/dasbor', [AdminDashboardController::class, 'index'])->name('admin.dashboard');
        Route::get('/soc', [SocCaseController::class, 'dashboard'])->name('admin.soc.dashboard');
        Route::get('/soc/kasus', [SocCaseController::class, 'index'])->name('admin.soc.cases');
        Route::get('/soc/kasus/{id}', [SocCaseController::class, 'show'])->name('admin.soc.cases.show');
        Route::post('/soc/kasus/{id}/status', [SocCaseController::class, 'updateStatus'])->name('admin.soc.cases.status');
        Route::get('/pengawas', [AdminSupervisorController::class, 'index'])->name('admin.supervisor.index');
        Route::post('/pengawas/pindai', [AdminSupervisorController::class, 'scan'])->name('admin.supervisor.scan');
        Route::post('/pengawas/{id}/status', [AdminSupervisorController::class, 'status'])->name('admin.supervisor.status');
        Route::post('/pengawas/{id}/identitas', [AdminSupervisorController::class, 'identity'])->name('admin.supervisor.identity');
        Route::post('/pengawas/{id}/percakapan', [AdminSupervisorController::class, 'conversation'])->name('admin.supervisor.conversation');
        Route::get('/pengguna', [AdminUserController::class, 'index'])->name('admin.users.index');
        Route::post('/pengguna', [AdminUserController::class, 'store'])->name('admin.users.store');
        Route::post('/pengguna/import-csv', [AdminUserController::class, 'importCsv'])->name('admin.users.import');
        Route::post('/pengguna/{id}/update', [AdminUserController::class, 'update'])->name('admin.users.update');
        Route::post('/pengguna/{id}/status', [AdminUserController::class, 'updateStatus'])->name('admin.users.status');
        Route::post('/pengguna/{id}/reset-password', [AdminUserController::class, 'resetPassword'])->name('admin.users.reset-password');
        Route::post('/pengguna/purge-dummy', [AdminUserController::class, 'purgeDummy'])->name('admin.users.purge-dummy');
        Route::get('/tantangan', [AdminChallengeController::class, 'index'])->name('admin.challenges.index');
        Route::get('/tantangan/buat', [AdminChallengeController::class, 'create'])->name('admin.challenges.create');
        Route::post('/tantangan/skenario', [AdminChallengeController::class, 'proposeScenarios'])->name('admin.challenges.scenarios');
        Route::post('/tantangan/generate-ai', [AdminChallengeController::class, 'generateAi'])->name('admin.challenges.generate-ai');
        Route::post('/tantangan', [AdminChallengeController::class, 'store'])->name('admin.challenges.store');
        Route::get('/tantangan/{id}/edit', [AdminChallengeController::class, 'edit'])->name('admin.challenges.edit');
        Route::post('/tantangan/{id}/update', [AdminChallengeController::class, 'update'])->name('admin.challenges.update');
        Route::post('/tantangan/{id}/status', [AdminChallengeController::class, 'status'])->name('admin.challenges.status');
        Route::post('/tantangan/{id}/delete', [AdminChallengeController::class, 'destroy'])->name('admin.challenges.delete');
        Route::get('/tantangan/{id}/export-yaml', [AdminChallengeController::class, 'exportYaml'])->name('admin.challenges.export-yaml');
        Route::get('/tinjauan', [AdminQuizReviewController::class, 'index'])->name('admin.reviews.index');
        Route::post('/tinjauan/kewajiban', [AdminQuizReviewController::class, 'requirement'])->name('admin.reviews.requirement');
        Route::get('/tinjauan/{id}', [AdminQuizReviewController::class, 'show'])->name('admin.reviews.show');
        Route::post('/tinjauan/{id}', [AdminQuizReviewController::class, 'decide'])->name('admin.reviews.decide');
        Route::get('/tampilan/mitra', [PartnerManagementController::class, 'index'])->name('admin.partners.index');
        Route::post('/tampilan/mitra/section', [PartnerManagementController::class, 'updateSection'])->name('admin.partners.section');
        Route::post('/tampilan/mitra', [PartnerManagementController::class, 'store'])->name('admin.partners.store');
        Route::post('/tampilan/mitra/{id}/update', [PartnerManagementController::class, 'update'])->name('admin.partners.update');
        Route::post('/tampilan/mitra/{id}/toggle', [PartnerManagementController::class, 'toggleStatus'])->name('admin.partners.toggle');
        Route::post('/tampilan/mitra/{id}/delete', [PartnerManagementController::class, 'destroy'])->name('admin.partners.delete');
        Route::get('/audit', [AdminDashboardController::class, 'auditIndex'])->name('admin.audit');
        Route::post('/audit/verify', [AdminDashboardController::class, 'auditVerifyApi'])->name('admin.audit.verify');
        Route::post('/pemeliharaan', [AdminDashboardController::class, 'toggleMaintenance'])->name('admin.maintenance');
        Route::post('/ai/circuit-breaker', [AdminDashboardController::class, 'toggleAiCircuitBreaker'])->name('admin.ai.circuit-breaker');
        Route::post('/system/prune-sessions', [AdminDashboardController::class, 'pruneExpiredSessions'])->name('admin.system.prune-sessions');
        Route::post('/logout', [AdminDashboardController::class, 'logout'])->name('admin.logout');
    });

});

// The sign-in page lives at ADMIN_LOGIN_PATH. The address is compared at request time so that it
// never ends up in the route cache. Keep this route last: every explicit route must win over it.
Route::get('/{adminLoginPath}', [AdminDashboardController::class, 'masuk'])
    ->where('adminLoginPath', AdminLoginPath::PATTERN)
    ->name('admin.secret-login');
