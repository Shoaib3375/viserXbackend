<?php

namespace Tests\Feature;

use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class RefreshTokenTest extends TestCase
{
    use RefreshDatabase;

    private const COOKIE = 'refresh_token';

    public function test_login_sets_a_hardened_refresh_token_cookie(): void
    {
        $response = $this->login();
        $cookie = $this->refreshCookie($response);

        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame(Cookie::SAMESITE_STRICT, $cookie->getSameSite());
        $this->assertSame('/api', $cookie->getPath());
        $this->assertNull($cookie->getDomain());
        $this->assertFalse($cookie->isSecure(), 'A plain http request (local development) gets a non-Secure cookie.');
        $this->assertEqualsWithDelta(
            now()->addMinutes((int) config('refresh_token.ttl'))->getTimestamp(),
            $cookie->getExpiresTime(),
            5,
        );

        // The refresh token is only in the cookie, never in the JSON body, and only its hash is stored.
        $this->assertStringNotContainsString($cookie->getValue(), $response->getContent());
        $this->assertSame(hash('sha256', $cookie->getValue()), RefreshToken::sole()->token_hash);
        $this->assertDatabaseMissing('refresh_tokens', ['token_hash' => $cookie->getValue()]);
    }

    public function test_the_cookie_is_secure_over_https(): void
    {
        User::factory()->create(['email' => 'admin@example.com', 'password' => 'password']);

        $response = $this->postJson('https://localhost/api/login', [
            'email' => 'admin@example.com',
            'password' => 'password',
        ])->assertOk();

        $this->assertTrue($this->refreshCookie($response)->isSecure());
    }

    public function test_registration_starts_a_refreshable_session(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated();

        $this->refreshWith($this->refreshCookie($response)->getValue())
            ->assertOk()
            ->assertJsonPath('data.user.email', 'jane@example.com');
    }

    public function test_a_refresh_token_is_exchanged_for_new_tokens_and_replaced(): void
    {
        $first = $this->refreshCookie($this->login())->getValue();

        $response = $this->refreshWith($first)
            ->assertOk()
            ->assertJsonPath('message', 'Token refreshed.')
            ->assertJsonPath('data.token_type', 'bearer')
            ->assertJsonPath('data.expires_in', config('jwt.ttl') * 60)
            ->assertJsonPath('data.user.email', 'admin@example.com');

        $second = $this->refreshCookie($response)->getValue();
        $this->assertNotSame($first, $second);

        // The new access token works.
        $this->resetAuthState();
        $this->withoutRefreshCookie()
            ->getJson('/api/me', ['Authorization' => 'Bearer '.$response->json('data.access_token')])
            ->assertOk()
            ->assertJsonPath('data.email', 'admin@example.com');

        // The used refresh token is revoked; its replacement is active.
        $this->assertNotNull(RefreshToken::where('token_hash', hash('sha256', $first))->value('revoked_at'));
        $this->assertNull(RefreshToken::where('token_hash', hash('sha256', $second))->value('revoked_at'));
    }

    public function test_refreshing_without_a_valid_cookie_is_rejected(): void
    {
        $this->postJson('/api/refresh')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);

        $response = $this->refreshWith('not-a-real-refresh-token')->assertUnauthorized();

        $this->assertTrue($this->refreshCookie($response)->isCleared(), 'An invalid cookie is deleted.');
    }

    public function test_expired_refresh_tokens_are_rejected(): void
    {
        $token = $this->refreshCookie($this->login())->getValue();

        $this->travel((int) config('refresh_token.ttl') + 1)->minutes();

        $this->refreshWith($token)->assertUnauthorized();
    }

    public function test_reusing_a_replaced_refresh_token_ends_every_session_of_the_user(): void
    {
        $stolen = $this->refreshCookie($this->login())->getValue();
        $current = $this->refreshCookie($this->refreshWith($stolen)->assertOk())->getValue();

        // A copy of the old token is replayed: it is refused, and the legitimate one stops working too.
        $this->refreshWith($stolen)->assertUnauthorized();
        $this->refreshWith($current)->assertUnauthorized();

        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
    }

    public function test_logout_revokes_the_refresh_token_and_deletes_the_cookie(): void
    {
        $login = $this->login();
        $refreshToken = $this->refreshCookie($login)->getValue();

        $this->resetAuthState();
        $logout = $this->withCredentials()
            ->withUnencryptedCookie(self::COOKIE, $refreshToken)
            ->postJson('/api/logout', [], ['Authorization' => 'Bearer '.$login->json('data.access_token')])
            ->assertOk()
            ->assertExactJson(['message' => 'Successfully logged out.']);

        $this->assertTrue($this->refreshCookie($logout)->isCleared());
        $this->refreshWith($refreshToken)->assertUnauthorized();
    }

    public function test_access_and_refresh_tokens_are_not_interchangeable(): void
    {
        $login = $this->login();
        $refreshToken = $this->refreshCookie($login)->getValue();

        $this->resetAuthState();
        $this->withoutRefreshCookie()
            ->getJson('/api/me', ['Authorization' => "Bearer {$refreshToken}"])
            ->assertUnauthorized();

        $this->refreshWith($login->json('data.access_token'))->assertUnauthorized();
    }

    public function test_auth_endpoints_reject_cross_site_requests(): void
    {
        User::factory()->create(['email' => 'admin@example.com', 'password' => 'password']);
        $credentials = ['email' => 'admin@example.com', 'password' => 'password'];
        $crossSite = ['Sec-Fetch-Site' => 'cross-site'];

        $this->postJson('/api/login', $credentials, $crossSite)
            ->assertForbidden()
            ->assertExactJson(['message' => 'Cross-site requests are not allowed.']);
        $this->postJson('/api/register', [], $crossSite)->assertForbidden();
        $this->postJson('/api/refresh', [], $crossSite)->assertForbidden();
        $this->postJson('/api/logout', [], $crossSite)->assertForbidden();
        $this->assertSame(0, RefreshToken::count());

        $this->postJson('/api/login', $credentials, ['Sec-Fetch-Site' => 'same-origin'])->assertOk();
    }

    public function test_expired_refresh_tokens_are_pruned(): void
    {
        $user = User::factory()->create();
        $user->refreshTokens()->create(['token_hash' => hash('sha256', 'expired'), 'expires_at' => now()->subMinute()]);
        $user->refreshTokens()->create(['token_hash' => hash('sha256', 'active'), 'expires_at' => now()->addDay()]);

        $this->artisan('model:prune', ['--model' => [RefreshToken::class]])->assertSuccessful();

        $this->assertSame([hash('sha256', 'active')], RefreshToken::pluck('token_hash')->all());
    }

    private function login(): TestResponse
    {
        User::factory()->create(['email' => 'admin@example.com', 'password' => 'password']);

        return $this->postJson('/api/login', ['email' => 'admin@example.com', 'password' => 'password'])->assertOk();
    }

    private function refreshWith(string $token): TestResponse
    {
        $this->resetAuthState();

        // withCredentials(): Laravel's JSON test helpers only send cookies when asked to.
        return $this->withCredentials()->withUnencryptedCookie(self::COOKIE, $token)->postJson('/api/refresh');
    }

    private function withoutRefreshCookie(): static
    {
        $this->unencryptedCookies = [];

        return $this;
    }

    private function refreshCookie(TestResponse $response): Cookie
    {
        $cookie = $response->getCookie(self::COOKIE, false);
        $this->assertNotNull($cookie, 'The response should set the refresh-token cookie.');

        return $cookie;
    }
}
