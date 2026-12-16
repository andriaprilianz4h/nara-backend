<?php

namespace App\Domains\Reporting;

use App\Domains\Tenancy\SchoolContext;
use Illuminate\Support\Facades\DB;

final class DatabaseReportRouting implements ReportRouting
{
    public function __construct(private SchoolContext $context) {}

    public function readiness(int $school): array
    {
        $this->assertContext($school);
        $categories = DB::table('master.report_category_m')->where('school_id', $school)
            ->where('is_active', true)->pluck('report_category_id');
        $priorities = DB::table('master.priority_m')->where('school_id', $school)
            ->where('is_active', true)->whereIn('code', ['MEDIUM', 'HIGH'])->pluck('priority_id', 'code');
        $references = $categories->isNotEmpty() && $priorities->has('MEDIUM') && $priorities->has('HIGH')
            && DB::table('master.reporter_type_m')->where('school_id', $school)->where('is_active', true)->exists()
            && DB::table('master.incident_location_m')->where('school_id', $school)->where('is_active', true)->exists()
            && DB::table('master.report_status_m')->where('school_id', $school)
                ->where('code', 'SUBMITTED')->where('is_active', true)->exists();
        $routes = [];
        foreach (['NORMAL' => [false, false], 'URGENT' => [true, false],
            'CONFLICT' => [false, true], 'URGENT_CONFLICT' => [true, true]] as $trigger => [$urgent, $conflict]) {
            $primary = $references;
            $fallback = $references;
            if (! $references) {
                $routes[strtolower($trigger)] = ['primary' => false, 'fallback' => false];

                continue;
            }
            foreach ($categories as $category) {
                $priority = $priorities[$urgent ? 'HIGH' : 'MEDIUM'] ?? null;
                $primary = $primary && $this->candidate($school, $category, $priority, $trigger, $conflict) !== null;
                $fallback = $fallback && $this->candidate($school, $category, $priority, $trigger.'_FALLBACK', $conflict) !== null;
            }
            $routes[strtolower($trigger)] = ['primary' => $primary, 'fallback' => $fallback];
        }

        return ['references' => $references, 'routes' => $routes,
            'routing_ready' => $references && collect($routes)->every(fn ($route) => $route['primary'] && $route['fallback'])];
    }

    public function requireReady(int $school, int $category, bool $urgent, bool $conflict): void
    {
        $this->assertContext($school);
        $enabled = DB::table('system.setting_m')
            ->where('school_id', $school)->where('key', 'reporting_active')
            ->where('is_active', true)->value('value');
        abort_unless(json_decode($enabled ?? 'false') === true, 503);
        $priority = DB::table('master.priority_m')->where('school_id', $school)
            ->where('code', $urgent ? 'HIGH' : 'MEDIUM')->where('is_active', true)->value('priority_id');
        abort_unless($priority !== null, 503);
        $trigger = $this->trigger($urgent, $conflict);
        abort_unless($this->candidate($school, $category, $priority, $trigger.'_FALLBACK', $conflict), 503);
    }

    public function assign(int $school, int $report): void
    {
        $this->assertContext($school);
        $row = DB::table('reporting.report_t')->where('school_id', $school)
            ->where('report_id', $report)->where('is_active', true)
            ->first(['report_category_id', 'priority_id', 'urgent', 'conflict']);
        abort_unless($row && $row->priority_id !== null, 503);
        $this->requireReady($school, $row->report_category_id, $row->urgent, $row->conflict);
        $trigger = $this->trigger($row->urgent, $row->conflict);
        $selected = $this->candidate($school, $row->report_category_id, $row->priority_id, $trigger, $row->conflict)
            ?? $this->candidate($school, $row->report_category_id, $row->priority_id, $trigger.'_FALLBACK', $row->conflict);
        abort_unless($selected, 503);
        $assignment = new ReportAssignmentRow;
        $assignment->forceFill([
            'school_id' => $school,
            'report_id' => $report,
            'handling_team_id' => $selected->handling_team_id,
            'employee_id' => $selected->employee_id,
            'report_routing_id' => $selected->report_routing_id,
        ]);
        abort_unless($assignment->save(), 503);
    }

