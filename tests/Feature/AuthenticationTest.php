<?php

namespace Tests\Feature;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DevelopmentDatabaseTestCase;

final class EnforcedCsrf extends ValidateCsrfToken
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}

final class AuthenticationTest extends DevelopmentDatabaseTestCase
{
    use RecoveryScenarios;

    private const PASS = '  frasa uji sintetis  ';

    private array $cookies = [];

    private string $name;

    private string $ip;

    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.middleware.validate_csrf_token' => EnforcedCsrf::class]);
        $this->name = '00'.Str::lower(Str::random(12));
        $this->ip = '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254);
        $this->id = -random_int(1000000000, 2000000000);
        $this->db(function () {
            DB::table('auth.user_m')->insert(['school_id' => 1, 'user_id' => $this->id, 'username' => $this->name, 'state' => 'ACTIVE', 'password_hash' => Hash::make(self::PASS)]);
            $role = DB::table('auth.role_m')->where('code', 'SCHOOL_ADMIN')->value('role_id');
            DB::table('auth.user_role_k')->insert(['user_role_id' => $this->id, 'school_id' => 1, 'user_id' => $this->id, 'role_id' => $role]);
        });
        $this->sendSpa('GET', '/sanctum/csrf-cookie')->assertNoContent();
    }

    private function updateUser(array $fields): void
    {
        $this->db(fn () => DB::table('auth.user_m')->where('user_id', $this->id)->update($fields));
    }

    private function sendSpa(string $method, string $path, array $data = [], bool $csrf = true, string $origin = 'http://127.0.0.1:3000'): TestResponse
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        session()->flush();
        $headers = ['REMOTE_ADDR' => $this->ip, 'HTTP_ORIGIN' => $origin, 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
        if ($csrf) {
            $headers['HTTP_X_XSRF_TOKEN'] = $this->cookies['XSRF-TOKEN'] ?? '';
        }
        $response = $this->call($method, $path, [], $this->cookies, [], $headers, json_encode($data));
        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = $cookie->getValue();
        }

        return $response;
    }

    private function login(string $password = self::PASS, ?string $username = null): TestResponse
    {
        return $this->sendSpa('POST', '/api/v1/auth/login', ['username' => $username ?? strtoupper(' '.$this->name.' '), 'password' => $password, 'school_id' => 2]);
    }

    private function me(): TestResponse
    {
        return $this->sendSpa('GET', '/api/v1/me');
    }

    private function history(): array
    {
        return $this->db(fn () => DB::table('auth.login_history_t')->where('user_id', $this->id)->orderBy('login_history_id')->pluck('success')->all());
    }

    public function test_login_profile_history_and_logout(): void
    {
        $anonymous = $this->cookies;
        $response = $this->login()->assertOk();
        $response->assertCookie('nara_session');
        $this->assertTrue(Str::isUuid($response->json('data.public_id')));
        $this->assertTrue(Str::isUuid($response->json('data.school.public_id')));
        $response->assertExactJson(['data' => ['username' => $this->name, 'display_name' => $this->name, 'public_id' => $response->json('data.public_id'), 'roles' => ['SCHOOL_ADMIN'], 'school' => ['public_id' => $response->json('data.school.public_id'), 'name' => 'SMP Negeri 46 Surabaya', 'code' => 'SMPN46-SBY']]]);
        $this->assertSame([true], $this->history());
        $this->me()->assertOk()->assertExactJson($response->json());
        $old = $this->cookies;
        $this->sendSpa('POST', '/api/v1/auth/logout')->assertExactJson(['message' => 'Berhasil keluar.']);
        $this->me()->assertUnauthorized();
        $this->cookies = $old;
        $this->me()->assertUnauthorized();
        $this->cookies = $anonymous;
        $this->me()->assertUnauthorized();
    }

    public static function denied(): array
    {
        return ['pending' => [['state' => 'PENDING_ACTIVATION', 'password_hash' => null]], 'suspended' => [['state' => 'SUSPENDED']], 'inactive' => [['state' => 'INACTIVE']], 'disabled' => [['is_active' => false]], 'graduated' => [['state' => 'GRADUATED']], 'transferred' => [['state' => 'TRANSFERRED']], 'mfa' => [['mfa_secret_enc' => 'demo']]];
    }

    #[DataProvider('denied')]
    public function test_denied_state(array $changes): void
    {
        $this->updateUser($changes);
        $this->login()->assertUnauthorized()->assertJsonPath('message', 'Username atau kata sandi tidak sesuai.');
        $this->me()->assertUnauthorized();
        $this->assertSame([false], $this->history());
    }

    public function test_unknown_and_incorrect_password(): void
    {
        $this->login(trim(self::PASS))->assertUnauthorized()->assertJsonPath('message', 'Username atau kata sandi tidak sesuai.');
        $this->login(self::PASS, 'missing-'.$this->name)->assertUnauthorized()->assertJsonPath('message', 'Username atau kata sandi tidak sesuai.');
        $this->assertSame([false], $this->history());
    }

    public function test_rate_limits_and_reset(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->login('x')->assertUnauthorized();
        }
        $this->login()->assertOk();
        for ($i = 0; $i < 5; $i++) {
            $this->login('x')->assertUnauthorized();
        }
        $this->login()->assertStatus(429)->assertHeader('Retry-After');
        config(['nara.ip_limit' => 9]);
        $this->login('x', 'unknown-'.$this->name)->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_disabled_and_role_revocation(): void
    {
        $this->login()->assertOk();
        $this->updateUser(['is_active' => false]);
        $this->me()->assertUnauthorized();
        $this->updateUser(['is_active' => true]);
        $this->me()->assertUnauthorized();
        $this->db(fn () => DB::table('auth.user_role_k')->where('user_id', $this->id)->update(['is_active' => false]));
        $this->sendSpa('GET', '/sanctum/csrf-cookie');
        $this->login()->assertUnauthorized();
    }

    public function test_tenant_rejection(): void
    {
        $this->login()->assertOk();
        config(['nara.schools' => ['127.0.0.1' => $this->otherSchool]]);
        $this->me()->assertUnauthorized();
        $this->login()->assertUnauthorized();
    }

    public function test_csrf_and_validation(): void
    {
        $this->sendSpa('POST', '/api/v1/auth/login', [], false)->assertStatus(419);
        $this->sendSpa('POST', '/api/v1/auth/login', [], true, 'http://asing.invalid')->assertStatus(419);
        $this->sendSpa('POST', '/api/v1/auth/login', [], true, 'http://localhost:3000')->assertUnprocessable();
    }

    public function test_change_password_and_other_sessions(): void
    {
        $this->login()->assertOk();
        $other = $this->cookies;
        $this->cookies = [];
        $this->sendSpa('GET', '/sanctum/csrf-cookie');
        $this->login()->assertOk();
        $new = str_repeat('a ', 50);
        $body = ['current_password' => self::PASS, 'password' => $new, 'password_confirmation' => $new];
        foreach ([['current_password' => 'salah'], ['password_confirmation' => 'beda'], ['password' => self::PASS, 'password_confirmation' => self::PASS], ['password' => 'pendek', 'password_confirmation' => 'pendek']] as $change) {
            $this->sendSpa('PUT', '/api/v1/auth/password', $change + $body)->assertUnprocessable();
        }
        $this->sendSpa('PUT', '/api/v1/auth/password', $body)->assertOk();
        $this->me()->assertOk();
        $this->cookies = $other;
        $this->me()->assertUnauthorized();
        $this->sendSpa('GET', '/sanctum/csrf-cookie');
        $this->login()->assertUnauthorized();
        $this->login($new)->assertOk();
    }

    public function test_legacy_bcrypt_and_leading_zeroes(): void
    {
        $this->name = '000'.(string) abs($this->id);
        $plain = str_repeat('a', 72);
        $this->updateUser(['username' => $this->name, 'password_hash' => Hash::driver('bcrypt')->make($plain)]);
        $this->login($plain.'b')->assertUnauthorized();
        $this->login($plain)->assertOk()->assertJsonPath('data.username', $this->name);
    }

    public function test_password_confirmation_and_csrf_required(): void
    {
        $this->login()->assertOk();
        $this->sendSpa('PUT', '/api/v1/auth/password', [], false)->assertStatus(419);
        $this->sendSpa('POST', '/api/v1/auth/logout', [], false)->assertStatus(419);
        $this->me()->assertOk();
    }
}
