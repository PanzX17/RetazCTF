<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AdminAuditService;
use App\Services\Ai\AiGatewayService;
use App\Services\ChallengeDescriptorService;
use App\Support\AdminOwner;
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
        protected ChallengeDescriptorService $descriptors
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
        $adminOperationalMode = (string) $request->session()->get('admin_operational_mode', 'harian');

        return view('admin.challenges.index', [
            'challenges' => $challenges,
            'stats' => $stats,
            'categories' => $categories,
            'search' => $search,
            'categoryFilter' => $categoryFilter,
            'levelFilter' => $levelFilter,
            'statusFilter' => $statusFilter,
            'adminUser' => $adminUser,
            'adminOperationalMode' => $adminOperationalMode,
            'ownerEmail' => (string) AdminOwner::email(),
        ]);
    }

    /**
     * Halaman pembuatan tantangan baru (Manual & Generator AI).
     */
    public function create(Request $request): View
    {
        $adminUser = $request->attributes->get('admin_user');
        $adminOperationalMode = (string) $request->session()->get('admin_operational_mode', 'harian');

        return view('admin.challenges.create', [
            'adminUser' => $adminUser,
            'adminOperationalMode' => $adminOperationalMode,
            'ownerEmail' => (string) AdminOwner::email(),
        ]);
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
     * Simpan tantangan baru ke basis data.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9\-]+$/', 'unique:challenges,id', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->descriptors->isRepositoryChallengeId((string) $value)) {
                    $fail('ID ini sudah dipakai tantangan bawaan. Pilih ID lain.');
                }
            }],
            'title' => 'required|string|max:160',
            'summary' => 'required|string|max:280',
            'owasp_category' => 'required|string|max:120',
            'skill_level' => 'required|string|in:Pemula,Dasar,Menengah,Mahir,Ahli',
            'estimated_minutes' => 'required|integer|min:5|max:180',
            'container_template' => 'nullable|string|max:64',
            'status' => 'required|string|in:published,draft,archived',
            'story' => 'required|string',
            'target' => 'required|string|max:200',
            'celah' => 'required|string|max:500',
            'cara_kerja' => 'required|string|max:500',
            'keuntungan' => 'required|string|max:500',
            'pertahanan' => 'required|string|max:500',
            'tasks' => 'required|array|min:1',
            'tasks.*.question' => 'required|string',
            'tasks.*.type' => 'required|string|in:flag,teks,text,angka_acak',
            'tasks.*.base_points' => 'required|integer|min:10|max:100',
            'tasks.*.expected_answer' => 'nullable|string|max:255',
            'tasks.*.hints' => 'nullable|array',
            'tasks.*.hints.*.content' => 'required|string',
            'tasks.*.hints.*.deduction_percent' => 'required|integer|in:10,25,40',
        ]);

        // A published challenge must be finishable. Only "teks" tasks with a stored answer can be
        // answered until bilik templates exist for admin challenges; anything else stays a draft.
        if ($validated['status'] === 'published') {
            foreach ($validated['tasks'] as $t) {
                $isText = in_array($t['type'], ['teks', 'text'], true);
                if (! $isText || trim((string) ($t['expected_answer'] ?? '')) === '') {
                    throw ValidationException::withMessages([
                        'tasks' => 'Tantangan berstatus Terbit hanya boleh berisi tugas jenis teks yang punya kunci jawaban. Tugas flag atau angka acak membutuhkan bilik, jadi simpan sebagai Draf.',
                    ]);
                }
            }
        }

        $challengeId = $validated['id'];
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');

        $attackCard = [
            'target' => $validated['target'],
            'celah' => $validated['celah'],
            'cara_kerja' => $validated['cara_kerja'],
            'keuntungan' => $validated['keuntungan'],
            'pertahanan' => $validated['pertahanan'],
        ];

        $animationSteps = [
            'pelaku' => ['pengguna', 'aplikasi', 'penyerang'],
            'langkah' => [
                ['dari' => 'pengguna', 'ke' => 'aplikasi', 'teks' => 'Pengguna berinteraksi dengan alur standar aplikasi.'],
                ['dari' => 'penyerang', 'ke' => 'aplikasi', 'teks' => 'Penyerang memanfaatkan kelemahan masukan '.$validated['celah']],
                ['dari' => 'aplikasi', 'ke' => 'penyerang', 'teks' => 'Aplikasi memproses muatan eksploitasi dan membocorkan data.'],
            ],
        ];

        $rubric = [
            'konsep' => 'Mahasiswa memahami dasar arsitektur kerentanan.',
            'dampak' => 'Mahasiswa memetakan risiko keamanan aplikasi web.',
            'mitigasi' => 'Mahasiswa mampu menuliskan kode remediasi aman.',
        ];

        $totalPoints = 0;
        foreach ($validated['tasks'] as $t) {
            $totalPoints += (int) $t['base_points'];
        }

        // One schema, one validator: the admin form produces the same canonical descriptor a
        // challenge.yaml would, in mode "content" (no bilik image, flag or reference solution).
        $owasp = $this->descriptors->canonicalOwaspCategory($validated['owasp_category']);
        if ($owasp === null) {
            throw ValidationException::withMessages([
                'owasp_category' => 'Kategori OWASP harus mengikuti daftar OWASP Top 10 edisi 2021, misalnya A03:2021 - Injection.',
            ]);
        }

        $tugas = [];
        foreach ($validated['tasks'] as $idx => $t) {
            $taskHints = [];
            foreach ((array) ($t['hints'] ?? []) as $h) {
                $taskHints[] = ['isi' => (string) $h['content'], 'potongan' => (int) $h['deduction_percent']];
            }
            $tugas[] = [
                'id' => 't'.($idx + 1),
                'pertanyaan' => (string) $t['question'],
                'jenis' => $t['type'] === 'text' ? 'teks' : $t['type'],
                'poin' => (int) $t['base_points'],
                'petunjuk' => count($taskHints) === 3 ? $taskHints : [],
            ];
        }

        $descriptor = [
            'id' => $challengeId,
            'version' => '1.0.0',
            'mode' => 'content',
            'title' => $validated['title'],
            'summary' => $validated['summary'],
            'description' => $validated['story'],
            'owaspCategory' => $owasp,
            'skillLevel' => $validated['skill_level'],
            'cerita' => $validated['story'],
            'kartu_serangan' => $attackCard,
            'animasi' => $animationSteps,
            'tugas' => $tugas,
        ];

        $check = $this->descriptors->validateDescriptor($descriptor, null, false);
        if (! $check['ok']) {
            throw ValidationException::withMessages(['descriptor' => $check['errors']]);
        }

        $descriptorJson = json_encode($descriptor, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $descriptorPath = 'database:challenges/'.$challengeId;
        $descriptorHash = hash('sha256', $descriptorJson);

        DB::table('challenges')->insert([
            'id' => $challengeId,
            'version' => '1',
            'title' => $validated['title'],
            'summary' => $validated['summary'],
            'owasp_category' => $owasp,
            'skill_level' => $validated['skill_level'],
            'descriptor_path' => $descriptorPath,
            'descriptor_hash' => $descriptorHash,
            'descriptor_json' => $descriptorJson,
            'status' => $validated['status'],
            'base_points' => $totalPoints > 0 ? $totalPoints : 100,
            'estimated_minutes' => (int) $validated['estimated_minutes'],
            'attack_card_json' => json_encode($attackCard, JSON_UNESCAPED_UNICODE),
            'animation_steps_json' => json_encode($animationSteps, JSON_UNESCAPED_UNICODE),
            'story' => $validated['story'],
            'quiz_json' => null,
            'rubric_json' => json_encode($rubric, JSON_UNESCAPED_UNICODE),
            'container_template' => $validated['container_template'] ?? 'node-express-sqlite',
            'container_ttl_minutes' => 60,
            'has_attack_box' => 0,
            'correlation_id' => (string) Str::uuid(),
            'created_at' => $nowStr,
            'updated_at' => $nowStr,
        ]);

        foreach ($validated['tasks'] as $idx => $t) {
            $fullTaskId = $challengeId.'-t'.($idx + 1);
            $taskType = ($t['type'] === 'text') ? 'teks' : $t['type'];

            $expectedHash = null;
            if ($taskType === 'teks' && ! empty($t['expected_answer'])) {
                $expectedHash = hash('sha256', strtolower(trim((string) $t['expected_answer'])));
            }

            DB::table('tasks')->insert([
                'id' => $fullTaskId,
                'challenge_id' => $challengeId,
                'task_number' => $idx + 1,
                'question' => (string) $t['question'],
                'type' => $taskType,
                'base_points' => (int) $t['base_points'],
                'expected_answer_hash' => $expectedHash,
                'salt_param' => null,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            if (! empty($t['hints']) && is_array($t['hints'])) {
                foreach ($t['hints'] as $hIdx => $h) {
                    $hintId = $fullTaskId.'-h'.($hIdx + 1);
                    DB::table('hints')->insert([
                        'id' => $hintId,
                        'task_id' => $fullTaskId,
                        'challenge_id' => $challengeId,
                        'hint_level' => $hIdx + 1,
                        'content' => (string) $h['content'],
                        'deduction_percent' => (int) ($h['deduction_percent'] ?? (10 * ($hIdx + 1))),
                        'created_at' => $nowStr,
                    ]);
                }
            }
        }

        // Catat audit admin
        $adminUser = $request->attributes->get('admin_user');
        $this->auditService->record([
            'actor_id' => (string) ($adminUser['id'] ?? auth()->user()?->id ?? 'system'),
            'actor_email' => (string) ($adminUser['email'] ?? auth()->user()?->email ?? config('admin.owner_email')),
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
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
     * Hapus tantangan beserta tugas dan petunjuknya.
     */
    public function destroy(Request $request, string $id): RedirectResponse
    {
        $challenge = DB::table('challenges')->where('id', $id)->first();
        if ($challenge === null) {
            return redirect()->route('admin.challenges.index')
                ->with('error', 'Tantangan tidak ditemukan.');
        }

        DB::table('hints')->where('challenge_id', $id)->delete();
        DB::table('tasks')->where('challenge_id', $id)->delete();
        DB::table('flag_submissions')->where('challenge_id', $id)->delete();
        DB::table('hint_unlocks')->where('challenge_id', $id)->delete();
        DB::table('hint_openings')->where('challenge_id', $id)->delete();
        DB::table('task_progress')->where('challenge_id', $id)->delete();
        DB::table('challenge_patches')->where('challenge_id', $id)->delete();
        DB::table('challenges')->where('id', $id)->delete();

        $adminUser = $request->attributes->get('admin_user');
        $this->auditService->record([
            'actor_id' => (string) ($adminUser['id'] ?? auth()->user()?->id ?? 'system'),
            'actor_email' => (string) ($adminUser['email'] ?? auth()->user()?->email ?? config('admin.owner_email')),
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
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
