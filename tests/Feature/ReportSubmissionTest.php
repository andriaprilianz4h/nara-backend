<?php

namespace Tests\Feature;

use App\Domains\Audit\AuditRow;
use App\Domains\Identity\WebSession;
use App\Domains\Reporting\ReportRouting;
use App\Domains\Reporting\ReportRow;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\DevelopmentDatabaseTestCase;

final class ReportSubmissionTest extends DevelopmentDatabaseTestCase
{
    private const ANON = '/api/v1/anonymous/reports';

    private const PRIVATE = '/api/v1/reports';

    private const HISTORY = '/api/v1/me/reports';

    private array $body = ['category' => 'OTHER', 'reporter_type' => 'SELF', 'location' => 'CLASS', 'narrative' => 'Narasi sintetis', 'urgent' => true, 'conflict' => true, 'parties' => [['kind' => 'WITNESS', 'details' => 'Pihak sintetis']]];

    private array $audit = [];

    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withServerVariables(['REMOTE_ADDR' => '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254)]);
        $id = -random_int(10000000, 900000000);
        ReportRow::creating(function ($row) use (&$id) {
            $row->{$row->getKeyName()} = $id--;
            $this->ids[] = $row->getKey();
        });
        AuditRow::creating(function ($row) {
            $this->audit[] = $row->getAttributes();
        });
        $this->db(function () {
            foreach (['report_t', 'report_party_t', 'report_identity_t', 'report_access_t', 'report_status_history_t'] as $table) {
                $this->assertTrue(DB::scalar('select row_security_active(?::regclass)', ['reporting.'.$table]));
            }
        });
    }

    private function ready(): void
    {
        $this->app->instance(ReportRouting::class, new class implements ReportRouting
        {
            public function requireReady(int $school, int $category, bool $urgent, bool $conflict): void {}

            public function assign(int $school, int $report): void {}
        });
    }

    private function account(string $role = 'STUDENT'): int
    {
        $id = -random_int(1000000, 900000000);
        $this->db(function () use ($id, $role) {
            DB::table('auth.user_m')->insert(['user_id' => $id, 'school_id' => 1, 'username' => 'demo'.abs($id), 'password_hash' => 'disabled', 'state' => 'ACTIVE']);
            DB::table('auth.user_role_k')->insert(['user_role_id' => $id, 'school_id' => 1, 'user_id' => $id, 'role_id' => DB::table('auth.role_m')->where('code', $role)->value('role_id')]);
            DB::table('school.student_m')->insert(['student_id' => $id, 'school_id' => 1, 'user_id' => $id, 'nis' => 'demo'.abs($id), 'full_name' => 'Siswa Uji']);
        });

        return $id;
    }

    private function sessionFor(int $id): void
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $guard = WebSession::guard();
        $this->withSession([$guard->getName() => $id, 'password_hash_web' => $guard->hashPasswordForCookie('disabled')]);
        session()->save();
        $this->withCredentials()->withCookie('nara_session', session()->getId())->withHeader('Origin', 'http://localhost:3000');
    }

    public function test_closed_by_default_and_private_authentication(): void
    {
        $this->postJson(self::ANON, $this->body)->assertServiceUnavailable();
        $this->withHeader('Origin', 'http://localhost:3000')->postJson(self::PRIVATE, $this->body)->assertUnauthorized();
        $this->getJson(self::HISTORY)->assertUnauthorized();
        $this->sessionFor($this->account());
        $this->postJson(self::PRIVATE, $this->body)->assertServiceUnavailable();
        $this->assertSame([], $this->ids);
    }

    public function test_anonymous_encrypted_and_unlinked_with_session_cookie(): void
    {
        $this->ready();
        $this->sessionFor($this->account());
        $response = $this->postJson(self::ANON, $this->body)->assertCreated()->assertCookieMissing('nara_session')->assertHeader('Cache-Control', 'no-store, private');
        $data = $response->json('data');
        $this->assertSame(['report_no', 'key'], array_keys($data));
        $this->assertSame([], $this->audit);
        $this->db(function () use ($data) {
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            $r = DB::table('reporting.report_t')->where('report_no', $data['report_no'])->first();
            $this->assertSame('ANONYMOUS', $r->mode);
            $this->assertSame('Narasi sintetis', Crypt::decryptString(stream_get_contents($r->narrative_enc)));
            $hash = DB::table('reporting.report_access_t')->where('report_id', $r->report_id)->value('key_hash');
            $this->assertTrue(Hash::check($data['key'], $hash));
            $this->assertFalse(DB::table('reporting.report_identity_t')->where('report_id', $r->report_id)->exists());
            $party = DB::table('reporting.report_party_t')->where('report_id', $r->report_id)->value('details_enc');
            $this->assertSame('Pihak sintetis', Crypt::decryptString(stream_get_contents($party)));
            $this->assertTrue(DB::table('reporting.report_status_history_t')->where(['report_id' => $r->report_id, 'report_status_id' => $r->report_status_id])->exists());
        });
        $this->getJson(self::HISTORY)->assertExactJson(['data' => []]);
    }

