# Progres Backend NARA

## BE-NARA-033/034 · API baca publik Ruang Belajar · 16 Desember 2026

- Selesai untuk akses baca publik: `GET /api/v1/education/categories`, `GET /api/v1/education` (filter kategori, pencarian judul, pagination 12 item), `GET /api/v1/education/{id}`, dan `GET /api/v1/faq`. Query dibatasi tenant, kategori aktif, konten aktif yang telah terbit, dan FAQ aktif. Respons hanya memakai field publik; `employee_id`, `object_key`, path storage, dan media yang belum aman tidak dikirim. Tes `PublicEducationTest` lulus 2/2 (89 asersi), termasuk draft, terbit mendatang, kategori nonaktif, field filtering, FAQ arsip, dan isolasi FAQ sekolah.
- Kesiapan data development dibaca tanpa perubahan: enam kategori aktif (`BULLYING`, `PREVENTION`, `CYBERBULLYING`, `MENTAL_HEALTH`, `FRIENDSHIP`, `REPORTING`), 30 materi telah terbit, 15 FAQ aktif, nol media `CLEAN`. Tidak ada delivery media edukasi atau pipeline scan yang tersedia; endpoint file tidak dibuka. Administrasi konten dan FAQ serta review penerbitan sekolah masih menjadi tahap berikutnya.
- Route inspection, pemeriksaan sintaks, Pint file terkait dan `composer validate` lulus; Composer menampilkan peringatan kepemilikan Git, manifest valid. Pemeriksaan database dan tes backend penuh untuk perubahan ini **belum dijalankan ulang** karena terminal Windows gagal membuat proses (`CreateProcessWithLogonW failed: 1909`). Tes backend penuh sebelumnya pada task Konsultasi mencatat 75 lulus dan 6 gagal pada ekspektasi routing laporan yang sudah aktif.
- Berikutnya: verifikasi full backend suite dan database saat terminal pulih, siapkan kebijakan dan layanan media terpisah sebelum video/infografis diaktifkan, lalu lanjutkan administrasi BE-NARA-033/034 sesuai izin dan review sekolah.

## BE-NARA-030 · Pengajuan Konsultasi BK · 16 Desember 2026

- Endpoint siswa ditambahkan: `POST /api/v1/consultations`, `GET /api/v1/me/consultations`, dan `POST /api/v1/consultations/{id}/cancel`. Master topik existing dipakai. Pengajuan membutuhkan sesi, izin STUDENT `SUBMIT_OWN`, profil siswa aktif, topik aktif, waktu mendatang, dan BK aktif pada kelas siswa. Status awal `REQUESTED` bukan jadwal; pembatalan hanya untuk permintaan milik siswa berstatus `REQUESTED`. Perubahan konsultasi dan riwayat dilakukan atomik, tanpa assignment otomatis. Respons siswa hanya berisi topik, waktu, dan status publik.
- Tes `ConsultationTest` sintetis rollback lulus (1 tes, 49 asersi): validasi, BK tidak tersedia, pembuatan, riwayat, kepemilikan antar siswa, pembatalan, dan histori. Route inspection, pemeriksaan database (RLS 76/76), dan Pint pada file berubah lulus. `composer validate` menyatakan manifest valid dengan peringatan kepemilikan Git.
- Tes backend penuh: 75 lulus, 6 gagal pada tes routing laporan lama yang mengharapkan pelaporan tertutup, sementara konfigurasi routing development saat ini aktif. Kegagalan itu tidak berada pada endpoint konsultasi. Tidak ada perubahan DDL atau migrasi.
- Berikutnya: uji UAT tenant terisolasi bersama frontend, lalu BE-NARA-031 untuk jadwal yang benar-benar dikonfirmasi dan BE-NARA-032 untuk tindak lanjut sesuai izin. Status UAT **belum diverifikasi**.

## Perbaikan sintaks ActivateDummyUsers · 16 Desember 2026

- Baris kosong sebelum `<?php` dihapus agar deklarasi namespace valid. Fixture routing disesuaikan untuk key `reporting_active` yang sudah ada, selalu dalam transaksi rollback. Pemeriksaan sintaks, Pint, dan 80 tes (3.024 asersi) lulus; command aktivasi akun dummy tidak dijalankan. Task berikutnya tetap mengikuti dependensi routing dan persetujuan UAT yang tercatat di bawah.

## Administrasi routing pelaporan · 16 Desember 2026

