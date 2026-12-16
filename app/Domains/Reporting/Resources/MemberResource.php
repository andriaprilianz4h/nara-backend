<?php

namespace App\Domains\Reporting\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class MemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['public_id' => $this->public_id, 'employee_public_id' => $this->employee_public_id,
            'full_name' => $this->full_name, 'is_active' => $this->is_active];
    }
}
