<?php

namespace App\Domains\Reporting\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class RoutingRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['public_id' => $this->public_id, 'team_public_id' => $this->team_public_id,
            'category_public_id' => $this->category_public_id, 'priority_public_id' => $this->priority_public_id,
            'trigger_code' => $this->trigger_code, 'precedence' => $this->precedence, 'is_active' => $this->is_active];
    }
}
