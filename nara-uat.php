<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$mode = $argv[1] ?? 'create';
if (! in_array($mode, ['create', 'check', 'disable'], true) || ! is_file('artisan')) {
    exit("Jalankan dari nara-backend: php PATH/nara-uat.php [create|check|disable]\n");
}
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('local')) {
    fwrite(STDERR, "Hanya untuk APP_ENV=local.\n");
    exit(1);
}
$accounts = [
    ['uji.super', 'SUPER_ADMIN', null],
    ['uji.admin', 'SCHOOL_ADMIN', null],
    ['uji.kepsek', 'PRINCIPAL', 'Kepala Sekolah'],
    ['uji.bk', 'COUNSELOR', 'Guru BK'],
    ['uji.wali', 'HOMEROOM_TEACHER', 'Wali Kelas'],
    ['uji.petugas', 'CASE_OFFICER', 'Petugas Kasus'],
    ['99000001', 'STUDENT', 'Siswa'],
];
$step = 'koneksi PostgreSQL';
try {
    $db = DB::connection();
    $db->disableQueryLog();
    $requireOk = static function ($ok) {
        if (! $ok) {
            throw new RuntimeException('guard');
        }
    };
    $requireOk($db->getDriverName() === 'pgsql' && in_array($db->getConfig('host'), ['127.0.0.1', 'localhost'], true) && (int) $db->getConfig('port') === 5432);
    $result = $db->transaction(function () use ($db, $mode, $accounts, &$step, $requireOk) {
        $step = 'target nara / nara_dev';
        $requireOk((int) $db->scalar("SELECT count(*) FROM pg_roles WHERE rolname=session_user AND session_user='nara_dev' AND current_database()='nara' AND NOT rolsuper AND NOT rolbypassrls AND inet_server_port()=5432") === 1);
        $db->statement('SET LOCAL ROLE nara_app');
        $db->statement("SET LOCAL nara.school_id = '1'");
        $step = 'RLS dan sekolah pilot';
        foreach (['auth.user_m', 'auth.role_m', 'auth.user_role_k', 'school.school_m', 'school.student_m', 'school.employee_m'] as $t) {
            $requireOk((int) $db->scalar('SELECT row_security_active(?::regclass)::int', [$t]) === 1);
        }
        $requireOk((int) $db->scalar("SELECT count(*) FROM school.school_m WHERE school_id=1 AND code='SMPN46-SBY' AND is_active") === 1);
        $out = [];
        foreach ($accounts as $i => [$username,$role,$label]) {
            $step = "role aktif $role";
            $rid = $db->scalar('SELECT role_id FROM auth.role_m WHERE school_id=1 AND code=? AND is_active', [$role]);
            $requireOk($rid !== null);
            $tag = 'dc6f1324-f768-42ef-835b-38b5c9d8180'.$i;
            $step = "kepemilikan akun $username (nama harus bebas atau milik skrip ini)";
            $u = $db->selectOne('SELECT user_id,state,is_active,(public_id=?::uuid)::int AS tagged FROM auth.user_m WHERE school_id=1 AND username=? FOR UPDATE', [$tag, $username]);
            $pw = null;
            if (! $u) {
                if ($mode !== 'create') {
                    $out[] = [$username, $role, 'BELUM ADA', null];

                    continue;
                }
                $step = "pembuatan $username";
                $pw = 'U!9a'.bin2hex(random_bytes(12));
                $hash = Hash::make($pw);
                $requireOk(Hash::check($pw, $hash));
                $id = $db->scalar("INSERT INTO auth.user_m(school_id,public_id,username,password_hash,state) VALUES(1,?::uuid,?,?,'ACTIVE') RETURNING user_id", [$tag, $username, $hash]);
                $db->insert('INSERT INTO auth.user_role_k(school_id,user_id,role_id) VALUES(1,?,?)', [$id, $rid]);
                if ($label !== null) {
                    $sql = $role === 'STUDENT' ? 'INSERT INTO school.student_m(school_id,user_id,nis,full_name) VALUES(1,?,?,?)' : 'INSERT INTO school.employee_m(school_id,user_id,staff_no,full_name) VALUES(1,?,?,?)';
                    $db->insert($sql, [$id, $username, 'Uji NARA '.$label]);
                }
                $status = 'DIBUAT';
            } else {
                $requireOk((int) $u->tagged === 1);
                $id = $u->user_id;
                $status = $u->is_active ? $u->state : 'NONAKTIF';
            }
            if ($mode === 'disable') {
                $db->update("UPDATE auth.user_m SET state='INACTIVE',is_active=false,updated_at=now() WHERE school_id=1 AND user_id=?", [$id]);
                $status = 'NONAKTIF';
            } else {
                $step = "verifikasi role $username";
                $roles = $db->select('SELECT role_id FROM auth.user_role_k WHERE school_id=1 AND user_id=? AND is_active', [$id]);
                $requireOk(count($roles) === 1 && (int) $roles[0]->role_id === (int) $rid);
                if ($label !== null) {
                    $step = "verifikasi profil $username";
                    $profile = $role === 'STUDENT' ? 'school.student_m' : 'school.employee_m';
                    $requireOk((int) $db->scalar("SELECT count(*) FROM $profile WHERE school_id=1 AND user_id=? AND is_active", [$id]) === 1);
                }
            }
            $out[] = [$username, $role, $status, $pw];
        }
        $step = 'commit';

        return $out;
    });
    echo "SMPN46-SBY | Simpan sandi baru secara privat. Jangan kirim output ke chat.\n";
    foreach ($result as [$name,$role,$status,$pw]) {
        printf("%-15s %-18s %-12s %s\n", $name, $role, $status, $pw ?? '');
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Gagal pada tahap: $step. Periksa konfigurasi, konflik akun/profil atau hak akses. Kode: ".$e->getCode()."\n");
    exit(1);
}
