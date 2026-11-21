<?php

namespace App\Services;

use App\Models\RefreshToken;
use App\Models\User;
use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use LogicException;
use stdClass;
use TypeError;
use UnexpectedValueException;

class JwtTokenService
{
    public function issue(User $user): TokenResponse
    {
        return DB::transaction(function () use ($user): TokenResponse {
            $refreshToken = bin2hex(random_bytes(32));
            $session = RefreshToken::query()->create([
                'user_id' => $user->getKey(),
                'token_hash' => hash('sha256', $refreshToken),
                'expires_at' => now()->addMinutes(config('jwt.refresh_ttl')),
            ]);

            return $this->tokenResponse($session, $refreshToken);
        });
    }

    public function refresh(#[\SensitiveParameter] string $refreshToken): TokenResponse
    {
        return DB::transaction(function () use ($refreshToken): TokenResponse {
            $tokenHash = hash('sha256', $refreshToken);
            $session = RefreshToken::query()
                ->where('token_hash', $tokenHash)
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($session === null || $session->user === null) {
                throw new AuthenticationException('Invalid or expired refresh token.');
            }

            $newRefreshToken = bin2hex(random_bytes(32));
            $newTokenHash = hash('sha256', $newRefreshToken);
            $updated = RefreshToken::query()
                ->whereKey($session->getKey())
                ->where('token_hash', $tokenHash)
                ->whereNull('revoked_at')
                ->update(['token_hash' => $newTokenHash]);

            if ($updated !== 1) {
                throw new AuthenticationException('Refresh token has already been used.');
            }

            $session->token_hash = $newTokenHash;

            return $this->tokenResponse($session, $newRefreshToken);
        }, attempts: 3);
    }

    public function sessionForAccessToken(#[\SensitiveParameter] string $token): RefreshToken
    {
        $claims = $this->decode($token);
        $session = RefreshToken::query()
            ->with('user')
            ->whereKey($claims->sid)
            ->where('user_id', $claims->sub)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if ($session === null || $session->user === null) {
            throw new AuthenticationException;
        }

        return $session;
    }

    public function revoke(RefreshToken $session): void
    {
        $session->update(['revoked_at' => now()]);
    }

    private function decode(#[\SensitiveParameter] string $token): stdClass
    {
        try {
            $claims = JWT::decode($token, new Key($this->secret(), 'HS256'));
        } catch (UnexpectedValueException|DomainException|TypeError) {
            throw new AuthenticationException;
        }

        if (($claims->iss ?? null) !== config('jwt.issuer')
            || ($claims->aud ?? null) !== config('jwt.issuer')
            || ($claims->type ?? null) !== 'access'
            || ! is_string($claims->sub ?? null)
            || ! ctype_digit($claims->sub)
            || ! is_string($claims->sid ?? null)
            || ! is_string($claims->jti ?? null)
            || ! is_int($claims->iat ?? null)
            || ! is_int($claims->nbf ?? null)
            || ! is_int($claims->exp ?? null)
            || $claims->exp <= now()->timestamp
            || $claims->iat > now()->timestamp
            || $claims->nbf > now()->timestamp) {
            throw new AuthenticationException;
        }

        return $claims;
    }

    private function tokenResponse(RefreshToken $session, #[\SensitiveParameter] string $refreshToken): TokenResponse
    {
        $issuedAt = now()->timestamp;
        $expiresAt = min(
            now()->addMinutes(config('jwt.access_ttl'))->timestamp,
            $session->expires_at->timestamp,
        );
        $accessToken = JWT::encode([
            'iss' => config('jwt.issuer'),
            'aud' => config('jwt.issuer'),
            'sub' => (string) $session->user_id,
            'sid' => $session->getKey(),
            'jti' => bin2hex(random_bytes(16)),
            'type' => 'access',
            'iat' => $issuedAt,
            'nbf' => $issuedAt,
            'exp' => $expiresAt,
        ], $this->secret(), 'HS256');

        return new TokenResponse(
            $accessToken,
            $refreshToken,
            $expiresAt - $issuedAt,
            $session->expires_at->timestamp - $issuedAt,
            $session->user,
        );
    }

    private function secret(): string
    {
        $dedicatedSecret = config('jwt.secret');
        $secret = $dedicatedSecret ?: config('app.key');

        if (is_string($secret) && str_starts_with($secret, 'base64:')) {
            $secret = base64_decode(substr($secret, 7), strict: true);
        }

        if (! is_string($secret) || strlen($secret) < 32) {
            throw new LogicException('Set JWT_SECRET or APP_KEY to a key of at least 32 bytes.');
        }

        return $dedicatedSecret ? $secret : hash_hmac('sha256', 'jwt-access-token', $secret, binary: true);
    }
}
