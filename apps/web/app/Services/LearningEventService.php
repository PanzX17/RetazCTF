<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Pseudonymised learning trail (docs/05-peran-ai.md section 7). The payload is a small whitelist
 * of facts (verdicts, counts, levels). It can never carry a flag, an answer or message text, and
 * the service refuses anything that looks like one.
 */
class LearningEventService
{
    /** @var list<string> */
    public const TYPES = [
        'modul_dibuka', 'langkah_animasi_selesai', 'tugas_mulai', 'jawaban_dikirim', 'petunjuk_dibuka',
        'mentor_pesan', 'bilik_mulai', 'bilik_berhenti', 'patch_dikirim', 'penjelasan_dikirim',
        'rekomendasi_tampil', 'rekomendasi_diklik', 'evaluasi_ai_dibuat',
        'ringkasan_kelas_dibuat', 'umpan_balik_disetujui', 'pengawas_pindai',
        'kotak_mulai', 'kotak_dibuka', 'kotak_berhenti', 'kotak_ditolak',
        'nilai_diunduh', 'kuis_diajukan', 'kuis_ditinjau', 'penempatan_selesai', 'tingkat_dipilih',
    ];

    /** Key words that name secret or free-text data (matched per "_" segment). */
    private const FORBIDDEN_KEY_WORDS = ['flag', 'answer', 'jawaban', 'token', 'password', 'secret', 'prompt', 'content', 'message', 'reply', 'pesan'];

    /** Keys that would hold raw user text when used as the whole key. */
    private const FORBIDDEN_EXACT_KEYS = ['explanation', 'penjelasan', 'diff', 'patch', 'text', 'code', 'input', 'output'];

    private const MAX_STRING_LENGTH = 80;

    public function __construct(private readonly CryptoService $crypto) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function record(
        string $userId,
        string $type,
        ?string $challengeId = null,
        ?string $taskId = null,
        array $payload = [],
        ?string $correlationId = null
    ): void {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Jenis peristiwa pembelajaran tidak dikenal: {$type}");
        }
        $this->assertSafe($payload);

        DB::table('learning_events')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'research_pseudonym' => $this->crypto->deriveResearchPseudonym($userId),
            'event_type' => $type,
            'challenge_id' => $challengeId,
            'task_id' => $taskId,
            'payload_json' => $payload === [] ? null : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'correlation_id' => $correlationId !== null && Str::isUuid($correlationId) ? $correlationId : (string) Str::uuid(),
            'created_at' => now()->utc()->format('Y-m-d H:i:s.v'),
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function assertSafe(array $payload): void
    {
        foreach ($payload as $key => $value) {
            $name = strtolower((string) $key);
            if (in_array($name, self::FORBIDDEN_EXACT_KEYS, true)) {
                throw new InvalidArgumentException("Kunci muatan tidak diizinkan: {$name}");
            }
            foreach (explode('_', $name) as $part) {
                if (in_array($part, self::FORBIDDEN_KEY_WORDS, true)) {
                    throw new InvalidArgumentException("Kunci muatan tidak diizinkan: {$name}");
                }
            }

            if (is_array($value)) {
                $this->assertSafe($value);
            } elseif (is_string($value)) {
                if (mb_strlen($value) > self::MAX_STRING_LENGTH || preg_match('/[A-Za-z]+\{[0-9A-Za-z_\-]{8,}\}/', $value) === 1) {
                    throw new InvalidArgumentException("Nilai muatan terlalu panjang atau menyerupai flag pada kunci: {$name}");
                }
            }
        }
    }
}
