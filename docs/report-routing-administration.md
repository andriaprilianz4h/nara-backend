# Administrasi routing pelaporan

Status: backend API tersedia; aktivasi pelaporan belum tersedia karena DDL V1 tidak menyimpan bukti persetujuan resmi sekolah, SOP, dan uji privasi. `REPORT_ROUTING_ENABLED` tetap false pada sekolah pilot. Tidak ada endpoint yang dapat mengaktifkan `reporting_active=true`.

## Akses dan respons

Semua URL memakai `/api/v1`. Endpoint administrasi memerlukan cookie sesi Sanctum, Origin frontend tepercaya, dan izin `MANAGE_CONFIG` pada peran `SUPER_ADMIN`. Sekolah selalu berasal dari host tepercaya, bukan body. Semua ID publik adalah UUID. Respons berhasil memakai `{ "data": ... }`; error memakai `message`, `errors`, `request_id`. Kode umum: 401 tanpa sesi, 403 tanpa izin, 404 ID tidak ditemukan dalam sekolah, 419 sesi/Origin tidak valid, 422 validasi, 503 layanan tidak siap.

| Method | URL | Body | Data respons |
| --- | --- | --- | --- |
| GET | `/teams` | — | array `{public_id,name,independent,is_active}` |
| GET | `/teams/{id}` | — | objek tim |
| POST | `/teams` | `{name,independent}` | objek tim (201) |
| PATCH | `/teams/{id}` | salah satu `name`, `independent`, `is_active` | objek tim |
| GET | `/teams/{id}/members` | — | array `{public_id,employee_public_id,full_name,is_active}` |
| POST | `/teams/{id}/members` | `{employee: UUID}` | objek anggota (201) |
| PATCH | `/teams/{id}/members/{member}` | `{is_active: boolean}` | objek anggota |
| GET | `/routing-rules` | — | array aturan |
| GET | `/routing-rules/{id}` | — | objek aturan |
| POST | `/routing-rules` | `{team: UUID,trigger_code,precedence,category?: UUID|null,priority?: UUID|null}` | objek aturan (201) |
| PATCH | `/routing-rules/{id}` | salah satu field POST atau `is_active` | objek aturan |
| GET | `/reporting/readiness/detail` | — | readiness rinci tanpa identitas petugas |
| GET | `/settings` | — | `{reporting_active: boolean}` |
| PATCH | `/settings` | `{reporting_active:false}` saja | `{reporting_active:false}` |
| GET | `/reporting/readiness` | —; publik | `{reporting_available: boolean}` |

Aturan memuat `public_id`, `team_public_id`, `category_public_id`, `priority_public_id`, `trigger_code`, `precedence`, `is_active`. `trigger_code`: `NORMAL`, `URGENT`, `CONFLICT`, `URGENT_CONFLICT`, dan masing-masing `_FALLBACK`. Kategori dan prioritas null berlaku umum. Precedence unik per sekolah; angka lebih kecil dipilih dahulu. Aturan aktif memerlukan tim aktif dan petugas CASE_OFFICER aktif dengan `REVIEW_ASSIGNED`. Jalur konflik memerlukan tim independen; penerima yang juga berada di tim nonindependen tidak memenuhi syarat. Pembaruan audit append-only hanya menyimpan jenis perubahan, tanpa isi laporan, kunci, atau identitas anonim.

Readiness rinci memuat `technical_readiness`, `routing_readiness`, `routes` (status primary/fallback tiap skenario), `feature_flag_enabled`, `operational_approval`, `service_enabled`. `operational_approval` selalu false sampai struktur persetujuan resmi tersedia. Status publik hanya berupa boolean. Frontend siswa sebaiknya memakai `reporting_available` untuk mengaktifkan tombol kirim; jika false, tampilkan layanan belum siap. Submit tetap dapat menghasilkan 503 bila konfigurasi berubah di antara pengecekan dan pengiriman. Receipt anonim berisi `report_no` dan `key` sekali saja dari endpoint pengiriman yang sudah ada.

## Contoh Hoppscotch Desktop

Pilih environment lokal dengan Base URL backend, aktifkan cookie jar/credentials dan CSRF flow login Sanctum. Header: `Accept: application/json`, `Content-Type: application/json`, `Origin: http://localhost:3000`. Login sebagai SUPER_ADMIN yang sudah ada. Contoh berurutan:

```http
POST {{baseUrl}}/api/v1/teams
Content-Type: application/json

{"name":"Tim UAT independen","independent":true}
```

```http
POST {{baseUrl}}/api/v1/teams/{{team_uuid}}/members
Content-Type: application/json

{"employee":"{{employee_uuid}}"}
```

```http
POST {{baseUrl}}/api/v1/routing-rules
Content-Type: application/json

{"team":"{{team_uuid}}","trigger_code":"CONFLICT_FALLBACK","precedence":700}
```

```http
GET {{baseUrl}}/api/v1/reporting/readiness/detail
```

Urutan konfigurasi: tim biasa dan independen, anggota berwenang, delapan jalur primary/fallback untuk seluruh kategori aktif, readiness, persetujuan resmi dan uji privasi, lalu aktivasi di lingkungan UAT terisolasi. Jangan menjalankan contoh UAT pada tenant sekolah pilot. Tanpa tenant/database UAT dan struktur persetujuan, pengujian manual end-to-end serta aktivasi production terblokir. Dependensi: BE-NARA-013 (tim), BE-NARA-022 (triase), BE-NARA-023 (routing), BE-NARA-039 (approval/setting), FE-NARA-034 (UI admin). DDL V1 belum mewakili pihak terlapor secara terstruktur, sehingga aturan konflik terhadap petugas/kepala sekolah dan jalur eksternal belum dapat dibuktikan otomatis. Persetujuan perubahan DDL dan SOP diperlukan sebelum aktivasi.
