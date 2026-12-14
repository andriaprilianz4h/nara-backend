<?php

namespace App\Domains\Audit;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AuditResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['public_id' => $this->public_id, 'event_code' => $this->event_code, 'created_at' => $this->created_at];
    }
}
