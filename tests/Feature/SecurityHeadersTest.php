<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_responses_carry_hardening_headers(): void
    {
        foreach ([$this->getJson('/api/me'), $this->getJson('/api/products', $this->authHeaders())] as $response) {
            $response
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
                ->assertHeader('Referrer-Policy', 'no-referrer')
                ->assertHeaderMissing('Strict-Transport-Security');

            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    public function test_hsts_is_sent_over_https(): void
    {
        $this->getJson('https://localhost/api/me')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_error_responses_carry_the_headers_too(): void
    {
        $this->getJson('/api/does-not-exist')
            ->assertNotFound()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');
    }
}
