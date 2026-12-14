<?php

namespace Tests\Feature;

use App\Domains\Audit\AuditEvent;
use App\Domains\Audit\AuditWriter;
use App\Domains\Identity\WebSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\DevelopmentDatabaseTestCase;

final class AuditTest extends DevelopmentDatabaseTestCase
{
    private function actor(): User
    {
        return $this->db(function () {
            $id = -random_int(1000000, 900000000);
            DB::table('auth.user_m')->insert(['user_id' => $id, 'school_id' => 1, 'username' => 'audit-'.Str::lower(Str::random(12)), 'password_hash' => 'disabled', 'state' => 'ACTIVE']);
            $role = DB::table('auth.role_m')->where('code', 'SUPER_ADMIN')->value('role_id');
            DB::table('auth.user_role_k')->insert(['user_role_id' => $id, 'school_id' => 1, 'role_id' => $role, 'user_id' => $id]);

            return User::findOrFail($id);
        });
    }

    public function test_reader_denied_without_permission_or_view(): void
    {
        $path = '/api/v1/audit/events';
        $this->getJson($path)->assertUnauthorized();
        $actor = $this->actor();
        $guard = WebSession::guard();
        $this->withSession([$guard->getName() => $actor->getKey(), 'password_hash_web' => $guard->hashPasswordForCookie('disabled')]);
        session()->save();
        $this->withCookie('nara_session', session()->getId())->withHeader('Origin', 'http://localhost:3000');
        $this->get($path)->assertForbidden()->assertJsonStructure(['message', 'errors', 'request_id']);
        Gate::define('audit.read', fn () => true);
        $this->get($path)->assertForbidden();
    }

    public function test_only_insert_privileges_and_minimal_metadata(): void
    {
        $actor = $this->actor();
        $this->db(function () use ($actor) {
            WebSession::guard()->setUser($actor);
            foreach (['audit.activity_t', 'audit.change_t', 'audit.sensitive_access_t'] as $table) {
                $this->assertTrue(DB::scalar("select has_table_privilege(?, 'INSERT') and not has_table_privilege(?, 'SELECT,UPDATE,DELETE')", [$table, $table]));
            }
            $statements = [];
            DB::listen(function ($query) use (&$statements, $actor) {
                if (! str_contains($query->sql, '"audit".')) {
                    return;
                }
                $this->assertStringStartsWith('insert into "audit".', $query->sql);
                $this->assertStringNotContainsString('returning', $query->sql);
                $this->assertMatchesRegularExpression('/\("school_id", "user_id", "event_code", "resource_type", "(activity|change|sensitive_access)_id"\)/', $query->sql);
                $this->assertSame(1, $query->bindings[0]);
                $this->assertSame($actor->getKey(), $query->bindings[1]);
                $this->assertCount(5, $query->bindings);
                $statements[] = [$query->bindings[2], $query->bindings[3]];
            });
            request()->merge(['password' => 'uji', 'token' => 'uji', 'narrative' => 'uji', 'anonymous_id' => 'uji', 'event_code' => 'uji', 'user_id' => -1]);
            $writer = app(AuditWriter::class);
            foreach ([AuditEvent::Login, AuditEvent::RoleChanged, AuditEvent::StudentDashboard] as $event) {
                $writer->record($event);
            }
            $this->assertSame([['LOGIN_SUCCEEDED', 'SESSION'], ['ROLE_CHANGED', 'ROLE_ASSIGNMENT'], ['STUDENT_DASHBOARD_VIEWED', 'STUDENT_DASHBOARD']], $statements);
        });
    }

    public function test_anonymous_and_foreign_actors_rejected(): void
    {
        $actor = $this->actor();
        foreach ([1, $this->otherSchool] as $school) {
            if ($school !== 1) {
                WebSession::guard()->setUser($actor);
            }
            try {
                $this->db(fn () => app(AuditWriter::class)->record(AuditEvent::Login), $school);
                $this->fail('Aktor tidak sah diterima.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }
}
