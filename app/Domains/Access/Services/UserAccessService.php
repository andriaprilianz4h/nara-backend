<?php

namespace App\Domains\Access\Services;

use App\Domains\Tenancy\SchoolContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UserAccessService
{
    public function __construct(private SchoolContext $context) {}

    public function listUsers(): array
    {
        $school = $this->context->school()->getKey();

        return DB::table('auth.user_m')
            ->where('school_id', $school)
            ->orderBy('username')
            ->get(['public_id', 'username', 'state', 'is_active'])
            ->map(fn ($u) => ['public_id' => $u->public_id, 'username' => $u->username, 'state' => $u->state, 'is_active' => (bool) $u->is_active])
            ->all();
    }

    public function findUser(string $publicId): ?User
    {
        $school = $this->context->school()->getKey();

        return User::where('school_id', $school)->where('public_id', $publicId)->first();
    }
}
