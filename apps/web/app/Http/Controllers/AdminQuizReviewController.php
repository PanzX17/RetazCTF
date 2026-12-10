<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AdminAuditService;
use App\Services\AdminReauthService;
use App\Services\AppErrorException;
use App\Services\ChallengeContentService;
use App\Services\LearningEventService;
use App\Services\QuizReviewPolicy;
use App\Support\ChallengeStatusPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The owner approves or rejects lecturer quizzes. Their content is never edited here. */
class AdminQuizReviewController extends Controller
{
    public function __construct(
        private readonly QuizReviewPolicy $policy,
        private readonly ChallengeContentService $content,
        private readonly AdminReauthService $reauth,
        private readonly AdminAuditService $audit,
        private readonly LearningEventService $events
    ) {}

    public function index(Request $request): View
    {
        return view('admin.reviews.index', [
            'adminUser' => $request->attributes->get('admin_user'),
            'required' => $this->policy->isRequired(),
            'quizzes' => DB::table('challenges')
                ->leftJoin('users', 'users.id', '=', 'challenges.lecturer_id')
                ->where('challenges.status', 'review')
                ->orderBy('challenges.updated_at')
                ->get(['challenges.id', 'challenges.title', 'challenges.updated_at', DB::raw("COALESCE(users.full_name, 'Admin') AS full_name")]),
        ]);
    }

    public function show(Request $request, string $id): View
    {
        $quiz = $this->pendingQuiz($id);
        abort_if($quiz === null, 404);

        return view('admin.reviews.show', [
            'adminUser' => $request->attributes->get('admin_user'),
            'quiz' => $quiz,
            'card' => json_decode((string) $quiz->attack_card_json, true) ?: [],
            'tasks' => $this->content->tasksForForm($id),
            'lecturer' => $quiz->lecturer_id === null ? 'Admin' : DB::table('users')->where('id', $quiz->lecturer_id)->value('full_name'),
            'classes' => DB::table('challenge_classes')
                ->join('classes', 'classes.id', '=', 'challenge_classes.class_id')
                ->where('challenge_classes.challenge_id', $id)
                ->orderBy('classes.name')
                ->pluck('classes.name'),
        ]);
    }

    public function decide(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate([
            'keputusan' => 'required|string|in:setujui,tolak',
            'versi' => 'required|string|max:32',
            'catatan' => 'nullable|required_if:keputusan,tolak|string|max:500',
        ], ['catatan.required_if' => 'Tulis catatan untuk dosen saat menolak.']);

        $approve = $data['keputusan'] === 'setujui';
        $quiz = $this->pendingQuiz($id);
        if ($approve && $quiz !== null) {
            $reason = ChallengeStatusPolicy::check('review', 'published', $this->isClassToken($id), $quiz->lecturer_id === null, viaReview: true);
            abort_if($reason !== null, 422, $reason);
        }

        // "versi" ties the decision to what was on screen: a quiz saved again since then is not touched.
        $changed = $quiz === null ? 0 : DB::table('challenges')
            ->where('id', $id)
            ->where('status', 'review')
            ->where('updated_at', $data['versi'])
            ->update([
                'status' => $approve ? 'published' : 'draft',
                'review_note' => $approve ? null : $data['catatan'],
                'updated_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
            ]);

        if ($changed !== 1) {
            return redirect()->route('admin.reviews.index')
                ->with('error', 'Kuis ini sudah berubah atau tidak lagi menunggu tinjauan. Buka lagi dari daftar.');
        }

        $this->record($request, $approve ? 'approve_quiz' : 'reject_quiz', 'challenge', $id, ['title' => $quiz->title]);
        $this->events->record(
            (string) $request->attributes->get('admin_user')['id'],
            'kuis_ditinjau',
            $id,
            payload: ['keputusan' => $approve ? 'disetujui' : 'ditolak']
        );

        return redirect()->route('admin.reviews.index')
            ->with('success', $approve ? "Kuis '{$quiz->title}' diterbitkan." : "Kuis '{$quiz->title}' dikembalikan ke dosen.");
    }

    /** Switching the review requirement either way needs a fresh authenticator code. */
    public function requirement(Request $request): RedirectResponse
    {
        $required = filter_var($request->validate(['wajib' => 'required|boolean'])['wajib'], FILTER_VALIDATE_BOOLEAN);
        try {
            $this->reauth->assertTotp($request);
        } catch (AppErrorException $e) {
            return redirect()->route('admin.reviews.index')->with('error', $e->getMessage());
        }

        $this->policy->set($required);
        $this->record($request, $required ? 'quiz_review_enabled' : 'quiz_review_disabled', 'setting', 'quiz_review_required', ['required' => $required]);

        return redirect()->route('admin.reviews.index')->with('success', $required
            ? 'Kuis dosen kembali wajib ditinjau.'
            : 'Kewajiban tinjauan dimatikan. Kuis yang diajukan setelah ini langsung terbit.');
    }

    private function pendingQuiz(string $id): ?object
    {
        return DB::table('challenges')->where('id', $id)->where('status', 'review')->first();
    }

    private function isClassToken(string $id): bool
    {
        return DB::table('challenge_classes')->where('challenge_id', $id)->exists();
    }

    /** @param  array<string, mixed>  $details */
    private function record(Request $request, string $action, string $targetType, string $targetId, array $details): void
    {
        $user = $request->attributes->get('admin_user');
        $this->audit->record([
            'actor_id' => $user['id'],
            'actor_email' => $user['email'],
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'details' => $details,
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);
        $request->attributes->set('admin_audit_recorded', true);
    }
}
