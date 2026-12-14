# Referensi pelaporan dan audit

## Hoppscotch Desktop

Gunakan endpoint lokal berikut. Kedua permintaan tidak memerlukan body, parameter URL, school_id atau header identitas. Pilih No Auth pada tab Authorization. Sanctum memakai cookie jar.

### GET http://127.0.0.1:8000/api/v1/reports/references

Publik pada host sekolah tepercaya, tanpa sesi dan tanpa izin RBAC. Gunakan jar kosong untuk menguji jalur anonim. Contoh impor cURL ke Hoppscotch

```sh
curl --request GET 'http://127.0.0.1:8000/api/v1/reports/references' --header 'Accept: application/json'
```

Contoh 200 dipersingkat

```json
{
  "data": {
    "categories": [{"public_id":"11f961a3-b463-48a7-9bd4-fbfeb55a9fbd","code":"OTHER","label":"Lainnya"}],
    "reporter_types": [{"public_id":"26ce6e03-d21c-4988-bd89-37531a45ecb1","code":"OTHER","label":"Lainnya"}],
    "incident_locations": [{"public_id":"8961f85a-049d-4525-99a9-3fc109908edd","code":"CLASS","label":"Kelas"}],
    "unknown": {
      "categories":{"code":"OTHER","label":"Belum tahu"},
      "reporter_types":{"code":"OTHER","label":"Belum tahu"},
      "incident_locations":{"code":null,"label":"Belum tahu"}
    }
  }
}
```

Pilihan aktif diurutkan menurut kode, OTHER terakhir. Gunakan public_id atau kode dari respons sesuai kontrak formulir. V1 tidak menyediakan UNKNOWN. Untuk “Belum tahu”, cari OTHER aktif untuk kategori dan posisi pelapor, sementara lokasi boleh kosong. Metadata unknown tidak membuat baris master baru. Jika kelompok kosong, nilainya [] dan kunci terkait tidak ada di unknown. Jangan mengarang referensi. Tampilkan “Pilihan belum tersedia” dan tahan pengiriman jika referensi wajib tidak tersedia. Prioritas dan status internal tidak dikirim.

### GET http://127.0.0.1:8000/api/v1/audit/events

Gunakan sesi [login Sanctum](authentication.md) pada host yang sama dan pertahankan cookie jar. Izin khusus usulan adalah audit.read. SUPER_ADMIN tidak memiliki pengecualian. Contoh impor cURL

```sh
curl --request GET 'http://127.0.0.1:8000/api/v1/audit/events' --header 'Accept: application/json' --header 'Origin: http://127.0.0.1:3000'
```

Hasil saat ini adalah 401 tanpa sesi atau 403 untuk akun tanpa izin atau view tersaring. Jangan menampilkan hasil kosong untuk penolakan akses. Contoh 403

```json
{"message":"Akses ditolak.","errors":{},"request_id":"9c62942d-626f-4da4-a128-2955393847e0"}
```

Kontrak 200 setelah prasyarat database dipenuhi, maksimal 50 peristiwa terbaru di sekolah sesi. Contoh sintetis berikut belum diverifikasi pada view nyata.

```json
{"data":[{"public_id":"2be1836b-b96b-4c04-8029-243d4b0cc8ee","event_code":"ROLE_CHANGED","created_at":"2026-12-14 08:00:00+07"}]}
```

Jika data berupa [] tampilkan “Belum ada peristiwa”. Jangan menyimpan respons audit di cache. Pada kedua endpoint host asing ditolak 403. Untuk 5xx tampilkan gangguan layanan dan opsi coba lagi.

## Integrasi modul berikutnya

Injeksi App\Domains\Audit\AuditWriter dan panggil $audit->record(AuditEvent::RoleChanged) setelah perubahan dalam transaksi tulis SchoolTransaction yang sama. Jangan membuat transaksi mandiri atau menangkap kegagalan INSERT untuk melanjutkan perubahan. Untuk aksi baru tambahkan kasus enum dengan tabel dan jenis sumber tetap, lalu uji redaksi. Jangan teruskan array request, identitas anonim, token, alasan, konten atau teks bebas.

- activity_t mencatat login berhasil dan logout eksplisit.
- change_t mencatat perubahan peran, penerbitan kode, aktivasi, penggantian dan reset kata sandi. verifiedRecovery hanya dipanggil setelah bukti sekali pakai diverifikasi. Aktornya akun pemegang bukti.
- sensitive_access_t mencatat akses dashboard siswa yang diizinkan. Dashboard dan logout memakai transaksi yang mengizinkan INSERT audit.
- Hanya ID sekolah dan akun terautentikasi atau terverifikasi, jenis sumber dan kode tetap yang dikirim ke database. ID peristiwa dan waktu dibuat database. Riwayat autentikasi dan peran yang sudah ada tetap terpisah. Permintaan publik anonim dan permintaan lupa kata sandi tidak membuat identitas audit.

## Usulan migrasi terpisah, belum diterapkan

Minta tim database menyediakan view audit.events_v dengan security_barrier=true, pembatasan school_id berdasarkan nara.school_id lokal yang gagal tertutup, serta daftar kolom school_id, public_id, event_code, created_at dari tiga tabel audit. Hanya kode yang disetujui, tanpa user_id, UUID objek, alasan, rincian login atau identitas. Gunakan pemilik view khusus tanpa BYPASSRLS dengan policy tenant tersendiri. Berikan SELECT hanya pada view kepada role aplikasi, tanpa akses baca atau perubahan pada tabel dasar. Uji isolasi dua sekolah, akses tanpa konteks, redaksi dan penolakan UPDATE/DELETE sebelum menyetujui pemetaan audit.read ke auditor terbatas. Tidak ada endpoint tulis untuk klien.
