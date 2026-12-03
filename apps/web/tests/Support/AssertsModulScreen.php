<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Structural rules every module screen must keep (docs/KEPUTUSAN.md #7, AGENTS.md):
 * one screen, one task, at most three content blocks, one primary action, nothing loaded from
 * outside, and no inline script (the CSP only allows local files and nonces).
 *
 * Content blocks carry data-blok="...", the single primary action carries data-aksi-utama.
 */
trait AssertsModulScreen
{
    protected function assertModulScreenRules(string $html, int $maxBlocks = 3, bool $showsSourceCode = false): void
    {
        $this->assertSame(1, preg_match('/<main\b[^>]*>(.*)<\/main>/s', $html, $m), 'Layar modul wajib punya satu elemen <main>.');
        $main = $m[1];

        $blocks = preg_match_all('/\sdata-blok="[a-z0-9-]+"/', $main);
        $this->assertGreaterThanOrEqual(1, $blocks, 'Layar modul wajib punya minimal satu blok konten.');
        $this->assertLessThanOrEqual($maxBlocks, $blocks, "Satu layar paling banyak {$maxBlocks} blok konten, ditemukan {$blocks}.");

        $this->assertSame(1, preg_match_all('/\sdata-aksi-utama(?=[\s>=])/', $main), 'Layar modul wajib punya tepat satu tombol utama.');

        $this->assertSame(0, preg_match_all('/<script\b(?![^>]*\ssrc=)/i', $main), 'Layar modul tidak boleh memuat skrip inline.');
        // Nothing may be LOADED from outside (script, image, frame, stylesheet). A plain <a href> that
        // navigates away, such as the link to the student's own bilik, is not a loaded resource.
        $this->assertSame(0, preg_match_all('/\ssrc="(?:https?:)?\/\/[^"]+"/i', $main), 'Layar modul tidak boleh memuat sumber eksternal.');
        $this->assertSame(0, preg_match_all('/<link\b[^>]*\shref="(?:https?:)?\/\/[^"]+"/i', $main), 'Layar modul tidak boleh memuat stylesheet eksternal.');
        // A screen that shows challenge source code may contain the flag-shaped fixture strings that are part
        // of the vulnerable app itself; its own test checks they come from the source file.
        if (! $showsSourceCode) {
            $this->assertStringNotContainsString('KANCIL{', $html, 'Layar modul tidak boleh memuat pola flag.');
        }
        // The website never talks about AI billing (P3). "token" is left out on purpose: it is a valid
        // security term in challenge content (session token, CSRF token).
        $this->assertDoesNotMatchRegularExpression('/\b(biaya|anggaran|tagihan|harga|usd|dolar)\b/i', $main, 'Layar modul tidak boleh membahas biaya atau tagihan.');
    }
}
