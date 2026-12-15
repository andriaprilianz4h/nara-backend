<?php

namespace App\Domains\Counseling;

use Illuminate\Http\JsonResponse;

final class CounselingTopicController
{
    public function __invoke(CounselingTopicService $service): JsonResponse
    {
        return response()->json(['data' => $service->topics()]);
    }
}
