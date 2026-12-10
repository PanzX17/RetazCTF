<?php

declare(strict_types=1);

use App\Http\Controllers\ApiController;
use App\Http\Controllers\LecturerQuizController;
use App\Http\Controllers\ModulController;
use App\Http\Controllers\PlacementController;
use App\Http\Controllers\PageController;
use Illuminate\Support\Facades\Route;

// Rute Halaman Antarmuka (Blade)
Route::get('/', [PageController::class, 'root']);
Route::get('/belajar', [PageController::class, 'belajar']);
Route::get('/masuk', [PageController::class, 'masuk']);
Route::get('/masuk/mfa', [PageController::class, 'mfa']);
Route::get('/dosen/masuk', [PageController::class, 'dosenMasuk'])->name('dosen.masuk');
Route::get('/daftar', [PageController::class, 'daftar']);
Route::get('/aturan-main', [PageController::class, 'aturanMain']);
Route::get('/placement-quiz', [PageController::class, 'placementQuiz']);
Route::get('/beranda', [PageController::class, 'beranda']);
Route::get('/dosen', [PageController::class, 'dosen']);
Route::get('/dosen/kuis', [LecturerQuizController::class, 'index']);
Route::get('/dosen/kuis/baru', [LecturerQuizController::class, 'create']);
Route::post('/dosen/kuis', [LecturerQuizController::class, 'store']);
Route::get('/dosen/kuis/{quizId}/ubah', [LecturerQuizController::class, 'edit']);
Route::post('/dosen/kuis/{quizId}', [LecturerQuizController::class, 'update']);
Route::post('/dosen/kuis/{quizId}/status', [LecturerQuizController::class, 'status']);
Route::post('/dosen/kuis/{quizId}/petunjuk', [LecturerQuizController::class, 'hint']);
Route::get('/dosen/kelas/{classId}/penjelasan', [PageController::class, 'dosenPenjelasan']);
Route::get('/dosen/kelas/{classId}/ringkasan', [PageController::class, 'dosenRingkasan']);
Route::get('/bilik', [PageController::class, 'bilik']);
Route::get('/tantangan', [PageController::class, 'tantanganIndex']);
Route::get('/tantangan/{challengeId}', [ModulController::class, 'masuk']);
Route::get('/tantangan/{challengeId}/lanjut', [ModulController::class, 'lanjut']);
// The previous challenge page, kept reachable until its cleanup in P6 (T-38). It is no longer an entry point.
Route::get('/tantangan/{challengeId}/lama', [PageController::class, 'tantanganShow']);
Route::get('/tantangan/{challengeId}/pahami', [ModulController::class, 'pahami']);
Route::get('/tantangan/{challengeId}/briefing', [ModulController::class, 'briefing']);
Route::get('/tantangan/{challengeId}/lab', [ModulController::class, 'lab']);
Route::get('/tantangan/{challengeId}/kotak', [ModulController::class, 'kotak']);
Route::get('/tantangan/{challengeId}/perbaiki', [ModulController::class, 'perbaiki']);
Route::get('/tantangan/{challengeId}/jelaskan', [ModulController::class, 'jelaskan']);
Route::get('/ruang-tanya', [PageController::class, 'ruangTanya']);
Route::get('/banding', [PageController::class, 'banding']);
Route::get('/leaderboard', [PageController::class, 'leaderboard']);
Route::get('/kelas/{classId}/leaderboard', [PageController::class, 'classLeaderboard']);
Route::get('/progres', [PageController::class, 'progres']);
Route::get('/profil', [PageController::class, 'profil'])->name('user.profile');

