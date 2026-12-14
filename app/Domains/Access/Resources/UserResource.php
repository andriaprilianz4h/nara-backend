<?php

namespace App\Domains\Access\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var User $this->resource */
        $user = $this->resource;

        return [
            'public_id' => $user->public_id,
            'username' => $user->username,
            'state' => $user->state,
            'is_active' => (bool) $user->is_active,
        ];
    }
}
