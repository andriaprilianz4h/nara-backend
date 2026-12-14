<?php

namespace App\Domains\Reporting;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ReferenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $unknown = [];
        foreach ($this->resource as $key => $items) {
            if (! $items) {
                continue;
            }
            if ($key === 'incident_locations' || in_array('OTHER', array_column($items, 'code'), true)) {
                $unknown[$key] = ['label' => 'Belum tahu', 'code' => $key === 'incident_locations' ? null : 'OTHER'];
            }
        }

        return $this->resource + ['unknown' => (object) $unknown];
    }
}
