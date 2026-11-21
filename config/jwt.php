<?php

return [
    'secret' => env('JWT_SECRET'),
    'issuer' => env('JWT_ISSUER', env('APP_URL', 'http://localhost')),
    'access_ttl' => (int) env('JWT_ACCESS_TTL', 15),
    'refresh_ttl' => (int) env('JWT_REFRESH_TTL', 10080),
    'register_max_attempts' => (int) env('JWT_REGISTER_MAX_ATTEMPTS', 5),
    'login_max_attempts' => (int) env('JWT_LOGIN_MAX_ATTEMPTS', 5),
    'login_decay_seconds' => (int) env('JWT_LOGIN_DECAY_SECONDS', 60),
    'login_ip_max_attempts' => (int) env('JWT_LOGIN_IP_MAX_ATTEMPTS', 30),
    'refresh_max_attempts' => (int) env('JWT_REFRESH_MAX_ATTEMPTS', 30),
    'refresh_cookie' => 'refresh_token',
    'cookie_path' => '/api/v1/auth',
    'cookie_secure' => (bool) env('JWT_COOKIE_SECURE', env('APP_ENV') !== 'local'),
];
