<?php

namespace App\Services;

use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Cookie;

readonly class TokenResponse
{
    public function __construct(
        public string $accessToken,
        public string $refreshToken,
        public int $expiresIn,
        public int $refreshExpiresIn,
        public User $user,
    ) {}

    public function toResponse(): JsonResponse
    {
        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $this->accessToken,
            'expires_in' => $this->expiresIn,
            'refresh_token' => $this->refreshToken,
            'refresh_expires_in' => $this->refreshExpiresIn,
            'user' => new UserResource($this->user),
        ])->withCookie(new Cookie(
            name: config('jwt.refresh_cookie'),
            value: $this->refreshToken,
            expire: now()->addSeconds($this->refreshExpiresIn),
            path: config('jwt.cookie_path'),
            secure: config('jwt.cookie_secure'),
            httpOnly: true,
            sameSite: Cookie::SAMESITE_STRICT,
        ))->withHeaders([
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
        ]);
    }
}
