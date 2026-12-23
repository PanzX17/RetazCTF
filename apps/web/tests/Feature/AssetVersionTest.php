<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\AssetVersion;
use Illuminate\Support\Facades\File;
use Tests\IsolatedTestCase;

/** Without a build step, the content hash in the URL is what makes a browser drop an old script after a deploy. */
class AssetVersionTest extends IsolatedTestCase
{
    public function test_the_url_carries_a_hash_of_the_file_content(): void
    {
        $expected = '/js/ruang-tanya.js?v='.substr((string) hash_file('sha256', public_path('js/ruang-tanya.js')), 0, 10);

        $this->assertSame($expected, AssetVersion::url('/js/ruang-tanya.js'));
        $this->assertSame('/js/tidak-ada.js', AssetVersion::url('/js/tidak-ada.js'));
    }

    public function test_a_rendered_page_uses_versioned_urls(): void
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#src="/js/[a-z0-9.-]+\.js\?v=[0-9a-f]{10}"#', $html);
        $this->assertDoesNotMatchRegularExpression('#(src|href)="/(js|css)/[^"?]+\.(js|css)"#', $html);
    }

    public function test_every_local_script_and_stylesheet_in_the_views_is_versioned_and_exists(): void
    {
        foreach (File::allFiles(resource_path('views')) as $view) {
            $source = $view->getContents();
            $this->assertDoesNotMatchRegularExpression('#(src|href)="/(js|css)/#', $source, $view->getRelativePathname().' must use @aset.');

            preg_match_all("#@aset\('([^']+)'\)#", $source, $matches);
            foreach ($matches[1] as $path) {
                $this->assertFileExists(public_path($path), $view->getRelativePathname());
            }
        }
    }
}
