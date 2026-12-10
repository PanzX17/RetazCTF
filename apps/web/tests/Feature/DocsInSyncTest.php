<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\IsolatedTestCase;

/** T-37 (K5 = A): the reference documents follow the code on the facts that had drifted. */
class DocsInSyncTest extends IsolatedTestCase
{
    private function doc(string $name): string
    {
        return (string) file_get_contents(base_path('../../docs/'.$name));
    }

    public function test_there_is_one_design_document_and_no_case_only_duplicate(): void
    {
        $this->assertFileExists(base_path('../../docs/Perancangan.md'));
        $names = array_map('strtolower', array_map('basename', glob(base_path('../../docs/*.md')) ?: []));
        $this->assertSame(1, count(array_keys($names, 'perancangan.md', true)));
    }

    public function test_the_technology_table_names_the_real_stack(): void
    {
        $table = $this->doc('Perancangan.md');
        $this->assertStringContainsString('| Web dan API | Laravel 11', $table);
        $this->assertStringContainsString('MySQL/MariaDB', $table);
        $this->assertStringNotContainsString('Next.js (App Router)', $table);
        $this->assertStringNotContainsString('| Antrean dan batas laju | Redis', $table);
    }

    public function test_the_flow_document_matches_the_code_on_admin_routes_and_hint_costs(): void
    {
        $doc = $this->doc('alur-sistem-kancil.md');

        $this->assertStringContainsString('ADMIN_LOGIN_PATH', $doc);
        $this->assertStringNotContainsString('hayo-admin', $doc);
        $this->assertStringNotContainsString('admin.localhost', $doc);
        $this->assertStringContainsString('potongan 10%', $doc);
        $this->assertStringNotContainsString('penalti 15%', $doc);
        $this->assertStringNotContainsString('FLAG{kcl_', $doc);
        $this->assertStringNotContainsString('Heuristic Mock AI Gateway', $doc);
    }

    public function test_every_source_link_in_the_flow_document_points_to_a_file_that_exists(): void
    {
        preg_match_all('#file:///[^)]*?/Project%20Akhir/([^)\s]+)#', $this->doc('alur-sistem-kancil.md'), $m);
        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $rel) {
            $this->assertFileExists(base_path('../../'.urldecode($rel)), "Tautan rusak: {$rel}");
        }
    }

    public function test_the_hint_cost_in_the_doc_is_the_default_of_the_code(): void
    {
        $this->assertStringContainsString('10/25/40', $this->doc('KEPUTUSAN.md'));
        $this->assertStringContainsString('Kotak Serang', $this->doc('KEPUTUSAN.md'));
    }
    /** The text under one heading, up to the next heading of the same or a higher level. */
    private function section(string $doc, string $heading): string
    {
        $text = $this->doc($doc);
        $start = strpos($text, $heading);
        $this->assertNotFalse($start, "Bagian tidak ditemukan di {$doc}: {$heading}");
        $level = strlen($heading) - strlen(ltrim($heading, '#'));
        $rest = substr($text, (int) $start + strlen($heading));
        $end = preg_match('/\n#{1,'.$level.'} /', $rest, $m, PREG_OFFSET_CAPTURE) === 1 ? $m[0][1] : strlen($rest);

        return substr($rest, 0, $end);
    }

    public function test_the_lecturer_guide_no_longer_states_the_old_30_second_rule(): void
    {
        $doc = $this->doc('panduan-dosen.md');

        $this->assertStringNotContainsString('< 30 detik', $doc);
        $this->assertStringContainsString('bilik pertama', $this->section('panduan-dosen.md', '## 5. Tinjauan Sinyal Integritas Akademik (Anti-Curang)'));
    }

    public function test_the_lecturer_guide_explains_quizzes_exam_signals_and_their_limits(): void
    {
        $quiz = $this->section('panduan-dosen.md', '## 9. Kuis Dosen');
        $this->assertStringContainsString('formulir manual', $quiz);
        $this->assertStringContainsString('nonaktif', $quiz);
        $this->assertStringContainsString('butir 40', $quiz);

        $exam = $this->section('panduan-dosen.md', '## 10. Panel Mode Ujian');
        foreach (['tangkapan layar', 'positif palsu', '14 hari', 'IP berbeda'] as $needle) {
            $this->assertStringContainsString($needle, $exam);
        }

        $hints = $this->section('panduan-dosen.md', '## 11. Pengaturan Petunjuk');
        $this->assertStringContainsString('belum ada layar', $hints);
    }

    public function test_the_creator_guide_covers_the_panel_flow_and_keeps_the_lecturer_ai_flow_off(): void
    {
        $panel = $this->section('panduan-membuat-tantangan.md', '## 6. Membuat Tantangan Lewat Panel Admin');

        foreach (['teaser', 'kuota petunjuk', 'video simulasi', 'tinjauan', 'layar penuh'] as $needle) {
            $this->assertStringContainsStringIgnoringCase($needle, $panel);
        }
        $this->assertStringContainsString('nonaktif', $panel);
        $this->assertStringContainsString('butir 40', $panel);
    }

    public function test_the_security_notes_cover_exam_signals_ip_retention_and_the_scheduler(): void
    {
        $notes = $this->section('catatan-keamanan.md', '## 5c. Sinyal Mode Ujian dan Data Pribadi');

        foreach (['hash IP', '14 hari', 'schedule:run', 'kancil:prune-session-ips', 'tangkapan layar'] as $needle) {
            $this->assertStringContainsString($needle, $notes);
        }
        $this->assertStringContainsString('prune-session-ips', $this->doc('panduan-instalasi-node-platform.md'));
        $this->assertMatchesRegularExpression('/^41\. .*14 hari/m', $this->doc('KEPUTUSAN.md'));
    }

    public function test_the_new_sections_keep_a_calm_tone(): void
    {
        $sections = [
            $this->section('panduan-dosen.md', '## 9. Kuis Dosen'),
            $this->section('panduan-dosen.md', '## 10. Panel Mode Ujian'),
            $this->section('panduan-dosen.md', '## 11. Pengaturan Petunjuk'),
            $this->section('panduan-membuat-tantangan.md', '## 6. Membuat Tantangan Lewat Panel Admin'),
            $this->section('catatan-keamanan.md', '## 5c. Sinyal Mode Ujian dan Data Pribadi'),
        ];
        foreach ($sections as $text) {
            $this->assertStringNotContainsString('!', $text);
            $this->assertDoesNotMatchRegularExpression('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $text);
        }
    }

    public function test_the_placement_decision_is_recorded_and_the_design_no_longer_forbids_choosing(): void
    {
        $keputusan = $this->doc('KEPUTUSAN.md');
        $this->assertMatchesRegularExpression('/^42\. .*tes penempatan.*saran/mi', $keputusan);
        $this->assertStringContainsString('satu tingkat di atas', $keputusan);

        $perancangan = $this->doc('Perancangan.md');
        $this->assertStringNotContainsString('bukan tombol bebas', $perancangan);
        $this->assertStringContainsString('tingkat_dipilih', $this->doc('05-peran-ai.md'));
    }

    public function test_the_placement_ai_step_is_documented_and_switched_off_by_default(): void
    {
        $this->assertMatchesRegularExpression('/^43\. .*jawaban singkat.*satu tingkat/mi', $this->doc('KEPUTUSAN.md'));
        $this->assertStringContainsString('penempatan-v1', $this->doc('05-peran-ai.md'));
        $this->assertStringContainsString('PLACEMENT_AI=false', (string) file_get_contents(base_path('../../.env.example')));
        $this->assertFalse((bool) config('placement.ai'));
    }
}