    public function test_private_history_only_owner_and_audit_allowlist(): void
    {
        $this->ready();
        $a = $this->account();
        $b = $this->account();
        $this->sessionFor($a);
        foreach (['student_id', 'school_id'] as $field) {
            $this->postJson(self::PRIVATE, $this->body + [$field => $b])->assertUnprocessable();
        }
        $data = $this->postJson(self::PRIVATE, $this->body)->assertCreated()->json('data');
        $this->assertSame(['report_no', 'status'], array_keys($data));
        $this->assertSame('SUBMITTED', $data['status']);
        $this->db(function () use ($data, $a) {
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            $id = DB::table('reporting.report_t')->where('report_no', $data['report_no'])->value('report_id');
            $this->assertFalse(DB::table('reporting.report_access_t')->where('report_id', $id)->exists());
            $this->assertSame($a, DB::table('reporting.report_identity_t')->where('report_id', $id)->value('student_id'));
        });
        $row = $this->getJson(self::HISTORY)->assertOk()->json('data.0');
        $this->assertSame(['public_id', 'report_no', 'status', 'created_at'], array_keys($row));
        $this->assertSame($data['report_no'], $row['report_no']);
        $this->sessionFor($b);
        $this->getJson(self::HISTORY.'?student_id='.$a)->assertExactJson(['data' => []]);
        $this->assertSame(['CONFIDENTIAL_REPORT_SUBMITTED', 'OWN_REPORT_HISTORY_VIEWED', 'OWN_REPORT_HISTORY_VIEWED'], array_column($this->audit, 'event_code'));
        foreach ($this->audit as $audit) {
            $this->assertSame([], array_diff(array_keys($audit), ['user_id', 'school_id', 'event_code', 'resource_type', 'change_id', 'sensitive_access_id']));
        }
    }

    public function test_foreign_reference_and_foreign_session(): void
    {
        $this->ready();
        $this->sessionFor($this->account());
        config(['nara.schools' => ['127.0.0.1' => $this->otherSchool]]);
        $this->postJson(self::ANON, $this->body)->assertUnprocessable()->assertJsonValidationErrors('category');
        Auth::forgetGuards();
        $this->postJson(self::PRIVATE, $this->body)->assertUnauthorized();
    }

    public function test_account_and_profile_checks(): void
    {
        $this->ready();
        $this->sessionFor($this->account('SCHOOL_ADMIN'));
        $this->postJson(self::PRIVATE, $this->body)->assertForbidden();
        $id = $this->account();
        $this->sessionFor($id);
        $this->db(fn () => DB::table('school.student_m')->where('user_id', $id)->update(['is_active' => false]));
        $this->postJson(self::PRIVATE, $this->body)->assertForbidden();
        $this->db(fn () => DB::table('auth.user_m')->where('user_id', $id)->update(['is_active' => false]));
        $this->sessionFor($id);
        $this->postJson(self::PRIVATE, $this->body)->assertUnauthorized();
    }

    public function test_key_storage_failure_rolls_back_parent(): void
    {
        $this->ready();
        ReportRow::creating(static function ($row) {
            if ($row->getTable() === 'reporting.report_access_t') {
                throw new \RuntimeException('Simulasi');
            }
        });
        $this->postJson(self::ANON, $this->body)->assertInternalServerError();
        $this->assertCount(2, $this->ids);
        $this->db(fn () => $this->assertFalse(DB::table('reporting.report_t')->whereIn('report_id', $this->ids)->exists()));
    }

    public function test_anonymous_rate_limit(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::ANON, $this->body)->assertServiceUnavailable();
        }
        $this->postJson(self::ANON, $this->body)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertSame([], $this->audit);
    }

    public function test_anonymous_tracking_has_uniform_errors_and_public_timeline_only(): void
    {
        $this->ready();
        $receipt = $this->postJson(self::ANON, $this->body)->assertCreated()->json('data');
        $this->db(function () use ($receipt) {
            $id = DB::table('reporting.report_t')->where('report_no', $receipt['report_no'])->value('report_id');
            DB::table('reporting.report_status_history_t')->where('report_id', $id)->update(['public_message' => 'Sedang ditinjau']);
        });
        $path = '/api/v1/anonymous/track';
        $valid = ['report_no' => $receipt['report_no'], 'key' => $receipt['key']];
        $response = $this->postJson($path, $valid)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $response->assertJsonPath('data.status', 'SUBMITTED')->assertJsonPath('data.timeline.0.message', 'Sedang ditinjau');
        $this->assertSame(['report_no', 'status', 'timeline'], array_keys($response->json('data')));
        $wrongNumber = $this->postJson($path, ['report_no' => str_repeat('A', 32), 'key' => $receipt['key']])->assertNotFound();
        $wrongKey = $this->postJson($path, ['report_no' => $receipt['report_no'], 'key' => str_repeat('a', 64)])->assertNotFound();
        $this->assertSame($wrongNumber->json('message'), $wrongKey->json('message'));
        $this->assertSame([], $this->audit);
        $this->postJson($path, $valid)->assertOk();
        $this->postJson($path, $valid)->assertOk();
        $this->postJson($path, $valid)->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_confidential_detail_requires_owner_and_never_returns_internal_data(): void
    {
        $this->ready();
        $owner = $this->account();
        $other = $this->account();
        $this->sessionFor($owner);
        $receipt = $this->postJson(self::PRIVATE, $this->body)->assertCreated()->json('data');
        $publicId = $this->db(fn () => DB::table('reporting.report_t')->where('report_no', $receipt['report_no'])->value('public_id'));
        $path = '/api/v1/me/reports/'.$publicId;
        $response = $this->getJson($path)->assertOk()->assertJsonPath('data.status', 'SUBMITTED');
        $this->assertSame(['report_no', 'status', 'timeline'], array_keys($response->json('data')));
        $this->assertSame('OWN_REPORT_DETAIL_VIEWED', end($this->audit)['event_code']);
        $this->sessionFor($other);
        $this->getJson($path)->assertNotFound();
        $this->getJson('/api/v1/me/reports/'.Str::uuid())->assertNotFound();
    }
}
