<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The application must work on a network with no internet access, so the pages
 * it serves may not load anything from an external host.
 */
class OfflineAssetsTest extends TestCase
{
    use RefreshDatabase;

    /** Hosts that only work with internet access. */
    private const EXTERNAL_ASSET_HOSTS = [
        'fonts.googleapis.com',
        'fonts.gstatic.com',
        'unpkg.com',
        'cdn.jsdelivr.net',
        'cdnjs.cloudflare.com',
    ];

    private function assertNoExternalAssets(string $html): void
    {
        foreach (self::EXTERNAL_ASSET_HOSTS as $host) {
            $this->assertStringNotContainsString($host, $html, "Page loads an asset from {$host}.");
        }
    }

    public function test_the_app_shell_loads_no_external_fonts_or_scripts(): void
    {
        $html = file_get_contents(resource_path('views/inertia.blade.php'));

        $this->assertNoExternalAssets($html);
    }

    public function test_the_api_docs_use_the_local_stoplight_copy(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();

        $html = $this->actingAs($user)->get('/docs/api')->assertOk()->getContent();

        $this->assertNoExternalAssets($html);
        $this->assertStringContainsString('vendor/stoplight-elements/web-components.min.js', $html);
        $this->assertStringContainsString('vendor/stoplight-elements/styles.min.css', $html);
        $this->assertFileExists(public_path('vendor/stoplight-elements/web-components.min.js'));
        $this->assertFileExists(public_path('vendor/stoplight-elements/styles.min.css'));
    }
}
