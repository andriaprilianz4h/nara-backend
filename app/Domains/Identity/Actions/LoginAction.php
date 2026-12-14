<?php

namespace App\Domains\Identity\Actions;

use App\Domains\Audit\AuditEvent;
use App\Domains\Audit\AuditWriter;
use App\Domains\Identity\AuthenticatedUserResource;
use App\Domains\Identity\Identity;
use App\Domains\Identity\Requests\LoginRequest;
use App\Domains\Identity\Services\LoginHistoryService;
use App\Domains\Identity\Services\Passwords;
use App\Domains\Identity\WebSession;
use App\Domains\Tenancy\SchoolContext;
use App\Http\ApiError;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;

final class LoginAction
{
    public function __construct(private SchoolContext $context, private LoginHistoryService $history, private Passwords $passwords, private AuditWriter $audit) {}

    public function __invoke(LoginRequest $request): AuthenticatedUserResource|JsonResponse
    {
        abort_unless($request->hasSession(), 419);
        $school = $this->context->school()->getKey();
        $username = $request->validated('username');
        $ip = 'login:ip:'.hash_hmac('sha256', (string) $request->ip(), config('app.key'));
        $account = 'login:user:'.hash_hmac('sha256', json_encode([$school, $username, $ip], JSON_THROW_ON_ERROR), config('app.key'));
        // Reservasi sebelum pemeriksaan hash juga membatasi percobaan paralel.
        foreach ([$ip => config('nara.ip_limit'), $account => config('nara.login_limit')] as $key => $limit) {
            if (RateLimiter::hit($key, 60) > max(1, $limit)) {
                if ($key === $account) {
                    RateLimiter::decrement($ip);
                }

                return ApiError::make(429, 'Terlalu banyak percobaan. Coba lagi nanti.', [], ['Retry-After' => max(1, RateLimiter::availableIn($key))]);
            }
        }
        $user = User::where('school_id', $school)->where('username', $username)->first();
        $valid = $this->passwords->check($request->validated('password'), $user?->getAuthPassword());
        $success = $valid && $user && $user->can('view', $user) && $user->mfa_secret_enc === null && Identity::roles($user) !== [];
        $this->history->record($user, $success);
        if (! $success) {

            // Respons biasa agar riwayat kegagalan tetap di-commit.
            return ApiError::make(401, 'Username atau kata sandi tidak sesuai.');
        }
        $identity = Identity::fromUser($user);
        RateLimiter::clear($account);
        RateLimiter::decrement($ip);
        $guard = WebSession::guard();
        $guard->login($user, false);
        $this->audit->record(AuditEvent::Login);
        $request->session()->regenerate(true);
        $request->session()->put('password_hash_web', $guard->hashPasswordForCookie($user->getAuthPassword()));

        return new AuthenticatedUserResource($identity);
    }
}
