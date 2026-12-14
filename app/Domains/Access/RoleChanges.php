<?php

namespace App\Domains\Access;

use App\Domains\Audit\AuditEvent;
use App\Domains\Audit\AuditWriter;
use App\Domains\Tenancy\SchoolContext;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class RoleChanges
{
    public function __construct(private SchoolContext $context, private AuditWriter $audit) {}

    /** Hanya di dalam transaksi tenant. Delegasi ditolak sampai ada kebijakan resmi. */
    public function change(string $targetUuid, string $roleCode, bool $grant): void
    {
        $actor = Auth::guard('web')->user();
        if (! $actor instanceof User) {
            abort(403);
        }
        abort_unless(DB::transactionLevel() > 0 && Str::isUuid($targetUuid), 403);
        $school = $this->context->school()->getKey();
        abort_unless($actor->can('view', $actor) && $actor->mfa_secret_enc === null, 403);
        DB::transaction(function () use ($actor, $school, $targetUuid, $roleCode, $grant): void {
            $target = User::where('school_id', $school)->where('public_id', $targetUuid)->lockForUpdate()->first();
            abort_unless($target && ! $actor->is($target), 403);
            Gate::forUser($actor)->authorize('roles.delegate', [$target, $roleCode, $grant]);
            $role = DB::table('auth.role_m')->where('school_id', $school)->where('code', $roleCode)->where('is_active', true)->value('role_id');
            abort_unless($role, 403);
            $key = ['school_id' => $school, 'user_id' => $target->getKey(), 'role_id' => $role];
            $assignment = RoleAssignment::firstOrNew($key);
            if ((bool) $assignment->is_active === $grant) {
                return;
            }
            $assignment->is_active = $grant;
            $assignment->saveOrFail();
            $this->audit->record(AuditEvent::RoleChanged);
            RoleHistory::create($key + ['actor_id' => $actor->getKey(), 'action' => $grant ? 'GRANT' : 'REVOKE', 'reason' => $grant ? 'Penugasan peran' : 'Pencabutan penugasan']);
        });
    }
}
