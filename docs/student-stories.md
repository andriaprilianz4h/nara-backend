# API cerita siswa

Base URL `/api/v1`. Semua respons memakai `data`. Cerita hanya tersedia bagi siswa aktif dengan izin `SUBMIT_OWN` untuk membuat dan `READ_OWN` untuk riwayat. Login memakai sesi Sanctum dan CSRF untuk POST. Identitas sekolah dan siswa berasal dari host serta sesi.

| Method | URL | Izin | Respons |
|---|---|---|---|
| GET | /counseling/topics | host sekolah | 200, daftar `public_id`, `code`, `label` |
| POST | /stories | siswa, SUBMIT_OWN | 201, `public_id`, `topic`, `created_at` |
| GET | /me/stories?page=1 | siswa, READ_OWN | 200, maksimal 25 cerita per halaman, tanpa isi |
| GET | /stories/{id} | pemilik atau BK terpilih dengan COUNSEL_ASSIGNED | 200, `public_id`, `topic`, `body`, `created_at` |

Contoh Hoppscotch untuk POST `/stories` memakai cookie sesi, header `Origin: http://localhost:3000`, `X-XSRF-TOKEN`, `Accept: application/json` dan body berikut.

```json
{"topic":"FRIENDS","body":"Cerita sintetis"}
```

Kode topik diambil dari GET `/counseling/topics`. Respons daftar kosong berupa `{"data":[]}`. Error memakai `message`, `errors`, dan `request_id`. Status 401 menunjukkan sesi tidak tersedia, 403 izin tidak cukup, 404 cerita tidak ditemukan atau bukan milik pengguna, 419 CSRF, 422 input tidak valid, 429 batas permintaan, dan 503 konselor belum tersedia. Jika konselor belum tersedia, frontend dapat menampilkan alternatif menghubungi sekolah melalui jalur bantuan privat. Cerita tidak otomatis menjadi laporan atau jurnal perasaan.

Pemilihan BK memerlukan penugasan aktif pada kelas siswa, akun aktif berperan COUNSELOR, dan mengecualikan BK yang juga wali kelas aktif di kelas itu. Data konflik pribadi lain belum tersedia pada DDL V1. Konfirmasi aturan bebas konflik dan penyelesaian BE-NARA-013 diperlukan sebelum pemakaian operasional.
