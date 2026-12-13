<?php

namespace App\Domains\Identity\Console;

use App\Domains\Identity\Services\Passwords;
use App\Domains\Tenancy\SchoolContext;
use App\Domains\Tenancy\SchoolTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\Console\Question\Question;
use Throwable;

final class CreateAdmin extends Command
{
    protected $signature = 'nara:create-admin';

    protected $description = 'Buat administrator sekolah lokal secara interaktif';

    private function hidden(string $label): ?string
    {
        $question = (new Question($label))->setHidden(true)->setHiddenFallback(false)->setTrimmable(false);

        return $this->output->askQuestion($question);
    }

    public function handle(SchoolTransaction $transaction, SchoolContext $context): int
    {
        if (! app()->environment('local')) {
            return self::FAILURE;
        }
        try {
            $code = trim((string) $this->ask('Kode sekolah'));
            $username = Str::lower(trim((string) $this->ask('Nama pengguna')));
            $password = $this->hidden('Kata sandi');
            $confirmation = $this->hidden('Konfirmasi kata sandi');
            if (Validator::make(['username' => $username, 'password' => $password, 'password_confirmation' => $confirmation], ['username' => ['required', 'string', 'max:128', 'not_regex:/\x00/'], 'password' => Passwords::rules()])->fails()) {
                $this->error('Periksa nama pengguna, kata sandi 15 sampai 128 karakter dan konfirmasi.');

                return self::FAILURE;
            }
            $transaction->run((int) config('nara.schools')['127.0.0.1'], function () use ($context, $code, $username, $password): void {
                $school = $context->school();
                abort_unless($code === $school->code, 403);
                $owner = ['school_id' => $school->getKey(), 'username' => $username];
                abort_if(DB::table('auth.user_m')->where($owner)->exists(), 409);
                $role = DB::table('auth.role_m')->where(['school_id' => $school->getKey(), 'code' => 'SCHOOL_ADMIN', 'is_active' => true])->value('role_id');
                abort_unless($role, 403);
                $id = DB::table('auth.user_m')->insertGetId($owner + ['password_hash' => Hash::make($password), 'state' => 'ACTIVE', 'is_active' => true], 'user_id');
                DB::table('auth.user_role_k')->insert(['school_id' => $school->getKey(), 'user_id' => $id, 'role_id' => $role, 'is_active' => true]);
            }, write: true);
            $this->info('Administrator sekolah berhasil dibuat.');

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Gagal membuat akun. Periksa sekolah, peran, keunikan nama pengguna dan dukungan input tersembunyi.');

            return self::FAILURE;
        }
    }
}
