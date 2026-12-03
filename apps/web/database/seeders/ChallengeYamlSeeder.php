<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\ChallengeDescriptorService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Loads authoring YAML files (the Indonesian pedagogical format of docs/05-peran-ai.md section 6)
 * into the database. Each file is turned into the one canonical descriptor (mode "content"),
 * validated by ChallengeDescriptorService::validateDescriptor and stored in challenges.descriptor_json,
 * exactly like a challenge created in the admin form. Answers never enter the descriptor; only their
 * hash is kept on the task row.
 */
class ChallengeYamlSeeder extends Seeder
{
    private const TINGKAT = [0 => 'Pemula', 1 => 'Dasar', 2 => 'Menengah', 3 => 'Mahir', 4 => 'Ahli'];

    public function __construct(private readonly ?ChallengeDescriptorService $descriptorService = null) {}

    private function descriptors(): ChallengeDescriptorService
    {
        return $this->descriptorService ?? app(ChallengeDescriptorService::class);
    }

    public function run(?string $directoryPath = null): int
    {
        $dir = $directoryPath ?? base_path('database/challenges');
        if (! is_dir($dir)) {
            return 0;
        }

        $files = glob($dir.'/*.{yaml,yml}', GLOB_BRACE);
        if (! is_array($files) || $files === []) {
            return 0;
        }
        sort($files);

        // Validate every file first so a bad file leaves the database untouched.
        $prepared = [];
        foreach ($files as $filePath) {
            $prepared[] = $this->prepare($filePath);
        }

        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        foreach ($prepared as $item) {
            DB::transaction(fn () => $this->write($item, $nowStr));
        }

        return count($prepared);
    }

