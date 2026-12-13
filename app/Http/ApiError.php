<?php

namespace App\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

final class ApiError
{
    public static function make(int $status, string $message, array $errors = [], array $headers = []): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => (object) $errors, 'request_id' => (string) Str::uuid()], $status, $headers);
    }
}
