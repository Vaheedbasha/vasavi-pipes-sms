<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Installable-app support: manifest, icons, theme colour and a service worker that never caches signed-in data. */
class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_is_public_and_installable(): void
    {
        $response = $this->get(route('pwa.manifest'))->assertOk();
        $this->assertStringContainsString('application/manifest+json', $response->headers->get('Content-Type'));

        $manifest = $response->json();
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame(url('/app'), $manifest['start_url']);
        $this->assertNotEmpty($manifest['name']);
        $this->assertNotEmpty($manifest['short_name']);
        $this->assertSame('#142b4a', $manifest['theme_color']);

        $sizes = collect($manifest['icons'])->pluck('sizes')->all();
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
        $this->assertContains('maskable', collect($manifest['icons'])->pluck('purpose')->all());

        // Every icon the manifest points at must really exist as a PNG on disk.
        foreach ($manifest['icons'] as $icon) {
            $file = public_path('icons/'.basename($icon['src']));
            $this->assertFileExists($file);
            $this->assertSame('image/png', mime_content_type($file));
        }
    }

    public function test_the_manifest_exposes_nothing_private(): void
    {
        $json = $this->get(route('pwa.manifest'))->getContent();

        $this->assertStringNotContainsString('@', $json);
        $this->assertStringNotContainsString('token', strtolower($json));
    }

    public function test_pages_link_the_manifest_theme_colour_and_register_the_worker(): void
    {
        // Sign-in page (guest) and the application shell (signed in) both carry the install hooks.
        $this->get(route('sms.login'))
            ->assertSee('rel="manifest"', false)
            ->assertSee('name="theme-color"', false)
            ->assertSee('apple-touch-icon', false)
            ->assertSee('serviceWorker', false);

        $this->actingAs(User::factory()->create())->get(route('sms.home'))
            ->assertSee(route('pwa.manifest'), false)
            ->assertSee('sw.js', false);
    }

    public function test_service_worker_and_offline_page_ship_and_never_cache_signed_in_data(): void
    {
        $this->assertFileExists(public_path('offline.html'));
        $worker = file_get_contents(public_path('sw.js'));

        // Only GETs are considered; Livewire/login/posting requests are never touched.
        $this->assertStringContainsString("request.method !== 'GET'", $worker);
        // Page loads go to the network; the cache is limited to the offline page and public build/icon files.
        $this->assertStringContainsString("request.mode === 'navigate'", $worker);
        $this->assertStringContainsString("'build/'", $worker);
        $this->assertStringContainsString("'icons/'", $worker);
        // Nothing application-specific may be cached by the worker.
        foreach (['livewire', '/app', 'outward-attachments', 'export'] as $forbidden) {
            $this->assertStringNotContainsString('cache.put('.$forbidden, $worker);
            $this->assertStringNotContainsString("'".$forbidden, $worker);
        }
    }
}
