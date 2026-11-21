<?php

namespace App\Providers;

use App\Models\User;
use App\Services\JwtTokenService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::viaRequest('jwt', function (Request $request): ?User {
            $token = $request->bearerToken();

            if (! is_string($token) || $token === '') {
                return null;
            }

            try {
                $session = $this->app->make(JwtTokenService::class)->sessionForAccessToken($token);
            } catch (AuthenticationException) {
                return null;
            }

            $request->attributes->set('jwt_session', $session);

            return $session->user;
        });

        RateLimiter::for('auth-register', fn (Request $request): Limit => Limit::perMinute(
            config('jwt.register_max_attempts'),
        )->by($request->ip()));

        RateLimiter::for('auth-login', fn (Request $request): Limit => Limit::perMinute(
            config('jwt.login_ip_max_attempts'),
        )->by($request->ip()));

        RateLimiter::for('auth-refresh', fn (Request $request): Limit => Limit::perMinute(
            config('jwt.refresh_max_attempts'),
        )->by($request->ip()));
    }
}
