# Pengiriman dan riwayat laporan siswa

Impor [OpenAPI Batch 02](openapi-student-batch-02.yaml) di Hoppscotch. Gunakan base URL http://127.0.0.1:8000/api/v1 dan data sintetis. Kedua POST pada aplikasi development mengembalikan 503 untuk permintaan sah sampai konfigurasi pelaporan dan routing aman tersedia. Tampilkan “Pengiriman laporan belum tersedia” dan jangan tampilkan tanda terima.

| Method dan path | Autentikasi dan izin | Respons berhasil dalam tes |
|---|---|---|
| POST /anonymous/reports | Publik melalui host sekolah, tanpa sesi | 201, data.report_no dan data.key |
| POST /reports | Sesi Sanctum, profil siswa aktif dan STUDENT dengan SUBMIT_OWN | 201, data.report_no dan data.status SUBMITTED |
| GET /me/reports?page=1 | Sesi Sanctum, profil siswa aktif dan STUDENT dengan READ_OWN | 200, data berupa daftar public_id, report_no, status, created_at |

## Contoh Hoppscotch

Untuk POST pilih Body JSON. Gunakan Accept dan Content-Type application/json. Pilih kode dari GET /reports/references. Lokasi boleh null. Gunakan angka nol di awal pengenal sebagai teks jika diperlukan. Untuk jalur rahasia gunakan cookie jar login, Origin http://localhost:3000, dan header X-XSRF-TOKEN terbaru sesuai [panduan autentikasi](authentication.md). Untuk GET gunakan Origin yang sama dan jar sesi, tanpa body.

```json
{"category":"OTHER","reporter_type":"SELF","location":null,"narrative":"Cerita sintetis untuk pengujian.","urgent":false,"conflict":false,"parties":[{"kind":"WITNESS","details":"Pihak sintetis"}]}
```

Riwayat diurutkan dari terbaru, 25 item per halaman. Jika data kosong, tampilkan “Belum ada laporan rahasia” pada halaman pertama. Pada 401 minta login, 403 sembunyikan aksi, 419 perbarui CSRF, 422 tampilkan errors pada field terkait, 429 tunggu Retry-After. Pada 5xx tampilkan kegagalan. Pesan galat mengikuti format message, errors, request_id. Jangan merekam body, cookie, tanda terima atau kunci dalam analitik dan log. Simpan sendiri nomor dan kunci anonim saat respons 201 diterima.

## Kerahasiaan dan keputusan layanan

Jalur anonim tidak membaca sesi. Nomor dibuat acak 128 bit dan access key acak 256 bit. Database menyimpan hash kunci. Riwayat akun hanya memuat laporan CONFIDENTIAL yang berelasi aktif dengan profil sesi. Isi cerita dan rincian pihak tetap dapat mengungkap identitas melalui konteks. Untuk jalur rahasia, identitas siswa disimpan terpisah agar petugas berwenang dapat menindaklanjuti sesuai SOP sekolah. Status awal SUBMITTED. Prioritas internal awal MEDIUM, atau HIGH bila mendesak. Batas pengiriman lima percobaan per menit per sekolah, jalur dan IP dengan kunci cache HMAC. Audit jalur rahasia menggunakan kode peristiwa dan identitas aktor sesi saja. Pertahankan redaksi di proxy dan server web, termasuk log akses IP.

## Integrasi Batch 03

ReportRouting.requireReady harus memverifikasi konfigurasi sekolah, kategori, urgensi, konflik, penerima independen dan cadangan yang disahkan. ReportRouting.assign harus memastikan penugasan sah dalam transaksi yang sama dan melempar exception bila gagal. Implementasi bawaan ClosedReportRouting selalu menolak. BE-NARA-023 dan BE-NARA-039 harus menyediakan implementasi dan SOP sebelum aktivasi operasional. Pengujian berhasil memakai pengganti khusus tes. Tidak ada sakelar aktivasi di environment.
