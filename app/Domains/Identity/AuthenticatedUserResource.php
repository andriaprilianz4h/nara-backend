<?php

namespace App\Domains\Identity;

use App\Domains\Tenancy\SchoolContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AuthenticatedUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $school = app(SchoolContext::class)->school();

        return ['public_id' => $this->publicId, 'username' => $this->username, 'display_name' => $this->displayName, 'roles' => $this->roles, 'school' => ['public_id' => $school->public_id, 'code' => $school->code, 'name' => $school->name]];
    }
}
