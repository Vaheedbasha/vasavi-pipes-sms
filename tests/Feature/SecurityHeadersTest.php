<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Browser-hardening response headers (audit finding S2). */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_carry_the_hardening_headers_for_guests_and_signed_in_users(): void
    {
        $guest = $this->get(route('sms.login'));
        $user = $this->actingAs(User::factory()->create())->get(route('sms.home'));

        foreach ([$guest, $user] as $response) {
            $response->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");
            $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
            $this->assertStringContainsString("default-src 'self'", $response->headers->get('Content-Security-Policy-Report-Only'));
            $this->assertNull($response->headers->get('X-Powered-By'));
        }
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get(route('sms.login'))->assertHeaderMissing('Strict-Transport-Security');

        $secure = $this->call('GET', 'https://localhost/app/login');
        $this->assertStringContainsString('max-age=', $secure->headers->get('Strict-Transport-Security'));
    }

    public function test_the_manifest_response_is_covered_too(): void
    {
        $this->get(route('pwa.manifest'))->assertHeader('X-Frame-Options', 'DENY');
    }
}
