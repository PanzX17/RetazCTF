<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AuthService;
use App\Services\ChallengeContentService;
use App\Services\ChallengeDescriptorService;
use App\Services\LearningEventService;
use App\Services\QuizReviewPolicy;
use App\Services\SecurityLogService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Text quizzes a lecturer writes for their own classes. Publishing needs an admin review. */
class LecturerQuizController extends Controller
{
    /** @var array<string, mixed> The signed-in lecturer, for the navbar. */
    private array $user = [];

    private const STATUS_LABELS = ['draft' => 'Draf', 'review' => 'Menunggu tinjauan', 'published' => 'Terbit', 'archived' => 'Arsip'];

    public function __construct(
        private readonly AuthService $auth,
        private readonly ChallengeContentService $content,
        private readonly LearningEventService $events,
        private readonly QuizReviewPolicy $policy,
        private readonly SecurityLogService $securityLog
    ) {}

    public function index(Request $request): View
    {
        $lecturerId = $this->lecturerId($request);

        $quizzes = DB::table('challenges')->where('lecturer_id', $lecturerId)->orderByDesc('updated_at')
            ->get(['id', 'title', 'status', 'review_note']);
        $classNames = DB::table('challenge_classes')
            ->join('classes', 'classes.id', '=', 'challenge_classes.class_id')
            ->whereIn('challenge_classes.challenge_id', $quizzes->pluck('id'))
            ->orderBy('classes.name')
            ->get(['challenge_classes.challenge_id', 'classes.name'])
            ->groupBy('challenge_id');

        return view('dosen-kuis.index', [
            'user' => $this->user,
            'quizzes' => $quizzes,
            'classNames' => $classNames,
            'labels' => self::STATUS_LABELS,
            'reviewRequired' => $this->policy->isRequired(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($this->lecturerId($request), null);
    }

    public function store(Request $request): RedirectResponse|Response
    {
        $lecturerId = $this->lecturerId($request);
        try {
            [$data, $status] = $this->input($request, $lecturerId);
            $id = 'kuis-'.Str::lower(Str::random(10));

            DB::transaction(function () use ($id, $data, $status, $lecturerId): void {
                $this->content->create($id, $data, $status, ['lecturer_id' => $lecturerId]);
                $this->assignClasses($id, $data['classes']);
            });
        } catch (ValidationException $e) {
            return $this->formAgain($request, $this->form($lecturerId, null), $e);
        }

        return $this->saved($lecturerId, $id, $status);
    }

    public function edit(Request $request, string $quizId): View
    {
        $lecturerId = $this->lecturerId($request);

        return $this->form($lecturerId, $this->ownQuiz($lecturerId, $quizId));
    }

    public function update(Request $request, string $quizId): RedirectResponse|Response
    {
        $lecturerId = $this->lecturerId($request);
        $quiz = $this->ownQuiz($lecturerId, $quizId);
        $id = (string) $quiz->id;
        try {
            [$data, $status] = $this->input($request, $lecturerId);
            $this->assertNoGradedClassRemoved($id, $data['classes']);

            DB::transaction(function () use ($quiz, $id, $data, $status): void {
                $this->content->update($quiz, $data, $status, ['review_note' => $status === 'draft' ? $quiz->review_note : null]);
                $this->assignClasses($id, $data['classes']);
            });
        } catch (ValidationException $e) {
            return $this->formAgain($request, $this->form($lecturerId, $quiz), $e);
        }

        return $this->saved($lecturerId, $id, $status);
    }

    /**
     * Rewrite the text of one hint of a published challenge. Allowed only when the admin set
     * hint_editor_scope to admin_dosen and the challenge is assigned to a class this lecturer owns.
     * Level and point cost never change here.
     */
    public function hint(Request $request, string $quizId): RedirectResponse
    {
        $lecturerId = $this->lecturerId($request);

        $challenge = DB::table('challenges')->where('id', $quizId)->where('status', 'published')->first();
        $ownsAssignedClass = $challenge !== null && DB::table('challenge_classes')
            ->join('classes', 'classes.id', '=', 'challenge_classes.class_id')
            ->where('challenge_classes.challenge_id', $quizId)
            ->where('classes.lecturer_id', $lecturerId)
            ->exists();
        abort_unless($ownsAssignedClass, 404);
        abort_unless((string) $challenge->hint_editor_scope === 'admin_dosen', 403);

        $data = $request->validate([
            'task_id' => 'required|string|max:64',
            'level' => 'required|integer|in:1,2,3',
            'content' => 'required|string|min:5|max:1000',
        ]);

        $updated = DB::table('hints')
            ->where('challenge_id', $quizId)
            ->where('task_id', $data['task_id'])
            ->where('hint_level', (int) $data['level'])
            ->update(['content' => $data['content']]);
        abort_if($updated === 0, 404);

        $this->securityLog->logSecurityEvent('lecturer_hint_edited', 'lecturer', 'low', [
            'challenge_id' => $quizId,
            'task_id' => $data['task_id'],
            'level' => (int) $data['level'],
            'length' => mb_strlen($data['content']),
        ], null, $lecturerId);

        return redirect('/dosen/kuis')->with('success', 'Teks petunjuk diperbarui.');
    }

    /** Submit for review, take back to draft, or archive, without touching the content. */
    public function status(Request $request, string $quizId): RedirectResponse
    {
        $lecturerId = $this->lecturerId($request);
        $quiz = $this->ownQuiz($lecturerId, $quizId);
        $id = (string) $quiz->id;
        $action = $request->validate(['aksi' => 'required|string|in:ajukan,draf,arsip'])['aksi'];
        $changes = ['status' => ['ajukan' => $this->policy->submittedStatus(), 'draf' => 'draft', 'arsip' => 'archived'][$action]];

        if ($action === 'ajukan') {
            $problem = $this->whyNotSubmittable($quiz);
            if ($problem !== null) {
                return redirect('/dosen/kuis')->with('error', $problem);
            }
            $changes['review_note'] = null;
        }

        DB::table('challenges')->where('id', $id)->update($changes + [
            'updated_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
        ]);

        return $this->saved($lecturerId, $id, $changes['status']);
    }

    /** Guests go to the lecturer sign-in; anyone who is not a lecturer learns nothing. */
    private function lecturerId(Request $request): string
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        $redirect = match (true) {
            $ctx === null => '/dosen/masuk',
            in_array($ctx['user']['status'] ?? '', ['suspended', 'banned'], true) => '/banding',
            $ctx['user']['status'] === 'pending_onboarding' || $ctx['user']['tosAcceptedAt'] === null => '/aturan-main',
            default => null,
        };
        if ($redirect !== null) {
            throw new HttpResponseException(redirect($redirect));
        }
        abort_unless($ctx['user']['role'] === 'dosen', 404);

        $this->user = $ctx['user'];

        return (string) $ctx['user']['id'];
    }

    private function ownQuiz(string $lecturerId, string $quizId): object
    {
        $quiz = DB::table('challenges')->where('id', $quizId)->where('lecturer_id', $lecturerId)->first();
        abort_if($quiz === null, 404);

        return $quiz;
    }

    /** @return Collection<int, object> */
    private function ownClasses(string $lecturerId): Collection
    {
        return DB::table('classes')->where('lecturer_id', $lecturerId)->orderBy('name')->get(['id', 'name', 'period']);
    }

    /**
     * @return array{0: array<string, mixed>, 1: string} Validated input and the status to save.
     */
    private function input(Request $request, string $lecturerId): array
    {
        $rules = [
            'title' => 'required|string|min:5|max:140',
            'summary' => 'required|string|min:15|max:240',
            'story' => 'required|string|min:30|max:5000',
            'tasks.*.type' => 'required|string|in:teks',
            'tasks.*.hints' => 'required|array|size:3',
            'tasks.*.hints.*.content' => 'required|string|min:15|max:1000',
            'classes' => 'required|array|min:1',
            'classes.*' => ['required', 'string', 'distinct', Rule::in($this->ownClasses($lecturerId)->pluck('id')->all())],
            'aksi' => 'required|string|in:draf,ajukan',
        ] + $this->content->rules();
        unset($rules['container_template']);

        $data = $request->validate($rules, [
            'required' => ':attribute wajib diisi.',
            'string' => ':attribute harus berupa teks.',
            'integer' => ':attribute harus berupa angka.',
            'array' => ':attribute tidak sesuai.',
            'distinct' => ':attribute tidak boleh ganda.',
            'in' => ':attribute tidak tersedia.',
            'size' => ':attribute harus berjumlah :size.',
            'min.string' => ':attribute minimal :min karakter.',
            'min.numeric' => ':attribute minimal :min.',
            'min.array' => ':attribute minimal :min.',
            'max.string' => ':attribute paling banyak :max karakter.',
            'max.numeric' => ':attribute paling besar :max.',
            'max.array' => ':attribute paling banyak :max.',
        ], [
            'title' => 'Judul', 'summary' => 'Ringkasan', 'owasp_category' => 'Kategori OWASP', 'skill_level' => 'Tingkat',
            'estimated_minutes' => 'Perkiraan menit', 'story' => 'Cerita', 'target' => 'Target', 'celah' => 'Celah',
            'cara_kerja' => 'Cara kerja', 'keuntungan' => 'Keuntungan penyerang', 'pertahanan' => 'Pertahanan',
            'classes' => 'Kelas', 'classes.*' => 'Kelas', 'tasks' => 'Tugas', 'tasks.*.question' => 'Pertanyaan',
            'tasks.*.type' => 'Jenis tugas', 'tasks.*.base_points' => 'Poin', 'tasks.*.expected_answer' => 'Kunci jawaban',
            'tasks.*.hints' => 'Petunjuk', 'tasks.*.hints.*.content' => 'Isi petunjuk',
            'tasks.*.hints.*.deduction_percent' => 'Potongan petunjuk',
        ]);

        $data['tasks'] = array_values($data['tasks']);

        return [$data, $data['aksi'] === 'ajukan' ? $this->policy->submittedStatus() : 'draft'];
    }

    private function whyNotSubmittable(object $quiz): ?string
    {
        if ($quiz->status !== 'draft') {
            return 'Hanya draf yang bisa diajukan.';
        }
        if (! DB::table('challenge_classes')->where('challenge_id', $quiz->id)->exists()) {
            return 'Pilih minimal satu kelas sebelum mengajukan.';
        }
        $tasks = DB::table('tasks')->where('challenge_id', $quiz->id)->get(['id', 'expected_answer_hash']);
        foreach ($tasks as $task) {
            if ($task->expected_answer_hash === null || DB::table('hints')->where('task_id', $task->id)->count() !== 3) {
                return 'Lengkapi kunci jawaban dan tiga petunjuk di setiap tugas sebelum mengajukan.';
            }
        }

        return $tasks->isEmpty() ? 'Kuis belum punya tugas.' : null;
    }

    /** Removing a class would drop its students' results from the grade sheet. */
    private function assertNoGradedClassRemoved(string $quizId, array $classIds): void
    {
        $removed = DB::table('challenge_classes')->where('challenge_id', $quizId)->whereNotIn('class_id', $classIds)->pluck('class_id');
        $members = DB::table('class_memberships')->whereIn('class_id', $removed)->pluck('user_id')->all();
        if ($members !== [] && $this->content->hasStudentActivity($quizId, $members)) {
            throw ValidationException::withMessages([
                'classes' => 'Kelas yang mahasiswanya sudah mengerjakan kuis ini tidak bisa dilepas, supaya nilainya tetap ada di lembar nilai.',
            ]);
        }
    }

    /** @param  list<string>  $classIds */
    private function assignClasses(string $quizId, array $classIds): void
    {
        DB::table('challenge_classes')->where('challenge_id', $quizId)->delete();
        DB::table('challenge_classes')->insert(array_map(
            static fn (string $classId): array => ['challenge_id' => $quizId, 'class_id' => $classId],
            array_values($classIds)
        ));
    }

    private function saved(string $lecturerId, string $quizId, string $status): RedirectResponse
    {
        if ($status === 'review' || $status === 'published') {
            $this->events->record($lecturerId, 'kuis_diajukan', $quizId, payload: [
                'jumlah_tugas' => DB::table('tasks')->where('challenge_id', $quizId)->count(),
                'jumlah_kelas' => DB::table('challenge_classes')->where('challenge_id', $quizId)->count(),
                'tanpa_tinjauan' => $status === 'published',
            ]);
        }

        return redirect('/dosen/kuis')->with('success', [
            'draft' => 'Kuis disimpan sebagai draf.',
            'review' => 'Kuis diajukan untuk ditinjau admin.',
            'published' => 'Kuis diterbitkan untuk kelas yang dipilih.',
            'archived' => 'Kuis diarsipkan.',
        ][$status]);
    }

    private function form(string $lecturerId, ?object $quiz): View
    {
        $quizData = null;
        if ($quiz !== null) {
            $quizData = [
                'id' => (string) $quiz->id,
                'status' => (string) $quiz->status,
                'statusLabel' => self::STATUS_LABELS[$quiz->status] ?? $quiz->status,
                'reviewNote' => $quiz->review_note,
                'locked' => $this->content->hasStudentActivity((string) $quiz->id),
                'tasks' => $this->content->tasksForForm((string) $quiz->id),
                'classes' => DB::table('challenge_classes')->where('challenge_id', $quiz->id)->pluck('class_id')->all(),
                'values' => [
                    'title' => $quiz->title,
                    'summary' => $quiz->summary,
                    'owasp_category' => $quiz->owasp_category,
                    'skill_level' => $quiz->skill_level,
                    'estimated_minutes' => $quiz->estimated_minutes,
                    'story' => $quiz->story,
                ] + (json_decode((string) $quiz->attack_card_json, true) ?: []),
            ];
        }

        return view('dosen-kuis.form', [
            'user' => $this->user,
            'reviewRequired' => $this->policy->isRequired(),
            'quiz' => $quizData,
            'classes' => $this->ownClasses($lecturerId),
            'owaspCategories' => ChallengeDescriptorService::OWASP_2021_CATEGORIES,
            'maxTasks' => ChallengeContentService::MAX_TASKS,
        ]);
    }

    /**
     * Shows the form again without a redirect: sessions live in a cookie, which is too small to
     * carry a whole quiz, so flashed errors and input would silently disappear.
     */
    private function formAgain(Request $request, View $view, ValidationException $e): Response
    {
        $request->session()->now('_old_input', $request->except('_token'));

        return response($view->withErrors($e->validator)->render(), 422);
    }
}
