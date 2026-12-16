<?php

namespace App\Domains\Education;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PublicEducationResource extends JsonResource
{
    public function __construct(mixed $resource, private ?array $pagination = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return $this->resource;
    }

    public function with(Request $request): array
    {
        return $this->pagination ? ['meta' => $this->pagination] : [];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'private, no-store');
    }
}
