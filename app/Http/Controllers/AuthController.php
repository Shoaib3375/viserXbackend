<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\RefreshTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\JWTGuard;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Sessions use two tokens:
 * - a short-lived access token (JWT) returned in the JSON body and sent by the
 *   client as "Authorization: Bearer <token>";
 * - a long-lived refresh token in an HttpOnly cookie, which page scripts cannot
 *   read, exchanged at POST /api/refresh for new tokens.
 */
class AuthController extends Controller
{
    public function __construct(private readonly RefreshTokenService $refreshTokens) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        // The "hashed" cast on User::$password hashes the password before it is stored.
        $user = User::create($request->validated());

        return $this->startSession($request, $user, $this->guard()->login($user), 'Registration successful.', 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $accessToken = $this->guard()->attempt($request->validated());

        if (! $accessToken) {
            return response()->json(['message' => 'Invalid email or password.'], 401);
        }

        return $this->startSession($request, $this->guard()->user(), $accessToken, 'Login successful.');
    }

    /**
     * Exchanges the refresh-token cookie for a new access token and a new refresh token.
     */
    public function refresh(Request $request): JsonResponse
    {
        $presented = $request->cookie(config('refresh_token.cookie.name'));
        $rotation = is_string($presented) && $presented !== '' ? $this->refreshTokens->rotate($presented) : null;

        if ($rotation === null) {
            return response()
                ->json(['message' => 'Unauthenticated.'], 401)
                ->withCookie($this->expiredRefreshCookie($request));
        }

        [$user, $refreshToken] = $rotation;

        return $this->tokenResponse($request, $user, $this->guard()->login($user), $refreshToken, 'Token refreshed.');
    }

    /**
     * Blacklists the access token, revokes the refresh token and deletes its cookie.
     */
    public function logout(Request $request): JsonResponse
    {
        $this->guard()->logout();

        $presented = $request->cookie(config('refresh_token.cookie.name'));

        if (is_string($presented) && $presented !== '') {
            $this->refreshTokens->revoke($presented);
        }

        return response()
            ->json(['message' => 'Successfully logged out.'])
            ->withCookie($this->expiredRefreshCookie($request));
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    private function startSession(Request $request, User $user, string $accessToken, string $message, int $status = 200): JsonResponse
    {
        return $this->tokenResponse($request, $user, $accessToken, $this->refreshTokens->issue($user), $message, $status);
    }

    private function tokenResponse(
        Request $request,
        User $user,
        string $accessToken,
        string $refreshToken,
        string $message,
        int $status = 200,
    ): JsonResponse {
        return response()
            ->json([
                'message' => $message,
                'data' => [
                    'access_token' => $accessToken,
                    'token_type' => 'bearer',
                    'expires_in' => $this->guard()->factory()->getTTL() * 60,
                    'user' => new UserResource($user),
                ],
            ], $status)
            ->withCookie($this->refreshCookie($request, $refreshToken, (int) config('refresh_token.ttl')));
    }

    private function refreshCookie(Request $request, string $value, int $minutes): Cookie
    {
        return cookie(
            name: config('refresh_token.cookie.name'),
            value: $value,
            minutes: $minutes,
            path: config('refresh_token.cookie.path'),
            domain: null,
            secure: config('refresh_token.cookie.secure') ?? $request->isSecure(),
            httpOnly: true,
            raw: false,
            sameSite: config('refresh_token.cookie.same_site'),
        );
    }

    private function expiredRefreshCookie(Request $request): Cookie
    {
        // Same name, path and attributes as the real cookie, with an expiry in the past.
        return $this->refreshCookie($request, '', -2628000);
    }

    private function guard(): JWTGuard
    {
        return auth('api');
    }
}
