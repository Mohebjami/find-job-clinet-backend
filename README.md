<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## JWT authentication API

Run `composer install` and `php artisan migrate` before using the API. Login uses existing users in the `users` table.

| Method | Endpoint | Input / authentication |
| --- | --- | --- |
| POST | `/api/v1/auth/login` | JSON `email` and `password` |
| POST | `/api/v1/auth/refresh` | Automatically reads the refresh cookie, or accepts JSON `refresh_token` |
| GET | `/api/v1/auth/me` | `Authorization: Bearer <access_token>` |
| POST | `/api/v1/auth/logout` | `Authorization: Bearer <access_token>` |

Login and refresh return `access_token`, `token_type`, `expires_in` (seconds), `refresh_token`, `refresh_expires_in` (seconds), and `user`. Refresh tokens are random opaque credentials; access tokens are signed HS256 JWTs. Passwords are never returned.

Defaults are a 15 minute access token and a 7 day refresh session. Each refresh rotates the refresh token, making the previous refresh token unusable, without extending the session's original expiration. Refresh tokens are stored as SHA-256 hashes. Logout immediately revokes the current session's access and refresh tokens; other login sessions stay active.

### Automatic refresh in the browser

Login automatically sets a refresh cookie with `HttpOnly` and `SameSite=Strict`. `Secure` is enabled outside the local environment. The refresh endpoint reads this cookie automatically, so browser code does not need to read or store the refresh token.

Use the included helper for same-origin API requests:

```js
import { login, apiFetch, logout } from './api.js';

const response = await login('user@example.com', 'your-password');

if (!response.ok) {
    throw new Error((await response.json()).message);
}

const profile = await (await apiFetch('/api/v1/auth/me')).json();
await logout();
```

The helper keeps the access token in memory. When a protected request returns 401, it refreshes through the cookie and retries once. Concurrent requests share one refresh operation. After a page reload it restores the session through the cookie before making a protected request. The helper rejects URLs outside the current origin. API consumers without cookies should send the latest `refresh_token` to the refresh endpoint and replace both tokens from its response.

### Login limits and configuration

After 5 failed login attempts for the same normalized email and IP, further attempts return **429** for the remainder of the 60 second window, including a `Retry-After` header and `retry_after` in the JSON body. Successful login clears that email/IP counter. A separate limit of 30 login requests per minute per IP prevents bypassing this limit by changing email addresses. Refresh requests are also limited to 30 per minute per IP.

Configure these defaults with the `JWT_*` variables in `.env.example`. Token lifetimes use minutes; `JWT_LOGIN_DECAY_SECONDS` uses seconds. Use a persistent shared cache store, such as the default database store or Redis, so login limits are shared across requests and application instances.

Set `JWT_SECRET` to a random secret of at least 32 bytes, or leave it empty to derive a signing key from the existing `APP_KEY`. A fresh project needs `php artisan key:generate` if `APP_KEY` is not set. HTTPS environments should keep secure cookies enabled. Changes to environment settings require clearing or rebuilding Laravel's configuration cache.

Invalid credentials or tokens return **401**, invalid request fields return **422**, and rate limits return **429**. All API errors are JSON, including requests without an `Accept` header.

Run authentication checks with:

```sh
php artisan test --compact tests/Feature/AuthApiTest.php
node --test tests/JavaScript/api.test.js
```