- BE-NARA-013 (administrasi tim/anggota terkait routing), BE-NARA-023 (administrasi aturan), dan BE-NARA-039 (readiness serta penonaktifan) tersedia pada API. Routing assignment yang sudah ada tetap dipakai; audit perubahan append-only. Tes sintetis memakai rollback transaksi.
- Aktivasi masih **BLOCKED**: DDL V1 tidak mempunyai bukti persetujuan resmi, SOP, atau uji privasi; tidak ada tenant UAT terisolasi. Status publik tetap fail-closed dan flag sekolah pilot tidak diubah. Detail di `docs/report-routing-administration.md`.
- Berikutnya: keputusan skema/persetujuan BE-NARA-039, penyelesaian triase BE-NARA-022 dan verifikasi jalur eksternal konflik BE-NARA-023, lalu UAT terisolasi dan integrasi FE-NARA-034.

## Routing pelaporan development · 16 Desember 2026

- `DatabaseReportRouting` memilih aturan dan petugas dari database untuk NORMAL, URGENT, CONFLICT, URGENT_CONFLICT dan fallback. Binding tetap `ClosedReportRouting` ketika flag `REPORT_ROUTING_ENABLED` false. Konfigurasi sekolah `reporting_active` dan aturan cadangan wajib tersedia sebelum jalur database menerima laporan.
- Enam tes routing dengan fixture sintetis dalam rollback lulus dengan 237 asersi, termasuk receipt, tracking, hash kunci, enkripsi, assignment, konflik, fallback, penolakan tanpa cadangan, dan kegagalan assignment. Suite lengkap lulus 74 tes dengan 2.806 asersi. Pint, Composer validate, route list, dan pemeriksaan RLS 76/76 lulus. [Kontrak dan dependensi](docs/report-routing-development.md).
- UAT manual dan aktivasi sekolah pilot masih **BLOCKED** karena tidak ada tenant UAT terisolasi, aturan routing sekolah, tim independen, dan persetujuan SOP. Selanjutnya BE-NARA-013, BE-NARA-022, BE-NARA-023, BE-NARA-039.

## Pemeriksaan pengiriman anonim · 16 Desember 2026

- Status pengiriman nyata **BLOCKED**. `ReportRouting` masih terikat ke `ClosedReportRouting` yang mengembalikan HTTP 503 sebelum INSERT. Dalam pemeriksaan read-only sekolah 1 terdapat 0 aturan routing aktif dan 0 tim independen aktif. Satu tim aktif memiliki lima anggota aktif, tetapi belum ada aturan yang menetapkan tim tersebut untuk laporan normal, urgent, atau conflict.
- Master aktif tersedia: 11 kategori, 5 tipe pelapor, 13 status, dan 4 prioritas. Effective role `nara_app` memiliki akses yang diperiksa pada tabel pelaporan terkait dan RLS aktif. Tidak ada fixture permanen dibuat.
- Tes pelaporan 9 lulus dengan 388 asersi. Suite penuh 68 lulus dengan 2.569 asersi melalui transaksi rollback. `nara:check-database` lulus dengan RLS 76/76. Pint global gagal pada format `config/reporting.php` yang telah ada dan tidak diubah dalam pemeriksaan ini.
- Berikutnya BE-NARA-013, BE-NARA-022, BE-NARA-023, dan BE-NARA-039 harus menyediakan penugasan, aturan routing normal dan urgent, jalur independen untuk conflict, konfigurasi sekolah, serta persetujuan SOP sebelum pengiriman diaktifkan.

## BE-NARA-020 · Pelacakan laporan · 15 Desember 2026

- POST /api/v1/anonymous/track memverifikasi hash kunci dengan batas lima percobaan per menit. GET /api/v1/me/reports/{id} memakai identitas siswa sesi dan public_id UUID. Kedua jalur hanya mengembalikan status dan timeline publik.
- [Kontrak dan contoh Hoppscotch](docs/report-tracking.md). Audit baca detail akun menyimpan kode peristiwa saja. Kunci tidak disimpan di URL atau audit.
- Validasi akhir lulus: 9 tes pelaporan dengan 388 asersi, suite lengkap 68 tes dengan 2.569 asersi, Composer validate, Pint, dan parsing OpenAPI YAML. Tes memakai data sintetis dalam transaksi rollback.
- Pengiriman laporan baru tetap menunggu BE-NARA-023 dan BE-NARA-039. Task berikutnya mengikuti dependensi tersebut.

## Verifikasi BE-NARA-017 · 15 Desember 2026

