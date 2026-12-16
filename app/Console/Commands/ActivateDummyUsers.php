<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Tenancy\SchoolTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class ActivateDummyUsers extends Command
{
    protected $signature = 'nara:activate-dummy
                            {--school=1 : ID sekolah}
                            {--prefix=dummy.petugas. : Prefix username}
                            {--confirm-uat : Konfirmasi database UAT terisolasi}';

    protected $description =
    'Aktivasi akun dummy dan generate password untuk UAT NARA';

    public function handle(): int
    {
        // Hanya di lingkungan development atau testing.
        if (! app()->environment('local', 'testing')) {
            $this->error(
                'Command hanya diperbolehkan pada local atau testing.'
            );

            return self::FAILURE;
        }

        if (! $this->option('confirm-uat')) {
            $this->error(
                'Gunakan --confirm-uat hanya jika database benar-benar terisolasi.'
            );

            return self::FAILURE;
        }

        $schoolId = (int) $this->option('school');
        $prefix = (string) $this->option('prefix');
        $this->info('Memulai aktivasi akun dummy...');
        $this->line('Environment : ' . app()->environment());
        $this->line('School ID   : ' . $schoolId);
        $this->line('Prefix      : ' . $prefix);

        // Jangan izinkan aktivasi akun pengguna sebenarnya.
        if (! preg_match('/^dummy\.[a-zA-Z0-9.]*$/', $prefix)) {
            $this->error(
                'Prefix username harus dimulai dengan dummy.'
            );

            return self::FAILURE;
        }

        try {
            $results = app(SchoolTransaction::class)->run(
                $schoolId,
                function () use ($schoolId, $prefix) {

                    // Pelaporan harus nonaktif selama provisioning.
                    $reporting = DB::table('system.setting_m')
                        ->where('school_id', $schoolId)
                        ->where('key', 'reporting_active')
                        ->where('is_active', true)
                        ->value('value');

                    if (json_decode($reporting ?? 'false') === true) {
                        throw new RuntimeException(
                            'Nonaktifkan pelaporan sebelum aktivasi akun UAT.'
                        );
                    }

                    $users = DB::table('auth.user_m')
                        ->where('school_id', $schoolId)
                        ->where('username', 'like', $prefix . '%')
                        ->where('state', 'PENDING_ACTIVATION')
                        ->where('is_active', true)
                        ->lockForUpdate()
                        ->get(['user_id', 'username']);

                    $results = [];
                    $this->info(
                        'Jumlah akun ditemukan: ' . $users->count()
                    );
                    foreach ($users as $user) {

                        $password = Str::password(
                            length: 20,
                            letters: true,
                            numbers: true,
                            symbols: true,
                            spaces: false
                        );
                        $this->info(
                            'Jumlah akun ditemukan: ' . $users->count()
                        );
                        $updated = DB::table('auth.user_m')
                            ->where('school_id', $schoolId)
                            ->where('user_id', $user->user_id)
                            ->where('state', 'PENDING_ACTIVATION')
                            ->update([
                                'password_hash' => Hash::make($password),
                                'state' => 'ACTIVE',
                                'updated_at' => now(),
                            ]);

                        if ($updated !== 1) {
                            throw new RuntimeException(
                                'Aktivasi akun dummy gagal.'
                            );
                        }

                        $results[] = [
                            'user_id' => $user->user_id,
                            'username' => $user->username,
                            'password' => $password,
                            'status' => 'ACTIVE',
                        ];
                    }

                    return $results;
                },
                write: true
            );
        } catch (\Throwable $exception) {
            $this->error(
                'Aktivasi gagal. Periksa struktur database dan mekanisme aktivasi existing.'
            );

            return self::FAILURE;
        }

        if (empty($results)) {
            $this->warn(
                'Tidak ditemukan akun dummy yang menunggu aktivasi.'
            );

            return self::SUCCESS;
        }

        $this->newLine();

        $this->info('NARA — DUMMY USER ACTIVATION');

        $this->table(
            [
                'User ID',
                'Username',
                'Password',
                'Status',
            ],
            $results
        );

        $this->info(
            count($results) . ' akun berhasil diaktifkan.'
        );

        $this->warn(
            'Simpan password dengan aman. Password hanya ditampilkan sekali.'
        );

        return self::SUCCESS;
    }
}
