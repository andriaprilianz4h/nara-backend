<?php

namespace App\Domains\Reporting;

use App\Domains\Audit\AuditEvent;
use App\Domains\Audit\AuditWriter;
use App\Domains\Tenancy\SchoolContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RoutingAdministration
{
    public const TRIGGERS = ['NORMAL', 'URGENT', 'CONFLICT', 'URGENT_CONFLICT', 'NORMAL_FALLBACK', 'URGENT_FALLBACK', 'CONFLICT_FALLBACK', 'URGENT_CONFLICT_FALLBACK'];

    public function __construct(private SchoolContext $context, private AuditWriter $audit) {}

    private function school(): int
    {
        abort_unless(DB::transactionLevel() > 0, 503);

        return (int) $this->context->school()->getKey();
    }

    public function teams(): array
    {
        return DB::table('school.handling_team_m')->where('school_id', $this->school())
            ->orderBy('handling_team_id')->get(['public_id', 'name', 'independent', 'is_active'])->all();
    }

    public function team(string $id): object
    {
        return DB::table('school.handling_team_m')->where('school_id', $this->school())->where('public_id', $id)->first()
            ?? abort(404);
    }

    public function saveTeam(?string $id, array $input): object
    {
        $school = $this->school();
        $team = $id === null ? null : $this->team($id);
        if ($team && array_key_exists('independent', $input) && $team->independent && ! $input['independent']) {
            abort_if(DB::table('reporting.report_routing_m')->where('school_id', $school)
                ->where('handling_team_id', $team->handling_team_id)->where('is_active', true)
                ->whereIn('trigger_code', ['CONFLICT', 'URGENT_CONFLICT', 'CONFLICT_FALLBACK', 'URGENT_CONFLICT_FALLBACK'])->exists(), 422);
        }
        $values = array_intersect_key($input, array_flip(['name', 'independent', 'is_active']));
        if ($team) {
            if (($values['is_active'] ?? true) === false) {
                abort_if(DB::table('reporting.report_routing_m')->where('school_id', $school)
                    ->where('handling_team_id', $team->handling_team_id)->where('is_active', true)->exists(), 422);
            }
            DB::table('school.handling_team_m')->where('school_id', $school)->where('handling_team_id', $team->handling_team_id)
                ->update([...$values, 'updated_at' => now()]);
            $public = $id;
        } else {
            $public = (string) Str::uuid();
            DB::table('school.handling_team_m')->insert(['school_id' => $school, 'public_id' => $public,
                'name' => $values['name'], 'independent' => $values['independent'], 'is_active' => true]);
        }
        $this->audit->record(AuditEvent::HandlingTeamChanged);

        return $this->team($public);
    }

    public function members(string $team): array
    {
        $owner = $this->team($team);

        return DB::table('school.handling_team_member_k as member')
            ->join('school.employee_m as employee', function ($join) {
                $join->on('employee.employee_id', '=', 'member.employee_id')->on('employee.school_id', '=', 'member.school_id');
            })->where('member.school_id', $this->school())->where('member.handling_team_id', $owner->handling_team_id)
            ->orderBy('member.handling_team_member_id')
            ->get(['member.public_id', 'employee.public_id as employee_public_id', 'employee.full_name', 'member.is_active'])->all();
    }

    public function saveMember(string $team, ?string $id, array $input): object
    {
        $school = $this->school();
        $owner = $this->team($team);
        $member = $id === null ? null : DB::table('school.handling_team_member_k')
            ->where('school_id', $school)->where('handling_team_id', $owner->handling_team_id)
            ->where('public_id', $id)->first();
        abort_if($id !== null && ! $member, 404);
        if ($member) {
            DB::table('school.handling_team_member_k')->where('school_id', $school)
                ->where('handling_team_member_id', $member->handling_team_member_id)
                ->update(['is_active' => $input['is_active'], 'updated_at' => now()]);
            $public = $id;
        } else {
            abort_unless($owner->is_active, 422);
            $employee = DB::table('school.employee_m')->where('school_id', $school)
                ->where('public_id', $input['employee'])->where('is_active', true)->first();
            if (! $employee) {
                throw ValidationException::withMessages(['employee' => 'Petugas aktif dalam sekolah tidak ditemukan.']);
            }
            abort_if(DB::table('school.handling_team_member_k')->where('school_id', $school)
                ->where('handling_team_id', $owner->handling_team_id)->where('employee_id', $employee->employee_id)->exists(), 422);
            $public = (string) Str::uuid();
            DB::table('school.handling_team_member_k')->insert(['school_id' => $school, 'public_id' => $public,
                'handling_team_id' => $owner->handling_team_id, 'employee_id' => $employee->employee_id]);
        }
        $this->audit->record(AuditEvent::HandlingTeamChanged);

        return DB::table('school.handling_team_member_k as member')
            ->join('school.employee_m as employee', 'employee.employee_id', '=', 'member.employee_id')
            ->where('member.school_id', $school)->where('employee.school_id', $school)->where('member.public_id', $public)
            ->first(['member.public_id', 'employee.public_id as employee_public_id', 'employee.full_name', 'member.is_active']);
    }

    public function rules(): array
    {
        return DB::table('reporting.report_routing_m as rule')
            ->join('school.handling_team_m as team', function ($join) {
                $join->on('team.handling_team_id', '=', 'rule.handling_team_id')->on('team.school_id', '=', 'rule.school_id');
            })
            ->leftJoin('master.report_category_m as category', function ($join) {
                $join->on('category.report_category_id', '=', 'rule.report_category_id')->on('category.school_id', '=', 'rule.school_id');
            })
            ->leftJoin('master.priority_m as priority', function ($join) {
                $join->on('priority.priority_id', '=', 'rule.priority_id')->on('priority.school_id', '=', 'rule.school_id');
            })
            ->where('rule.school_id', $this->school())->orderBy('rule.precedence')
            ->get(['rule.public_id', 'rule.trigger_code', 'rule.precedence', 'rule.is_active',
                'team.public_id as team_public_id', 'category.public_id as category_public_id', 'priority.public_id as priority_public_id'])->all();
    }

    public function rule(string $id): object
    {
        return DB::table('reporting.report_routing_m')->where('school_id', $this->school())->where('public_id', $id)->first()
            ?? abort(404);
    }

    public function saveRule(?string $id, array $input): object
    {
        $school = $this->school();
        $existing = $id === null ? null : $this->rule($id);
        $active = $input['is_active'] ?? $existing?->is_active ?? true;
        $teamId = $input['team'] ?? ($existing ? DB::table('school.handling_team_m')->where('school_id', $school)->where('handling_team_id', $existing->handling_team_id)->value('public_id') : null);
        $team = DB::table('school.handling_team_m')->where('school_id', $school)->where('public_id', $teamId)->first();
        if (! $team) {
            throw ValidationException::withMessages(['team' => 'Tim dalam sekolah tidak ditemukan.']);
        }
        $trigger = $input['trigger_code'] ?? $existing?->trigger_code;
        if ($active && ! $team->is_active) {
            throw ValidationException::withMessages(['team' => 'Tim tidak aktif.']);
        }
        if (str_contains($trigger, 'CONFLICT') && ! $team->independent) {
            throw ValidationException::withMessages(['team' => 'Jalur konflik memerlukan tim independen.']);
        }
        if ($active && ! $this->eligibleRecipient($team->handling_team_id, str_contains($trigger, 'CONFLICT'))) {
            throw ValidationException::withMessages(['team' => 'Tim belum memiliki petugas penerima yang berwenang.']);
        }
        $category = $this->reference('master.report_category_m', 'report_category_id', $input['category'] ?? null,
            $existing?->report_category_id, array_key_exists('category', $input));
        $priority = $this->reference('master.priority_m', 'priority_id', $input['priority'] ?? null,
            $existing?->priority_id, array_key_exists('priority', $input));
        $precedence = $input['precedence'] ?? $existing?->precedence;
        $duplicate = DB::table('reporting.report_routing_m')->where('school_id', $school)->where('precedence', $precedence)
            ->when($existing, fn ($query) => $query->where('report_routing_id', '!=', $existing->report_routing_id))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['precedence' => 'Urutan sudah dipakai.']);
        }
        $duplicate = DB::table('reporting.report_routing_m')->where('school_id', $school)
            ->where('trigger_code', $trigger)->where('report_category_id', $category)
            ->where('priority_id', $priority)->where('is_active', true)
            ->when($existing, fn ($query) => $query->where('report_routing_id', '!=', $existing->report_routing_id))->exists();
        if ($duplicate && $active) {
            throw ValidationException::withMessages(['trigger_code' => 'Aturan aktif yang sama sudah tersedia.']);
        }
        $values = ['handling_team_id' => $team->handling_team_id, 'report_category_id' => $category,
            'priority_id' => $priority, 'trigger_code' => $trigger, 'precedence' => $precedence,
            'is_active' => $active];
        if ($existing) {
            DB::table('reporting.report_routing_m')->where('school_id', $school)
                ->where('report_routing_id', $existing->report_routing_id)->update([...$values, 'updated_at' => now()]);
            $public = $id;
        } else {
            $public = (string) Str::uuid();
            DB::table('reporting.report_routing_m')->insert(['school_id' => $school, 'public_id' => $public, ...$values]);
        }
        $this->audit->record(AuditEvent::RoutingRuleChanged);

        return collect($this->rules())->firstWhere('public_id', $public) ?? abort(503);
    }

    private function reference(string $table, string $key, ?string $public, ?int $existing, bool $provided): ?int
    {
        if (! $provided) {
            return $existing;
        }
        if ($public === null) {
            return null;
        }
        $value = DB::table($table)->where('school_id', $this->school())->where('public_id', $public)
            ->where('is_active', true)->value($key);
        if ($value === null) {
            throw ValidationException::withMessages([$key => 'Referensi aktif dalam sekolah tidak ditemukan.']);
        }

        return (int) $value;
    }

    private function eligibleRecipient(int $team, bool $conflict): bool
    {
        return DB::table('school.handling_team_member_k as member')
            ->join('school.employee_m as employee', function ($join) {
                $join->on('employee.employee_id', '=', 'member.employee_id')->on('employee.school_id', '=', 'member.school_id');
            })->join('auth.user_m as account', function ($join) {
                $join->on('account.user_id', '=', 'employee.user_id')->on('account.school_id', '=', 'employee.school_id');
            })->join('auth.user_role_k as assignment', function ($join) {
                $join->on('assignment.user_id', '=', 'account.user_id')->on('assignment.school_id', '=', 'account.school_id');
            })->join('auth.role_m as role', function ($join) {
                $join->on('role.role_id', '=', 'assignment.role_id')->on('role.school_id', '=', 'assignment.school_id');
            })->join('auth.role_permission_k as grant', function ($join) {
                $join->on('grant.role_id', '=', 'role.role_id')->on('grant.school_id', '=', 'role.school_id');
            })->join('auth.permission_m as permission', function ($join) {
                $join->on('permission.permission_id', '=', 'grant.permission_id')->on('permission.school_id', '=', 'grant.school_id');
            })->where('member.school_id', $this->school())->where('member.handling_team_id', $team)
            ->where('member.is_active', true)->where('employee.is_active', true)
            ->where('account.is_active', true)->where('account.state', 'ACTIVE')
            ->where('assignment.is_active', true)->where('role.is_active', true)->where('role.code', 'CASE_OFFICER')
            ->where('grant.is_active', true)->where('permission.is_active', true)->where('permission.code', 'REVIEW_ASSIGNED')
            ->when($conflict, fn ($query) => $query->whereNotExists(function ($subquery) {
                $subquery->selectRaw('1')->from('school.handling_team_member_k as other_member')
                    ->join('school.handling_team_m as other_team', function ($join) {
                        $join->on('other_team.handling_team_id', '=', 'other_member.handling_team_id')
                            ->on('other_team.school_id', '=', 'other_member.school_id');
                    })->whereColumn('other_member.school_id', 'member.school_id')
                    ->whereColumn('other_member.employee_id', 'member.employee_id')
                    ->where('other_member.is_active', true)->where('other_team.is_active', true)
                    ->where('other_team.independent', false);
            }))->exists();
    }

    public function reportingActive(): bool
    {
        $value = DB::table('system.setting_m')->where('school_id', $this->school())
            ->where('key', 'reporting_active')->where('is_active', true)->value('value');

        return json_decode($value ?? 'false') === true;
    }

    public function disableReporting(): void
    {
        DB::table('system.setting_m')->where('school_id', $this->school())->where('key', 'reporting_active')
            ->update(['value' => DB::raw("'false'::jsonb"), 'updated_at' => now()]);
        $this->audit->record(AuditEvent::ReportingDisabled);
    }
}
