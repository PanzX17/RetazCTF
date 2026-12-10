<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AdminAuditService;
use App\Services\Ai\AiGatewayService;
use App\Services\ChallengeContentService;
use App\Services\ChallengeDescriptorService;
use App\Services\VideoSimulation;
use App\Support\AdminOwner;
use App\Support\ChallengeStatusPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\Yaml\Yaml;

class AdminChallengeController extends Controller
{
    public function __construct(
        protected AiGatewayService $aiGateway,
        protected AdminAuditService $auditService,
        protected ChallengeDescriptorService $descriptors,
        protected ChallengeContentService $content
    ) {}

    /**
     * Tampilkan katalog seluruh tantangan laboratorium di panel admin.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $categoryFilter = trim((string) $request->query('kategori', ''));
        $levelFilter = trim((string) $request->query('tingkat', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $query = DB::table('challenges')
            ->select([
                'challenges.*',
                DB::raw('(SELECT count(*) FROM tasks WHERE tasks.challenge_id = challenges.id) as tasks_count'),
                DB::raw('(SELECT count(*) FROM hints WHERE hints.challenge_id = challenges.id) as hints_count'),
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('challenges.title', 'like', "%{$search}%")
                    ->orWhere('challenges.id', 'like', "%{$search}%")
                    ->orWhere('challenges.owasp_category', 'like', "%{$search}%");
            });
        }

        if ($categoryFilter !== '') {
            $query->where('challenges.owasp_category', $categoryFilter);
        }

        if ($levelFilter !== '') {
            $query->where('challenges.skill_level', $levelFilter);
        }

        if ($statusFilter !== '') {
            $query->where('challenges.status', $statusFilter);
        }

        $challenges = $query->orderBy('challenges.created_at', 'desc')->paginate(12)->withQueryString();

        $stats = [
            'total' => DB::table('challenges')->count(),
            'published' => DB::table('challenges')->where('status', 'published')->count(),
            'draft' => DB::table('challenges')->where('status', 'draft')->count(),
            'total_points' => (int) DB::table('challenges')->sum('base_points'),
        ];

        $categories = DB::table('challenges')
            ->select('owasp_category')
            ->distinct()
            ->pluck('owasp_category')
            ->all();

        $adminUser = $request->attributes->get('admin_user');

        return view('admin.challenges.index', [
            'challenges' => $challenges,
            'stats' => $stats,
            'categories' => $categories,
            'search' => $search,
            'categoryFilter' => $categoryFilter,
            'levelFilter' => $levelFilter,
            'statusFilter' => $statusFilter,
            'adminUser' => $adminUser,
            'ownerEmail' => (string) AdminOwner::email(),
        ]);
    }

    /**
     * Halaman pembuatan tantangan baru (Manual & Generator AI).
     */
    public function create(Request $request): View
    {
        return view('admin.challenges.create', $this->formData($request));
    }