    private function candidate(int $school, int $category, int $priority, string $trigger, bool $conflict): ?object
    {
        $rules = DB::table('reporting.report_routing_m as rule')
            ->join('school.handling_team_m as team', function ($join) {
                $join->on('team.handling_team_id', '=', 'rule.handling_team_id')
                    ->on('team.school_id', '=', 'rule.school_id');
            })
            ->where('rule.school_id', $school)->where('rule.trigger_code', $trigger)
            ->where('rule.is_active', true)->where('team.is_active', true)
            ->where('team.independent', $conflict)
            ->where(fn ($query) => $query->whereNull('rule.report_category_id')->orWhere('rule.report_category_id', $category))
            ->where(fn ($query) => $query->whereNull('rule.priority_id')->orWhere('rule.priority_id', $priority))
            ->orderBy('rule.precedence')->orderBy('rule.report_routing_id')
            ->get(['rule.report_routing_id', 'rule.handling_team_id']);

        foreach ($rules as $rule) {
            $member = DB::table('school.handling_team_member_k as member')
                ->join('school.employee_m as employee', function ($join) {
                    $join->on('employee.employee_id', '=', 'member.employee_id')
                        ->on('employee.school_id', '=', 'member.school_id');
                })
                ->join('auth.user_m as account', function ($join) {
                    $join->on('account.user_id', '=', 'employee.user_id')
                        ->on('account.school_id', '=', 'employee.school_id');
                })
                ->join('auth.user_role_k as assignment', function ($join) {
                    $join->on('assignment.user_id', '=', 'account.user_id')
                        ->on('assignment.school_id', '=', 'account.school_id');
                })
                ->join('auth.role_m as role', function ($join) {
                    $join->on('role.role_id', '=', 'assignment.role_id')
                        ->on('role.school_id', '=', 'assignment.school_id');
                })
                ->join('auth.role_permission_k as grant', function ($join) {
                    $join->on('grant.role_id', '=', 'role.role_id')
                        ->on('grant.school_id', '=', 'role.school_id');
                })
                ->join('auth.permission_m as permission', function ($join) {
                    $join->on('permission.permission_id', '=', 'grant.permission_id')
                        ->on('permission.school_id', '=', 'grant.school_id');
                })
                ->where('member.school_id', $school)->where('member.handling_team_id', $rule->handling_team_id)
                ->where('member.is_active', true)->where('employee.is_active', true)
                ->where('account.is_active', true)->where('account.state', 'ACTIVE')
                ->where('assignment.is_active', true)->where('role.is_active', true)
                ->where('role.code', 'CASE_OFFICER')
                ->where('grant.is_active', true)->where('permission.is_active', true)
                ->where('permission.code', 'REVIEW_ASSIGNED')
                ->when($conflict, fn ($query) => $query->whereNotExists(function ($subquery) {
                    $subquery->selectRaw('1')
                        ->from('school.handling_team_member_k as other_member')
                        ->join('school.handling_team_m as other_team', function ($join) {
                            $join->on('other_team.handling_team_id', '=', 'other_member.handling_team_id')
                                ->on('other_team.school_id', '=', 'other_member.school_id');
                        })
                        ->whereColumn('other_member.school_id', 'member.school_id')
                        ->whereColumn('other_member.employee_id', 'member.employee_id')
                        ->where('other_member.is_active', true)
                        ->where('other_team.is_active', true)
                        ->where('other_team.independent', false);
                }))
                ->orderBy('member.handling_team_member_id')
                ->value('member.employee_id');
            if ($member !== null) {
                return (object) [
                    'report_routing_id' => $rule->report_routing_id,
                    'handling_team_id' => $rule->handling_team_id,
                    'employee_id' => $member,
                ];
            }
        }

        return null;
    }

    private function trigger(bool $urgent, bool $conflict): string
    {
        return match (true) {
            $urgent && $conflict => 'URGENT_CONFLICT',
            $conflict => 'CONFLICT',
            $urgent => 'URGENT',
            default => 'NORMAL',
        };
    }

    private function assertContext(int $school): void
    {
        abort_unless($school === $this->context->school()->getKey() && DB::transactionLevel() > 0, 503);
    }
}
