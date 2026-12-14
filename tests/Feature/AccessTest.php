<?php

namespace Tests\Feature;

use App\Domains\Access\RoleAssignment;
use App\Domains\Access\RoleChanges;
use App\Domains\Access\RoleHistory;
use App\Domains\Identity\WebSession;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\DevelopmentDatabaseTestCase;

final class AccessTest extends DevelopmentDatabaseTestCase
{
    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->id = -random_int(100000000, 800000000);
        $this->db(function () {
            foreach ([$this->id, $this->id - 1] as $id) {
                DB::table('auth.user_m')->insert(['user_id' => $id, 'school_id' => 1, 'username' => 'test-'.Str::lower(Str::random(18)), 'state' => 'ACTIVE', 'password_hash' => 'disabled']);
            }
        });
    }

    private function assign(string $code, int $offset = 0): void
    {
        $this->db(function () use ($code, $offset) {
            $role = DB::table('auth.role_m')->where('code', $code)->value('role_id');
            DB::table('auth.user_role_k')->insert(['school_id' => 1, 'user_role_id' => $this->id - $offset, 'user_id' => $this->id, 'role_id' => $role]);
        });
    }

    private function fetch(string $path): TestResponse
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $guard = WebSession::guard();
        $this->withSession(['password_hash_web' => $guard->hashPasswordForCookie('disabled'), $guard->getName() => $this->id]);
        session()->save();

        return $this->withCookie('nara_session', session()->getId())->withHeader('Origin', 'http://127.0.0.1:3000')->get('/api/v1/me/'.$path.'?school_id='.$this->otherSchool);
    }

    public static function roles(): array
    {
        return [
            'SUPER_ADMIN' => ['SUPER_ADMIN', 'CONFIG', [], ['MANAGE_CONFIG']],
            'SCHOOL_ADMIN' => ['SCHOOL_ADMIN', 'ADMIN', ['SCHOOL', 'YEAR', 'CLASS', 'STUDENTS', 'STAFF'], ['MANAGE_ROSTER']],
            'PRINCIPAL' => ['PRINCIPAL', 'STATS', [], ['READ_AGGREGATE']],
            'COUNSELOR' => ['COUNSELOR', 'WORK', ['CASES', 'COUNSEL', 'STORIES'], ['COUNSEL_ASSIGNED', 'REVIEW_ASSIGNED']],
            'HOMEROOM_TEACHER' => ['HOMEROOM_TEACHER', 'WORK', ['CASES'], ['REVIEW_ASSIGNED']],
            'CASE_OFFICER' => ['CASE_OFFICER', 'WORK', ['CASES'], ['REVIEW_ASSIGNED']],
            'STUDENT' => ['STUDENT', 'SELF', ['REPORT', 'STORY', 'BOOK'], ['READ_OWN', 'SUBMIT_OWN']],
        ];
    }

    #[DataProvider('roles')]
    public function test_role(string $role, string $root, array $children, array $permissions): void
    {
        $this->assign($role);
        $response = $this->fetch('navigation')->assertOk();
        $tree = $response->json('data');
        $this->assertSame(['HOME', $root, 'ACCOUNT'], array_column($tree, 'code'));
        $this->assertSame($children, array_column($tree[1]['children'], 'code'));
        foreach (array_merge($tree, $tree[1]['children']) as $item) {
            $this->assertEqualsCanonicalizing(['public_id', 'code', 'label', 'icon', 'route_name', 'sort_order', 'children'], array_keys($item));
            $this->assertTrue(Str::isUuid($item['public_id']));
        }
        $codes = $this->fetch('permissions')->assertOk();
        $codes->assertExactJson(['data' => [...$permissions, 'account.self', 'dashboard.view']]);
        foreach ([$response, $codes] as $res) {
            $this->assertTrue($res->headers->hasCacheControlDirective('private'));
            $this->assertTrue($res->headers->hasCacheControlDirective('no-store'));
        }
        $this->db(function () use ($role) {
            $actor = User::findOrFail($this->id);
            $target = User::findOrFail($this->id - 1);
            $this->assertTrue($actor->can('dashboard.view', $actor));
            $this->assertFalse($actor->can('account.self', $target));
            $this->assertSame($role === 'PRINCIPAL', $actor->can('READ_AGGREGATE'));
            foreach (['reports.view', 'cases.view', 'stories.view', 'consultations.view'] as $ability) {
                $this->assertFalse($actor->can($ability, (string) Str::uuid()));
            }
        });
    }

    public function test_guest_and_forbidden(): void
    {
        foreach (['navigation', 'permissions'] as $path) {
            $this->get('/api/v1/me/'.$path)->assertUnauthorized()->assertHeader('Cache-Control', 'no-store, private');
        }
        $code = 'SYNTHETIC_'.Str::random(12);
        $this->db(fn () => DB::table('auth.role_m')->insert(['role_id' => $this->id, 'school_id' => 1, 'code' => $code, 'label' => 'Uji']));
        $this->assign($code);
        foreach (['navigation', 'permissions'] as $path) {
            $this->fetch($path)->assertForbidden()->assertJsonStructure(['message', 'errors', 'request_id']);
        }
    }

    public function test_empty_navigation_and_revoked_permission(): void
    {
        $code = 'SYNTHETIC_'.Str::random(12);
        $this->db(function () use ($code) {
            DB::table('auth.role_m')->insert(['role_id' => $this->id, 'school_id' => 1, 'code' => $code, 'label' => 'Uji']);
            $permission = DB::table('auth.permission_m')->where('code', 'account.self')->value('permission_id');
            DB::table('auth.role_permission_k')->insert(['role_permission_id' => $this->id, 'role_id' => $this->id, 'permission_id' => $permission, 'school_id' => 1]);
        });
        $this->assign($code);
        $this->fetch('permissions')->assertExactJson(['data' => ['account.self']]);
        $this->fetch('navigation')->assertOk()->assertExactJson(['data' => []]);
        $this->db(fn () => DB::table('auth.role_permission_k')->where('role_id', $this->id)->update(['is_active' => false]));
        $this->fetch('navigation')->assertForbidden();
        $this->fetch('permissions')->assertForbidden();
    }

    public function test_multi_role_revocation_and_other_school(): void
    {
        $this->assign('STUDENT');
        $this->assign('SCHOOL_ADMIN', 1);
        $this->assertSame(['HOME', 'ADMIN', 'SELF', 'ACCOUNT'], array_column($this->fetch('navigation')->assertOk()->json('data'), 'code'));
        $this->db(fn () => DB::table('auth.user_role_k')->where('user_id', $this->id)->where('user_role_id', $this->id)->update(['is_active' => false]));
        $this->assertSame(['HOME', 'ADMIN', 'ACCOUNT'], array_column($this->fetch('navigation')->assertOk()->json('data'), 'code'));
        $this->fetch('permissions')->assertJsonMissing(['READ_OWN'])->assertExactJson(['data' => ['MANAGE_ROSTER', 'account.self', 'dashboard.view']]);
        config(['nara.schools' => ['127.0.0.1' => $this->otherSchool]]);
        $this->fetch('permissions')->assertUnauthorized();
        $this->fetch('navigation')->assertUnauthorized();
    }

    public function test_delegation_blocked_and_history_is_atomic(): void
    {
        $this->assign('SCHOOL_ADMIN');
        $this->db(function () {
            $actor = User::findOrFail($this->id);
            $target = User::findOrFail($this->id - 1);
            WebSession::guard()->setUser($actor);
            $changes = app(RoleChanges::class);
            try {
                $changes->change($target->public_id, 'STUDENT', true);
                $this->fail();
            } catch (AuthorizationException) {
                $this->assertFalse($actor->can('roles.delegate', $target));
            }
            // Persetujuan simulasi hanya dalam test ini.
            Gate::define('roles.delegate', fn () => true);
            try {
                $changes->change($actor->public_id, 'STUDENT', true);
                $this->fail();
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
            RoleAssignment::creating(function ($row) {
                $row->user_role_id = $this->id - 2;
            });
            RoleHistory::creating(function ($row) {
                $row->user_role_history_id = $this->id - 3;
            });
            try {
                DB::transaction(function () use ($changes, $target) {
                    $changes->change($target->public_id, 'STUDENT', true);
                    $this->assertTrue(RoleHistory::where('actor_id', $this->id)->where('user_id', $target->getKey())->where('action', 'GRANT')->exists());
                    $this->assertTrue(RoleAssignment::where('user_id', $target->getKey())->exists());
                    throw new \RuntimeException('batalkan');
                });
            } catch (\RuntimeException $e) {
                $this->assertSame('batalkan', $e->getMessage());
            }
            RoleHistory::creating(static function () {
                throw new \RuntimeException('audit gagal');
            });
            try {
                $changes->change($target->public_id, 'STUDENT', true);
                $this->fail();
            } catch (\RuntimeException $e) {
                $this->assertSame('audit gagal', $e->getMessage());
            }
            $this->assertFalse(RoleHistory::where('user_id', $target->getKey())->exists());
            $this->assertFalse(RoleAssignment::where('user_id', $target->getKey())->exists());
        });
    }

    public function test_object_gates_require_ownership_or_current_assignment(): void
    {
        $this->assign('COUNSELOR');
        $this->db(function () {
            $staff = User::findOrFail($this->id);
            $student = User::findOrFail($this->id - 1);
            $role = DB::table('auth.role_m')->where('code', 'STUDENT')->value('role_id');
            DB::table('auth.user_role_k')->insert(['user_role_id' => $this->id - 1, 'school_id' => 1, 'user_id' => $student->getKey(), 'role_id' => $role]);
            $common = ['school_id' => 1, 'full_name' => 'Profil sintetis'];
            DB::table('school.employee_m')->insert($common + ['employee_id' => $this->id, 'user_id' => $staff->getKey(), 'staff_no' => Str::random(20)]);
            DB::table('school.student_m')->insert($common + ['student_id' => $this->id, 'user_id' => $student->getKey(), 'nis' => Str::random(20)]);
            $uuid = (string) Str::uuid();
            DB::table('counseling.consultation_t')->insert(['consultation_id' => $this->id, 'public_id' => $uuid, 'school_id' => 1, 'student_id' => $this->id, 'requested_at' => now(), 'counseling_topic_id' => DB::table('master.counseling_topic_m')->value('counseling_topic_id')]);
            $this->assertTrue($student->can('consultations.view', $uuid));
            $this->assertFalse($staff->can('consultations.view', $uuid));
            DB::table('counseling.consultation_t')->where('consultation_id', $this->id)->update(['employee_id' => $this->id]);
            $this->assertTrue($staff->can('consultations.view', $uuid));
            $case = (string) Str::uuid();
            DB::table('case_management.case_t')->insert(['case_id' => $this->id, 'public_id' => $case, 'school_id' => 1, 'case_no' => Str::random(20), 'summary_enc' => encrypt('Uji sintetis'), 'priority_id' => DB::table('master.priority_m')->value('priority_id'), 'case_status_id' => DB::table('master.case_status_m')->value('case_status_id')]);
            $this->assertFalse($staff->can('cases.view', $case));
            DB::table('case_management.case_officer_k')->insert(['case_officer_id' => $this->id, 'school_id' => 1, 'employee_id' => $this->id, 'case_id' => $this->id]);
            $this->assertTrue($staff->can('cases.view', $case));
            $this->assertFalse($student->can('cases.view', $case));
            DB::table('case_management.case_officer_k')->where('case_officer_id', $this->id)->update(['ended_at' => now()]);
            $this->assertFalse($staff->can('cases.view', $case));
        });
    }
}
