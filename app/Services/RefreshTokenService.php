<?php

namespace App\Services;

use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Issues, rotates and revokes refresh tokens.
 *
 * A refresh token is a random 64-character string. The database keeps only its
 * SHA-256 hash, so a leaked database does not reveal usable tokens. Every
 * refresh replaces the token (rotation). If a token that was already replaced
 * is presented again, someone else may hold a copy, so every refresh token of
 * that user is revoked and all of their sessions have to sign in again.
 */
class RefreshTokenService
{
    /**
     * Creates a refresh token for the user and returns its plain value.
     */
    public function issue(User $user): string
    {
        $plain = Str::random(64);

        $user->refreshTokens()->create([
            'token_hash' => $this->hash($plain),
            'expires_at' => now()->addMinutes((int) config('refresh_token.ttl')),
        ]);

        return $plain;
    }

    /**
     * Exchanges a refresh token for a new one. Returns the user and the new plain
     * token, or null when the token is unknown, expired or revoked.
     *
     * @return array{0: User, 1: string}|null
     */
    public function rotate(string $plain): ?array
    {
        return DB::transaction(function () use ($plain): ?array {
            // Lock the row so two simultaneous refreshes cannot both use the same token.
            $token = RefreshToken::query()
                ->where('token_hash', $this->hash($plain))
                ->lockForUpdate()
                ->first();

            if ($token === null || $token->expires_at->isPast()) {
                return null;
            }

            if ($token->revoked_at !== null) {
                // Reuse of a replaced or revoked token: assume it was stolen.
                $this->revokeAllFor($token->user_id);

                return null;
            }

            $user = User::find($token->user_id);

            if ($user === null) {
                return null;
            }

            $token->update(['revoked_at' => now()]);

            return [$user, $this->issue($user)];
        });
    }

    /**
     * Revokes one refresh token (on logout).
     */
    public function revoke(string $plain): void
    {
        RefreshToken::query()
            ->where('token_hash', $this->hash($plain))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * Revokes every active refresh token of a user.
     */
    public function revokeAllFor(int $userId): void
    {
        RefreshToken::query()
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    private function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
