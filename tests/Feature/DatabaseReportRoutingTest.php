<?php

namespace Tests\Feature;

use App\Domains\Reporting\ReportAssignmentRow;
use App\Domains\Reporting\ReportRow;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\DevelopmentDatabaseTestCase;

final class DatabaseReportRoutingTest extends DevelopmentDatabaseTestCase
{
    private int $nextId;

    private array $teams = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withServerVariables(['REMOTE_ADDR' => '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254)]);
        $this->nextId = -random_int(100000000, 900000000);
        ReportRow::creating(function ($row) {
            $row->{$row->getKeyName()} = $this->id();
        });
        ReportAssignmentRow::creating(function (ReportAssignmentRow $row) {
            $row->report_assignment_id = $this->id();
        });
        config(['reporting.routing.enabled' => true]);
    }

    private function id(): int
    {
        return $this->nextId--;
    }

    private function fixture(bool $active = true): void
    {
        $this->db(function () use ($active) {
            $setting = DB::table('system.setting_m')->where('school_id', 1)->where('key', 'reporting_active');
            if ($setting->exists()) {
                $setting->update(['value' => json_encode($active), 'is_active' => true]);
            } else {
                DB::table('system.setting_m')->insert(['school_id' => 1, 'setting_id' => $this->id(),
                    'key' => 'reporting_active', 'value' => json_encode($active)]);
            }
            $role = DB::table('auth.role_m')->where('code', 'CASE_OFFICER')->value('role_id');
            $category = DB::table('master.report_category_m')->where('code', 'OTHER')->value('report_category_id');
            foreach (['NORMAL', 'URGENT', 'CONFLICT', 'URGENT_CONFLICT'] as $index => $trigger) {
                foreach (['primary', 'fallback'] as $kind) {
                    $user = $this->id();
                    $employee = $this->id();
                    $team = $this->id();
                    $this->teams[$trigger][$kind] = [$team, $employee];
                    DB::table('auth.user_m')->insert(['school_id' => 1, 'user_id' => $user,
                        'username' => 'routing'.abs($user), 'password_hash' => 'disabled', 'state' => 'ACTIVE']);
                    DB::table('auth.user_role_k')->insert(['school_id' => 1, 'user_role_id' => $this->id(),
                        'user_id' => $user, 'role_id' => $role]);
                    DB::table('school.employee_m')->insert(['school_id' => 1, 'employee_id' => $employee,
                        'user_id' => $user, 'staff_no' => 'RT'.abs($employee), 'full_name' => 'Petugas Sintetis']);
                    DB::table('school.handling_team_m')->insert(['school_id' => 1, 'handling_team_id' => $team,
                        'name' => 'Tim Sintetis', 'independent' => str_contains($trigger, 'CONFLICT')]);
                    DB::table('school.handling_team_member_k')->insert(['school_id' => 1,
                        'handling_team_member_id' => $this->id(), 'handling_team_id' => $team, 'employee_id' => $employee]);
                    DB::table('reporting.report_routing_m')->insert(['school_id' => 1, 'report_routing_id' => $this->id(),
                        'report_category_id' => $category, 'handling_team_id' => $team,
                        'trigger_code' => $trigger.($kind === 'fallback' ? '_FALLBACK' : ''),
                        'precedence' => $index * 2 + ($kind === 'fallback' ? 2 : 1)]);
                }
            }
        });
    }

    public function test_four_routes_create_real_assignment_and_private_receipt(): void
    {
        $this->fixture();
        foreach ([
            ['NORMAL', false, false], ['URGENT', true, false],
            ['CONFLICT', false, true], ['URGENT_CONFLICT', true, true],
        ] as [$trigger, $urgent, $conflict]) {
            $receipt = $this->postJson('/api/v1/anonymous/reports', [
                'category' => 'OTHER', 'reporter_type' => 'SELF', 'narrative' => 'Cerita sintetis',
                'urgent' => $urgent, 'conflict' => $conflict,
            ])->assertCreated()->json('data');
            $this->assertSame(['report_no', 'key'], array_keys($receipt));
            $this->db(function () use ($trigger, $receipt) {
                $report = DB::table('reporting.report_t')->where('report_no', $receipt['report_no'])->first();
                $this->assertSame('ANONYMOUS', $report->mode);
                $this->assertSame('Cerita sintetis', Crypt::decryptString(stream_get_contents($report->narrative_enc)));
                $assignment = DB::table('reporting.report_assignment_t')->where('report_id', $report->report_id)->first();
                $this->assertSame($this->teams[$trigger]['primary'][0], (int) $assignment->handling_team_id);
                $this->assertSame($this->teams[$trigger]['primary'][1], (int) $assignment->employee_id);
                $this->assertTrue(Hash::check($receipt['key'], DB::table('reporting.report_access_t')->where('report_id', $report->report_id)->value('key_hash')));
                $this->assertFalse(DB::table('reporting.report_identity_t')->where('report_id', $report->report_id)->exists());
                $this->assertTrue(DB::table('reporting.report_status_history_t')->where('report_id', $report->report_id)->exists());
            });
            $this->postJson('/api/v1/anonymous/track', $receipt)->assertOk()->assertJsonPath('data.status', 'SUBMITTED');
        }
    }

    public function test_inactive_primary_uses_eligible_fallback(): void
    {
        $this->fixture();
        $primary = $this->teams['NORMAL']['primary'];
        $this->db(function () use ($primary) {
            $user = DB::table('school.employee_m')->where('employee_id', $primary[1])->value('user_id');
            DB::table('auth.user_m')->where('user_id', $user)->update(['is_active' => false]);
        });
        $receipt = $this->postJson('/api/v1/anonymous/reports', [
            'category' => 'OTHER', 'reporter_type' => 'SELF', 'narrative' => 'Cerita sintetis',
        ])->assertCreated()->json('data');
        $this->db(function () use ($receipt) {
            $report = DB::table('reporting.report_t')->where('report_no', $receipt['report_no'])->value('report_id');
            $this->assertSame($this->teams['NORMAL']['fallback'][0],
                (int) DB::table('reporting.report_assignment_t')->where('report_id', $report)->value('handling_team_id'));
        });
    }

    public function test_unapproved_setting_rejects_without_report(): void
    {
        $this->fixture(false);
        $this->postJson('/api/v1/anonymous/reports', [
            'category' => 'OTHER', 'reporter_type' => 'SELF', 'narrative' => 'Cerita sintetis',
        ])->assertServiceUnavailable();
    }

    public function test_conflict_never_uses_normal_team_member_and_uses_independent_backup(): void
    {
        $this->fixture();
        $conflictTeam = $this->teams['CONFLICT']['primary'][0];
        $conflictEmployee = $this->teams['CONFLICT']['primary'][1];
        $normalEmployee = $this->teams['NORMAL']['primary'][1];
        $this->db(function () use ($conflictTeam, $conflictEmployee, $normalEmployee) {
            DB::table('school.handling_team_member_k')->insert(['school_id' => 1,
                'handling_team_member_id' => $this->id(), 'handling_team_id' => $conflictTeam,
                'employee_id' => $normalEmployee]);
            DB::table('school.handling_team_member_k')->where('handling_team_id', $conflictTeam)
                ->where('employee_id', $conflictEmployee)->update(['is_active' => false]);
        });
        $receipt = $this->postJson('/api/v1/anonymous/reports', [
            'category' => 'OTHER', 'reporter_type' => 'SELF',
            'narrative' => 'Cerita sintetis', 'conflict' => true,
        ])->assertCreated()->json('data');
        $this->db(function () use ($receipt, $normalEmployee) {
            $report = DB::table('reporting.report_t')->where('report_no', $receipt['report_no'])->value('report_id');
            $assignment = DB::table('reporting.report_assignment_t')->where('report_id', $report)->first();
            $this->assertSame($this->teams['CONFLICT']['fallback'][0], (int) $assignment->handling_team_id);
            $this->assertNotSame($normalEmployee, (int) $assignment->employee_id);
        });
    }

    public function test_failed_assignment_rolls_back_anonymous_report(): void
    {
        $this->fixture();
        $reportId = null;
        ReportRow::created(static function ($row) use (&$reportId) {
            if ($row->getTable() === 'reporting.report_t') {
                $reportId = $row->getKey();
            }
        });
        ReportAssignmentRow::saving(static function () {
            throw new \RuntimeException('Simulasi kegagalan penugasan');
        });
        $this->postJson('/api/v1/anonymous/reports', [
            'category' => 'OTHER', 'reporter_type' => 'SELF', 'narrative' => 'Cerita sintetis',
        ])->assertInternalServerError();
        $this->assertNotNull($reportId);
        $this->db(function () use ($reportId) {
            $this->assertFalse(DB::table('reporting.report_t')->where('report_id', $reportId)->exists());
            $this->assertFalse(DB::table('reporting.report_access_t')->where('report_id', $reportId)->exists());
            $this->assertFalse(DB::table('reporting.report_status_history_t')->where('report_id', $reportId)->exists());
        });
    }

    public function test_missing_backup_rejects_before_creating_report(): void
    {
        $this->fixture();
        $backup = $this->teams['URGENT']['fallback'][0];
        $this->db(fn () => DB::table('school.handling_team_m')->where('handling_team_id', $backup)
            ->update(['is_active' => false]));
        $created = false;
        ReportRow::created(static function ($row) use (&$created) {
            if ($row->getTable() === 'reporting.report_t') {
                $created = true;
            }
        });
        $this->postJson('/api/v1/anonymous/reports', [
            'category' => 'OTHER', 'reporter_type' => 'SELF',
            'narrative' => 'Cerita sintetis', 'urgent' => true,
        ])->assertServiceUnavailable();
        $this->assertFalse($created);
    }
}
