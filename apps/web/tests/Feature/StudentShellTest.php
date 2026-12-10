<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * A1: every student page shares one sidebar shell and one green palette. The shell is a layout, so a page
 * only supplies its content; the colour guard keeps the old blue accents from coming back.
 */
class StudentShellTest extends TestCase
{
    /** @return array<string, mixed> */
    private function user(): array
    {
        return ['fullName' => 'Rani Uji', 'skillLevel' => 'Pemula', 'role' => 'mahasiswa'];
    }

    private function render(string $aktif = 'tantangan'): string
    {
        return Blade::render(
            "@extends('layouts.peserta')\n@section('title', 'Uji')\n@section('aktif', '{$aktif}')\n@section('konten')<h1>Isi halaman</h1>@endsection",
            ['user' => $this->user()]
        );
    }

    public function test_the_shell_wraps_the_page_in_the_shared_sidebar_and_not_the_top_bar(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('v2-side', $html);
        $this->assertStringContainsString('Isi halaman', $html);
        $this->assertStringNotContainsString('launch-header', $html);
        $this->assertSame(1, substr_count($html, 'id="main-content"'));
    }

    public function test_the_shell_marks_the_current_menu_item(): void
    {
        $html = $this->render('belajar');

        $this->assertMatchesRegularExpression('#href="/belajar"[^>]*aria-current="page"#', $html);
        $this->assertDoesNotMatchRegularExpression('#href="/tantangan"[^>]*aria-current="page"#', $html);
    }

    public function test_the_shell_loads_the_shared_component_stylesheet(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('/css/identitas-v2.css', $html);
        $this->assertStringContainsString('/css/dashboard-v2.css', $html);
        $this->assertStringContainsString('/css/komponen.css', $html);
    }

    public function test_page_styles_load_after_the_shared_components(): void
    {
        $level = ob_get_level();
        $dir = sys_get_temp_dir().'/peserta-uji-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/halaman.blade.php', "@extends('layouts.peserta')\n@push('styles')<link rel=\"stylesheet\" href=\"/css/halaman-uji.css\" />@endpush\n@section('konten')x@endsection");
        View::addLocation($dir);

        try {
            $html = view('halaman', ['user' => $this->user()])->render();
        } finally {
            unlink($dir.'/halaman.blade.php');
            rmdir($dir);
            // Rendering a layout outside an HTTP request leaves one buffer open; close it so the test stays clean.
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }

        $this->assertGreaterThan((int) strpos($html, '/css/komponen.css'), (int) strpos($html, '/css/halaman-uji.css'));
    }

    /** @return array<string, array{0: string}> */
    public static function studentStylesheets(): array
    {
        $files = ['globals', 'katalog', 'belajar', 'profil', 'ruang-tanya', 'token-kelas', 'komponen', 'lab', 'modul', 'prompt-bar', 'reflective-card', 'thought-line', 'auth', 'identitas-v2', 'dashboard-v2'];

        return array_combine($files, array_map(static fn (string $f): array => [$f], $files));
    }

    /**
     * retaz-intro.css (the brand loader) and admin.css (A3) are not student pages and are checked separately.
     *
     * @dataProvider studentStylesheets
     */
    public function test_a_student_stylesheet_has_no_blue_accent(string $file): void
    {
        $css = (string) file_get_contents(public_path("css/{$file}.css"));
        $found = [];

        preg_match_all('/#([0-9a-fA-F]{6})\b|rgba?\(\s*(\d+)[ ,]+(\d+)[ ,]+(\d+)/', $css, $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            [$r, $g, $b] = ! empty($x[1])
                ? array_map('hexdec', str_split($x[1], 2))
                : [(int) $x[2], (int) $x[3], (int) $x[4]];
            if ($b >= $g + 20 && $b >= $r + 60) {
                $found[] = $x[0];
            }
        }

        $this->assertSame([], array_values(array_unique($found)), "{$file}.css still contains blue colours");
    }

    public function test_the_component_stylesheet_exists_and_uses_only_palette_tokens(): void
    {
        $css = (string) file_get_contents(public_path('css/komponen.css'));

        foreach (['.k-btn', '.k-btn--utama', '.k-lencana', '.k-kartu', '.k-tabel', '.k-halaman'] as $class) {
            $this->assertStringContainsString($class, $css);
        }
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $css, 'component styles must use var(--token), not raw hex');
    }
}
