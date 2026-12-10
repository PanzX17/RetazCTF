<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-02: the code-analysis answer key must never reach a participant.
 */
class AnalysisAnswerLeakTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    /** @return list<array{string}> */
    public static function challengeIds(): array
    {
        return [
            ['00-pengenalan-http'],
            ['01-berkas-cadangan-terlupa'],
            ['02-pencarian-pantul-xss'],
            ['03-dokumen-idor'],
            ['04-masuk-tanpa-sandi-sqli'],
            ['07-kata-sandi-tersimpan-lemah'],
        ];
    }

    /**
     * @dataProvider challengeIds
     */
    public function test_challenge_detail_has_no_answer_key_before_solving(string $challengeId): void
    {
        $s = $this->createStudentSession('t2');

        $res = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->getJson("/api/challenges/{$challengeId}");

        $res->assertStatus(200);
        $body = (string) $res->getContent();
        $this->assertStringNotContainsString('vulnerableLines', $body);
        $this->assertStringNotContainsString('vulnerable_lines', $body);

        $files = $res->json('challenge.analysisFiles');
        $this->assertIsArray($files);
        foreach ($files as $file) {
            $this->assertNotSame('', (string) ($file['content'] ?? ''), 'Isi berkas tetap harus tampil agar peserta bisa menganalisis.');
            $this->assertSame(['content', 'language', 'path'], $this->sortedKeys($file));
            $this->assertDoesNotMatchRegularExpression(
                '/Baris\s+\d+/i',
                (string) $file['content'],
                "Anotasi jawaban masih ada di {$file['path']}"
            );
        }
    }

    public function test_redaction_keeps_line_numbers_stable(): void
    {
        $s = $this->createStudentSession('t2n');
        $res = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->getJson('/api/challenges/01-berkas-cadangan-terlupa');

        $served = (string) $res->json('challenge.analysisFiles.0.content');
        $original = (string) file_get_contents(base_path('../../challenges/01-berkas-cadangan-terlupa/src/nginx-site.conf'));

        $this->assertSame(substr_count($original, "\n"), substr_count($served, "\n"));
    }

    public function test_challenge_page_html_has_no_answer_key(): void
    {
        $s = $this->createStudentSession('t2h');
        $res = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->get('/tantangan/01-berkas-cadangan-terlupa/lama');

        $res->assertStatus(200);
        $this->assertStringNotContainsString('vulnerableLines', (string) $res->getContent());
    }

    /**
     * @param  array<string, mixed>  $file
     * @return list<string>
     */
    private function sortedKeys(array $file): array
    {
        $keys = array_keys($file);
        sort($keys);

        return $keys;
    }
}
