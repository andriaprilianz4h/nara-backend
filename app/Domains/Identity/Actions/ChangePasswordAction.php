<?php

namespace App\Domains\Identity\Actions;

use App\Domains\Audit\AuditEvent;
use App\Domains\Audit\AuditWriter;
use App\Domains\Identity\Requests\ChangePasswordRequest;
use App\Domains\Identity\Services\Passwords;
use App\Domains\Identity\Services\RecoveryService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class ChangePasswordAction
{
    public function __construct(private Passwords $passwords, private RecoveryService $recovery, private AuditWriter $audit) {}

    public function __invoke(ChangePasswordRequest $request): void
    {
        $user = $request->user();
        $old = $user->getAuthPassword();
        if (! $this->passwords->check($request->validated('current_password'), $old)) {
            throw ValidationException::withMessages(['current_password' => ['Kata sandi saat ini tidak sesuai.']]);
        }
        $hash = Hash::make($request->validated('password'));
        $updated = $user->newQuery()->whereKey($user->getKey())->where('school_id', $user->school_id)->where('password_hash', $old)->where('state', 'ACTIVE')->where('is_active', true)->whereNull('mfa_secret_enc')->update(['password_hash' => $hash]);
        abort_unless($updated === 1, 409);
        $this->recovery->revokeResets($user);
        $this->audit->record(AuditEvent::PasswordChanged);
        $user->password_hash = $hash;
        $request->session()->regenerate(true);
    }
}
