<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\Activation;
use App\Domains\Identity\Models\PasswordReset;
use App\Domains\Identity\ResetMail;
use App\Domains\Identity\Services\RecoveryService;
use Fiber;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

trait RecoveryScenarios
{
    private const PASS = '  frasa uji sintetis  ';

    private function prepareRecovery(): void
    {
        Mail::fake();
        $next = $this->id;
        foreach ([Activation::class, PasswordReset::class] as $model) {
            $model::creating(static function ($row) use (&$next) {
                $row->{$row->getKeyName()} = $next--;
            });
        }
        $uuid = $this->db(fn () => DB::table('auth.user_m')->where('user_id', $this->id)->value('public_id'));
        config(['mail.default' => 'smtp', 'nara.recovery_contacts' => Crypt::encryptString(json_encode([$uuid => 'demo@example.invalid']))]);
    }

    private function newPassword(): array
    {
        return ['password' => 'frasa sintetis kedua', 'password_confirmation' => 'frasa sintetis kedua'];
    }

    private function resetToken(): string
    {
        $this->sendSpa('POST', '/api/v1/auth/forgot-password', ['username' => $this->name])->assertOk();
        $mail = Mail::sent(ResetMail::class)->last();
        $this->assertTrue($mail?->hasTo('demo@example.invalid') === true);
        preg_match('/[0-9a-f]{64}/', $mail->render(), $matches);
        $this->assertNotEmpty($matches);

        return $matches[0];
    }

    public function test_recovery_activation_grant_rotation_and_use(): void
    {
        $this->prepareRecovery();
        $uuid = (string) Str::uuid();
        $target = $this->id - 1;
        $name = '00'.Str::lower(Str::random(14));
        $this->db(fn () => DB::table('auth.user_m')->insert(['user_id' => $target, 'public_id' => $uuid, 'school_id' => 1, 'username' => $name]));
        $url = '/api/v1/users/'.$uuid.'/activation';
        $this->sendSpa('POST', $url)->assertUnauthorized();
        $this->login()->assertOk();
        $this->sendSpa('POST', $url)->assertForbidden();
        $this->db(function () {
            $id = $this->id;
            DB::table('auth.role_m')->insert(['role_id' => $id, 'school_id' => 1, 'code' => 'TEST_'.Str::random(16), 'label' => 'Uji']);
            $perm = DB::table('auth.permission_m')->where('code', 'users.activate')->value('permission_id');
            if (! $perm) {
                DB::table('auth.permission_m')->insert(['permission_id' => $id, 'school_id' => 1, 'code' => 'users.activate', 'label' => 'Uji']);
                $perm = $id;
            }
            DB::table('auth.role_permission_k')->insert(['role_permission_id' => $id, 'school_id' => 1, 'role_id' => $id, 'permission_id' => $perm]);
            DB::table('auth.user_role_k')->insert(['user_role_id' => $id - 1, 'school_id' => 1, 'role_id' => $id, 'user_id' => $id]);
        });
        $first = $this->sendSpa('POST', $url)->assertOk()->json('data.code');
        $second = $this->sendSpa('POST', $url)->assertOk()->assertJsonStructure(['data' => ['code', 'expires_at']]);
        $this->assertTrue(abs(now()->addDays(7)->timestamp - strtotime($second->json('data.expires_at'))) < 10);
        $code = $second->json('data.code');
        $this->db(function () use ($first, $code, $target) {
            $rows = Activation::where('user_id', $target)->get();
            $this->assertSame(1, $rows->whereNotNull('revoked_at')->count());
            $this->assertFalse($rows->pluck('token_hash')->intersect([$first, $code])->isNotEmpty());
        });
        $body = ['username' => $name] + $this->newPassword();
        $this->sendSpa('POST', '/api/v1/auth/activate', $body + ['code' => $first])->assertUnprocessable();
        $this->sendSpa('POST', '/api/v1/auth/reset-password', ['username' => $this->name, 'token' => $code] + $this->newPassword())->assertUnprocessable();
        $this->db(fn () => Activation::where('user_id', $target)->where('is_active', true)->update(['created_at' => now()->subDays(8), 'expires_at' => now()->subDay()]));
        $this->sendSpa('POST', '/api/v1/auth/activate', $body + ['code' => $code])->assertUnprocessable();
        $code = $this->sendSpa('POST', $url)->assertOk()->json('data.code');
        $this->sendSpa('POST', '/api/v1/auth/activate', $body + ['code' => $code])->assertExactJson(['data' => ['state' => 'ACTIVE']]);
        $this->sendSpa('POST', '/api/v1/auth/activate', $body + ['code' => $code])->assertUnprocessable();
        $this->sendSpa('POST', $url)->assertForbidden();
    }

