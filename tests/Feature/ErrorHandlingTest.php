<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('api')->get('/api/testing/explode', function () {
            throw new RuntimeException('Sensitive internal detail');
        });
    }

    public function test_unexpected_errors_hide_their_details_when_debug_is_off(): void
    {
        config(['app.debug' => false]);

        $response = $this->getJson('/api/testing/explode');

        $response->assertStatus(500)->assertExactJson(['message' => 'Server Error']);
        $this->assertStringNotContainsString('Sensitive internal detail', $response->getContent());
        $this->assertStringNotContainsString('trace', $response->getContent());
    }

    public function test_unknown_records_do_not_reveal_model_names(): void
    {
        $this->getJson('/api/products/123', $this->authHeaders())
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);
    }
}
