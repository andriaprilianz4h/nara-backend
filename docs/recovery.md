# Aktivasi dan pemulihan akun — BE-NARA-005

Semua rute memakai POST JSON di /api/v1. Ikuti [alur CSRF SPA](authentication.md) termasuk Origin, cookie dan X-XSRF-TOKEN terkini. Gunakan body JSON, jangan taruh kode atau sandi di URL. Host menentukan sekolah. Respons sukses bersifat private, no-store. Jangan menyimpan kode di log, analitik atau penyimpanan browser.

| Rute | Body | Respons 200 |
| --- | --- | --- |
| /users/{id}/activation | {} | data.code dan data.expires_at (ISO 8601), hanya untuk diserahkan secara privat |
| /auth/activate | username, code, password, password_confirmation | data.state bernilai ACTIVE |
| /auth/forgot-password | username | data.message seragam, termasuk jika akun atau kontak tidak tersedia |
| /auth/reset-password | username, token, password, password_confirmation | data.message mengonfirmasi perubahan |

Username adalah string, termasuk nol di awal NIS. Kata sandi 15–128 karakter sesuai kebijakan BE-NARA-003. Setelah sukses, arahkan ke login biasa. Tidak ada login otomatis atau perubahan MFA. Sesi lama ditolak Sanctum saat diakses kembali.

## Penerbitan

Parameter id adalah public_id UUID akun PENDING_ACTIVATION yang aktif di sekolah yang sama. Wajib sesi Sanctum serta izin khusus usulan users.activate. DB-NARA-011 belum menyediakan izin tersebut. Sampai ada persetujuan dan pemetaan resmi, sembunyikan tombol dan tangani 403. MANAGE_ROSTER tidak memberikan hak penerbitan. Kode aktivasi berlaku 7 hari. Kode lama dicabut ketika kode baru diterbitkan.

## Pemulihan privat

Token pemulihan berlaku 15 menit, sekali pakai dan terpisah dari aktivasi. Penerbitan baru dan perubahan sandi mencabut token reset sebelumnya. Token yang tersimpan berupa HMAC dengan konteks sekolah dan tujuan. Penguncian akun dan klaim token bersyarat berlangsung di dalam transaksi sekolah.

Untuk pilot, sumber kontak yang diusulkan adalah NARA_RECOVERY_CONTACTS, hasil Crypt::encryptString atas JSON yang memetakan public_id pengguna ke alamat email terverifikasi oleh operator. Siapkan secara privat dengan kunci aplikasi yang sama. Jangan gunakan alamat dari request. Aktifkan hanya dengan MAIL_MAILER=smtp dan transport SMTP tepercaya. Tidak ada alamat dari data siswa yang dianggap terverifikasi secara otomatis. Tanpa konfigurasi ini tidak ada token yang diterbitkan atau email yang dikirim. Pengiriman ditunda sampai respons sukses, tanpa antrean atau retry otomatis. Jika gagal, pengguna perlu meminta ulang. Belum ada pengiriman eksternal yang diuji.

## Penanganan FE

Saat belum ada kode, tampilkan petunjuk menghubungi petugas sekolah. Untuk pemulihan, selalu tampilkan pesan generik dan sediakan opsi meminta ulang. Jangan menyimpulkan keberadaan akun dari status 200. Galat memuat message, errors dan request_id. 401 memerlukan login petugas, 403 akses atau target ditolak, 404 UUID rute tidak sesuai, 419 perbarui CSRF, 422 periksa input atau minta kode baru, 429 tunggu Retry-After. Batas 10 permintaan per menit per sekolah, rute dan IP.
