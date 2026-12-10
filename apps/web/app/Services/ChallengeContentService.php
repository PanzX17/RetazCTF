<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores text challenges written in a form (admin panel or lecturer quiz): one set of rules, one
 * canonical descriptor and one place that writes tasks and hints.
 */
class ChallengeContentService
{
    public const MAX_TASKS = 10;

    public function __construct(private readonly ChallengeDescriptorService $descriptors) {}

    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'title' => 'required|string|max:160',
            'summary' => 'required|string|max:280',
            'nav_teaser' => 'nullable|string|max:80',
            'owasp_category' => 'required|string|max:120',
            'skill_level' => 'required|string|in:Pemula,Dasar,Menengah,Mahir,Ahli',
            'estimated_minutes' => 'required|integer|min:5|max:180',
            'container_template' => 'nullable|string|max:64',
            'story' => 'required|string|max:5000',
            'target' => 'required|string|max:200',
            'celah' => 'required|string|max:500',
            'cara_kerja' => 'required|string|max:500',
            'keuntungan' => 'required|string|max:500',
            'pertahanan' => 'required|string|max:500',
            'tasks' => 'required|array|min:1|max:'.self::MAX_TASKS,
            'tasks.*.origin' => 'nullable|integer|min:0|max:'.self::MAX_TASKS,
            'tasks.*.question' => 'required|string|max:1000',
            'tasks.*.type' => 'required|string|in:flag,teks,text,angka_acak',
            'tasks.*.base_points' => 'required|integer|min:10|max:100',
            'tasks.*.expected_answer' => 'nullable|string|max:255',
            'tasks.*.hints' => 'nullable|array|max:3',
            'tasks.*.hints.*.content' => 'required|string|max:1000',
            'tasks.*.hints.*.deduction_percent' => 'required|integer|in:10,25,40',
        ];
    }

    /**
     * @param  array<string, mixed>  $data  Validated input.
     * @param  array<string, mixed>  $columns  Extra challenge columns, such as the owning lecturer.
     */
    public function create(string $id, array $data, string $status, array $columns = []): void
    {
        $tasks = array_values($data['tasks']);
        if ($status === 'published' || $status === 'review') {
            $this->assertPublishable(array_map(static fn (array $t): array => [
                'type' => $t['type'],
                'has_key' => trim((string) ($t['expected_answer'] ?? '')) !== '',
            ], $tasks), isset($columns['lecturer_id']));
        }

        $card = $this->attackCard($data);
        $animation = [
            'pelaku' => ['pengguna', 'aplikasi', 'penyerang'],
            'langkah' => [
                ['dari' => 'pengguna', 'ke' => 'aplikasi', 'teks' => 'Pengguna berinteraksi dengan alur standar aplikasi.'],
                ['dari' => 'penyerang', 'ke' => 'aplikasi', 'teks' => 'Penyerang memanfaatkan kelemahan masukan '.$data['celah']],
                ['dari' => 'aplikasi', 'ke' => 'penyerang', 'teks' => 'Aplikasi memproses muatan eksploitasi dan membocorkan data.'],
            ],
        ];
        $rubric = [
            'konsep' => 'Mahasiswa memahami dasar arsitektur kerentanan.',
            'dampak' => 'Mahasiswa memetakan risiko keamanan aplikasi web.',
            'mitigasi' => 'Mahasiswa mampu menuliskan kode remediasi aman.',
        ];
        $descriptor = $this->buildDescriptor($id, ['tasks' => $tasks] + $data, $card, $animation);
        $json = json_encode($descriptor, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $now = $this->now();

        DB::transaction(function () use ($id, $data, $tasks, $status, $columns, $card, $animation, $rubric, $descriptor, $json, $now): void {
            DB::table('challenges')->insert($columns + [
                'id' => $id,
                'version' => '1',
                'title' => $data['title'],
                'summary' => $data['summary'],
                'owasp_category' => $descriptor['owaspCategory'],
                'skill_level' => $data['skill_level'],
                'descriptor_path' => 'database:challenges/'.$id,
                'descriptor_hash' => hash('sha256', $json),
                'descriptor_json' => $json,
                'status' => $status,
                'base_points' => (int) array_sum(array_column($tasks, 'base_points')),
                'estimated_minutes' => (int) $data['estimated_minutes'],
                'attack_card_json' => json_encode($card, JSON_UNESCAPED_UNICODE),
                'animation_steps_json' => json_encode($animation, JSON_UNESCAPED_UNICODE),
                'story' => $data['story'],
                'quiz_json' => null,
                'rubric_json' => json_encode($rubric, JSON_UNESCAPED_UNICODE),
                'container_template' => $data['container_template'] ?? 'node-express-sqlite',
                'container_ttl_minutes' => 60,
                'has_attack_box' => 0,
                'correlation_id' => (string) Str::uuid(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->writeTasks($id, $tasks, array_map(fn (array $t): ?string => $this->typedKey($t), $tasks), $now);
        });
    }

    /**
     * @param  array<string, mixed>  $data  Validated input.
     * @param  array<string, mixed>  $columns  Extra challenge columns to change.
     * @return bool Whether an answer key changed.
     */
    public function update(object $challenge, array $data, string $status, array $columns = []): bool
    {
        $id = (string) $challenge->id;
        $tasks = array_values($data['tasks']);
        $existing = DB::table('tasks')->where('challenge_id', $id)->orderBy('task_number')->get()->values();

        // Scores already given depend on the number, type and points of the tasks.
        if ($this->hasStudentActivity($id)) {
            $shape = static fn (string $type, int $points): string => ($type === 'text' ? 'teks' : $type).':'.$points;
            $before = $existing->map(static fn (object $t): string => $shape((string) $t->type, (int) $t->base_points))->all();
            $after = array_map(static fn (array $t): string => $shape($t['type'], (int) $t['base_points']), $tasks);
            if ($before !== $after) {
                throw ValidationException::withMessages([
                    'tasks' => 'Soal ini sudah dikerjakan mahasiswa, jadi jumlah tugas, tipe, dan poin tidak bisa diubah.',
                ]);
            }
        }

        // A blank key keeps the stored one: only its hash exists, so it cannot be shown again.
        $keys = [];
        $keyChanged = false;
        foreach ($tasks as $idx => $t) {
            $keys[$idx] = null;
            if (in_array($t['type'], ['teks', 'text'], true)) {
                // "origin" is the number the row had before tasks were added or removed (0 = new row),
                // so a blank key never inherits another question's answer.
                $position = isset($t['origin']) ? (int) $t['origin'] - 1 : $idx;
                $stored = $existing->get($position)?->expected_answer_hash;
                $typed = $this->typedKey($t);
                $keys[$idx] = $typed ?? $stored;
                $keyChanged = $keyChanged || ($typed !== null && $typed !== $stored);
            }
        }

        if ($status === 'published' || $status === 'review') {
            $this->assertPublishable(array_map(static fn (array $t, ?string $key): array => [
                'type' => $t['type'],
                'has_key' => $key !== null,
            ], $tasks, $keys), $challenge->lecturer_id !== null);
        }

        $card = $this->attackCard($data);
        $animation = json_decode((string) $challenge->animation_steps_json, true) ?: [];
        $descriptor = $this->buildDescriptor($id, ['tasks' => $tasks] + $data, $card, $animation);
        $json = json_encode($descriptor, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $now = $this->now();

        DB::transaction(function () use ($id, $data, $tasks, $keys, $status, $columns, $card, $descriptor, $json, $now): void {
            DB::table('challenges')->where('id', $id)->update($columns + [
                'title' => $data['title'],
                'summary' => $data['summary'],
                'owasp_category' => $descriptor['owaspCategory'],
                'skill_level' => $data['skill_level'],
                'estimated_minutes' => (int) $data['estimated_minutes'],
                'story' => $data['story'],
                'status' => $status,
                'attack_card_json' => json_encode($card, JSON_UNESCAPED_UNICODE),
                'descriptor_json' => $json,
                'descriptor_hash' => hash('sha256', $json),
                'base_points' => (int) array_sum(array_column($tasks, 'base_points')),
                'updated_at' => $now,
            ]);

            $this->writeTasks($id, $tasks, $keys, $now);
        });

        return $keyChanged;
    }

    /**
     * A published challenge must be finishable. Only "teks" tasks with a stored answer can be
     * answered until bilik templates exist for these challenges.
     *
     * @param  array<int, array{type: string, has_key: bool}>  $tasks
     */
    public function assertPublishable(array $tasks, bool $lecturerQuiz = false): void
    {
        foreach ($tasks as $t) {
            if (! in_array($t['type'], ['teks', 'text'], true) || ! $t['has_key']) {
                throw ValidationException::withMessages([
                    'tasks' => $lecturerQuiz
                        ? 'Setiap tugas harus punya kunci jawaban sebelum kuis diajukan.'
                        : 'Tantangan berstatus Terbit hanya boleh berisi tugas jenis teks yang punya kunci jawaban. Tugas flag atau angka acak membutuhkan bilik, jadi simpan sebagai Draf.',
                ]);
            }
        }
    }

    public function hasStudentActivity(string $id, ?array $userIds = null): bool
    {
        foreach (['task_progress', 'user_scores', 'flag_submissions', 'hint_openings', 'hint_unlocks', 'challenge_patches'] as $table) {
            $query = DB::table($table)->where('challenge_id', $id);
            if ($userIds !== null) {
                $query->whereIn('user_id', $userIds);
            }
            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, array<string, mixed>> Tasks as the forms show them; keys are never returned. */
    public function tasksForForm(string $id): array
    {
        $hints = DB::table('hints')->where('challenge_id', $id)->orderBy('hint_level')->get()->groupBy('task_id');

        return DB::table('tasks')->where('challenge_id', $id)->orderBy('task_number')->get()
            ->map(static fn (object $t): array => [
                'type' => (string) $t->type,
                'base_points' => (int) $t->base_points,
                'question' => (string) $t->question,
                'has_key' => $t->expected_answer_hash !== null,
                'hints' => $hints->get($t->id, collect())->pluck('content')->all(),
            ])->all();
    }

    /** @return array<string, string> */
    private function attackCard(array $data): array
    {
        return array_intersect_key($data, array_flip(['target', 'celah', 'cara_kerja', 'keuntungan', 'pertahanan']));
    }

    /**
     * One schema, one validator: a form produces the same canonical descriptor a challenge.yaml
     * would, in mode "content" (no bilik image, flag or reference solution). Answers are never
     * part of it.
     *
     * @return array<string, mixed>
     */
    private function buildDescriptor(string $id, array $data, array $card, array $animation): array
    {
        $owasp = $this->descriptors->canonicalOwaspCategory($data['owasp_category']);
        if ($owasp === null) {
            throw ValidationException::withMessages([
                'owasp_category' => 'Kategori OWASP harus mengikuti daftar OWASP Top 10 edisi 2021, misalnya A03:2021 - Injection.',
            ]);
        }

        $tugas = [];
        foreach ($data['tasks'] as $idx => $t) {
            $hints = [];
            foreach ((array) ($t['hints'] ?? []) as $h) {
                $hints[] = ['isi' => (string) $h['content'], 'potongan' => (int) $h['deduction_percent']];
            }
            $tugas[] = [
                'id' => 't'.($idx + 1),
                'pertanyaan' => (string) $t['question'],
                'jenis' => $t['type'] === 'text' ? 'teks' : $t['type'],
                'poin' => (int) $t['base_points'],
                'petunjuk' => count($hints) === 3 ? $hints : [],
            ];
        }

        $descriptor = [
            'id' => $id,
            'version' => '1.0.0',
            'mode' => 'content',
            'title' => $data['title'],
            'summary' => $data['summary'],
            'navTeaser' => trim((string) ($data['nav_teaser'] ?? '')),
            'description' => $data['story'],
            'owaspCategory' => $owasp,
            'skillLevel' => $data['skill_level'],
            'cerita' => $data['story'],
            'kartu_serangan' => $card,
            'animasi' => $animation,
            'tugas' => $tugas,
        ];

        $check = $this->descriptors->validateDescriptor($descriptor, null, false);
        if (! $check['ok']) {
            throw ValidationException::withMessages(['descriptor' => $check['errors']]);
        }

        return $descriptor;
    }

    /**
     * Rows keep their ids, so progress that points at them stays valid.
     *
     * @param  list<array<string, mixed>>  $tasks
     * @param  array<int, ?string>  $keys
     */
    private function writeTasks(string $id, array $tasks, array $keys, string $now): void
    {
        $taskIds = [];
        $hintIds = [];
        foreach ($tasks as $idx => $t) {
            $taskIds[] = $taskId = $id.'-t'.($idx + 1);
            $this->saveRow('tasks', $taskId, [
                'challenge_id' => $id,
                'task_number' => $idx + 1,
                'question' => (string) $t['question'],
                'type' => $t['type'] === 'text' ? 'teks' : $t['type'],
                'base_points' => (int) $t['base_points'],
                'expected_answer_hash' => $keys[$idx],
                'updated_at' => $now,
            ], ['salt_param' => null, 'created_at' => $now]);

            foreach (array_values((array) ($t['hints'] ?? [])) as $level => $h) {
                $hintIds[] = $hintId = $taskId.'-h'.($level + 1);
                $this->saveRow('hints', $hintId, [
                    'task_id' => $taskId,
                    'challenge_id' => $id,
                    'hint_level' => $level + 1,
                    'content' => (string) $h['content'],
                    'deduction_percent' => (int) $h['deduction_percent'],
                ], ['created_at' => $now]);
            }
        }
        DB::table('hints')->where('challenge_id', $id)->whereNotIn('id', $hintIds)->delete();
        DB::table('tasks')->where('challenge_id', $id)->whereNotIn('id', $taskIds)->delete();
    }

    /** @param  array<string, mixed>  $task */
    private function typedKey(array $task): ?string
    {
        $typed = trim((string) ($task['expected_answer'] ?? ''));

        return $typed === '' || ! in_array($task['type'], ['teks', 'text'], true) ? null : hash('sha256', strtolower($typed));
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $onInsert
     */
    private function saveRow(string $table, string $id, array $values, array $onInsert): void
    {
        if (DB::table($table)->where('id', $id)->exists()) {
            DB::table($table)->where('id', $id)->update($values);
        } else {
            DB::table($table)->insert(['id' => $id] + $values + $onInsert);
        }
    }

    private function now(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
    }
}
