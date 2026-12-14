# Progres Backend NARA

## Student Batch 02 dan diagnostik backend · 15 Desember 2026

- BE-NARA-017 dan BE-NARA-018 selesai. Jalur anonim dan rahasia menolak pengiriman dengan 503 sampai BE-NARA-023 dan BE-NARA-039 menyediakan routing dan konfigurasi sekolah. Skenario pengiriman berhasil memakai pengganti routing khusus tes.
- Endpoint dan contoh Hoppscotch tersedia di [dokumentasi Batch 02](docs/student-batch-02.md). Riwayat siswa memakai sesi dan hanya memuat laporan rahasia milik sendiri.
- Intelephense 1.18.5 menerbitkan diagnostik untuk 113 file PHP backend dengan dependensi Composer terindeks. Hasilnya 0 error dan 0 peringatan. Panel Problems pada sesi IDE pengguna belum diverifikasi.
- Tes PostgreSQL development dengan rollback lulus, 63 tes dan 2.369 asersi. Pemeriksaan database melaporkan RLS aktif pada 76/76 tabel. Route list, Composer validate dan Pint lulus.

## Student Batch 01 · 14 Desember 2026

- BE-NARA-016 selesai. GET /api/v1/reports/references mengembalikan tiga kelompok aktif per sekolah dan pilihan Belum tahu menggunakan OTHER aktif atau lokasi kosong. Hak master hanya SELECT, sehingga filter baris nonaktif diuji dengan SELECT sintetis dan isolasi sekolah melalui HTTP.
- BE-NARA-038 selesai untuk cakupan V1. AuditWriter melakukan INSERT saja dalam transaksi tenant untuk login berhasil, logout, perubahan peran, aktivasi, sandi dan akses dashboard. GET /api/v1/audit/events menolak tamu (401) dan akses tanpa izin atau view (403). nara_app hanya punya INSERT pada tiga tabel audit. Tidak ada pembacaan tabel dasar.
- Validasi aktual 56 tes lulus dengan 2.073 asersi. Rollback PostgreSQL lokal, file session/cache terisolasi, queue sync, 76/76 RLS, 15 rute API. Composer validate dan Pint file implementasi lulus. Pint global gagal pada nara-uat.php di luar batch.
- [Kontrak OpenAPI](docs/openapi-student-batch-01.yaml) dan [contoh Hoppscotch](docs/student-batch-01.md). Respons audit 200 dan Hoppscotch Desktop belum diuji langsung. Langkah berikutnya menunggu persetujuan izin audit.read dan view tersaring audit.events_v melalui migrasi terpisah. Tidak ada DDL yang diterapkan.

## BE-NARA-015 — Dashboard siswa · 14 Desember 2026

**Selesai di backend.** BE-NARA-004 tersedia. GET /api/v1/dashboards/student memakai sesi Sanctum, konteks sekolah dan izin dashboard.view serta READ_OWN pada peran STUDENT yang sama. Profil siswa aktif ditentukan dari sesi. Ringkasan menghitung laporan rahasia, cerita dan konsultasi REQUESTED aktif. Tidak mengambil isi cerita, laporan anonim atau catatan konseling.

- File terkait meliputi app/Domains/Dashboard, UserPolicy, routes/api.php, StudentDashboardTest dan [kontrak frontend](docs/openapi-student-dashboard.yaml).
- Tiga tes khusus lulus dengan 100 asersi. Dua siswa, manipulasi ID, data nonaktif, laporan anonim, ringkasan kosong, tamu, peran lain dan lintas sekolah diuji. Suite lengkap lulus 50 tes dengan 1.689 asersi. Transaksi nara di-rollback dan jumlah baris enam tabel kembali ke baseline. RLS aktif 76/76.
- Composer validate, pemeriksaan rute, parsing YAML dan Pint file terkait lulus. Pint seluruh proyek gagal hanya pada nara-uat.php yang tidak diubah. Integrasi Nuxt belum diuji.
- Berikutnya BE-NARA-016 — Report Reference Data. Konfirmasikan bila definisi konsultasi tertunda mencakup status lain selain REQUESTED.

## BE-NARA-005 — Aktivasi dan pemulihan akun · 13 Desember 2026

**Implementasi dan pengujian lokal selesai. Penggunaan operasional menunggu izin dan kanal privat.** [Kontrak dan konfigurasi FE](docs/recovery.md).

