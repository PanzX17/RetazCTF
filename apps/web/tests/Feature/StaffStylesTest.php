<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

/** A3: admin and lecturer screens share the green palette; blue and violet accents are gone from styles and views. */
class StaffStylesTest extends TestCase
{
    /** The Google logo keeps Google's own colours; nothing else is exempt. */
    private const EXEMPT = ['#4285F4'];

    /** @return list<string> */
    private function blueIn(string $text): array
    {
        $found = [];
        preg_match_all('/#([0-9a-fA-F]{6})\b|rgba?\(\s*(\d+)[ ,]+(\d+)[ ,]+(\d+)/', $text, $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            if (in_array(strtoupper($x[0]), array_map('strtoupper', self::EXEMPT), true)) {
                continue;
            }
            [$r, $g, $b] = ! empty($x[1])
                ? array_map('hexdec', str_split($x[1], 2))
                : [(int) $x[2], (int) $x[3], (int) $x[4]];
            if ($b >= $g + 20 && $b >= $r + 60) {
                $found[] = $x[0];
            }
        }

        return array_values(array_unique($found));
    }

    /** Tailwind writes colours as "rgb(R G B / ...)" with spaces; read those too. */
    private function blueInSpaced(string $css): array
    {
        preg_match_all('/rgb\(\s*(\d+)\s+(\d+)\s+(\d+)/', $css, $m, PREG_SET_ORDER);
        $found = [];
        foreach ($m as $x) {
            if ((int) $x[3] >= (int) $x[2] + 20 && (int) $x[3] >= (int) $x[1] + 60) {
                $found[] = $x[0];
            }
        }

        return array_values(array_unique($found));
    }

    /** @return array<string, array{0: string}> */
    public static function adminStylesheets(): array
    {
        return ['admin' => ['admin'], 'admin-polish' => ['admin-polish']];
    }

    /** @dataProvider adminStylesheets */
    public function test_an_admin_stylesheet_has_no_blue_or_violet(string $file): void
    {
        $css = (string) file_get_contents(public_path("css/{$file}.css"));

        $this->assertSame([], $this->blueIn($css), "{$file}.css has blue/violet");
        $this->assertSame([], $this->blueInSpaced($css), "{$file}.css has blue/violet (spaced rgb)");
    }

    public function test_no_view_carries_a_blue_or_violet_colour(): void
    {
        $offenders = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($it as $file) {
            if (! str_ends_with((string) $file, '.blade.php')) {
                continue;
            }
            $hit = array_merge($this->blueIn((string) file_get_contents((string) $file)), $this->blueInSpaced((string) file_get_contents((string) $file)));
            if ($hit !== []) {
                $offenders[str_replace(resource_path('views').'/', '', (string) $file)] = $hit;
            }
        }

        $this->assertSame([], $offenders);
    }

    public function test_the_admin_shell_keeps_its_styles_in_a_file_not_an_inline_block(): void
    {
        $shell = (string) file_get_contents(resource_path('views/admin/layouts/admin-shell.blade.php'));

        $this->assertStringNotContainsString('<style', $shell);
        $this->assertStringContainsString('/css/admin-shell.css', $shell);
        $this->assertFileExists(public_path('css/admin-shell.css'));
    }
}
