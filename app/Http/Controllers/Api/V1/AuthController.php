<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RefreshTokenRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\JwtTokenService;
use App\Services\TokenResponse;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Cookie;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, JwtTokenService $tokens): JsonResponse
    {
        try {
            $result = DB::transaction(function () use ($request, $tokens): TokenResponse {
                $user = User::query()->create($request->safe()->only(['name', 'email', 'password']));

                return $tokens->issue($user);
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! User::query()->where('email', $request->validated('email'))->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'email']),
            ]);
        }

        event(new Registered($result->user));

        return $result->toResponse()->setStatusCode(201);
    }

    public function login(LoginRequest $request, JwtTokenService $tokens, Timebox $timebox): JsonResponse
    {
        $credentials = $request->validated();
        $key = 'login:'.hash('sha256', $credentials['email'].'|'.$request->ip());

        if (RateLimiter::increment($key, config('jwt.login_decay_seconds')) > config('jwt.login_max_attempts')) {
            $retryAfter = RateLimiter::availableIn($key);

            return response()->json([
                'message' => 'Too many login attempts. Please try again later.',
                'retry_after' => $retryAfter,
            ], 429)->withHeaders(['Retry-After' => $retryAfter]);
        }

        $user = $timebox->call(function (Timebox $timebox) use ($credentials): ?User {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$credentials['email']])->first();

            if ($user !== null && Hash::check($credentials['password'], $user->password)) {
                if (Hash::needsRehash($user->password)) {
                    $user->update(['password' => $credentials['password']]);
                }

                $timebox->returnEarly();

                return $user;
            }

            return null;
        }, 200_000);

        if ($user === null) {
            return response()->json(['message' => 'Invalid email or password.'], 401);
        }

        $response = $tokens->issue($user)->toResponse();
        RateLimiter::clear($key);

        return $response;
    }

    public function refresh(RefreshTokenRequest $request, JwtTokenService $tokens): JsonResponse
    {
        return $tokens->refresh($request->validated('refresh_token'))->toResponse();
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function logout(Request $request, JwtTokenService $tokens): JsonResponse
    {
        $tokens->revoke($request->attributes->get('jwt_session'));

        return response()->json(['message' => 'Successfully logged out.'])
            ->withCookie(new Cookie(
                name: config('jwt.refresh_cookie'),
                value: '',
                expire: 1,
                path: config('jwt.cookie_path'),
                secure: config('jwt.cookie_secure'),
                httpOnly: true,
                sameSite: Cookie::SAMESITE_STRICT,
            ));
    }
}
