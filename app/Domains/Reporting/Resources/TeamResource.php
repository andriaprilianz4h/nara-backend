<?php

namespace App\Domains\Reporting\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TeamResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['public_id' => $this->public_id, 'name' => $this->name,
            'independent' => $this->independent, 'is_active' => $this->is_active];
    }
}
