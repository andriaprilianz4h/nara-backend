<?php

namespace App\Domains\Identity;

final class MeController
{
    public function __invoke(MeRequest $request): AuthenticatedUserResource
    {
        return new AuthenticatedUserResource(Identity::fromUser($request->user()));
    }
}