    /**
     * @return array{data: array<string, mixed>, descriptor: array<string, mixed>, json: string, status: string, file: string}
     */
    private function prepare(string $filePath): array
    {
        $name = basename($filePath);
        $raw = file_get_contents($filePath);
        if ($raw === false) {
            throw new RuntimeException("Berkas {$name} tidak dapat dibaca.");
        }

        try {
            $data = Yaml::parse($raw);
        } catch (ParseException $e) {
            throw new RuntimeException("Berkas {$name} tidak valid: sintaks YAML salah ({$e->getMessage()}).");
        }
        if (! is_array($data) || array_is_list($data)) {
            throw new RuntimeException("Berkas {$name} tidak valid: isinya harus berupa objek YAML.");
        }

        $descriptor = $this->toDescriptor($data);
        $id = (string) $descriptor['id'];

        $check = $this->descriptors()->validateDescriptor($descriptor, null, false);
        if (! $check['ok']) {
            throw new RuntimeException("Berkas {$name} tidak valid:\n- ".implode("\n- ", $check['errors']));
        }
        if ($this->descriptors()->isRepositoryChallengeId($id)) {
            throw new RuntimeException("Berkas {$name}: ID '{$id}' sudah dipakai tantangan bawaan di folder challenges/.");
        }
        if (DB::table('task_progress')->where('challenge_id', $id)->exists() || DB::table('hint_openings')->where('challenge_id', $id)->exists()) {
            throw new RuntimeException("Berkas {$name}: tantangan '{$id}' sudah memiliki progres mahasiswa. Seed ulang dibatalkan agar progres tidak hilang.");
        }

        // A published challenge must be finishable: only "teks" tasks with an answer can be answered
        // until bilik templates exist; everything else stays a draft.
        $publishable = true;
        foreach ((array) ($data['tugas'] ?? []) as $task) {
            $isText = is_array($task) && ($task['jenis'] ?? null) === 'teks';
            if (! $isText || trim((string) ($task['jawaban'] ?? '')) === '') {
                $publishable = false;
            }
        }

        return [
            'data' => $data,
            'descriptor' => $descriptor,
            'json' => json_encode($descriptor, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'status' => $publishable ? 'published' : 'draft',
            'file' => $name,
        ];
    }

    /**
     * Maps the authoring format to the canonical descriptor. The answer (`jawaban`) and the salt are
     * deliberately left out.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function toDescriptor(array $data): array
    {
        $id = (string) ($data['id'] ?? '');
        $story = trim((string) preg_replace('/\s+/', ' ', (string) ($data['cerita'] ?? '')));
        $level = self::TINGKAT[(int) ($data['tingkat'] ?? 1)] ?? 'Dasar';
        $owasp = $this->descriptors()->canonicalOwaspCategory((string) ($data['kategori'] ?? '')) ?? (string) ($data['kategori'] ?? '');

        $title = trim((string) ($data['judul'] ?? ($data['kartu_serangan']['target'] ?? ucwords(str_replace('-', ' ', $id)))));
        $summary = trim((string) ($data['ringkasan'] ?? $story));

        $tugas = [];
        foreach ((array) ($data['tugas'] ?? []) as $task) {
            if (! is_array($task)) {
                continue;
            }
            $hints = [];
            foreach ((array) ($task['petunjuk'] ?? []) as $i => $hint) {
                $hints[] = [
                    'isi' => (string) ($hint['isi'] ?? ''),
                    'potongan' => (int) ($hint['potongan'] ?? (10 * ($i + 1))),
                ];
            }
            $tugas[] = [
                'id' => (string) ($task['id'] ?? ''),
                'pertanyaan' => (string) ($task['pertanyaan'] ?? ''),
                'jenis' => $task['jenis'] ?? null,
                'poin' => $task['poin'] ?? null,
                'petunjuk' => $hints,
            ];
        }

        $descriptor = [
            'id' => $id,
            'version' => $this->semver($data['versi'] ?? '1'),
            'mode' => 'content',
            'title' => $this->cut($title, 140),
            'summary' => $this->cut($summary, 240),
            'description' => $story,
            'owaspCategory' => $owasp,
            'skillLevel' => $level,
            'cerita' => $story,
            'tugas' => $tugas,
        ];
        foreach (['kartu_serangan', 'animasi'] as $block) {
            if (array_key_exists($block, $data)) {
                $descriptor[$block] = $data[$block];
            }
        }

        return $descriptor;
    }

    private function semver(mixed $value): string
    {
        $text = trim((string) $value);
        if (preg_match('/^\d+$/', $text) === 1) {
            return $text.'.0.0';
        }
        if (preg_match('/^\d+\.\d+$/', $text) === 1) {
            return $text.'.0';
        }

        return $text;
    }

    /** Cuts to a byte budget (the validator counts bytes) without splitting a character. */
    private function cut(string $text, int $maxBytes): string
    {
        while (strlen($text) > $maxBytes) {
            $text = mb_substr($text, 0, mb_strlen($text) - 1);
        }

        return $text;
    }

    /**
     * @param  array{data: array<string, mixed>, descriptor: array<string, mixed>, json: string, status: string, file: string}  $item
     */
    private function write(array $item, string $nowStr): void
    {
        $data = $item['data'];
        $descriptor = $item['descriptor'];
        $challengeId = (string) $descriptor['id'];

        $totalPoints = 0;
        foreach ((array) $data['tugas'] as $t) {
            $totalPoints += (int) ($t['poin'] ?? 0);
        }

        DB::table('challenges')->updateOrInsert(
            ['id' => $challengeId],
            [
                'version' => (string) $descriptor['version'],
                'title' => (string) $descriptor['title'],
                'summary' => (string) $descriptor['summary'],
                'owasp_category' => (string) $descriptor['owaspCategory'],
                'skill_level' => (string) $descriptor['skillLevel'],
                'descriptor_path' => 'database:challenges/'.$challengeId,
                'descriptor_hash' => hash('sha256', $item['json']),
                'descriptor_json' => $item['json'],
                'status' => $item['status'],
                'base_points' => $totalPoints > 0 ? $totalPoints : 100,
                'estimated_minutes' => (int) ($data['perkiraan_menit'] ?? 20),
                'attack_card_json' => isset($data['kartu_serangan']) ? json_encode($data['kartu_serangan'], JSON_UNESCAPED_UNICODE) : null,
                'animation_steps_json' => isset($data['animasi']) ? json_encode($data['animasi'], JSON_UNESCAPED_UNICODE) : null,
                'story' => (string) $descriptor['cerita'],
                'quiz_json' => isset($data['cek_pemahaman']) ? json_encode($data['cek_pemahaman'], JSON_UNESCAPED_UNICODE) : null,
                'rubric_json' => json_encode($data['rubrik'] ?? ['konsep', 'dampak', 'mitigasi'], JSON_UNESCAPED_UNICODE),
                'container_template' => (string) ($data['bilik']['template'] ?? 'default-lab'),
                'container_ttl_minutes' => (int) ($data['bilik']['umur_menit'] ?? 60),
                'has_attack_box' => ! empty($data['bilik']['kotak_serang']) ? 1 : 0,
                'correlation_id' => (string) Str::uuid(),
                'updated_at' => $nowStr,
            ]
        );

        // Tasks and hints are rebuilt cleanly. This is safe because prepare() refused any challenge
        // that already has student progress (deleting tasks cascades to task_progress and hint_openings).
        DB::table('hints')->where('challenge_id', $challengeId)->delete();
        DB::table('tasks')->where('challenge_id', $challengeId)->delete();

        foreach ((array) $data['tugas'] as $idx => $t) {
            $fullTaskId = $challengeId.'-'.(string) $t['id'];
            $taskType = (string) $t['jenis'];

            $expectedHash = null;
            if ($taskType === 'teks' && isset($t['jawaban']) && trim((string) $t['jawaban']) !== '') {
                $expectedHash = hash('sha256', strtolower(trim((string) $t['jawaban'])));
            }

            DB::table('tasks')->insert([
                'id' => $fullTaskId,
                'challenge_id' => $challengeId,
                'task_number' => $idx + 1,
                'question' => (string) $t['pertanyaan'],
                'type' => $taskType,
                'base_points' => (int) $t['poin'],
                'expected_answer_hash' => $expectedHash,
                'salt_param' => isset($t['salt']) ? (string) $t['salt'] : null,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            foreach ((array) ($t['petunjuk'] ?? []) as $hIdx => $h) {
                DB::table('hints')->insert([
                    'id' => $fullTaskId.'-h'.($hIdx + 1),
                    'task_id' => $fullTaskId,
                    'challenge_id' => $challengeId,
                    'hint_level' => $hIdx + 1,
                    'content' => (string) $h['isi'],
                    'deduction_percent' => (int) ($h['potongan'] ?? (10 * ($hIdx + 1))),
                    'created_at' => $nowStr,
                ]);
            }
        }
    }
}
