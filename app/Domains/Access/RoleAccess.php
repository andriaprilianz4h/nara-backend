<?php

namespace App\Domains\Access;

use App\Domains\Tenancy\SchoolContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RoleAccess
{
    public function __construct(private SchoolContext $context, private MenuTree $tree) {}

    /** @return array<string,list<string>> Kode izin dikelompokkan menurut peran. */
    public function grants(User $user): array
    {
        if (! $user->can('view', $user)) {
            return [];
        }
        $rows = DB::select(<<<'SQL'
SELECT r.code AS role, p.code AS permission
FROM auth.user_m u
JOIN auth.user_role_k ur USING (school_id,user_id)
JOIN auth.role_m r USING (school_id,role_id)
JOIN auth.role_permission_k rp USING (school_id,role_id)
JOIN auth.permission_m p USING (school_id,permission_id)
WHERE u.school_id=? AND u.user_id=? AND u.state='ACTIVE'
  AND u.is_active AND ur.is_active AND r.is_active AND rp.is_active AND p.is_active
ORDER BY r.code,p.code
SQL, [$this->context->school()->getKey(), $user->getKey()]);
        $byRole = [];
        foreach ($rows as $row) {
            $byRole[$row->role][] = $row->permission;
        }

        return $byRole;
    }

    public function permissions(array $grants): array
    {
        $codes = array_unique(array_merge([], ...array_values($grants)));
        sort($codes, SORT_STRING);

        return $codes;
    }

    public function navigation(array $grants): array
    {
        $rows = DB::select(<<<'SQL'
SELECT r.code AS role, m.menu_id,m.public_id,m.parent_id,m.code,m.label,m.icon,m.route_name,m.sort_order,
       m.is_active, p.code AS permission, (mp.is_active AND p.is_active) AS enabled
FROM auth.role_menu_k rm
JOIN auth.role_m r USING (school_id,role_id)
JOIN auth.menu_m m USING (school_id,menu_id)
LEFT JOIN auth.menu_permission_k mp USING (school_id,menu_id)
LEFT JOIN auth.permission_m p USING (school_id,permission_id)
WHERE rm.school_id=? AND rm.is_active AND r.is_active
ORDER BY m.menu_id
SQL, [$this->context->school()->getKey()]);

        return $this->tree->build($grants, $rows);
    }
}
