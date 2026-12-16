<?php

namespace Tests\Feature;

use App\Domains\Identity\WebSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\DevelopmentDatabaseTestCase;

final class StoryTest extends DevelopmentDatabaseTestCase
{
    private function student(): array
    {
        $user = -random_int(1000000, 999999999);
        $student = $user - 1000000000;
        $this->db(function () use ($user, $student) {
            DB::table('auth.user_m')->insert(['school_id' => 1, 'user_id' => $user, 'username' => 'story'.abs($user), 'password_hash' => 'disabled', 'state' => 'ACTIVE']);
            DB::table('auth.user_role_k')->insert(['school_id' => 1, 'user_role_id' => $user, 'user_id' => $user,
                'role_id' => DB::table('auth.role_m')->where('code', 'STUDENT')->value('role_id')]);
            DB::table('school.student_m')->insert(['school_id' => 1, 'student_id' => $student, 'user_id' => $user,
                'nis' => 'S'.abs($student), 'full_name' => 'Siswa Sintetis']);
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
        $this->withServerVariables(['REMOTE_ADDR' => '10.77.'.random_int(1, 254).'.'.random_int(1, 254)])
            ->withCredentials()->withCookie('nara_session', session()->getId())->withHeader('Origin', 'http://localhost:3000');
    }

    public function test_owner_only_reads_encrypted_story_and_history(): void
    {
        [$owner, $student] = $this->student();
        [$other] = $this->student();
        $id = (string) Str::uuid();
        $this->db(function () use ($student, $id) {
            DB::table('counseling.story_t')->insert(['school_id' => 1, 'story_id' => -random_int(1000000, 999999999),
                'public_id' => $id, 'student_id' => $student,
                'counseling_topic_id' => DB::table('master.counseling_topic_m')->value('counseling_topic_id'),
                'body_enc' => Crypt::encryptString('Isi cerita sintetis')]);
        });
        $this->sessionFor($owner);
        $this->get('/api/v1/me/stories')->assertOk()->assertJsonPath('data.0.public_id', $id);
        $this->get('/api/v1/stories/'.$id)->assertOk()->assertJsonPath('data.body', 'Isi cerita sintetis');
        $this->sessionFor($other);
        $this->get('/api/v1/stories/'.$id)->assertNotFound();
        $this->get('/api/v1/me/stories')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_create_requires_assigned_counselor_and_rejects_identity_fields(): void
    {
        [$owner] = $this->student();
        $this->sessionFor($owner);
        $topic = $this->db(fn () => DB::table('master.counseling_topic_m')->where('is_active', true)->value('code'));
        $this->get('/api/v1/stories/readiness')->assertOk()
            ->assertJsonPath('data.recipient_ready', false)
            ->assertJsonPath('data.topics_ready', true)
            ->assertJsonPath('data.can_submit', false);
        $this->postJson('/api/v1/stories', ['topic' => $topic, 'body' => 'Cerita sintetis', 'school_id' => 2])->assertUnprocessable();
        $this->postJson('/api/v1/stories', ['topic' => $topic, 'body' => 'Cerita sintetis'])->assertStatus(503);
        $this->assertSame(0, $this->db(fn () => DB::table('counseling.story_t')->where('student_id', DB::table('school.student_m')->where('user_id', $owner)->value('student_id'))->count()));
    }

    public function test_create_encrypts_story_for_assigned_active_counselor(): void
    {
        [$owner, $student] = $this->student();
        $counselor = -random_int(1000000, 900000000);
        $employee = $counselor - 1000000000;
        $class = $employee - 1000000000;
        $year = $class - 1000000000;
        $this->db(function () use ($student, $counselor, $employee, $class, $year) {
            DB::table('auth.user_m')->insert(['school_id' => 1, 'user_id' => $counselor, 'username' => 'bk'.abs($counselor), 'password_hash' => 'disabled', 'state' => 'ACTIVE']);
            DB::table('auth.user_role_k')->insert(['school_id' => 1, 'user_role_id' => $counselor, 'user_id' => $counselor,
                'role_id' => DB::table('auth.role_m')->where('code', 'COUNSELOR')->value('role_id')]);
            DB::table('school.employee_m')->insert(['school_id' => 1, 'employee_id' => $employee, 'user_id' => $counselor,
                'staff_no' => 'BK'.abs($employee), 'full_name' => 'BK Sintetis']);
            DB::table('school.academic_year_m')->insert(['school_id' => 1, 'academic_year_id' => $year,
                'label' => 'Uji-'.abs($year), 'starts_on' => now()->subYear()->toDateString(), 'ends_on' => now()->addYear()->toDateString()]);
            DB::table('school.class_m')->insert(['school_id' => 1, 'class_id' => $class, 'academic_year_id' => $year, 'grade' => 7, 'label' => 'Uji']);
            DB::table('school.student_class_k')->insert(['school_id' => 1, 'student_class_id' => $class, 'student_id' => $student,
                'class_id' => $class, 'starts_on' => now()->subDay()->toDateString()]);
            DB::table('school.counselor_k')->insert(['school_id' => 1, 'counselor_id' => $class, 'employee_id' => $employee,
                'class_id' => $class, 'starts_on' => now()->subDay()->toDateString()]);
        });
        $this->sessionFor($owner);
        $topic = $this->db(fn () => DB::table('master.counseling_topic_m')->where('is_active', true)->value('code'));
        $this->get('/api/v1/stories/readiness')->assertOk()
            ->assertJsonPath('data.recipient_ready', true)
            ->assertJsonPath('data.topics_ready', true)
            ->assertJsonPath('data.can_submit', true)
            ->assertJsonMissingPath('data.recipient');
        $response = $this->postJson('/api/v1/stories', ['topic' => $topic, 'body' => 'Cerita sintetis']);
        $response->assertCreated()->assertJsonPath('data.topic', $topic);
        $id = $response->json('data.public_id');
        $this->assertTrue(Str::isUuid($id));
        $this->db(function () use ($id, $employee) {
            $row = DB::table('counseling.story_t')->where('public_id', $id)->first();
            $this->assertSame($employee, (int) $row->employee_id);
            $this->assertStringNotContainsString('Cerita sintetis', stream_get_contents($row->body_enc));
            $this->assertSame(0, DB::table('reporting.report_t')->where('report_no', $id)->count());
        });
        $this->get('/api/v1/stories/'.$id)->assertOk()->assertJsonPath('data.body', 'Cerita sintetis');
    }
}
