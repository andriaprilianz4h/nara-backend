<?php

namespace App\Domains\School;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SchoolResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['public_id' => $this->resource->publicId, 'code' => $this->resource->code, 'name' => $this->resource->name];
    }
}
