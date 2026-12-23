<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\IsolatedTestCase;

/**
 * Admin panel polish: one font family (Inter, monospace for technical data), the motion assets
 * loaded on every admin page, and the four headline numbers marked for the count-up.
 */
class AdminPolishTest extends IsolatedTestCase
{
    public function test_admin_views_have_no_serif_font_left(): void
    {
        $files = array_merge(
            glob(resource_path('views/admin/*.blade.php')) ?: [],
            glob(resource_path('views/admin/*/*.blade.php')) ?: [],
        );
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $this->assertStringNotContainsString('Newsreader', (string) file_get_contents($file), basename($file));
        }
    }

    public function test_the_shell_loads_the_polish_and_motion_assets(): void
    {
        $shell = (string) file_get_contents(resource_path('views/admin/layouts/admin-shell.blade.php'));
        $this->assertStringContainsString('href="@aset(\'/css/admin-polish.css\')"', $shell);
        $this->assertStringContainsString('src="@aset(\'/js/admin-motion.js\')"', $shell);
        $this->assertStringContainsString('data-admin-side-toggle', $shell);
        $this->assertFileExists(public_path('css/admin-polish.css'));
        $this->assertFileExists(public_path('js/admin-motion.js'));
    }

    public function test_motion_respects_reduced_motion_and_uses_the_agreed_timing(): void
    {
        $css = (string) file_get_contents(public_path('css/admin-polish.css'));
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $css);
        $this->assertStringContainsString('cubic-bezier(0.22, 0.8, 0.24, 1)', $css);
        $this->assertStringContainsString('translateY(18px)', $css);
        $this->assertStringContainsString('width: 72px', $css);
        $this->assertStringContainsString('width: 268px', $css);
        $this->assertDoesNotMatchRegularExpression('#https?://#', $css);
    }

    public function test_the_four_headline_numbers_count_up(): void
    {
        $view = (string) file_get_contents(resource_path('views/admin/index.blade.php'));
        $this->assertSame(4, substr_count($view, 'data-hitung'));
    }
}
