<?php

namespace App\Policies;

use App\Domains\Access\RoleAccess;
use App\Domains\Tenancy\SchoolContext;
use App\Models\User;

final class UserPolicy
{
    public function submitReport(User $actor): bool
    {
        return in_array('SUBMIT_OWN', app(RoleAccess::class)->grants($actor)['STUDENT'] ?? [], true);
    }

    public function readOwnReports(User $actor): bool
    {
        return in_array('READ_OWN', app(RoleAccess::class)->grants($actor)['STUDENT'] ?? [], true);
    }

    public function studentDashboard(User $actor): bool
    {
        $permissions = app(RoleAccess::class)->grants($actor)['STUDENT'] ?? [];

        return in_array('dashboard.view', $permissions, true) && in_array('READ_OWN', $permissions, true);
    }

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

    public function state(User $actor, User $target): bool
    {
        return $actor->exists && $actor->is_active && $actor->state === 'ACTIVE'
            && (int) $actor->school_id === (int) $target->school_id
            && (int) $actor->school_id === app(SchoolContext::class)->school()->getKey()
            && ! $actor->is($target);
    }

    public function manage(User $actor, User $target): bool
    {
        return $actor->exists && $actor->is_active && $actor->state === 'ACTIVE'
            && (int) $actor->school_id === (int) $target->school_id
            && (int) $actor->school_id === app(SchoolContext::class)->school()->getKey()
            && ! $actor->is($target);
    }
}