    /**
     * Endpoint API Generator Tantangan AI (Peran 2: Penyusun).
     */
    public function generateAi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'owaspCategory' => 'required|string|max:120',
            'skillLevel' => 'required|string|in:Pemula,Dasar,Menengah,Mahir,Ahli',
            'systemTarget' => 'required|string|max:160',
            'technique' => 'required|string|max:160',
            'whatToGet' => 'required|string|max:160',
            'storyContext' => 'nullable|string|max:1000',
            'taskCount' => 'nullable|integer|min:1|max:3',
            'additionalNotes' => 'nullable|string|max:500',
        ]);

        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) (auth()->user()?->id ?? 'admin-owner'),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
            'role' => 'admin',
        ];

        $ctx = [
            'user' => [
                'id' => (string) ($adminUser['id'] ?? $adminUser->id ?? 'admin-owner'),
                'email' => (string) ($adminUser['email'] ?? $adminUser->email ?? config('admin.owner_email')),
                'role' => 'admin',
            ],
            'correlationId' => (string) Str::uuid(),
        ];

        try {
            $result = $this->aiGateway->composeChallenge($ctx, $validated);

            if (! empty($result['ok']) && ! empty($result['draft'])) {
                return response()->json([
                    'ok' => true,
                    'draft' => $result['draft'],
                    'tokensUsed' => $result['tokensUsed'] ?? 0,
                    'simulated' => (bool) ($result['simulated'] ?? false),
                    'message' => ! empty($result['simulated'])
                        ? 'Draf tantangan simulasi (layanan AI sungguhan sedang tidak aktif). Isinya contoh tetap, bukan hasil model.'
                        : 'Draf tantangan berhasil disusun oleh AI Penyusun.',
                ]);
            }

            return response()->json([
                'ok' => false,
                'message' => $result['error'] ?? 'Gagal menyusun tantangan dari AI.',
            ], 422);
        } catch (\Throwable $e) {
            // Logged with a correlation id; the client only gets a generic message and that id.
            $correlationId = (string) Str::uuid();
            Log::error('AI composer failed', ['correlation_id' => $correlationId, 'exception' => get_class($e), 'message' => $e->getMessage()]);

            return response()->json([
                'ok' => false,
                'message' => 'Terjadi kesalahan sistem saat menghubungi AI Gateway. Sebutkan kode ini ke pengelola bila berulang: '.$correlationId,
                'correlationId' => $correlationId,
            ], 500);
        }
    }

    /**
     * Composer steps 2 and 3: three scenario drafts for the chosen category and level (also used for "coba lagi").
     * Nothing is saved; the lecturer picks one in the browser and continues.
     */
    public function proposeScenarios(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'owaspCategory' => 'required|string|max:120',
            'skillLevel' => 'required|string|in:Pemula,Dasar,Menengah,Mahir,Ahli',
            'storyContext' => 'nullable|string|max:1000',
            'sebelumnya' => 'nullable|array|max:3',
            'sebelumnya.*' => 'string|max:120',
        ]);

        $adminUser = $request->attributes->get('admin_user');
        $ctx = [
            'user' => [
                'id' => (string) ($adminUser['id'] ?? auth()->user()?->id ?? 'admin-owner'),
                'email' => (string) ($adminUser['email'] ?? auth()->user()?->email ?? config('admin.owner_email')),
                'role' => 'admin',
            ],
            'correlationId' => (string) Str::uuid(),
        ];

        try {
            $result = $this->aiGateway->proposeScenarios($ctx, $validated);
        } catch (\Throwable $e) {
            $correlationId = (string) Str::uuid();
            Log::error('AI scenario proposal failed', ['correlation_id' => $correlationId, 'exception' => get_class($e)]);

            return response()->json([
                'ok' => false,
                'message' => 'Terjadi kesalahan sistem saat menghubungi AI Gateway. Sebutkan kode ini ke pengelola bila berulang: '.$correlationId,
                'correlationId' => $correlationId,
            ], 500);
        }

        if (empty($result['ok'])) {
            return response()->json(['ok' => false, 'message' => $result['error'] ?? 'Gagal menyusun skenario dari AI.'], 422);
        }

        return response()->json([
            'ok' => true,
            'options' => $result['options'],
            'history' => $result['history'] ?? null,
            'simulated' => (bool) ($result['simulated'] ?? false),
            'message' => ! empty($result['simulated'])
                ? 'Skenario simulasi (layanan AI sungguhan sedang tidak aktif). Isinya contoh tetap, bukan hasil model.'
                : 'Tiga skenario berhasil disusun. Pilih salah satu; rekomendasi hanya saran.',
        ]);
    }

    /**
     * Simpan tantangan baru ke basis data.
     */
    public function store(Request $request): RedirectResponse|Response
    {
        try {
            return $this->saveNew($request);
        } catch (ValidationException $e) {
            return $this->formAgain($request, $this->create($request), $e);
        }
    }

    private function saveNew(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9\-]+$/', 'unique:challenges,id', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->descriptors->isRepositoryChallengeId((string) $value)) {
                    $fail('ID ini sudah dipakai tantangan bawaan. Pilih ID lain.');
                }
            }],
            'status' => 'required|string|in:published,review,draft,archived',
        ] + $this->adminRules());

        $this->assertVideoAllowed($validated, null);
        if (($reason = ChallengeStatusPolicy::check('new', $validated['status'], classToken: false, creatorIsAdmin: true)) !== null) {
            throw ValidationException::withMessages(['status' => $reason]);
        }

        $challengeId = $validated['id'];
        $this->content->create($challengeId, $validated, $validated['status'], $this->composerColumns($validated));

        // Catat audit admin
        $adminUser = $request->attributes->get('admin_user');
        $this->auditService->record([
            'actor_id' => (string) ($adminUser['id'] ?? auth()->user()?->id ?? 'system'),
            'actor_email' => (string) ($adminUser['email'] ?? auth()->user()?->email ?? config('admin.owner_email')),
            'action' => 'create_challenge',
            'target_type' => 'challenge',
            'target_id' => $challengeId,
            'details' => [
                'title' => $validated['title'],
                'owasp_category' => $validated['owasp_category'],
                'status' => $validated['status'],
                'tasks_count' => count($validated['tasks']),
            ],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return redirect()->route('admin.challenges.index')
            ->with('success', "Tantangan '{$validated['title']}' ({$challengeId}) berhasil disimpan ke katalog.");
    }

    /**
     * Form for a challenge made in this panel. Built-in challenges are changed in the repository.
     */
    public function edit(Request $request, string $id): View
    {
        $challenge = $this->editableChallenge($id);
        $card = json_decode((string) $challenge->attack_card_json, true) ?: [];

        return view('admin.challenges.edit', $this->formData($request) + [
            'edit' => [
                'id' => $id,
                'status' => (string) $challenge->status,
                'locked' => $this->content->hasStudentActivity($id),
                'tasks' => $this->content->tasksForForm($id),
                'token_class' => $this->isClassToken($id),
                'values' => [
                    'title' => $challenge->title,
                    'summary' => $challenge->summary,
                    'owasp_category' => $challenge->owasp_category,
                    'skill_level' => $challenge->skill_level,
                    'estimated_minutes' => $challenge->estimated_minutes,
                    'story' => $challenge->story,
                    'nav_teaser' => (string) (json_decode((string) $challenge->descriptor_json, true)['navTeaser'] ?? ''),
                    'creator_guide' => (json_decode((string) $challenge->creator_guide_json, true) ?: [])['langkah'] ?? [],
                    'code_skeleton' => (string) $challenge->code_skeleton,
                    'hint_quota' => $challenge->hint_quota,
                    'video_sim_enabled' => (int) $challenge->video_sim_enabled,
                    'hint_editor_scope' => (string) $challenge->hint_editor_scope,
                    'require_fullscreen' => (int) $challenge->require_fullscreen,
                ] + $card,
            ],
        ]);
    }

    public function update(Request $request, string $id): RedirectResponse|Response
    {
        $challenge = $this->editableChallenge($id);

        try {
            return $this->saveChanges($request, $challenge);
        } catch (ValidationException $e) {
            return $this->formAgain($request, $this->edit($request, $id), $e);
        }
    }

    private function saveChanges(Request $request, object $challenge): RedirectResponse
    {
        $id = (string) $challenge->id;
        $validated = $request->validate($this->adminRules());
        $this->assertVideoAllowed($validated, $id);
        $keyChanged = $this->content->update($challenge, $validated, (string) $challenge->status, $this->composerColumns($validated));

        $this->audit($request, 'update_challenge', $id, ['title' => $validated['title'], 'answer_key_changed' => $keyChanged]);

        return redirect()->route('admin.challenges.index')
            ->with('success', "Perubahan pada '{$validated['title']}' disimpan.");
    }

    /**
     * Publish, return to draft, or archive.
     */
    public function status(Request $request, string $id): RedirectResponse
    {
        $status = $request->validate(['status' => 'required|string|in:published,review,draft,archived'])['status'];
        // A lecturer quiz can only be archived here; publishing it goes through the review page.
        $challenge = $this->editableChallenge($id, allowLecturerQuiz: $status === 'archived');

        if ($status === 'published') {
            $reason = ChallengeStatusPolicy::check((string) $challenge->status, $status, $this->isClassToken($id), $challenge->lecturer_id === null);
            if ($reason !== null) {
                return redirect()->route('admin.challenges.index')->with('error', $reason);
            }
            try {
                $this->content->assertPublishable(DB::table('tasks')->where('challenge_id', $id)->get()
                    ->map(static fn (object $t): array => ['type' => (string) $t->type, 'has_key' => $t->expected_answer_hash !== null])
                    ->all());
            } catch (ValidationException $e) {
                return redirect()->route('admin.challenges.index')->with('error', $e->validator->errors()->first());
            }
        }

        DB::table('challenges')->where('id', $id)->update([
            'status' => $status,
            'updated_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
        ]);
        $this->audit($request, 'set_challenge_status', $id, ['from' => $challenge->status, 'to' => $status]);

        $label = ['published' => 'diterbitkan', 'review' => 'diajukan untuk tinjauan admin', 'draft' => 'dijadikan draf', 'archived' => 'diarsipkan'][$status];

        return redirect()->route('admin.challenges.index')->with('success', "Tantangan '{$challenge->title}' {$label}.");
    }

    /**
     * The shared content rules plus the teaser, which an admin must write by hand: it appears on the
     * public menu, so it is never filled in by the AI and never left empty.
     *
     * @return array<string, mixed>
     */
    private function adminRules(): array
    {
        return [
            'nav_teaser' => ['required', 'string', 'min:5', 'max:80'],
            'creator_guide' => ['nullable', 'array', 'max:8'],
            'creator_guide.*.alat' => ['nullable', 'string', 'max:300'],
            'creator_guide.*.keluaran' => ['nullable', 'string', 'max:300'],
            'creator_guide.*.hampir' => ['nullable', 'string', 'max:300'],
            'code_skeleton' => ['nullable', 'string', 'max:20000'],
            'hint_quota' => ['nullable', 'integer', 'min:0', 'max:50'],
            'video_sim_enabled' => ['nullable', 'boolean'],
            'require_fullscreen' => ['nullable', 'boolean'],
            'hint_editor_scope' => ['nullable', 'string', 'in:admin,admin_dosen'],
        ] + $this->content->rules();
    }

    /**
     * The simulation video is for beginners only and never for a class-token (exam) challenge. This is the real
     * check; the form only mirrors it by disabling the switch.
     *
     * @param  array<string, mixed>  $validated
     */
    private function assertVideoAllowed(array $validated, ?string $challengeId): void
    {
        if (! (bool) ($validated['video_sim_enabled'] ?? false)) {
            return;
        }
        if (! VideoSimulation::levelAllows((string) ($validated['skill_level'] ?? ''))) {
            throw ValidationException::withMessages(['video_sim_enabled' => 'Video simulasi hanya boleh untuk tingkat Pemula atau Dasar.']);
        }
        if ($challengeId !== null && $this->isClassToken($challengeId)) {
            throw ValidationException::withMessages(['video_sim_enabled' => 'Video simulasi tidak boleh dinyalakan untuk tantangan token kelas (mode ujian).']);
        }
    }

    /** A class-token (exam) challenge is one that has been given to a class. */
    private function isClassToken(string $challengeId): bool
    {
        return VideoSimulation::isClassToken($challengeId);
    }

    /**
     * Columns written next to the descriptor. The guide and the skeleton stay out of the descriptor on purpose.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function composerColumns(array $validated): array
    {
        $steps = [];
        foreach ((array) ($validated['creator_guide'] ?? []) as $row) {
            $step = [
                'alat' => trim((string) ($row['alat'] ?? '')),
                'keluaran' => trim((string) ($row['keluaran'] ?? '')),
                'hampir' => trim((string) ($row['hampir'] ?? '')),
            ];
            if ($step['alat'] !== '' || $step['keluaran'] !== '' || $step['hampir'] !== '') {
                $steps[] = $step;
            }
        }
        $skeleton = trim((string) ($validated['code_skeleton'] ?? ''));

        return [
            'creator_guide_json' => $steps === [] ? null : json_encode(['langkah' => $steps], JSON_UNESCAPED_UNICODE),
            'code_skeleton' => $skeleton === '' ? null : $skeleton,
            'hint_quota' => isset($validated['hint_quota']) ? (int) $validated['hint_quota'] : null,
            'video_sim_enabled' => (bool) ($validated['video_sim_enabled'] ?? false) ? 1 : 0,
            'hint_editor_scope' => (string) ($validated['hint_editor_scope'] ?? 'admin'),
            'require_fullscreen' => (bool) ($validated['require_fullscreen'] ?? false) ? 1 : 0,
        ];
    }

    /** @return array<string, mixed> */
    private function formData(Request $request): array
    {
        return [
            'adminUser' => $request->attributes->get('admin_user'),
            'ownerEmail' => (string) AdminOwner::email(),
        ];
    }

    /**
     * Shows the form again without a redirect: sessions live in a cookie, which is too small to
     * carry a whole challenge, so flashed errors and input would silently disappear.
     */
    private function formAgain(Request $request, View $view, ValidationException $e): Response
    {
        $request->session()->now('_old_input', $request->except('_token'));

        return response($view->withErrors($e->validator)->render(), 422);
    }

    private function editableChallenge(string $id, bool $allowLecturerQuiz = false): object
    {
        $challenge = DB::table('challenges')->where('id', $id)->first();
        abort_if(
            $challenge === null || $challenge->descriptor_json === null || $this->descriptors->isRepositoryChallengeId($id)
                || ($challenge->lecturer_id !== null && ! $allowLecturerQuiz),
            404
        );

        return $challenge;
    }

    /** @param  array<string, mixed>  $details */
    private function audit(Request $request, string $action, string $challengeId, array $details): void
    {
        $adminUser = $request->attributes->get('admin_user');
        $this->auditService->record([
            'actor_id' => (string) ($adminUser['id'] ?? auth()->user()?->id ?? 'system'),
            'actor_email' => (string) ($adminUser['email'] ?? auth()->user()?->email ?? config('admin.owner_email')),
            'action' => $action,
            'target_type' => 'challenge',
            'target_id' => $challengeId,
            'details' => $details,
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);
    }

    /**
     * Hapus tantangan yang belum pernah dikerjakan.
     */
    public function destroy(Request $request, string $id): RedirectResponse
    {
        $challenge = DB::table('challenges')->where('id', $id)->first();
        if ($challenge === null) {
            return redirect()->route('admin.challenges.index')
                ->with('error', 'Tantangan tidak ditemukan.');
        }

        if ($this->descriptors->isRepositoryChallengeId($id)) {
            return redirect()->route('admin.challenges.index')
                ->with('error', 'Tantangan bawaan tidak bisa dihapus dari panel.');
        }
        abort_if($challenge->lecturer_id !== null, 404);
        if ($this->content->hasStudentActivity($id)) {
            return redirect()->route('admin.challenges.index')
                ->with('error', 'Tantangan ini sudah dikerjakan mahasiswa, jadi tidak bisa dihapus. Arsipkan saja.');
        }

        DB::table('hints')->where('challenge_id', $id)->delete();
        DB::table('tasks')->where('challenge_id', $id)->delete();
        DB::table('challenges')->where('id', $id)->delete();

        $adminUser = $request->attributes->get('admin_user');
        $this->auditService->record([
            'actor_id' => (string) ($adminUser['id'] ?? auth()->user()?->id ?? 'system'),
            'actor_email' => (string) ($adminUser['email'] ?? auth()->user()?->email ?? config('admin.owner_email')),
            'action' => 'delete_challenge',
            'target_type' => 'challenge',
            'target_id' => $id,
            'details' => [
                'challenge_title' => $challenge->title,
            ],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return redirect()->route('admin.challenges.index')
            ->with('success', "Tantangan '{$challenge->title}' berhasil dihapus dari katalog.");
    }

    /**
     * Ekspor spesifikasi tantangan ke berkas YAML standar RetazCTF.
     */
    public function exportYaml(string $id): Response
    {
        $challenge = DB::table('challenges')->where('id', $id)->first();
        if ($challenge === null) {
            abort(404, 'Tantangan tidak ditemukan.');
        }

        $tasks = DB::table('tasks')->where('challenge_id', $id)->orderBy('task_number')->get();
        $hints = DB::table('hints')->where('challenge_id', $id)->orderBy('hint_level')->get()->groupBy('task_id');

        $tingkatMap = [
            'Pemula' => 0,
            'Dasar' => 1,
            'Menengah' => 2,
            'Mahir' => 3,
            'Ahli' => 4,
        ];

        $tugasList = [];
        foreach ($tasks as $t) {
            $tHints = [];
            if (isset($hints[$t->id])) {
                foreach ($hints[$t->id] as $h) {
                    $tHints[] = [
                        'isi' => $h->content,
                        'potongan' => (int) $h->deduction_percent,
                    ];
                }
            }

            $tugasItem = [
                'id' => 't'.$t->task_number,
                'pertanyaan' => $t->question,
                'jenis' => $t->type,
                'poin' => (int) $t->base_points,
                'petunjuk' => $tHints,
            ];
            $tugasList[] = $tugasItem;
        }

        $attackCard = json_decode((string) $challenge->attack_card_json, true) ?: [
            'target' => $challenge->title,
            'celah' => $challenge->summary,
            'cara_kerja' => '',
            'keuntungan' => '',
            'pertahanan' => '',
        ];

        $animation = json_decode((string) $challenge->animation_steps_json, true) ?: [
            'pelaku' => ['pengguna', 'aplikasi', 'penyerang'],
            'langkah' => [],
        ];

        $rubric = json_decode((string) $challenge->rubric_json, true) ?: ['konsep', 'dampak', 'mitigasi'];

        $exportData = [
            'id' => $challenge->id,
            'versi' => 1,
            'judul' => $challenge->title,
            'ringkasan' => $challenge->summary,
            'tingkat' => $tingkatMap[$challenge->skill_level] ?? 1,
            'kategori' => $challenge->owasp_category,
            'perkiraan_menit' => (int) $challenge->estimated_minutes,
            'bilik' => [
                'template' => $challenge->container_template ?: 'node-express-sqlite',
                'umur_menit' => (int) $challenge->container_ttl_minutes,
                'kotak_serang' => (bool) $challenge->has_attack_box,
            ],
            'kartu_serangan' => $attackCard,
            'animasi' => $animation,
            'cerita' => $challenge->story,
            'tugas' => $tugasList,
            'rubrik' => $rubric,
        ];

        $yamlContent = Yaml::dump($exportData, 6, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);

        return response($yamlContent, 200, [
            'Content-Type' => 'text/yaml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$challenge->id.'.yaml"',
        ]);
    }
}
