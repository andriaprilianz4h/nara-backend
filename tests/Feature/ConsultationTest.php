<?php

namespace Tests\Feature;

use App\Domains\Identity\WebSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\DevelopmentDatabaseTestCase;

final class ConsultationTest extends DevelopmentDatabaseTestCase
{
    private function student(): array
    {
        $user = -random_int(1000000, 999999999);
        $student = $user - 1000000000;
        $this->db(function () use ($user, $student) {
            DB::table('auth.user_m')->insert(['school_id' => 1, 'user_id' => $user, 'username' => 'consult'.abs($user), 'password_hash' => 'disabled', 'state' => 'ACTIVE']);
            DB::table('auth.user_role_k')->insert(['school_id' => 1, 'user_role_id' => $user, 'user_id' => $user,
                'role_id' => DB::table('auth.role_m')->where('code', 'STUDENT')->value('role_id')]);
            DB::table('school.student_m')->insert(['school_id' => 1, 'student_id' => $student, 'user_id' => $user,
                'nis' => 'C'.abs($student), 'full_name' => 'Siswa Sintetis']);
        });

        return [$user, $student];
    }

    private function sessionFor(int $user): void
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $guard = WebSession::guard();
        $this->withSession([$guard->getName() => $user, 'password_hash_web' => $guard->hashPasswordForCookie('disabled')]);
        session()->save();
        $this->withServerVariables(['REMOTE_ADDR' => '10.78.'.random_int(1, 254).'.'.random_int(1, 254)])
            ->withCredentials()->withCookie('nara_session', session()->getId())->withHeader('Origin', 'http://localhost:3000');
    }

    private function counselorFor(int $student): void
    {
        $counselor = -random_int(1000000, 900000000);
        $employee = $counselor - 1000000000;
        $class = $employee - 1000000000;
        $year = $class - 1000000000;
        $this->db(function () use ($student, $counselor, $employee, $class, $year) {
            DB::table('auth.user_m')->insert(['school_id' => 1, 'user_id' => $counselor, 'username' => 'bkconsult'.abs($counselor), 'password_hash' => 'disabled', 'state' => 'ACTIVE']);
            DB::table('auth.user_role_k')->insert(['school_id' => 1, 'user_role_id' => $counselor, 'user_id' => $counselor,
                'role_id' => DB::table('auth.role_m')->where('code', 'COUNSELOR')->value('role_id')]);
            DB::table('school.employee_m')->insert(['school_id' => 1, 'employee_id' => $employee, 'user_id' => $counselor,
                'staff_no' => 'BKC'.abs($employee), 'full_name' => 'BK Sintetis']);
            DB::table('school.academic_year_m')->insert(['school_id' => 1, 'academic_year_id' => $year,
                'label' => 'Uji-'.abs($year), 'starts_on' => now()->subYear()->toDateString(), 'ends_on' => now()->addYear()->toDateString()]);
            DB::table('school.class_m')->insert(['school_id' => 1, 'class_id' => $class, 'academic_year_id' => $year, 'grade' => 7, 'label' => 'Uji']);
            DB::table('school.student_class_k')->insert(['school_id' => 1, 'student_class_id' => $class, 'student_id' => $student,
                'class_id' => $class, 'starts_on' => now()->subDay()->toDateString()]);
            DB::table('school.counselor_k')->insert(['school_id' => 1, 'counselor_id' => $class, 'employee_id' => $employee,
                'class_id' => $class, 'starts_on' => now()->subDay()->toDateString()]);
        });
    }

    public function test_student_request_history_and_cancel_are_owned_and_atomic(): void
    {
        [$owner, $student] = $this->student();
        [$other] = $this->student();
        $this->sessionFor($owner);
        $topic = $this->db(fn () => DB::table('master.counseling_topic_m')->where('is_active', true)->value('code'));
        $body = ['topic' => $topic, 'requested_at' => now()->addDay()->toIso8601String()];
        $this->postJson('/api/v1/consultations', $body + ['student_id' => $student])->assertUnprocessable();
        $this->postJson('/api/v1/consultations', $body)->assertStatus(503);
        $this->postJson('/api/v1/consultations', ['topic' => $topic, 'requested_at' => now()->subDay()->toIso8601String()])->assertUnprocessable();
        $this->counselorFor($student);
        $this->postJson('/api/v1/consultations', $body)->assertCreated()->assertJsonPath('data.state', 'REQUESTED');
        $id = $this->db(fn () => DB::table('counseling.consultation_t')->where('student_id', $student)->value('public_id'));
        $this->assertTrue(Str::isUuid($id));
        $this->get('/api/v1/me/consultations')->assertOk()->assertJsonPath('data.0.public_id', $id);
        $this->db(function () use ($id) {
            $row = DB::table('counseling.consultation_t')->where('public_id', $id)->first();
            $this->assertNull($row->employee_id);
            $this->assertSame(1, DB::table('counseling.consultation_history_t')->where('consultation_id', $row->consultation_id)->count());
        });
        $this->sessionFor($other);
        $this->get('/api/v1/me/consultations')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/consultations/'.$id.'/cancel')->assertNotFound();
        $this->sessionFor($owner);
        $this->postJson('/api/v1/consultations/'.$id.'/cancel')->assertOk()->assertJsonPath('data.state', 'CANCELLED');
        $this->postJson('/api/v1/consultations/'.$id.'/cancel')->assertStatus(409);
        $this->get('/api/v1/me/consultations')->assertOk()->assertJsonPath('data.0.state', 'CANCELLED');
        $this->db(function () use ($id) {
            $consultation = DB::table('counseling.consultation_t')->where('public_id', $id)->value('consultation_id');
            $this->assertSame(2, DB::table('counseling.consultation_history_t')->where('consultation_id', $consultation)->count());
        });
    }
}
