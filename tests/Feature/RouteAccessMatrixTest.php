<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every screen of the new application, for every role: nothing may error, a guest never gets in, and the Admin-only
 * screens refuse a Stores Operator. A new route that is added without thought about access shows up here.
 */
class RouteAccessMatrixTest extends TestCase
{
    use RefreshDatabase;

    /** Screens a Stores Operator must be refused. */
    private const ADMIN_ONLY = [
        'sms.admin.users', 'sms.admin.audit', 'sms.admin.recycle', 'sms.admin.settings',
        'sms.style-guide',
    ];

    /** @return list<RouteDefinition> the new application's plain screens (no URL parameters). */
    private function screens(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $r) => str_starts_with((string) $r->getName(), 'sms.')
                && in_array('GET', $r->methods(), true)
                && ! str_contains($r->uri(), '{')
                && ! str_contains($r->getActionName(), 'RedirectController')
                && ! in_array($r->getName(), ['sms.login', 'sms.forgot-password'], true))
            ->values()->all();
    }

    public function test_the_matrix_covers_the_screens(): void
    {
        $names = collect($this->screens())->map->getName();

        foreach (['sms.home', 'sms.stock.inward', 'sms.masters.items', 'sms.reports.stock', 'sms.reports.consumption', 'sms.admin.users', 'sms.password'] as $expected) {
            $this->assertTrue($names->contains($expected), "{$expected} should be in the matrix");
        }
        $this->assertGreaterThanOrEqual(25, $names->count());
    }

    public function test_guests_are_never_served_a_screen(): void
    {
        foreach ($this->screens() as $route) {
            $status = $this->get('/'.$route->uri())->getStatusCode();
            $this->assertContains($status, [302, 403], "{$route->getName()} served a guest with {$status}");
        }
    }

    public function test_admin_opens_every_screen(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ($this->screens() as $route) {
            $this->get('/'.$route->uri())->assertOk("{$route->getName()} should open for an Admin");
        }
    }

    public function test_operator_opens_the_operational_screens_and_is_refused_the_admin_ones(): void
    {
        $this->actingAs(User::factory()->create());

        foreach ($this->screens() as $route) {
            $status = $this->get('/'.$route->uri())->getStatusCode();

            if (in_array($route->getName(), self::ADMIN_ONLY, true)) {
                $this->assertSame(403, $status, "{$route->getName()} must refuse a Stores Operator");
            } else {
                $this->assertContains($status, [200, 403], "{$route->getName()} returned {$status} for a Stores Operator");
            }
        }
    }

    public function test_operator_can_reach_the_daily_work_screens(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['sms.home', 'sms.stock.ledger', 'sms.stock.opening', 'sms.stock.inward', 'sms.stock.outward', 'sms.stock.inward.create', 'sms.stock.outward.create',
            'sms.masters.categories', 'sms.masters.suppliers', 'sms.masters.items', 'sms.reports.stock', 'sms.reports.inward', 'sms.reports.consumption', 'sms.reports.financial-year'] as $name) {
            $this->get(route($name))->assertOk($name);
        }
    }
}
