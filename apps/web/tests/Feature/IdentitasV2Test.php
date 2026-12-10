<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\IsolatedTestCase;

/**
 * Visual identity v2 (docs/KEPUTUSAN.md items 26 to 28): tokens, contrast, the single name
 * constant, the logo component, and isolation from the v1 pages.
 */
class IdentitasV2Test extends IsolatedTestCase
{
    private const CSS = 'public/css/identitas-v2.css';

    /** Every stylesheet of identity v2: the tokens first, then the page styles. */
    private const V2_FILES = ['public/css/identitas-v2.css', 'public/css/landing-v2.css', 'public/css/dashboard-v2.css'];

    private function css(): string
    {
        return (string) file_get_contents(base_path(self::CSS));
    }

    /** @return array<string,string> */
    private function palette(): array
    {
        preg_match_all('/--([a-z0-9-]+):\s*(#[0-9a-f]{6})\s*;/i', $this->css(), $plain, PREG_SET_ORDER);
        $out = [];
        foreach ($plain as $m) {
            $out[$m[1]] = $m[2];
        }

        return $out;
    }

    private function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $channels = array_map(
            static function (int $i) use ($hex): float {
                $c = hexdec(substr($hex, $i, 2)) / 255;

                return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            },
            [0, 2, 4]
        );

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    private function ratio(string $a, string $b): float
    {
        [$hi, $lo] = [max($this->luminance($a), $this->luminance($b)), min($this->luminance($a), $this->luminance($b))];

        return ($hi + 0.05) / ($lo + 0.05);
    }

    private function contrast(string $fg, string $bg): float
    {
        $p = $this->palette();
        $this->assertArrayHasKey($fg, $p, "Token --{$fg} tidak ada");
        $this->assertArrayHasKey($bg, $p, "Token --{$bg} tidak ada");

        return $this->ratio($p[$fg], $p[$bg]);
    }

    public function test_every_colour_value_is_written_on_a_token_line_only(): void
    {
        $offenders = [];
        foreach (self::V2_FILES as $file) {
            foreach (explode("\n", (string) file_get_contents(base_path($file))) as $n => $line) {
                if (preg_match('/^\s*--[a-z0-9-]+\s*:/i', $line) === 1) {
                    continue;
                }
                if (preg_match('/#[0-9a-f]{3,8}\b|rgba?\(/i', $line) === 1) {
                    $offenders[] = "{$file}:".($n + 1).': '.trim($line);
                }
            }
        }
        $this->assertSame([], $offenders, "Warna di luar baris token:\n".implode("\n", $offenders));
    }

    public function test_the_palette_matches_the_decided_values(): void
    {
        $p = $this->palette();
        foreach (['green' => '#0b2f2a', 'green2' => '#14594d', 'mint' => '#a8f0dc', 'accent' => '#e8553a', 'danger' => '#ef4444', 'warn' => '#f59e0b'] as $name => $hex) {
            $this->assertSame($hex, $p[$name], "--{$name}");
        }
        $this->assertSame('#eaf6f1', $p['text']);
    }

    /** @return array<string, array{0:string,1:string}> */
    public static function passingPairs(): array
    {
        $rows = [];
        foreach (['bg-dark-1', 'bg-dark-2', 'bg-dark-3', 'bg-dark-4'] as $bg) {
            $rows["text on {$bg}"] = ['text', $bg];
            $rows["dim on {$bg}"] = ['text-dim', $bg];
            $rows["mint on {$bg}"] = ['mint', $bg];
            $rows["warn on {$bg}"] = ['warn', $bg];
            $rows["danger text on {$bg}"] = ['danger-text', $bg];
        }
        $rows['dashboard button label'] = ['on-green2', 'green2'];
        $rows['form button label'] = ['on-green2', 'primary'];
        $rows['text on popover'] = ['text', 'surface'];
        $rows['dim text on field'] = ['text-dim', 'field'];
        $rows['primary button label'] = ['green', 'mint'];
        $rows['sidebar text'] = ['on-dark', 'green'];
        $rows['mint on sidebar'] = ['mint', 'green'];

        return $rows;
    }

    /** @dataProvider passingPairs */
    public function test_required_pairs_meet_wcag_aa(string $fg, string $bg): void
    {
        $this->assertGreaterThanOrEqual(4.5, $this->contrast($fg, $bg), "--{$fg} pada --{$bg}");
    }

