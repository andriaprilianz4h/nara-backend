<?php

namespace App\Domains\School;

use App\Domains\Tenancy\SchoolContext;

final class ProfileController
{
    public function __invoke(SchoolContext $context): SchoolResource
    {
        $school = $context->school();

        return new SchoolResource(new SchoolProfile($school->public_id, $school->code, $school->name));
    }
}
