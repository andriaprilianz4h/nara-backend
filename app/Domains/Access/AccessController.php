<?php

namespace App\Domains\Access;

final class AccessController
{
    public function __construct(private RoleAccess $access) {}

    public function permissions(AccessRequest $request): AccessResource
    {
        return new AccessResource($this->access->permissions($this->access->grants($request->user())));
    }

    public function navigation(AccessRequest $request): AccessResource
    {
        return new AccessResource($this->access->navigation($this->access->grants($request->user())));
    }
}
