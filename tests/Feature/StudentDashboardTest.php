<?php

namespace Tests\Feature;

use App\Domains\Identity\WebSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\DevelopmentDatabaseTestCase;

final class StudentDashboardTest extends DevelopmentDatabaseTestCase
{
    private const PATH = '/api/v1/dashboards/student';

    private function student(string $name, string $role = 'STUDENT'): array
    {
        $user = -random_int(1000000, 999999999);
        $student = $user - 1000000000;
        $profile = ['public_id' => (string) Str::uuid(), 'full_name' => $name];
        $this->db(function () use ($user, $student, $role, $profile) {
            DB::table('auth.user_m')->insert(['school_id' => 1, 'user_id' => $user, 'username' => 'uji'.abs($user), 'password_hash' => 'disabled', 'state' => 'ACTIVE']);
            DB::table('auth.user_role_k')->insert(['school_id' => 1, 'user_role_id' => $user, 'user_id' => $user,
                'role_id' => DB::table('auth.role_m')->where('code', $role)->where('is_active', true)->value('role_id')]);
            DB::table('school.student_m')->insert($profile + ['school_id' => 1, 'student_id' => $student, 'user_id' => $user, 'nis' => '00'.abs($student)]);
        });

        return [$user, $student, $profile];
    }

    private function dashboard(int $user, string $query = ''): TestResponse
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $guard = WebSession::guard();
        $this->withSession([$guard->getName() => $user, 'password_hash_web' => $guard->hashPasswordForCookie('disabled')]);
        session()->save();

        return $this->withCookie('nara_session', session()->getId())->withHeader('Origin', 'http://localhost:3000')->get(self::PATH.$query);
    }

    private function activity(int $a, int $b): void
    {
        $this->db(function () use ($a, $b) {
            foreach (['reporting.report_t', 'reporting.report_identity_t', 'reporting.report_access_t', 'counseling.story_t'] as $table) {
                $this->assertTrue(DB::scalar('select row_security_active(?::regclass)', [$table]));
            }
            $topic = DB::table('master.counseling_topic_m')->value('counseling_topic_id');
            $id = -random_int(1000000, 900000000);
            foreach ([[$a, true, 'REQUESTED'], [$a, true, 'CLOSED'], [$a, false, 'REQUESTED'], [$b, true, 'REQUESTED'], [$b, true, 'REQUESTED']] as [$student,$active,$state]) {
                $id--;
                $owner = ['school_id' => 1, 'student_id' => $student, 'counseling_topic_id' => $topic, 'is_active' => $active];
                DB::table('counseling.consultation_t')->insert($owner + ['consultation_id' => $id, 'requested_at' => now(), 'state' => $state]);
                if ($state === 'REQUESTED') {
                    DB::table('counseling.story_t')->insert($owner + ['story_id' => $id, 'body_enc' => encrypt('Cerita sintetis')]);
                }
            }
            $refs = [];
            foreach (['report_category', 'report_status', 'reporter_type'] as $key) {
                $refs[$key.'_id'] = DB::table('master.'.$key.'_m')->value($key.'_id');
            }
            foreach ([[$a, true, true], [$a, false, true], [$b, true, false], [null, true, true]] as [$student,$active,$linked]) {
                $id--;
                $key = ['school_id' => 1, 'report_id' => $id];
                DB::table('reporting.report_t')->insert($key + $refs + ['report_no' => (string) Str::uuid(), 'mode' => $student === null ? 'ANONYMOUS' : 'CONFIDENTIAL', 'narrative_enc' => encrypt('Laporan sintetis'), 'is_active' => $active]);
                if ($student === null) {
                    DB::table('reporting.report_access_t')->insert($key + ['report_access_id' => $id, 'key_hash' => hash('sha256', random_bytes(32))]);
                } else {
                    DB::table('reporting.report_identity_t')->insert($key + ['report_identity_id' => $id, 'student_id' => $student, 'is_active' => $linked]);
                }
            }
        });
    }

    public function test_only_session_student_counts_and_public_profile_are_returned(): void
    {
        [$first,$a,$profileA] = $this->student('Siswa Uji A');
        [$second,$b,$profileB] = $this->student('Siswa Uji B');
        $this->activity($a, $b);
        $this->dashboard($first, "?student_id=$b&user_id=$second&school_id={$this->otherSchool}")
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['data' => ['profile' => $profileA, 'stories' => 1, 'confidential_reports' => 1, 'pending_consultations' => 1]]);
        $this->dashboard($second)->assertOk()->assertExactJson(['data' => ['profile' => $profileB, 'stories' => 2, 'confidential_reports' => 0, 'pending_consultations' => 2]]);
    }

    public function test_empty_profile_activity_and_inactive_profile(): void
    {
        [$user,$student,$profile] = $this->student('Siswa Uji');
        $this->dashboard($user)->assertOk()->assertExactJson(['data' => ['profile' => $profile, 'stories' => 0, 'confidential_reports' => 0, 'pending_consultations' => 0]]);
        $this->db(fn () => DB::table('school.student_m')->where('student_id', $student)->update(['is_active' => false]));
        $this->dashboard($user)->assertForbidden()->assertJsonStructure(['message', 'errors', 'request_id']);
    }

    public function test_guest_wrong_role_and_foreign_session_denied(): void
    {
        $this->get(self::PATH)->assertUnauthorized();
        [$admin] = $this->student('Uji Admin', 'SCHOOL_ADMIN');
        $this->dashboard($admin)->assertForbidden();
        [$user] = $this->student('Siswa Uji');
        config(['nara.schools' => ['127.0.0.1' => $this->otherSchool]]);
        $this->dashboard($user)->assertUnauthorized();
    }
}