- Empat endpoint POST untuk penerbitan aktivasi, aktivasi, permintaan reset dan konsumsi reset. Kode 7 hari dan token 15 menit memakai HMAC terpisah, pencabutan, penguncian akun serta klaim sekali pakai. Kontrak autentikasi, RBAC dan RLS dipertahankan.
- Perubahan di app/Domains/Identity (RecoveryController, RecoveryRequest, RecoveryResource, RecoveryService, Activation, PasswordReset, ResetMail, ChangePasswordAction), UserPolicy, ResolveSchoolContext, AppServiceProvider, routes/api.php, config/nara.php, .env.example dan tests (DevelopmentDatabaseTestCase, AuthenticationTest, RecoveryScenarios).
- Hasil aktual 47 tes lulus, 1.589 asersi. Transaksi sintetis di-rollback pada nara. Sebelum dan sesudah terdapat 7 akun, 0 aktivasi, 0 reset untuk sekolah pilot. RLS aktif 76/76. Composer validate, route:list dan Pint kode aplikasi serta tes lulus. Pint seluruh proyek gagal pada format nara-uat.php yang tidak diubah.
- Izin usulan users.activate belum ada. Penerbitan nyata ditolak 403. Izin sintetis hanya dipasang di transaksi tes. SMTP dan peta kontak terverifikasi terenkripsi belum dikonfigurasi oleh task ini. Email disimulasikan. Dua Fiber dalam transaksi yang sama membuktikan satu klaim berhasil saat eksekusi diselingi. Balapan dua koneksi PostgreSQL independen belum diuji karena fixture tidak di-commit.
- Berikutnya BE-NARA-006 — User & Role Management. Konfirmasikan izin penerbit, kontak pemulihan, dan pengiriman privat sebelum UAT.

## BE-NARA-004 — Dynamic RBAC dan navigasi · 13 Desember 2026

**Implementasi selesai.** DB-NARA-011 terverifikasi pada PostgreSQL development. RLS aktif pada 76/76 tabel dalam 11 schema termasuk keempat tabel baru. Baseline pilot berisi 18 menu, 34 relasi peran-menu dan 18 relasi menu-izin.

- GET /api/v1/me/permissions dan GET /api/v1/me/navigation menggunakan sesi Sanctum, izin account.self dan kebijakan pemilik akun. Kontrak BE-NARA-003 dipertahankan. Lihat [OpenAPI RBAC](docs/openapi-rbac.yaml).
- Setiap peran harus memenuhi seluruh izin menu beserta induknya sebelum hasil digabung. Tidak ada pengecualian SUPER_ADMIN. Gate dan AccessPolicy memeriksa kepemilikan, penugasan atau akses agregat.
- RoleChanges mencatat perubahan dan riwayat dalam satu transaksi. Delegasi roles.delegate ditolak secara default. Tidak ada endpoint perubahan hak. Persetujuan delegasi hanya disimulasikan dalam tes.
- Pengujian aktual memakai file session/cache dan antrean sync. Seluruh 42 tes lulus dengan 1.311 asersi, termasuk tujuh peran, 401/403, penolakan lintas sekolah, pencabutan akses, penugasan, rollback audit dan regresi autentikasi. Kasus menu nonaktif, grup kosong dan syarat antarperan diuji di memori karena tabel konfigurasi menu hanya dapat dibaca. Data sintetis PostgreSQL di-rollback. Jumlah pengguna dan relasi peran tetap tujuh masing-masing, riwayat peran tetap kosong.
- Composer validate, route:list, nara:check-database, parsing YAML dan referensi lokal lulus. Pint untuk app, bootstrap/app.php, config, routes dan tests lulus. Pint seluruh proyek gagal pada format nara-uat.php yang tidak diubah.
- Belum diverifikasi melalui Nuxt. Integrasi FE-NARA-004 berjalan terpisah. Tidak ada perubahan pada frontend, DDL atau kontrak bersama.

**Lanjutan historis** — BE-NARA-005, aktivasi akun dan pemulihan kata sandi. Kebijakan delegasi masih memerlukan persetujuan sebelum pengelolaan peran dibuka.

## BE-NARA-006 — User & Role Management · 14 Desember 2026

**Dikonfirmasi.** Endpoint user dan role management telah diimplementasi.

- GET /api/v1/users — daftar pengguna sekolah terkini.
- GET /api/v1/users/{id} — detail pengguna (akun sendiri atau manage).
- GET /api/v1/users/{id}/roles — daftar peran aktif pengguna.
- PUT /api/v1/users/{id}/roles — perbarui peran (transaksi, account.manage).
- PATCH /api/v1/users/{id}/state — ubah status akun (account.manage, tidak boleh sendiri).
- Policy `roles.delegate` ditolak secara default (belum ada kebijakan resmi).
- 63 tes lulus (2369 asersi), Pint lulus, composer valid, nara:check-database OK (76/76 RLS).

## BE-NARA-007 — School Profile Management · 14 Desember 2026

**Dikonfirmasi.** PATCH /api/v1/school/profile untuk ubah nama sekolah.

- `school.profile.update` policy (MANAGE_CONFIG untuk SUPER_ADMIN/SCHOOL_ADMIN).
- Validasi nama kosong ditolak, perubahan sekolah lain gagal via konteks sekolah.
- Pint lulus, composer valid, 54 tes non-PostgresTest lulus.
  (PostgresTest gagal pra-existing, tidak terkait perubahan ini)

Status 40 dokumen task pada catatan awal belum diaudit menyeluruh.
