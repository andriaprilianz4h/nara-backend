<?php

$origins = in_array(env('APP_ENV'), ['local', 'testing'], true) ? ['http://localhost:3000', 'http://127.0.0.1:3000', 'http://192.168.1.8:3000'] : [];
$origin = env('SPA_ORIGIN');
if ($origin && ! str_contains($origin, '*')) {
    $origins[] = $origin;
}

return ['paths' => ['api/*', 'sanctum/csrf-cookie'], 'allowed_origins' => array_values(array_unique($origins)), 'allowed_methods' => ['GET', 'POST', 'PUT', 'OPTIONS'], 'allowed_headers' => ['Accept', 'Content-Type', 'X-XSRF-TOKEN', 'X-Requested-With'], 'exposed_headers' => ['Retry-After'], 'supports_credentials' => true];
