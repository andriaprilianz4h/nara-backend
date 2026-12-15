<?php

namespace App\Domains\Counseling;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class StoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource;
    }

    public function withResponse(
        Request $request,
        JsonResponse $response
    ): void {
        if ($request->isMethod('post')) {
            $response->setStatusCode(201);
        }

        $response->headers->set(
            'Cache-Control',
            'private, no-store'
        );
    }
}
