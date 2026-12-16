<?php

namespace Tests\Feature;

use App\Domains\Audit\AuditRow;
use App\Domains\Identity\WebSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\DevelopmentDatabaseTestCase;

final class RoutingAdministrationTest extends DevelopmentDatabaseTestCase
{
    private int $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = -random_int(100000000, 800000000);
        $this->db(function () {
            DB::table('auth.user_m')->insert(['user_id' => $this->actor, 'school_id' => 1,
                'username' => 'routing-admin-'.Str::lower(Str::random(12)), 'state' => 'ACTIVE', 'password_hash' => 'disabled']);
            $role = DB::table('auth.role_m')->where('school_id', 1)->where('code', 'SUPER_ADMIN')->value('role_id');
            DB::table('auth.user_role_k')->insert(['school_id' => 1, 'user_role_id' => $this->actor,
                'user_id' => $this->actor, 'role_id' => $role]);
        });
    }

    private function authenticateAdmin(): void
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $guard = WebSession::guard();
        $this->withSession(['password_hash_web' => $guard->hashPasswordForCookie('disabled'), $guard->getName() => $this->actor]);
        session()->save();
        $this->withCredentials()->withCookie('nara_session', session()->getId())->withHeader('Origin', 'http://localhost:3000');
    }

    public function test_public_readiness_and_guest_admin_denial(): void
    {
        $this->getJson('/api/v1/reporting/readiness')->assertOk()
            ->assertJsonPath('data.reporting_available', false);
        $this->getJson('/api/v1/teams')->assertUnauthorized();
        $this->withHeader('Origin', 'http://localhost:3000')->postJson('/api/v1/routing-rules', [])->assertUnauthorized();
    }

    public function test_school_admin_without_configuration_permission_is_forbidden(): void
    {
        $this->db(function () {
            $role = DB::table('auth.role_m')->where('school_id', 1)->where('code', 'SCHOOL_ADMIN')->value('role_id');
            DB::table('auth.user_role_k')->where('school_id', 1)->where('user_id', $this->actor)
                ->update(['role_id' => $role]);
        });
        $this->authenticateAdmin();
        $this->getJson('/api/v1/teams')->assertForbidden();
        $this->postJson('/api/v1/teams', ['name' => 'Ditolak', 'independent' => false])->assertForbidden();
    }

    public function test_admin_can_manage_team_but_cannot_route_conflict_to_nonindependent_team(): void
    {
        $this->authenticateAdmin();
        $team = $this->postJson('/api/v1/teams', ['name' => 'Tim sintetis', 'independent' => false])
            ->assertCreated()->json('data.public_id');
        $this->getJson('/api/v1/teams/'.$team)->assertOk()->assertJsonPath('data.name', 'Tim sintetis');
        $this->postJson('/api/v1/routing-rules', [
            'team' => $team, 'trigger_code' => 'CONFLICT_FALLBACK', 'precedence' => 1000000,
        ])->assertUnprocessable();
        $this->patchJson('/api/v1/teams/'.$team, ['is_active' => false])->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->db(fn () => $this->assertFalse(DB::table('reporting.report_routing_m')
            ->where('school_id', 1)->where('precedence', 1000000)->exists()));
    }

    public function test_cross_tenant_employee_and_activation_are_rejected(): void
    {
        $foreign = (string) Str::uuid();
        $this->db(function () use ($foreign) {
            $user = -random_int(100000000, 800000000);
            DB::table('auth.user_m')->insert(['user_id' => $user, 'school_id' => $this->otherSchool,
                'username' => 'foreign-'.Str::lower(Str::random(12)), 'state' => 'ACTIVE', 'password_hash' => 'disabled']);
            DB::table('school.employee_m')->insert([
                'employee_id' => $user, 'school_id' => $this->otherSchool, 'public_id' => $foreign,
                'user_id' => $user, 'staff_no' => 'SYN-'.Str::random(12), 'full_name' => 'Petugas sintetis',
            ]);
        }, $this->otherSchool);
        $this->authenticateAdmin();
        $team = $this->postJson('/api/v1/teams', ['name' => 'Tim lain', 'independent' => true])
            ->assertCreated()->json('data.public_id');
        $this->postJson('/api/v1/teams/'.$team.'/members', ['employee' => $foreign])->assertUnprocessable();
        $this->patchJson('/api/v1/settings', ['reporting_active' => true])->assertUnprocessable();
        $this->getJson('/api/v1/reporting/readiness/detail')->assertOk()
            ->assertJsonPath('data.operational_approval', false);
    }

    public function test_eligible_member_and_rule_lifecycle_is_audited(): void
    {
        $employee = (string) Str::uuid();
        $this->db(function () use ($employee) {
            $id = -random_int(100000000, 800000000);
            DB::table('auth.user_m')->insert(['user_id' => $id, 'school_id' => 1,
                'username' => 'officer'.abs($id), 'state' => 'ACTIVE', 'password_hash' => 'disabled']);
            $role = DB::table('auth.role_m')->where('school_id', 1)->where('code', 'CASE_OFFICER')->value('role_id');
            DB::table('auth.user_role_k')->insert(['school_id' => 1, 'user_role_id' => $id,
                'user_id' => $id, 'role_id' => $role]);
            DB::table('school.employee_m')->insert(['school_id' => 1, 'employee_id' => $id,
                'user_id' => $id, 'public_id' => $employee, 'staff_no' => 'SYN'.abs($id), 'full_name' => 'Petugas sintetis']);
        });
        $this->authenticateAdmin();
        $events = [];
        AuditRow::creating(static function ($row) use (&$events): void {
            $events[] = $row->event_code;
        });
        $team = $this->postJson('/api/v1/teams', ['name' => 'Cadangan sintetis', 'independent' => true])
            ->assertCreated()->json('data.public_id');
        $member = $this->postJson('/api/v1/teams/'.$team.'/members', ['employee' => $employee])
            ->assertCreated()->json('data.public_id');
        $this->getJson('/api/v1/teams/'.$team.'/members')->assertOk()
            ->assertJsonFragment(['public_id' => $member]);
        $rule = $this->postJson('/api/v1/routing-rules', [
            'team' => $team, 'trigger_code' => 'CONFLICT_FALLBACK', 'precedence' => 1000001,
        ])->assertCreated()->json('data.public_id');
        $this->getJson('/api/v1/routing-rules/'.$rule)->assertOk()
            ->assertJsonPath('data.team_public_id', $team);
        $this->patchJson('/api/v1/routing-rules/'.$rule, ['is_active' => false])->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->patchJson('/api/v1/teams/'.$team.'/members/'.$member, ['is_active' => false])->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->assertGreaterThanOrEqual(5, count($events));
        $this->assertContains('ROUTING_RULE_CHANGED', $events);
    }

    public function test_reporting_can_be_disabled_but_not_activated(): void
    {
        $this->db(function () {
            $setting = DB::table('system.setting_m')->where('school_id', 1)->where('key', 'reporting_active');
            if ($setting->exists()) {
                $setting->update(['value' => json_encode(true), 'is_active' => true]);
            } else {
                DB::table('system.setting_m')->insert(['school_id' => 1,
                    'setting_id' => -random_int(100000000, 800000000),
                    'key' => 'reporting_active', 'value' => json_encode(true)]);
            }
        });
        $this->authenticateAdmin();
        $this->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.reporting_active', true);
        $this->patchJson('/api/v1/settings', ['reporting_active' => true])->assertUnprocessable();
        $this->patchJson('/api/v1/settings', ['reporting_active' => false])->assertOk()
            ->assertJsonPath('data.reporting_active', false);
        $this->getJson('/api/v1/settings')->assertJsonPath('data.reporting_active', false);
    }
}
