<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_root_url_returns_a_json_status(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertJsonStructure(['name', 'message']);
    }

    public function test_unknown_api_routes_return_a_generic_json_404(): void
    {
        $this->get('/api/does-not-exist')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);
    }
}
