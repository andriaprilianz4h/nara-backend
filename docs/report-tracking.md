# Pelacakan laporan

Kontrak yang dapat diimpor ke Hoppscotch tersedia di [OpenAPI](openapi-report-tracking.yaml).

Base URL `http://127.0.0.1:8000/api/v1`. Semua respons berhasil berisi `data.report_no`, `data.status`, dan `data.timeline`. Setiap entri timeline berisi `status`, `message` publik, dan `created_at`. Jika belum ada riwayat, `timeline` berupa `[]`. Detail narasi, pihak terkait, petugas, dan catatan internal tidak dikirim.

| Method | URL | Autentikasi | Izin | Hasil |
|---|---|---|---|---|
| POST | /anonymous/track | Tanpa sesi, host sekolah tepercaya | Nomor laporan dan kunci akses | 200 |
| GET | /me/reports/{id} | Cookie Sanctum | STUDENT dengan READ_OWN dan profil aktif | 200 |

Untuk Hoppscotch, kirim `POST /anonymous/track` sebagai JSON dengan `Accept: application/json` dan `Content-Type: application/json`. Kunci hanya berada pada body POST.

```json
{"report_no":"0123456789ABCDEF0123456789ABCDEF","key":"0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef"}
```

Untuk GET, gunakan `public_id` UUID yang kini disertakan oleh GET `/me/reports`, cookie jar login, dan header `Origin: http://localhost:3000`. Tidak ada body. Laporan anonim tidak dapat diakses melalui jalur akun. Jangan simpan kunci pada URL, riwayat peramban, analitik, atau log.

Kesalahan memakai `message`, `errors`, dan `request_id`. Nomor tidak ditemukan dan kunci salah dengan format valid sama-sama mengembalikan 404. Tanpa sesi pada GET mengembalikan 401, tanpa izin 403, input salah 422, dan lebih dari lima percobaan anonim per menit per sekolah serta IP mengembalikan 429 dengan `Retry-After`. Respons memakai `Cache-Control: no-store, private`.

Kerahasiaan laporan berarti identitas siswa disimpan terpisah pada jalur akun dan hanya dipakai oleh petugas berwenang sesuai proses sekolah. Isi cerita sendiri masih bisa mengungkap identitas melalui konteks. Pelacakan anonim memerlukan nomor dan kunci yang ditampilkan sekali saat pengiriman. Pengiriman laporan masih tertutup sampai routing aman BE-NARA-023 dan konfigurasi BE-NARA-039 tersedia.
