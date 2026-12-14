<?php

namespace Tests;

use App\Domains\Audit\AuditRow;
use App\Domains\Tenancy\SchoolTransaction;
use App\Models\LoginHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class DevelopmentDatabaseTestCase extends TestCase
{
    protected int $otherSchool;

    protected string $otherCode;

    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::connection();
        $this->assertTrue($db->getDriverName() === 'pgsql' && $db->getDatabaseName() === 'nara'
        && $db->getConfig('username') === 'nara_dev' && $db->getConfig('host') === '127.0.0.1'
        && (string) $db->getConfig('port') === '5432', 'Target harus PostgreSQL development lokal.');
        $this->assertTrue($db->scalar("select current_database()='nara' and current_user='nara_dev' and inet_server_addr()='127.0.0.1' and inet_server_port()=5432 and not rolsuper and not rolbypassrls from pg_roles where rolname=current_user"));
        $db->beginTransaction();
        $this->beforeApplicationDestroyed(function () use ($db) {
            $depth = $db->transactionLevel();
            $db->rollBack(0);
            $this->assertSame(1, $depth);
            $this->assertFalse($db->getPdo()->inTransaction());
            if (isset($this->otherCode)) {
                $db->transaction(function () use ($db) {
                    $db->statement('SET TRANSACTION READ ONLY');
                    $db->statement('SET LOCAL ROLE nara_app');
                    $db->selectOne("SELECT set_config('nara.school_id', ?, true)", [(string) $this->otherSchool]);
                    $this->assertFalse($db->table('school.school_m')->where('code', $this->otherCode)->exists());
                });
            }
            $this->assertNull($db->scalar("select nullif(current_setting('nara.school_id',true),'')"));
        });
        $db->statement("SET LOCAL lock_timeout = '2s'");
        $db->statement('SET LOCAL ROLE nara_app');
        foreach (['school.school_m', 'school.student_m', 'auth.user_m', 'auth.role_m', 'auth.user_role_k', 'auth.login_history_t', 'auth.activation_t', 'auth.password_reset_t', 'auth.role_permission_k', 'auth.permission_m', 'auth.menu_m', 'auth.role_menu_k', 'auth.menu_permission_k', 'auth.user_role_history_t', 'school.employee_m', 'counseling.consultation_t', 'case_management.case_t', 'case_management.case_officer_k', 'audit.activity_t', 'audit.change_t', 'audit.sensitive_access_t'] as $table) {
            $this->assertTrue($db->scalar('select row_security_active(?::regclass)', [$table]));
        }
        // ID eksplisit menghindari nextval yang tidak ikut di-rollback PostgreSQL.
        $auditId = -random_int(1000000000, 2000000000);
        AuditRow::creating(static function ($row) use (&$auditId): void {
            $key = match ($row->getTable()) {
                'audit.activity_t' => 'activity_id','audit.change_t' => 'change_id','audit.sensitive_access_t' => 'sensitive_access_id'
            };
            $row->{$key} = $auditId++;
        });
        $historyId = -random_int(1000000000, 2000000000);
        LoginHistory::creating(static function (LoginHistory $history) use (&$historyId): void {
            $history->login_history_id = $historyId++;
        });
        $this->otherSchool = random_int(1000000000, 2000000000);
        $this->otherCode = 'TEST-'.Str::random(16);
        $db->selectOne("select set_config('nara.school_id', ?, true)", [(string) $this->otherSchool]);
        $db->table('school.school_m')->insert(['school_id' => $this->otherSchool, 'code' => $this->otherCode, 'name' => 'Sekolah Sintetis']);
        $db->statement("SET LOCAL nara.school_id = ''");
        $db->statement('SET LOCAL ROLE NONE');
        $this->assertTrue(app(SchoolTransaction::class)->run(1, fn () => DB::table('school.school_m')->where('code', 'SMPN46-SBY')->exists()));
    }

    protected function db(\Closure $action, int $school = 1): mixed
    {
        return app(SchoolTransaction::class)->run($school, $action, write: true);
    }
}
