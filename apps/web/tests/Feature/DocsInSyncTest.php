<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

/** T-37 (K5 = A): the reference documents follow the code on the facts that had drifted. */
class DocsInSyncTest extends TestCase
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
}
