# NARA API

Laravel 12, PHP 8.2.34 dengan pdo_pgsql, Composer 2.8.5, PostgreSQL, sesi dan cache file, serta antrean sinkron. Zona waktu Asia/Jakarta.

## Menjalankan secara lokal

Dari nara-backend di PowerShell, jalankan composer install. Untuk instalasi baru tanpa .env, jalankan kedua perintah ini sekali.

```powershell
Copy-Item .env.example .env -ErrorAction Stop
php artisan key:generate
```

Pertahankan kunci yang sudah dibuat. Gunakan database pengembangan dengan baseline dari ../nara-database/ddl/NARA-v1.sql. Jangan jalankan migrasi Laravel. DDL membuat role tingkat klaster sehingga perlu koordinasi dengan pengelola database jika role sudah ada.

- Isi DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME dan DB_PASSWORD di .env. Gunakan akun LOGIN NOINHERIT anggota nara_app, tanpa kepemilikan tabel, superuser atau BYPASSRLS. nara_app sendiri NOLOGIN.
- Sesuaikan NARA_SCHOOL_ID dengan school.school_m untuk SMPN46-SBY. Nilai awal 1 mengikuti baseline kosong. Host pilot 127.0.0.1 dan alias localhost pada lingkungan local atau testing merujuk ke sekolah yang sama. Abaikan school_id dari klien.
- Gunakan SESSION_DRIVER=file, CACHE_STORE=file, QUEUE_CONNECTION=sync dan SESSION_ENCRYPT=true. Pastikan storage/framework/sessions dan storage/framework/cache/data dapat ditulis. Gunakan SESSION_SECURE_COOKIE=true pada HTTPS.
- Sesuaikan SPA_ORIGIN dan SANCTUM_STATEFUL_DOMAINS jika port SPA berbeda dari 3000. Gunakan host yang sama dan kirim cookie beserta Origin atau Referer.

```powershell
php artisan config:clear
php artisan serve --host=127.0.0.1 --port=8000
```

## Rute

| GET | Fungsi |
| --- | --- |
| /api/v1/health | Liveness tanpa sesi, mengembalikan data.status ok tanpa menguji koneksi database |
| /api/v1/school/profile | Profil sekolah aktif tanpa sesi. data memuat public_id (UUID), code dan name |
| /sanctum/csrf-cookie | Inisialisasi CSRF SPA. Kirim nilai XSRF-TOKEN yang telah didekode melalui X-XSRF-TOKEN untuk operasi tulis mendatang |
| /api/v1/me | Sesi nara_session HttpOnly melalui Sanctum. Tanpa sesi mendapat 401 |

Login tersedia melalui POST /api/v1/auth/login. Lihat [panduan autentikasi](docs/authentication.md) dan [usulan OpenAPI](docs/openapi-auth.yaml). Cookie CSRF saja tidak mengautentikasi. Respons v1 memakai data atau message, errors dan request_id. Pelaporan exception mentah dimatikan untuk melindungi data sensitif.

Jalankan php artisan nara:check-database untuk memeriksa versi, akun koneksi, role efektif, RLS, 11 schema, 76 tabel dan sekolah aktif. Kode keluar 1 menandakan pemeriksaan gagal atau baseline tidak sesuai. Perhitungan hanya mencakup schema aplikasi NARA-v1 dan DB-NARA-011. Lihat [kontrak RBAC dan navigasi](docs/openapi-rbac.yaml). Profil sekolah merupakan tambahan BE-NARA-002 yang belum tercantum di OpenAPI bersama.

PilotHost mencocokkan host secara persis dengan config/nara.php. Host asing mendapat 403. ResolveSchoolContext mengisi SchoolContext yang terikat pada request dan dibersihkan dalam finally. Transaksi tulis hanya digunakan untuk login, ganti kata sandi dan pembuatan admin lokal. Domain Tenancy menetapkan SET LOCAL ROLE nara_app dan set_config lokal sebelum autentikasi. Domain Identity hanya mengeluarkan public_id, username, display_name, kode peran aktif dan profil sekolah publik. DDL tidak memiliki display_name. Urutan sementara adalah full_name siswa aktif, pegawai aktif, lalu username. Policy hanya mengizinkan pemilik aktif di sekolah tersebut.

## Pengujian

Jalankan tes secara serial dari nara-backend. PHPUnit menggunakan koneksi dari konfigurasi development yang sudah ada. Tidak perlu membuat database tambahan, menjalankan migrasi, mengimpor fixture, memasang Docker atau mengaktifkan Redis.

Target yang diizinkan adalah PostgreSQL lokal 127.0.0.1 port 5432, database nara, akun nara_dev dan role efektif nara_app. Tes menolak koneksi berbeda dan memeriksa RLS sebelum menulis. Sekolah pilot harus aktif dengan kode SMPN46-SBY serta role STUDENT dan SCHOOL_ADMIN tersedia.

Setiap tes database membuka transaksi luar, menyisipkan data sintetis ber-ID eksplisit dan menjalankan operasi tenant melalui savepoint. Setelah tes, transaksi luar di-rollback dan keberadaan sekolah sintetis diperiksa kembali. Sesi, log anonim dan cache tes menggunakan direktori sementara terpisah. Jangan jalankan tes paralel atau menambahkan perintah commit manual.

```powershell
php artisan config:clear
php artisan test
composer validate
vendor/bin/pint --test
```

Pembuatan administrator lokal merupakan operasi terpisah yang persisten dan interaktif melalui php artisan nara:create-admin. Perintah ini tidak dipanggil oleh tes.
Composer audit melaporkan PKSA-dsy9-9bhh-pkx6 pada Pint 1.30.4 (alat pengembangan). Versi perbaikan 1.32.2 memerlukan PHP 8.3. Gunakan hanya pada kode tepercaya. Evaluasi lingkungan tooling terpisah sebelum CI eksternal.





