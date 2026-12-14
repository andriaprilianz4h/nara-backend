<?php

namespace App\Domains\Identity\Services;

use App\Domains\Audit\AuditEvent;
use App\Domains\Audit\AuditWriter;
use App\Domains\Identity\Models\Activation;
use App\Domains\Identity\Models\PasswordReset;
use App\Domains\Identity\ResetMail;
use App\Domains\Tenancy\SchoolContext;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

use function Illuminate\Support\defer;

final class RecoveryService
{
    public function __construct(private SchoolContext $context, private AuditWriter $audit) {}

    private function accounts(string $state): Builder
    {
        return User::where('school_id', $this->context->school()->getKey())->where('state', $state)->where('is_active', true)->lockForUpdate();
    }

    private function digest(string $purpose, string $secret): string
    {
        return hash_hmac('sha256', $purpose.':'.$this->context->school()->getKey().':'.$secret, config('app.key'));
    }

    private function unused(User $user, string $model): Builder
    {
        return $model::where('school_id', $user->school_id)->where('user_id', $user->getKey())->where('is_active', true)->whereNull('used_at')->whereNull('revoked_at');
    }

    private function issue(User $user, string $model): array
    {
        $this->unused($user, $model)->update(['revoked_at' => now(), 'is_active' => false]);
        $code = bin2hex(random_bytes(32));
        $expires = $model === Activation::class ? now()->addDays(7) : now()->addMinutes(15);
        $model::create(['school_id' => $user->school_id, 'user_id' => $user->getKey(), 'token_hash' => $this->digest($model, $code), 'expires_at' => $expires]);

        return ['code' => $code, 'expires_at' => $expires->toIso8601String()];
    }

    public function activation(string $uuid): array
    {
        $user = $this->accounts('PENDING_ACTIVATION')->where('public_id', $uuid)->first();
        abort_unless($user, 403);

        $this->audit->record(AuditEvent::ActivationIssued);

        return $this->issue($user, Activation::class);
    }

    public function forgot(string $username): void
    {
        $user = $this->accounts('ACTIVE')->where('username', $username)->first();
        if (! $user || config('mail.default') !== 'smtp' || config('mail.mailers.smtp.transport') !== 'smtp') {
            return;
        }
        try {
            $contacts = json_decode(Crypt::decryptString(config('nara.recovery_contacts')), true, flags: JSON_THROW_ON_ERROR);
            $email = $contacts[$user->public_id] ?? null;
            if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return;
            }
        } catch (Throwable) {
            return;
        }
        $token = $this->issue($user, PasswordReset::class)['code'];
        // Pengiriman hanya setelah respons sukses dan transaksi tenant selesai.
        defer(static function () use ($email, $token): void {
            try {
                Mail::to($email)->send(new ResetMail($token));
            } catch (Throwable) { // Jangan mencatat pesan transport yang dapat memuat token.
            }
        });
    }

    public function revokeResets(User $user): void
    {
        $this->unused($user, PasswordReset::class)->update(['revoked_at' => now(), 'is_active' => false]);
    }

    public function consume(string $username, #[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $password, bool $activation): void
    {
        $model = $activation ? Activation::class : PasswordReset::class;
        $user = $this->accounts($activation ? 'PENDING_ACTIVATION' : 'ACTIVE')->where('username', $username)->first();
        // Kunci akun menyerialkan penerbitan, pencabutan, dan konsumsi. Klaim hanya satu baris.
        if (! $user || $this->unused($user, $model)->where('token_hash', $this->digest($model, $secret))->whereRaw('expires_at > clock_timestamp()')->update(['used_at' => DB::raw('clock_timestamp()'), 'is_active' => false]) !== 1) {
            throw ValidationException::withMessages([$activation ? 'code' : 'token' => ['Kode tidak valid atau sudah kedaluwarsa.']]);
        }
        $user->password_hash = Hash::make($password);
        $user->state = 'ACTIVE';
        $user->saveOrFail();
        $this->revokeResets($user);
        $this->audit->verifiedRecovery($user, $activation);
    }
}