    public function test_recovery_uniform_response_reset_and_session_revocation(): void
    {
        $this->prepareRecovery();
        $this->login()->assertOk();
        $url = '/api/v1/auth/forgot-password';
        $unknown = $this->sendSpa('POST', $url, ['username' => 'missing-'.$this->name])->assertOk()->json();
        Mail::assertNothingSent();
        $this->sendSpa('POST', $url, ['username' => $this->name])->assertExactJson($unknown);
        $token = $this->resetToken();
        $this->db(function () use ($token) {
            $rows = PasswordReset::where('user_id', $this->id)->get();
            $this->assertSame(1, $rows->whereNotNull('revoked_at')->count());
            $this->assertFalse($rows->pluck('token_hash')->contains($token));
        });
        $body = ['username' => $this->name, 'token' => $token] + $this->newPassword();
        $this->sendSpa('POST', '/api/v1/auth/reset-password', $body, false)->assertStatus(419);
        $this->sendSpa('POST', '/api/v1/auth/reset-password', $body)->assertOk();
        $this->me()->assertUnauthorized();
        $this->sendSpa('GET', '/sanctum/csrf-cookie');
        $this->sendSpa('POST', '/api/v1/auth/reset-password', $body)->assertUnprocessable();
        $this->login($body['password'])->assertOk();
    }

    public function test_recovery_expiry_tenant_and_password_change(): void
    {
        $this->prepareRecovery();
        $token = $this->resetToken();
        $url = '/api/v1/auth/reset-password';
        $body = ['username' => $this->name, 'token' => $token] + $this->newPassword();
        config(['nara.schools' => ['127.0.0.1' => $this->otherSchool]]);
        $this->sendSpa('POST', $url, $body)->assertUnprocessable();
        config(['nara.schools' => ['127.0.0.1' => 1]]);
        $this->db(fn () => PasswordReset::where('user_id', $this->id)->update(['created_at' => now()->subHour(), 'expires_at' => now()->subMinute()]));
        $this->sendSpa('POST', $url, $body)->assertUnprocessable();
        $body['token'] = $this->resetToken();
        $this->login()->assertOk();
        $this->sendSpa('PUT', '/api/v1/auth/password', ['current_password' => self::PASS] + $this->newPassword())->assertOk();
        $this->sendSpa('POST', $url, $body)->assertUnprocessable();
    }

    public function test_recovery_concurrent_claims_in_same_rollback_transaction(): void
    {
        $this->prepareRecovery();
        $token = $this->resetToken();
        $this->db(function () use ($token) {
            $consume = function () use ($token) {
                try {
                    app(RecoveryService::class)->consume($this->name, $token, $this->newPassword()['password'], false);

                    return true;
                } catch (ValidationException) {
                    return false;
                }
            };
            $first = new Fiber($consume);
            $paused = false;
            DB::listen(static function ($query) use ($first, &$paused) {
                if (! $paused && Fiber::getCurrent() === $first && str_contains($query->sql, 'for update')) {
                    $paused = true;
                    Fiber::suspend();
                }
            });
            $first->start();
            $this->assertTrue($first->isSuspended());
            $second = $consume();
            $first->resume();
            $this->assertSame(1, (int) $second + (int) $first->getReturn());
            $this->assertSame(1, PasswordReset::where('user_id', $this->id)->whereNotNull('used_at')->count());
        });
    }

    public function test_recovery_throttle_and_missing_channel(): void
    {
        $this->prepareRecovery();
        config(['nara.recovery_contacts' => '']);
        for ($i = 0; $i < 10; $i++) {
            $this->sendSpa('POST', '/api/v1/auth/forgot-password', ['username' => $this->name])->assertOk();
        }
        $this->sendSpa('POST', '/api/v1/auth/forgot-password', ['username' => $this->name])->assertStatus(429)->assertHeader('Retry-After');
        Mail::assertNothingSent();
        $this->assertFalse($this->db(fn () => PasswordReset::where('user_id', $this->id)->exists()));
    }
}
