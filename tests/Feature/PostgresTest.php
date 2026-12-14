<?php

namespace Tests\Feature;

use App\Domains\Identity\WebSession;
use App\Domains\Tenancy\SchoolContext;
use App\Domains\Tenancy\SchoolTransaction;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\DevelopmentDatabaseTestCase;

final class PostgresTest extends DevelopmentDatabaseTestCase
{
    private int $localId;

    private int $foreignId;

    private string $username;

    private string $publicId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->localId = -random_int(100000000, 300000000);
        $this->foreignId = $this->localId - 1;
        $this->username = 'demo-'.Str::lower(Str::random(16));
        $this->publicId = (string) Str::uuid();
        $this->db(function () {
            DB::table('auth.user_m')->insert(['user_id' => $this->localId, 'public_id' => $this->publicId, 'username' => $this->username, 'school_id' => 1, 'password_hash' => 'disabled', 'state' => 'ACTIVE']);
            DB::table('school.student_m')->insert(['student_id' => $this->localId, 'user_id' => $this->localId, 'school_id' => 1, 'nis' => $this->username, 'full_name' => 'Siswa Demo']);
            $role = DB::table('auth.role_m')->where('code', 'STUDENT')->where('is_active', true)->value('role_id');
            DB::table('auth.user_role_k')->insert(['user_role_id' => $this->localId, 'user_id' => $this->localId, 'school_id' => 1, 'role_id' => $role]);
        });
        $this->db(fn () => DB::table('auth.user_m')->insert(['user_id' => $this->foreignId, 'username' => $this->username, 'school_id' => $this->otherSchool, 'password_hash' => 'disabled', 'state' => 'ACTIVE']), $this->otherSchool);
    }

    private function me(int $id): TestResponse
    {
        $this->withSession(['password_hash_web' => WebSession::guard()->hashPasswordForCookie('disabled'), WebSession::guard()->getName() => $id]);
        session()->save();

        return $this->withCookie('nara_session', session()->getId())->withHeader('Origin', 'http://127.0.0.1:3000')->get('/api/v1/me?school_id=2');
    }

    public function test_cookie_identity(): void
    {
        $this->me($this->localId)->assertOk()->assertExactJson(['data' => ['public_id' => $this->publicId, 'username' => $this->username, 'school' => ['public_id' => app(SchoolTransaction::class)->run(1, fn () => app(SchoolContext::class)->school()->public_id), 'code' => 'SMPN46-SBY', 'name' => 'SMP Negeri 46 Surabaya'], 'display_name' => 'Siswa Demo', 'roles' => ['STUDENT']]]);
        $this->assertCleanContext();
    }

    public function test_foreign_session_rejected(): void
    {
        $this->me($this->foreignId)->assertUnauthorized();
        $this->assertCleanContext();
    }

    private function assertCleanContext(): void
    {
        $this->assertSame(1, DB::transactionLevel());
        $this->assertNull(DB::scalar("select nullif(current_setting('nara.school_id',true),'')"));
        $this->assertSame('nara_dev', DB::scalar('select current_user'));
    }

    public function test_rls_on_reused_connection(): void
    {
        $pdo = DB::connection()->getPdo();
        foreach ([1 => $this->localId, $this->otherSchool => $this->foreignId] as $school => $id) {
            app(SchoolTransaction::class)->run($school, function () use ($id) {
                $this->assertSame('nara_app', DB::scalar('select current_user'));
                $this->assertSame([$id], DB::table('auth.user_m')->whereIn('user_id', [$this->localId, $this->foreignId])->pluck('user_id')->all());

                return response()->noContent();
            });
            $this->assertSame($pdo, DB::connection()->getPdo());
            $this->assertCleanContext();
        }
    }

    public function test_profile_uses_only_trusted_host(): void
    {
        foreach (['localhost', '127.0.0.1'] as $host) {
            $response = $this->withHeaders(['X-School-Id' => '2', 'X-Forwarded-Host' => 'asing.invalid'])->get("http://$host/api/v1/school/profile?school_id=2");
            $response->assertOk()->assertCookieMissing('nara_session');
            $id = $response->json('data.public_id');
            $this->assertTrue(Str::isUuid($id));
            $response->assertExactJson(['data' => ['public_id' => $id, 'code' => 'SMPN46-SBY', 'name' => 'SMP Negeri 46 Surabaya']]);
            $this->assertCleanContext();
        }
        $this->get('http://asing.invalid/api/v1/school/profile')->assertForbidden();
    }

    public function test_context_changes_between_hosts_and_clears_on_error(): void
    {
        config(['nara.schools' => ['localhost' => $this->otherSchool, '127.0.0.1' => 1, 'unknown.test' => $this->otherSchool + 1]]);
        $this->get('http://localhost/api/v1/school/profile')->assertOk()->assertJsonPath('data.code', $this->otherCode);
        $this->assertCleanContext();
        $this->get('http://unknown.test/api/v1/school/profile')->assertForbidden();
        $this->assertCleanContext();
        $this->get('http://127.0.0.1/api/v1/school/profile')->assertOk()->assertJsonPath('data.code', 'SMPN46-SBY');
        $this->assertCleanContext();
    }

    public function test_diagnostic_uses_application_role(): void
    {
        $this->assertSame(0, Artisan::call('nara:check-database'));
        $output = Artisan::output();
        $this->assertTrue(str_contains($output, 'Database  nara') && str_contains($output, 'nara_app') && str_contains($output, '76/76'));
        $this->assertCleanContext();
    }

    public function test_context_clears_after_exception(): void
    {
        try {
            app(SchoolTransaction::class)->run(1, function () {
                $this->assertSame('on', DB::scalar('show transaction_read_only'));
                throw new \RuntimeException('simulasi');
            });
            $this->fail('Exception harus diteruskan.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('simulasi', $exception->getMessage());
        }
        $this->assertCleanContext();
        $this->expectException(HttpException::class);
        app(SchoolContext::class)->school();
    }
}
