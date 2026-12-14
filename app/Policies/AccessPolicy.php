<?php

namespace App\Policies;

use App\Domains\Access\RoleAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AccessPolicy
{
    public function __construct(private RoleAccess $access) {}

    public function audit(User $actor): bool
    {
        return $this->allows($actor, 'audit.read');
    }

    public function schoolProfileUpdate(User $actor): bool
    {
        return $this->allows($actor, 'MANAGE_CONFIG', ['SUPER_ADMIN', 'SCHOOL_ADMIN']);
    }

    public function account(User $actor, User $target): bool
    {
        return $actor->can('view', $target) && $this->allows($actor, 'account.self');
    }

    public function dashboard(User $actor, User $target): bool
    {
        return $actor->can('view', $target) && $this->allows($actor, 'dashboard.view');
    }

    public function aggregate(User $actor): bool
    {
        return $this->allows($actor, 'READ_AGGREGATE', ['PRINCIPAL']);
    }

    public function roster(User $actor): bool
    {
        return $this->allows($actor, 'MANAGE_ROSTER', ['SCHOOL_ADMIN']);
    }

    public function configuration(User $actor): bool
    {
        return $this->allows($actor, 'MANAGE_CONFIG', ['SUPER_ADMIN']);
    }

    public function rolesDelegate(User $actor, User $target, ?string $roleCode = null, bool $grant = false): bool
    {
        // Delegasi peran memerlukan persetujuan kebijakan resmi. Sementara ditolak untuk semua aktor.
        return false;
    }

    public function report(User $actor, string $uuid): bool
    {
        return Str::isUuid($uuid) && $this->allows($actor, 'READ_OWN', ['STUDENT']) && DB::scalar(<<<'SQL'
SELECT EXISTS (
 SELECT FROM reporting.report_t r
 JOIN reporting.report_identity_t i USING(school_id,report_id)
 JOIN school.student_m s USING(school_id,student_id)
 WHERE r.school_id=? AND r.public_id=? AND s.user_id=?
   AND r.is_active AND i.is_active AND s.is_active
)
SQL, [$actor->school_id, $uuid, $actor->getKey()]);
    }

    public function assignedCase(User $actor, string $uuid): bool
    {
        return Str::isUuid($uuid) && $this->allows($actor, 'REVIEW_ASSIGNED', ['COUNSELOR', 'CASE_OFFICER', 'HOMEROOM_TEACHER']) && DB::scalar(<<<'SQL'
SELECT EXISTS (
 SELECT FROM case_management.case_t c
 JOIN case_management.case_officer_k k USING(school_id,case_id)
 JOIN school.employee_m e USING(school_id,employee_id)
 WHERE c.school_id=? AND c.public_id=? AND e.user_id=? AND k.ended_at IS NULL
   AND c.is_active AND k.is_active AND e.is_active
)
SQL, [$actor->school_id, $uuid, $actor->getKey()]);
    }

    public function consultation(User $actor, string $uuid): bool
    {
        return $this->counseling($actor, $uuid, 'counseling.consultation_t');
    }

    public function story(User $actor, string $uuid): bool
    {
        return $this->counseling($actor, $uuid, 'counseling.story_t');
    }

    private function counseling(User $actor, string $uuid, string $table): bool
    {
        if (! Str::isUuid($uuid)) {
            return false;
        }
        foreach (['STUDENT' => ['READ_OWN', 'student'], 'COUNSELOR' => ['COUNSEL_ASSIGNED', 'employee']] as $role => [$permission,$type]) {
            if (! $this->allows($actor, $permission, [$role])) {
                continue;
            }
            if (DB::table($table.' as item')->join("school.{$type}_m as profile", "profile.{$type}_id", '=', "item.{$type}_id")
                ->whereColumn('profile.school_id', 'item.school_id')->where('item.school_id', $actor->school_id)
                ->where('item.public_id', $uuid)->where('profile.user_id', $actor->getKey())
                ->where('profile.is_active', true)->where('item.is_active', true)->exists()) {
                return true;
            }
        }

        return false;
    }

    private function allows(User $actor, string $permission, array $roles = []): bool
    {
        foreach ($this->access->grants($actor) as $role => $permissions) {
            if ((! $roles || in_array($role, $roles, true)) && in_array($permission, $permissions, true)) {
                return true;
            }
        }

        return false;
    }
}
