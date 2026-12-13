# Autentikasi NARA untuk SPA

## Konfigurasi

Gunakan PHP 8.2 dengan pdo_pgsql dan Argon2id. Periksa akses database dengan `php artisan nara:check-database`. Akun koneksi memerlukan keanggotaan nara_app. Jangan jalankan migrasi. Gunakan sesi dan cache file serta antrean sinkron. Pastikan direktori storage/framework dapat ditulis.

```dotenv
APP_ENV=local
APP_URL=http://127.0.0.1:8000
SPA_ORIGIN=http://127.0.0.1:3000
SANCTUM_STATEFUL_DOMAINS=127.0.0.1:3000,localhost:3000,127.0.0.1:8000,localhost:8000
SESSION_DRIVER=file
SESSION_COOKIE=nara_session
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=false
SESSION_SAME_SITE=lax
CACHE_STORE=file
QUEUE_CONNECTION=sync
HASH_DRIVER=argon2id
NARA_LOGIN_LIMIT=5
NARA_IP_LIMIT=30
```

Kedua origin port 3000 otomatis diizinkan di local/testing. Gunakan satu nama host yang konsisten di browser. Untuk HTTPS produksi gunakan APP_ENV=production, SESSION_SECURE_COOKIE=true, origin HTTPS eksplisit dan daftar host Sanctum tanpa skema. Cookie sesi selalu HttpOnly dan Secure dipaksa di production. Pilot saat ini hanya memetakan host lokal. Siapkan pemetaan host produksi dan tinjau domain cookie sebelum deployment. Proxy tidak dipercaya secara default. Bila memakai proxy, daftarkan hanya alamat proxy operator yang benar dan pastikan header penerusan dibersihkan. Hindari pencatatan body, query sensitif dan header cookie di proxy.

## Administrator development

Setelah memastikan database lokal dan sekolah pilot benar, jalankan `php artisan nara:create-admin` secara interaktif. Isi kode SMPN46-SBY, username unik dan kata sandi dua kali melalui input tersembunyi. Perintah khusus local ini menulis akun ACTIVE dan relasi SCHOOL_ADMIN dalam satu transaksi. Akun lama tidak diubah. Pastikan terminal mendukung input tersembunyi.

## Alur dan kontrak

1. GET /sanctum/csrf-cookie dengan credentials include. Simpan cookie melalui browser. Cookie XSRF-TOKEN dapat dibaca JavaScript.
2. Untuk setiap POST dan PUT, kirim Origin SPA, Accept application/json, body JSON dan header X-XSRF-TOKEN dari cookie terbaru yang sudah di-decode satu kali.
3. POST /api/v1/auth/login mengharapkan username string dan password string, masing-masing hingga 128 karakter. Username di-trim dan dinormalisasi lowercase. Pertahankan NIS sebagai teks. Kata sandi tidak di-trim. Login merotasi sesi dan token CSRF.
4. GET /api/v1/me menggunakan cookie. Login dan me menjawab 200 dengan format identik. Contoh sintetis berikut memperluas OpenAPI bersama yang masih melarang username dan school pada me.

```json
{"data":{"public_id":"5d59a72e-32ca-4c78-9257-b42993800a2a","username":"00012","display_name":"Siswa Demo","roles":["STUDENT"],"school":{"public_id":"9652390d-2041-4ea1-bc97-66b9b3f50ba3","code":"SMPN46-SBY","name":"SMP Negeri 46 Surabaya"}}}
```

5. PUT /api/v1/auth/password membutuhkan current_password, password dan password_confirmation. Gunakan frasa baru 15 sampai 128 karakter, berbeda dari sebelumnya. Respons 200 memuat message "Kata sandi berhasil diubah." Sesi pemanggil dirotasi. Sanctum membandingkan HMAC hash kata sandi pada permintaan berikutnya di setiap sesi lain sehingga sesi lama ditolak tanpa memindai direktori sesi.
6. POST /api/v1/auth/logout tanpa data menghapus sesi, merotasi CSRF dan mengembalikan 200 dengan message "Berhasil keluar."