    public function test_there_is_no_light_mode_or_theme_switch_anywhere(): void
    {
        $hits = [];
        foreach (['resources', 'public/css', 'public/js'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (! $file->isFile() || ! preg_match('/\.(css|js|php)$/', $file->getFilename())) {
                    continue;
                }
                $body = (string) file_get_contents($file->getPathname());
                if (preg_match('/light-dark\(|prefers-color-scheme|theme-toggle|data-theme-label|localStorage\.\w+\(\s*["\']color-scheme/', $body) === 1) {
                    $hits[] = $file->getPathname();
                }
            }
        }
        $this->assertSame([], $hits, 'Sisa kode mode terang atau saklar tema');
        $this->assertFileDoesNotExist(base_path('resources/views/partials/theme-toggle.blade.php'));
        $this->assertStringContainsString('color-scheme: dark;', (string) file_get_contents(base_path('public/css/globals.css')));
        $this->assertStringContainsString('<meta name="color-scheme" content="dark" />', (string) file_get_contents(base_path('resources/views/layouts/base.blade.php')));
    }

    public function test_green2_is_never_a_text_colour_because_it_vanishes_on_the_dark_theme(): void
    {
        foreach (self::V2_FILES as $file) {
            $this->assertDoesNotMatchRegularExpression('/(^|[;{\s])color:\s*var\(--green2\)/m', (string) file_get_contents(base_path($file)), "{$file}: pakai --label untuk teks, bukan --green2");
        }
        $this->assertStringContainsString('--label: var(--mint);', $this->css());
    }

    public function test_the_provisional_name_lives_only_in_the_config_file(): void
    {
        $name = (string) config('identitas.nama');
        $this->assertNotSame('', $name);
        $this->assertNotSame('', (string) config('identitas.tagline'));
        $this->assertNotSame('', (string) config('identitas.subjudul'));

        $hits = [];
        foreach (['app', 'resources', 'public/css', 'public/js', 'routes'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && str_contains((string) file_get_contents($file->getPathname()), 'CyberRange')) {
                    $hits[] = $file->getPathname();
                }
            }
        }
        $this->assertSame([], $hits, 'Nama sementara ditulis di luar config/identitas.php');
    }

    public function test_the_logo_is_one_image_that_reads_the_name_from_config(): void
    {
        config(['identitas.nama' => 'Nama Uji']);

        $withName = view('partials.logo-v2')->render();
        $this->assertSame(1, substr_count($withName, '<img'));
        $this->assertStringContainsString('src="/brand/retazctf-icon.png"', $withName);
        $this->assertStringContainsString('Nama Uji', $withName);
        $this->assertStringContainsString('aria-hidden="true"', $withName);

        $markOnly = view('partials.logo-v2', ['tampilkanNama' => false, 'size' => 40])->render();
        $this->assertStringContainsString('role="img"', $markOnly);
        $this->assertStringContainsString('aria-label="Nama Uji"', $markOnly);
        $this->assertStringContainsString('width="40"', $markOnly);
    }

    public function test_fonts_are_self_hosted_and_exist_with_their_licence(): void
    {
        $css = $this->css();
        $this->assertDoesNotMatchRegularExpression('#https?://|@import#i', $css);
        preg_match_all('#url\("(/fonts/[^"]+)"\)#', $css, $m);
        $this->assertCount(4, $m[1]);
        foreach ($m[1] as $url) {
            $this->assertFileExists(base_path('public'.$url));
        }
        $this->assertFileExists(base_path('public/fonts/inter-OFL.txt'));
    }

    public function test_v2_styles_are_scoped_and_not_loaded_by_the_shared_layouts(): void
    {
        foreach (self::V2_FILES as $file) {
            $stripped = preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(base_path($file))) ?? '';
            $stripped = preg_replace('/@font-face\s*\{[^}]*\}/', '', $stripped) ?? '';
            $stripped = preg_replace('/@(media|supports)[^{]*\{/', '', $stripped) ?? '';
            preg_match_all('/([^{}]+)\{/', $stripped, $selectors);
            foreach ($selectors[1] as $sel) {
                foreach (preg_split('/,(?![^()]*\))/', $sel) ?: [] as $one) {
                    $this->assertStringContainsString('[data-identitas="v2"]', trim($one), "{$file}: selektor tanpa lingkup v2: ".trim($one));
                }
            }
        }

        foreach (['resources/views/layouts/base.blade.php', 'resources/views/admin/layouts/admin-shell.blade.php'] as $layout) {
            $this->assertStringNotContainsString('identitas-v2.css', (string) file_get_contents(base_path($layout)), $layout);
            $this->assertStringNotContainsString('landing-v2.css', (string) file_get_contents(base_path($layout)), $layout);
            $this->assertStringNotContainsString('dashboard-v2.css', (string) file_get_contents(base_path($layout)), $layout);
        }
    }

    public function test_reduced_motion_switches_animation_and_transitions_off(): void
    {
        $css = $this->css();
        $this->assertMatchesRegularExpression('/@media \(prefers-reduced-motion: reduce\)\s*\{[^@]*animation:\s*none\s*!important;[^@]*transition:\s*none\s*!important/s', $css);
    }
}
