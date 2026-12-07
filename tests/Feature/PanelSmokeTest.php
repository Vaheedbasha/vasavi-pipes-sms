<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Every parameter-less panel page must load for each role: 200 or an intentional 403, never a server error. */
class PanelSmokeTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> */
    private function panelUrls(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods(), true)
                && str_starts_with($r->uri(), 'admin')
                && ! str_contains($r->uri(), '{')
                && ! in_array($r->uri(), ['admin/login', 'admin/logout'], true))
            ->map(fn ($r) => '/'.$r->uri())
            ->unique()->sort()->values()->all();
    }

    public function test_every_panel_page_loads_for_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $urls = $this->panelUrls();
        $this->assertNotEmpty($urls);

        foreach ($urls as $url) {
            $this->assertSame(200, $this->get($url)->getStatusCode(), "Admin: {$url}");
        }
    }

    public function test_every_panel_page_is_200_or_403_for_stores_operator(): void
    {
        $this->actingAs(User::factory()->create());

        foreach ($this->panelUrls() as $url) {
            $this->assertContains($this->get($url)->getStatusCode(), [200, 403], "Operator: {$url}");
        }
    }

    public function test_admin_only_screens_are_forbidden_to_stores_operator(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/admin/users', '/admin/settings', '/admin/audit-logs', '/admin/recycle-bin-items', '/admin/cost-centre/consumption'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }
}