Galat memuat message, errors berbentuk objek, dan request_id. 401 menandakan kredensial atau sesi tidak valid. 403 menandakan host atau sekolah ditolak. 409 berarti pembaruan bersamaan. Untuk 419 ambil CSRF baru dan minta pengguna mengulang tindakan. 422 memuat kesalahan validasi. Untuk 429 tunggu sesuai Retry-After dalam detik.

## Pengujian PowerShell lokal

Jalankan `php artisan config:clear` lalu `php artisan serve --host=127.0.0.1 --port=8000`. Contoh berikut membuat riwayat login pada database lokal yang digunakan. Gunakan akun sintetis.

```powershell
$base = 'http://127.0.0.1:8000'
$headers = @{ Origin='http://127.0.0.1:3000'; Accept='application/json' }
Invoke-WebRequest "$base/sanctum/csrf-cookie" -SessionVariable spa -Headers $headers -UseBasicParsing | Out-Null
function Update-NaraCsrf {
    $headers['X-XSRF-TOKEN'] = [uri]::UnescapeDataString($spa.Cookies.GetCookies([uri]$base)['XSRF-TOKEN'].Value)
}
Update-NaraCsrf
$account = Get-Credential -Message 'Akun sintetis NARA'
$body = @{username=$account.UserName;password=$account.GetNetworkCredential().Password} | ConvertTo-Json
try {
    Invoke-RestMethod "$base/api/v1/auth/login" -Method Post -WebSession $spa -Headers $headers -ContentType 'application/json' -Body $body
} finally {
    Remove-Variable body,account
}
Invoke-RestMethod "$base/api/v1/me" -WebSession $spa -Headers $headers
Update-NaraCsrf
Invoke-RestMethod "$base/api/v1/auth/logout" -Method Post -WebSession $spa -Headers $headers
```

Jalankan php artisan test pada koneksi development lokal. PHPUnit memakai direktori file terisolasi dan transaksi luar yang di-rollback untuk seluruh perubahan sintetis. Lihat README. Contoh PowerShell manual di atas menggunakan alur aplikasi normal dan menyimpan riwayat login.

## Nuxt 4

Jalankan dari browser. Baca ulang cookie setiap kali akan menulis. Jangan simpan password atau token di localStorage. Hindari meneruskan cookie melalui SSR ke host yang belum diverifikasi.

```ts
const baseURL = 'http://127.0.0.1:8000'
const api = $fetch.create({
  baseURL, credentials: 'include',
  onRequest({ options }) {
    options.headers.set('Accept', 'application/json')
    const token = document.cookie.split('; ').find(v => v.startsWith('XSRF-TOKEN='))
    if (token) options.headers.set('X-XSRF-TOKEN', decodeURIComponent(token.slice(11)))
  }
})
await api('/sanctum/csrf-cookie')
await api('/api/v1/auth/login', { method: 'POST', body: { username, password } })
const me = await api('/api/v1/me')
```

## Perlindungan dan batasan

Host menentukan sekolah. Transaksi memakai role nara_app dan set_config lokal sebelum Sanctum mengakses auth.user_m. RLS dan policy membatasi akun. Relasi auth.user_role_k serta auth.role_m harus aktif. Izin granular auth.permission_m dan auth.role_permission_k belum dibutuhkan oleh endpoint identitas sendiri. Nama profil berasal dari school.student_m atau school.employee_m, lalu username.

Setiap akun dengan mfa_secret_enc terisi ditolak sampai tersedia verifikasi faktor kedua. Tidak ada remember me atau personal access token. Hash lama bcrypt, Argon2i dan Argon2id diverifikasi menurut algoritmanya. Bcrypt menolak input lebih dari 72 byte atau NUL. Gunakan Argon2id untuk passphrase panjang. Akun tanpa hash menggunakan pemeriksaan sintetis. Biaya hash lama dapat berbeda.

RateLimiter menggunakan kunci HMAC dengan jendela 60 detik. Batas awal 5 kegagalan per sekolah, username dan IP serta 30 kegagalan agregat per IP. Login berhasil membersihkan penghitung kombinasi saja. Tidak ada penguncian permanen. Keberhasilan dan kegagalan akun dikenal disimpan pada auth.login_history_t. Username tak dikenal menghasilkan peristiwa anonim pada log harian auth-events dengan retensi 7 hari. Permintaan yang gagal validasi atau dibatasi sebelum autentikasi tidak membuat riwayat akun.


