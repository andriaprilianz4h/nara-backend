<?php

namespace App\Domains\Access\Controllers;

use App\Domains\Access\Requests\UserRequest;
use App\Domains\Access\Requests\UserRoleRequest;
use App\Domains\Access\Requests\UserStateRequest;
use App\Domains\Access\Resources\UserResource;
use App\Domains\Access\Services\UserAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UserController
{
    public function __construct(private UserAccessService $access) {}

    public function index(): JsonResponse
    {
        $users = $this->access->listUsers();

        return response()->json(['data' => $users]);
    }

    public function show(string $id, UserRequest $request): UserResource
    {
        abort_unless(Str::isUuid($id), 403);
        $user = $this->access->findUser($id);
        abort_unless($user, 403);
        abort_unless($request->user()->can('account.manage', $user) || $request->user()->is($user), 403);

        return new UserResource($user);
    }

    public function roles(string $id, UserRoleRequest $request): JsonResponse
    {
        abort_unless(Str::isUuid($id), 403);
        $user = $this->access->findUser($id);
        abort_unless($user, 403);

        abort_unless($request->user()->can('account.manage', $user) || $request->user()->is($user), 403);
        $rows = DB::table('auth.user_role_k as ur')
            ->join('auth.role_m as r', 'r.role_id', '=', 'ur.role_id')
            ->whereColumn('r.school_id', 'ur.school_id')
            ->where('ur.school_id', $user->school_id)
            ->where('ur.user_id', $user->getKey())
            ->where('ur.is_active', true)
            ->where('r.is_active', true)
            ->orderBy('r.code')
            ->get(['r.code as code', 'r.label as label']);

        return response()->json(['data' => $rows]);
    }

    public function updateRoles(string $id, UserRoleRequest $request): JsonResponse
    {
        abort_unless(Str::isUuid($id), 403);
        $user = $this->access->findUser($id);
        abort_unless($user, 403);
        abort_unless($request->user()->can('account.manage', $user), 403);
        abort_unless($request->user()->can('roles.delegate', $user), 403);

        $roleCodes = array_unique(array_filter(array_map('trim', (array) $request->validated('roles'))));

        DB::transaction(function () use ($user, $roleCodes) {
            $current = DB::table('auth.user_role_k as ur')
                ->join('auth.role_m as r', 'r.role_id', '=', 'ur.role_id')
                ->whereColumn('r.school_id', 'ur.school_id')
                ->where('ur.school_id', $user->school_id)
                ->where('ur.user_id', $user->getKey())
                ->where('ur.is_active', true)
                ->pluck('r.code');

            foreach ($roleCodes as $code) {
                if ($current->containsStrict($code)) {
                    continue;
                }
                $role = DB::table('auth.role_m')->where('school_id', $user->school_id)->where('code', $code)->where('is_active', true)->value('role_id');
                abort_unless($role, 403);
                DB::table('auth.user_role_k')->insertOrIgnore([
                    'school_id' => $user->school_id, 'user_id' => $user->getKey(), 'role_id' => $role,
                    'created_at' => now(), 'updated_at' => now(), 'is_active' => true,
                ]);
            }

            foreach ($current as $code) {
                if (in_array($code, $roleCodes, true)) {
                    continue;
                }
                $role = DB::table('auth.role_m')->where('school_id', $user->school_id)->where('code', $code)->where('is_active', true)->value('role_id');
                abort_unless($role, 403);
                DB::table('auth.user_role_k')
                    ->where('school_id', $user->school_id)->where('user_id', $user->getKey())->where('role_id', $role)
                    ->update(['is_active' => false, 'updated_at' => now()]);
            }
        });

        return response()->json(['message' => 'Peran pengguna diperbarui.']);
    }

    public function state(string $id, UserStateRequest $request): JsonResponse
    {
        abort_unless(Str::isUuid($id), 403);
        $user = $this->access->findUser($id);
        abort_unless($user, 403);
        abort_unless($request->user()->can('account.state', $user), 403);

        $actor = $request->user();
        abort_unless(! $actor->is($user), 403);

        $newState = $request->validated('state');

        DB::transaction(function () use ($user, $newState) {
            $user->newQuery()->whereKey($user->getKey())->where('school_id', $user->school_id)->update(['state' => $newState, 'updated_at' => now()]);
        });

        return response()->json(['message' => 'Status pengguna diperbarui.']);
    }
}