- Selesai dan terverifikasi pada implementasi yang sudah ada: rute anonim tanpa sesi, narasi terenkripsi, nomor dan kunci acak, hash kunci, detail laporan dalam transaksi sekolah dengan RLS, serta tanpa identitas akun. Kegagalan simpan kunci membatalkan laporan.
- Tes khusus lulus 7 tes dengan 296 asersi; suite backend lulus 66 tes dengan 2.477 asersi. `composer validate --no-check-publish` dan `vendor/bin/pint --test` lulus. Pengujian memakai data sintetis dan transaksi rollback pada PostgreSQL development lokal.
- Kendala: pengiriman operasional tetap ditolak 503 oleh `ClosedReportRouting` sampai BE-NARA-023 dan BE-NARA-039 menyediakan aturan penerima, cadangan, serta persetujuan sekolah. Jalur berhasil diverifikasi dengan pengganti routing khusus tes; integrasi routing nyata belum diuji.
- Task berikutnya: selesaikan routing aman dan konfigurasi sekolah, lalu verifikasi integrasi end-to-end sebelum mengaktifkan pengiriman.

## BE-NARA-028 · Cerita siswa · 15 Desember 2026

- Endpoint topik, pembuatan cerita, riwayat sendiri, dan detail cerita tersedia. Isi terenkripsi dan detail hanya untuk pemilik atau BK terpilih berizin. Cerita tidak membuat laporan atau jurnal. [Kontrak API](docs/student-stories.md).
- Pemilihan konselor berdasarkan penugasan kelas aktif dan peran COUNSELOR, dengan pengecualian wali kelas aktif yang sama. Tanpa konselor yang memenuhi syarat, pengiriman ditolak 503 dan frontend dapat menampilkan jalur bantuan privat.
- Tiga tes cerita lulus dengan 108 asersi, termasuk pembuatan dengan konselor sintetis, enkripsi, dan isolasi pemilik. Seluruh data tes dibungkus transaksi rollback. Suite lengkap lulus 66 tes dengan 2.477 asersi. Composer validate dan Pint lulus.
- Kendala: BE-NARA-013 belum tersedia sehingga penugasan dikelola dari baseline database. Definisi konflik pribadi selain peran wali kelas belum tersedia. Kesiapan operasional menunggu aturan konflik dan penugasan resmi.
- Task berikutnya: BE-NARA-013 dan keputusan aturan konflik, lalu verifikasi integrasi frontend.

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

## Akses frontend LAN lokal · 15 Desember 2026

- Konfigurasi `local` dan `testing` menerima host sekolah `192.168.1.8`, origin SPA `http://192.168.1.8:3000`, dan domain Sanctum stateful `192.168.1.8:3000`. Lingkungan selain local dan testing tetap memakai konfigurasi sebelumnya.
- Verifikasi aktual melalui proxy Nuxt LAN menunjukkan health 200, profil sekolah 200, dan CSRF 204. Login dengan akun sintetis yang tidak ada menghasilkan 401 setelah melewati pemeriksaan host. Login dengan akun nyata belum diuji.
- Pemeriksaan sintaks tiga berkas konfigurasi dan Pint lulus. Tes database tidak dijalankan karena perubahan hanya pada allowlist lokal dan pengujian tulis memerlukan isolasi PostgreSQL. Jika alamat LAN berubah, perbarui tiga entri konfigurasi tersebut. Task berikutnya kembali mengikuti prioritas backend.
# Integrasi kesiapan Cerita Saya · 16 Desember 2026

- **PARTIAL.** GET `/api/v1/stories/readiness` ditambahkan untuk siswa bersesi melalui `ResolveSchoolContext:session`, Sanctum, dan ActiveSession. Respons `data` berisi boolean `recipient_ready`, `topics_ready`, dan `can_submit` tanpa identitas konselor. Kesiapan memakai resolver konselor yang sama dengan POST `/api/v1/stories`; submit tetap memeriksa ulang topik, siswa aktif, dan penerima sebelum menulis `counseling.story_t`.
- Pemeriksaan baca saja pada sekolah pilot: `dummy.bk.01` dan `dummy.bk.02` memiliki akun ACTIVE, pegawai aktif, peran serta izin konselor, dan masing-masing enam penugasan yang masih berlaku. Tidak ada provisioning yang dijalankan. Kesiapan per siswa tetap ditentukan endpoint dan penugasan kelas siswa tersebut.
- Verifikasi lulus: `php artisan test --filter=StoryTest` 3/3 (117 assertion), `php artisan route:list --path=api/v1/stories`, dan `php artisan nara:check-database` (RLS 76/76). Pint memperbaiki format `StoryService.php`; pemeriksaan Pint sesudahnya belum berjalan karena terminal Windows gagal membuat proses (`CreateProcessWithLogonW failed: 1909`).
- Suite backend penuh: **77 lulus, 6 gagal** pada tes routing/pelaporan di luar Story yang mengasumsikan konfigurasi pelaporan nonaktif, sedangkan routing database lokal sudah aktif. Tes Story dalam suite penuh tetap lulus. `git diff --check` dan `git status --short` belum terverifikasi karena kegagalan terminal yang sama. Berikutnya verifikasi Pint/diff dan UAT submit cerita dengan siswa sintetis dalam tenant terisolasi.

