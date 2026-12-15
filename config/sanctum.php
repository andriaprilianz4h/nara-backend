<?php

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

$hosts = explode(',', env('SANCTUM_STATEFUL_DOMAINS', ''));
if (in_array(env('APP_ENV'), ['local', 'testing'], true)) {
    $hosts = array_merge($hosts, ['localhost:3000', '127.0.0.1:3000', 'localhost:8000', '127.0.0.1:8000', '192.168.1.8:3000']);
}

return ['stateful' => array_filter($hosts, fn (string $host) => $host !== '' && ! str_contains($host, '*')), 'guard' => ['web'],
    'middleware' => [
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
        'authenticate_session' => AuthenticateSession::class,
    ]];
