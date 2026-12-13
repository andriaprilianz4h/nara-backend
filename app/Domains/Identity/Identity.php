<?php

namespace App\Domains\Identity;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class Identity
{
    public function __construct(public string $publicId, public string $username, public string $displayName, public array $roles) {}

    public static function fromUser(User $user): self
    {
        $owner = ['school_id' => $user->school_id, 'user_id' => $user->getKey(), 'is_active' => true];
        $name = DB::table('school.student_m')->where($owner)->value('full_name')
        ?? DB::table('school.employee_m')->where($owner)->value('full_name')
        ?? $user->username;

        return new self($user->public_id, $user->username, $name, self::roles($user));
    }

    public static function roles(User $user): array
    {
        return DB::table('auth.user_role_k as assignment')->join('auth.role_m as role', 'role.role_id', '=', 'assignment.role_id')
            ->whereColumn('role.school_id', 'assignment.school_id')
            ->where('assignment.school_id', $user->school_id)->where('assignment.user_id', $user->getKey())
            ->where('assignment.is_active', true)->where('role.is_active', true)
            ->orderBy('role.code')->pluck('role.code')->all();

    }
}
