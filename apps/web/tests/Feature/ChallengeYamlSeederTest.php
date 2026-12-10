<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ChallengeDescriptorService;
use App\Services\ChallengeScoringService;
use Database\Seeders\ChallengeYamlSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-18 follow-up: the YAML seeder (kancil:seed-challenges) goes through the single descriptor
 * schema and validator, so a seeded challenge is stored like an admin one and can be opened.
 */
class ChallengeYamlSeederTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/kancil-seed-'.bin2hex(random_bytes(4));
        mkdir($this->dir, 0700, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $f) {
            unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function yaml(string $id, string $taskType = 'teks', string $answerLine = '    jawaban: rahasia-uji'): string
    {
        $answer = $taskType === 'teks' ? $answerLine."\n" : '';

        return <<<YAML
id: {$id}
versi: 1
tingkat: 1
kategori: "A03:2021"
perkiraan_menit: 20
bilik:
  template: sqli-login
  umur_menit: 60
kartu_serangan:
  target: Formulir login portal uji
  celah: Penggabungan string mentah pada kueri
  cara_kerja: Masukan pengguna dianggap bagian dari perintah SQL
  keuntungan:
    motif: [akses]
    uraian: Masuk sebagai administrator tanpa kata sandi
  pertahanan: Gunakan kueri berparameter
animasi:
  pelaku: [pengguna, aplikasi, basis_data]
  langkah:
    - { dari: pengguna, ke: aplikasi, teks: "Pengguna mengirim masukan khusus." }
    - { dari: aplikasi, ke: basis_data, teks: "Aplikasi menggabungkan masukan ke kueri." }
    - { dari: basis_data, ke: aplikasi, teks: "Kueri dijalankan dengan logika yang berubah." }
cerita: >
  Sebuah portal uji baru diperbarui dan tim pengembang diduga lupa memakai kueri berparameter pada
  skrip verifikasi pengguna di portal tersebut.
tugas:
  - id: t1
    pertanyaan: Karakter apa yang memutus string literal pada SQL?
    jenis: {$taskType}
    poin: 40
{$answer}    petunjuk:
      - { isi: "Perhatikan simbol pembungkus teks literal.", potongan: 10 }
      - { isi: "Simbol itu kerap menyebabkan galat sintaks kueri.", potongan: 25 }
      - { isi: "Karakternya adalah tanda petik tunggal.", potongan: 40 }
rubrik: [konsep, dampak, mitigasi]

YAML;
    }

    private function writeYaml(string $name, string $content): void
    {
        file_put_contents($this->dir.'/'.$name, $content);
    }

    private function runSeeder(): int
    {
        return app(ChallengeYamlSeeder::class)->run($this->dir);
    }

    public function test_the_bundled_sample_is_seeded_as_a_valid_descriptor_and_a_draft(): void
    {
        $this->assertGreaterThanOrEqual(1, app(ChallengeYamlSeeder::class)->run());

        $row = DB::table('challenges')->where('id', '01-sqli-auth-bypass')->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->descriptor_json);
        $this->assertSame(hash('sha256', (string) $row->descriptor_json), $row->descriptor_hash);
        // It has a flag task, which needs a bilik, so it cannot be published yet.
        $this->assertSame('draft', $row->status);

        $descriptor = json_decode((string) $row->descriptor_json, true);
        $this->assertSame('content', $descriptor['mode']);
        $this->assertSame('A03:2021 - Injection', $descriptor['owaspCategory']);
        $this->assertSame('Dasar', $descriptor['skillLevel']);
        $this->assertSame([], app(ChallengeDescriptorService::class)->validateDescriptor($descriptor, null, false)['errors']);

        $this->assertSame(2, DB::table('tasks')->where('challenge_id', '01-sqli-auth-bypass')->count());
        $this->assertSame(6, DB::table('hints')->where('challenge_id', '01-sqli-auth-bypass')->count());
    }

    public function test_a_seeded_text_challenge_is_published_and_a_student_can_open_it(): void
    {
        $id = 'uji-seed-'.bin2hex(random_bytes(3));
        $this->writeYaml("{$id}.yaml", $this->yaml($id));

        $this->assertSame(1, $this->runSeeder());

        $this->assertSame('published', DB::table('challenges')->where('id', $id)->value('status'));
        $s = $this->createStudentSession('sd1');
        $detail = app(ChallengeScoringService::class)->getChallengeDetailForUser($s['userId'], $id);
        $this->assertSame($id, $detail['id']);
        $this->assertFalse($detail['hasBilik']);
    }

    public function test_answers_are_stored_only_as_a_hash_never_in_the_descriptor(): void
    {
        $id = 'uji-seed-'.bin2hex(random_bytes(3));
        $this->writeYaml("{$id}.yaml", $this->yaml($id));
        $this->runSeeder();

        $json = (string) DB::table('challenges')->where('id', $id)->value('descriptor_json');
        $this->assertStringNotContainsString('rahasia-uji', $json);
        $this->assertStringNotContainsString('jawaban', $json);
        $this->assertSame(hash('sha256', 'rahasia-uji'), DB::table('tasks')->where('challenge_id', $id)->value('expected_answer_hash'));
    }

    public function test_an_invalid_file_is_rejected_with_the_validator_messages_and_nothing_is_written(): void
    {
        $id = 'uji-seed-'.bin2hex(random_bytes(3));
        $this->writeYaml("{$id}.yaml", str_replace('pelaku: [pengguna, aplikasi, basis_data]', 'pelaku: [pengguna]', $this->yaml($id)));

        try {
            $this->runSeeder();
            $this->fail('File tidak valid seharusnya ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('animasi', $e->getMessage());
        }
        $this->assertSame(0, DB::table('challenges')->where('id', $id)->count());
    }

    public function test_a_bundled_challenge_id_cannot_be_taken_over(): void
    {
        $this->writeYaml('00-pengenalan-http.yaml', $this->yaml('00-pengenalan-http'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('tantangan bawaan');
        $this->runSeeder();
    }

    public function test_seeding_again_never_wipes_student_progress(): void
    {
        $id = 'uji-seed-'.bin2hex(random_bytes(3));
        $this->writeYaml("{$id}.yaml", $this->yaml($id));
        $this->runSeeder();

        $s = $this->createStudentSession('sd2');
        DB::table('task_progress')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $s['userId'], 'task_id' => $id.'-t1',
            'challenge_id' => $id, 'status' => 'pending', 'attempts_count' => 2, 'awarded_points' => 0,
        ]);

        try {
            $this->runSeeder();
            $this->fail('Seed ulang pada tantangan yang sudah punya progres seharusnya ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('progres', $e->getMessage());
        }
        $this->assertSame(1, DB::table('task_progress')->where('challenge_id', $id)->count());
    }

    public function test_the_artisan_command_works(): void
    {
        $id = 'uji-seed-'.bin2hex(random_bytes(3));
        $this->writeYaml("{$id}.yaml", $this->yaml($id));

        $exit = Artisan::call('kancil:seed-challenges', ['--dir' => $this->dir]);

        $output = Artisan::output();
        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('Berhasil memuat 1', $output);
    }
}
