<?php

namespace App\Domains\Audit;

use Illuminate\Http\JsonResponse;

final class AuditController
{
    public function __invoke(AuditRequest $request, AuditReader $reader): JsonResponse
    {
        return AuditResource::collection($reader->latest())->response()->header('Cache-Control', 'private, no-store');
    }
}
