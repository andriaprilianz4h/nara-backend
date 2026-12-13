<?php

namespace App\Console\Commands;

use App\Domains\Tenancy\SchoolContext;
use App\Domains\Tenancy\SchoolTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class CheckDatabase extends Command
{
    protected $signature = 'nara:check-database';

    protected $description = 'Periksa PostgreSQL, RLS dan sekolah pilot dalam transaksi baca-saja';

    public function handle(SchoolTransaction $transaction, SchoolContext $context): int
    {
        try {
            if (DB::getDriverName() !== 'pgsql' || DB::connection()->getConfig('username') === 'postgres') {
                $this->error('Gunakan pgsql dan akun aplikasi terbatas.');

                return self::FAILURE;
            }
            $login = DB::selectOne("SELECT current_database() AS db, current_user AS account, current_setting('server_version') AS version, rolsuper OR rolbypassrls AS privileged FROM pg_roles WHERE rolname=current_user");
            $this->info('Koneksi PostgreSQL (pgsql) berhasil');
            $this->line("Versi PostgreSQL  {$login->version}");
            $this->line("Database  {$login->db}");
            $this->line("Pengguna koneksi  {$login->account}");
            if ($login->privileged) {
                $this->error('Akun koneksi memiliki hak berlebih.');

                return self::FAILURE;
            }

            return $transaction->run((int) config('nara.schools')['127.0.0.1'], function () use ($context): int {
                $stats = DB::selectOne(<<<'SQL'
SELECT current_user AS effective_role,
       current_setting('nara.school_id') AS tenant,
       count(DISTINCT n.oid) AS schemas,
       count(c.oid) AS tables,
       count(c.oid) FILTER (WHERE n.nspname='auth' AND c.relname IN
           ('menu_m','role_menu_k','menu_permission_k','user_role_history_t')
           AND c.relrowsecurity AND row_security_active(c.oid)) AS rbac,
       count(c.oid) FILTER (WHERE c.relrowsecurity AND row_security_active(c.oid)) AS secured
FROM pg_namespace n
LEFT JOIN pg_class c ON c.relnamespace=n.oid AND c.relkind IN ('r','p')
WHERE n.nspname IN ('school','master','auth','reporting','case_management','counseling',
                    'wellbeing','education','notification','audit','system')
SQL);
                $school = $context->school();
                $secure = $stats->tables > 0 && $stats->secured === $stats->tables;
                $this->table(['Pemeriksaan', 'Hasil'], [
                    ['Role efektif', $stats->effective_role],
                    ['RLS', ($secure ? 'Aktif' : 'Tidak lengkap')." ($stats->secured/$stats->tables)"],
                    ['DB-NARA-011 RLS', $stats->rbac.'/4'],
                    ['Schema aplikasi', $stats->schemas],
                    ['Tabel aplikasi', $stats->tables],
                    ['Konteks sekolah', $stats->tenant],
                    ['Kode sekolah', $school->code],
                    ['Nama sekolah', $school->name],
                ]);

                return $secure && $stats->schemas === 11 && $stats->tables === 76 && $stats->rbac === 4 && (int) $stats->tenant === $school->getKey() ? self::SUCCESS : self::FAILURE;
            });
        } catch (Throwable) {
            $this->error('Pemeriksaan gagal. Periksa koneksi, keanggotaan nara_app, baseline dan sekolah aktif.');

            return self::FAILURE;
        }
    }
}
