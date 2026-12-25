<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN_STRUCTURE = [
        'message',
        'data' => [
            'access_token',
            'token_type',
            'expires_in',
            'user' => ['id', 'name', 'email', 'created_at', 'updated_at'],
        ],
    ];

    public function test_a_user_can_register_and_receives_a_token(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Jane Doe',
            'email' => 'Jane@Example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(self::TOKEN_STRUCTURE)
            ->assertJsonPath('message', 'Registration successful.')
            ->assertJsonPath('data.token_type', 'bearer')
            ->assertJsonPath('data.expires_in', config('jwt.ttl') * 60)
            ->assertJsonPath('data.user.name', 'Jane Doe')
            ->assertJsonPath('data.user.email', 'jane@example.com')
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');

        $user = User::where('email', 'jane@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('secret123', $user->password));
        $this->assertStringNotContainsString($user->password, $response->getContent());
        $this->assertNotEmpty($response->json('data.access_token'));
    }

    public function test_registration_validates_the_input(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/register', [
            'name' => '',
            'email' => 'taken@example.com',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);

        $this->postJson('/api/register', ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_user_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.com', 'password' => 'password']);

        $response = $this->postJson('/api/login', [
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonStructure(self::TOKEN_STRUCTURE)
            ->assertJsonPath('message', 'Login successful.')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonMissingPath('data.user.password');

        // The issued token is a real JWT for this user.
        $payload = JWTAuth::setToken($response->json('data.access_token'))->getPayload();
        $this->assertEquals($user->id, $payload->get('sub'));
    }

    public function test_login_fails_with_a_wrong_password(): void
    {
        User::factory()->create(['email' => 'admin@example.com', 'password' => 'password']);

        $this->postJson('/api/login', ['email' => 'admin@example.com', 'password' => 'wrong-password'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Invalid email or password.']);
    }

    public function test_login_fails_for_an_unknown_email(): void
    {
        $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'password'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Invalid email or password.']);
    }

    public function test_login_validates_the_input(): void
    {
        $this->postJson('/api/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_the_current_user_can_be_fetched_with_a_valid_token(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/me', $this->authHeaders($user))
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonMissingPath('data.password');
    }

    public function test_a_token_from_login_authenticates_later_requests(): void
    {
        User::factory()->create(['email' => 'admin@example.com', 'password' => 'password']);

        $token = $this->postJson('/api/login', ['email' => 'admin@example.com', 'password' => 'password'])
            ->json('data.access_token');

        // Drop the user and token cached by the login request, so /me must authenticate via the header.
        $this->resetAuthState();

        $this->getJson('/api/me', ['Authorization' => "Bearer {$token}"])
            ->assertOk()
            ->assertJsonPath('data.email', 'admin@example.com');
    }

    public function test_requests_without_a_token_are_rejected(): void
    {
        $this->getJson('/api/me')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_malformed_tokens_are_rejected(): void
    {
        $this->getJson('/api/me', ['Authorization' => 'Bearer not-a-real-token'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_tokens_with_an_invalid_signature_are_rejected(): void
    {
        [$header, $payload] = explode('.', JWTAuth::fromUser(User::factory()->create()));
        $forgedSignature = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        $this->getJson('/api/me', ['Authorization' => "Bearer {$header}.{$payload}.{$forgedSignature}"])
            ->assertUnauthorized();
    }

    public function test_expired_tokens_are_rejected(): void
    {
        $headers = $this->authHeaders();

        $this->travel(config('jwt.ttl') + 1)->minutes();

        $this->getJson('/api/me', $headers)->assertUnauthorized();
    }

    public function test_logout_invalidates_the_token(): void
    {
        $headers = $this->authHeaders();

        $this->postJson('/api/logout', [], $headers)
            ->assertOk()
            ->assertExactJson(['message' => 'Successfully logged out.']);

        $this->resetAuthState();

        $this->getJson('/api/me', $headers)->assertUnauthorized();
    }

    public function test_logout_requires_a_token(): void
    {
        $this->postJson('/api/logout')->assertUnauthorized();
    }

    public function test_tokens_are_only_accepted_in_the_authorization_header(): void
    {
        $token = JWTAuth::fromUser(User::factory()->create());

        $this->getJson("/api/me?token={$token}")->assertUnauthorized();

        $this->resetAuthState();
        $this->postJson('/api/logout', ['token' => $token])->assertUnauthorized();

        $this->resetAuthState();
        $this->withCredentials()->withUnencryptedCookie('token', $token)->getJson('/api/me')->assertUnauthorized();

        $this->resetAuthState();
        $this->getJson('/api/me', ['Authorization' => "Bearer {$token}"])->assertOk();
    }

    public function test_responses_are_json_even_without_an_accept_header(): void
    {
        // Plain get(), not getJson(): no Accept header is sent.
        $this->get('/api/me')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }
}
