<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_refuse_framing_sniffing_and_outside_scripts(): void
    {
        $response = $this->get('http://localhost/login');

        $response->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeaderMissing('Strict-Transport-Security');
        $this->assertStringContainsString("script-src 'self';", (string) $response->headers->get('Content-Security-Policy'));
    }

    public function test_https_requests_are_told_to_stay_on_https(): void
    {
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_the_horizon_dashboard_keeps_its_inline_scripts(): void
    {
        $this->actingAs(User::factory()->owner()->create(['email' => 'owner@sift.test']));

        $this->get('/horizon')->assertHeaderMissing('Content-Security-Policy')->assertHeader('X-Frame-Options', 'DENY');
    }
}
