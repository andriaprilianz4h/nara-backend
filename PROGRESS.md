# Progres Backend NARA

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

Status 40 dokumen task pada catatan awal belum diaudit menyeluruh.
