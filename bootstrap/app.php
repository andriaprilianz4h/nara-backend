<?php

use App\Http\ApiError;
use App\Http\Middleware\PilotHost;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(api: __DIR__.'/../routes/api.php', apiPrefix: 'api/v1', commands: __DIR__.'/../routes/console.php')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->prepend(PilotHost::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(fn (Throwable $e) => false);
        $exceptions->render(function (Throwable $e, Request $request) {
            $status = match (true) {
                $e instanceof AuthenticationException => 401,
                $e instanceof ValidationException => 422,
                $e instanceof HttpExceptionInterface => $e->getStatusCode(),
                default => 500,
            };
            $message = match ($status) {
                401 => 'Autentikasi diperlukan.',
                403 => 'Akses ditolak.',
                404 => 'Sumber daya tidak ditemukan.',
                405 => 'Metode tidak diizinkan.',
                419 => 'Sesi kedaluwarsa.',
                422 => 'Data tidak valid.',
                default => $status >= 500 ? 'Terjadi gangguan layanan.' : 'Permintaan ditolak.',
            };

            $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];
            if ($request->is('api/v1/me/navigation', 'api/v1/me/permissions')) {
                $headers['Cache-Control'] = 'private, no-store';
            }

            return ApiError::make($status, $message, $e instanceof ValidationException ? $e->errors() : [], $headers);
        });
    })->create();
