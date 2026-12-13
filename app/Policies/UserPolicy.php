<?php

namespace App\Policies;

use App\Domains\Access\RoleAccess;
use App\Domains\Tenancy\SchoolContext;
use App\Models\User;

final class UserPolicy
{
    public function issueActivation(User $actor): bool
    {
        $access = app(RoleAccess::class);

        return in_array('users.activate', $access->permissions($access->grants($actor)), true);
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->exists && $actor->is($target) && $actor->is_active && $actor->state === 'ACTIVE'
        && (int) $actor->school_id === (int) $target->school_id
        && (int) $actor->school_id === app(SchoolContext::class)->school()->getKey();
    }
}
