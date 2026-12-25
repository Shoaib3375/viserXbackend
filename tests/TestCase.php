<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Sign test tokens with a throwaway secret, so the suite never depends on
        // (or exposes) the JWT_SECRET of a developer's .env file.
        config(['jwt.secret' => Str::random(64)]);
    }

    /**
     * Authorization header carrying a real JWT for the given user (or a new one).
     * The token is issued without touching the auth guard, so each request has to
     * authenticate through the header like a real client.
     *
     * @return array<string, string>
     */
    protected function authHeaders(?User $user = null): array
    {
        $user ??= User::factory()->create();

        return ['Authorization' => 'Bearer '.JWTAuth::fromUser($user)];
    }
}