// Rute API Otentikasi, Onboarding, Kelas, Tantangan, dan Otorisasi
Route::post('/api/auth/register-public', [ApiController::class, 'publicRegister']);
Route::post('/api/auth/verify-email', [ApiController::class, 'verifyEmail']);
Route::post('/api/auth/resend-verification', [ApiController::class, 'resendVerification']);
Route::get('/verifikasi-email', [PageController::class, 'verifikasiEmail']);
Route::post('/api/auth/register-token', [ApiController::class, 'registerToken']);
Route::post('/api/profile/update', [ApiController::class, 'updateProfile']);
Route::get('/api/auth/google/start', [ApiController::class, 'googleStart']);
Route::get('/api/auth/google/callback', [ApiController::class, 'googleCallback']);
Route::get('/auth/google/start', [ApiController::class, 'googleStart']);
Route::get('/auth/google/callback', [ApiController::class, 'googleCallback']);
Route::post('/api/auth/login', [ApiController::class, 'passwordLogin']);
Route::post('/api/auth/dev-callback', [ApiController::class, 'devCallback']);
Route::post('/api/auth/logout', [ApiController::class, 'logout']);
Route::post('/api/auth/mfa', [ApiController::class, 'verifyMfa']);
Route::post('/api/onboarding/consent', [ApiController::class, 'saveConsent']);
Route::get('/api/placement/state', [PlacementController::class, 'state']);
Route::post('/api/placement/start', [PlacementController::class, 'start']);
Route::post('/api/placement/answer', [PlacementController::class, 'answer']);
Route::post('/api/placement/choose', [PlacementController::class, 'choose']);
Route::post('/api/placement/skip', [PlacementController::class, 'skip']);
Route::get('/api/classes', [ApiController::class, 'listClasses']);
Route::post('/api/classes', [ApiController::class, 'createClass']);
Route::post('/api/classes/join-by-token', [ApiController::class, 'joinClassByToken']);
Route::post('/api/classes/{classId}/tokens', [ApiController::class, 'createToken']);
Route::delete('/api/classes/{classId}/tokens', [ApiController::class, 'revokeToken']);
Route::get('/api/students/{userId}/overview', [ApiController::class, 'studentOverview']);
Route::get('/api/challenges', [ApiController::class, 'listChallenges']);
Route::get('/api/challenges/{challengeId}', [ApiController::class, 'getChallenge']);
Route::post('/api/challenges/{challengeId}/instance', [ApiController::class, 'spawnChallengeInstance']);
Route::post('/api/challenges/{challengeId}/instance/extend', [ApiController::class, 'extendChallengeInstance']);
Route::post('/api/challenges/{challengeId}/instance/reset', [ApiController::class, 'resetChallengeInstance']);
Route::get('/api/challenges/{challengeId}/instance/status', [ApiController::class, 'statusChallengeInstance']);
Route::post('/api/challenges/{challengeId}/hints/unlock', [ApiController::class, 'unlockChallengeHint']);
Route::get('/api/challenges/{challengeId}/tasks', [ApiController::class, 'listChallengeTasks']);
Route::post('/api/challenges/{challengeId}/tasks/{taskId}/hints/unlock', [ApiController::class, 'unlockTaskHint']);
Route::post('/api/challenges/{challengeId}/tasks/{taskId}/answer', [ApiController::class, 'answerTask']);
Route::post('/api/challenges/{challengeId}/modul/{stage}/animasi-selesai', [ApiController::class, 'finishModulAnimation'])->where('stage', 'pahami|jelaskan');
Route::post('/api/challenges/{challengeId}/jelaskan', [ApiController::class, 'saveExplanation']);
Route::post('/api/rekomendasi/klik', [ApiController::class, 'recommendationClick']);
Route::post('/api/challenges/{challengeId}/perbaiki/bantuan', [ApiController::class, 'explainPatchFailure']);
Route::post('/api/challenges/{challengeId}/jelaskan/saran', [ApiController::class, 'suggestExplanation']);
Route::post('/api/challenges/{challengeId}/hints/guidance', [ApiController::class, 'requestHintGuidance']);
Route::get('/api/challenges/{challengeId}/chat', [ApiController::class, 'getChallengeChatMessages']);
Route::post('/api/challenges/{challengeId}/chat', [ApiController::class, 'sendChallengeChatMessage']);
Route::post('/api/challenges/{challengeId}/submit-flag', [ApiController::class, 'submitChallengeFlag']);
Route::get('/api/challenges/{challengeId}/analysis/files', [ApiController::class, 'getAnalysisFiles']);
Route::post('/api/challenges/{challengeId}/analysis/submit', [ApiController::class, 'submitCodeAnalysis']);

Route::get('/api/ruang-tanya/chat', [ApiController::class, 'getRuangTanyaChatMessages']);
Route::post('/api/ruang-tanya/chat', [ApiController::class, 'sendRuangTanyaChatMessage']);
Route::get('/api/threat-intelligence', [ApiController::class, 'threatIntelligence']);

// Rute API Fase 6: Dashboard Dosen, Integritas, Banding, Papan Peringkat, dan SOC
Route::get('/api/classes/{classId}/progress', [ApiController::class, 'classProgress']);
Route::get('/api/classes/{classId}/integrity-signals', [ApiController::class, 'classIntegritySignals']);
Route::get('/api/classes/{classId}/exam-integrity', [ApiController::class, 'classExamIntegrity']);
Route::post('/api/challenges/{challengeId}/integrity-event', [ApiController::class, 'integrityEvent']);
Route::get('/api/classes/{classId}/penjelasan', [ApiController::class, 'classExplanations']);
Route::get('/api/classes/{classId}/penjelasan/kappa', [ApiController::class, 'classExplanationKappa']);
Route::post('/api/penjelasan/{evaluationId}/keputusan', [ApiController::class, 'decideExplanation']);
Route::get('/api/classes/{classId}/ringkasan', [ApiController::class, 'classSummaryShow']);
Route::post('/api/classes/{classId}/ringkasan', [ApiController::class, 'classSummaryCreate']);
Route::post('/api/umpan-balik/{draftId}/keputusan', [ApiController::class, 'decideFeedbackDraft']);
Route::post('/api/classes/{classId}/leaderboard-toggle', [ApiController::class, 'toggleLeaderboard']);
Route::get('/api/classes/{classId}/export-grades', [ApiController::class, 'exportGrades']);
Route::get('/api/classes/{classId}/export-research', [ApiController::class, 'exportResearchData']);
Route::get('/api/classes/{classId}/leaderboard', [ApiController::class, 'classLeaderboardData']);

Route::get('/api/appeals', [ApiController::class, 'listAppeals']);
Route::post('/api/appeals', [ApiController::class, 'submitAppeal']);
Route::post('/api/appeals/{appealId}/review', [ApiController::class, 'reviewAppeal']);
Route::get('/api/soc/summary', [ApiController::class, 'socSummary']);

// Rute Administratif Subdomain (Fase 8)
require __DIR__.'/admin.php';
