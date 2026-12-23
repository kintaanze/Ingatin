# Ingatin

Fondasi aplikasi pengelolaan tugas akademik dengan Laravel, Inertia.js, Vue.js, dan Tailwind CSS. Database lokal menggunakan MySQL.

## Persyaratan

- PHP 8.3 atau lebih baru dengan ekstensi PDO MySQL
- Composer
- Node.js dan npm
- MySQL

## Menjalankan secara lokal

1. Buat database MySQL:

   ```sql
   CREATE DATABASE ingatin CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

2. Salin `.env.example` menjadi `.env`, lalu sesuaikan `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` dengan pengaturan MySQL lokal.
3. Pasang dependency dan siapkan database:

   ```sh
   composer install
   php artisan key:generate
   php artisan migrate
   npm install
   ```

4. Jalankan backend dan frontend pada terminal terpisah:

   ```sh
   php artisan serve
   ```

   ```sh
   npm run dev
   ```

Buka `http://127.0.0.1:8000`. Untuk membuat asset produksi, jalankan `npm run build`.

## Scheduler pengingat di Windows/Laragon

Pemroses pengingat terdaftar setiap menit di Laravel, tetapi tidak berjalan otomatis sampai host menjalankan scheduler. Untuk pengembangan, jalankan dari root project:

```powershell
php artisan schedule:work
```

Untuk menjalankan `schedule:run` setiap menit melalui Windows Task Scheduler:

1. Pastikan MySQL Laragon berjalan dan database `ingatin` dapat diakses.
2. Buat task baru dengan trigger berulang setiap 1 menit dan durasi `Indefinitely`.
3. Atur **Program/script** ke path `php.exe` Laragon (misalnya `C:\laragon\bin\php\php-8.4.12-Win32-vs17-x64\php.exe`).
4. Atur **Add arguments** ke `artisan schedule:run --no-interaction`.
5. Atur **Start in** ke root project, misalnya `C:\laragon\www\Ingatin`.
6. Jalankan task dan verifikasi dengan `php artisan schedule:list` serta log aplikasi. `schedule:list` hanya menampilkan konfigurasi; itu bukan bukti bahwa Windows Task Scheduler sedang menjalankannya.

Jika PHP Laragon diperbarui, ganti path `php.exe` dengan versi yang aktif. Pemrosesan di backend hanya mencatat proses jadwal; itu tidak membuktikan pengingat terkirim atau robot berbunyi.

## Titik awal aplikasi

- `routes/web.php` menyajikan sembilan halaman Vue melalui Inertia: `/register`, `/login`, `/dashboard`, `/tasks`, `/calendar`, `/courses`, `/devices`, `/reminders`, dan `/reminders/history`.
- `routes/api.php` menyediakan prefix REST API `/api`; `GET /api/health` adalah endpoint pemeriksaan dasar.
- `resources/js/Layouts/AppLayout.vue` dan `resources/js/Components/` berisi layout serta komponen UI bersama.
- Halaman pengelolaan mengambil data pengguna melalui controller Laravel dan Eloquent; `resources/js/data/state.js` hanya menyediakan helper format tanggal.

## REST API perangkat v1

API ini device-agnostic dan dapat digunakan oleh ESP32, Raspberry Pi, atau klien lain. Perangkat terlebih dahulu harus didaftarkan oleh pemilik melalui halaman **Perangkat**. API tidak menyediakan pendaftaran anonim yang dapat mengklaim perangkat milik pengguna lain.

### Aktivasi dan penyimpanan token

1. Salin `device_identifier` perangkat dari halaman Perangkat.
2. Dari terminal tepercaya di server aplikasi, buat kode aktivasi satu kali:

   ```sh
   php artisan device:provision <device_identifier>
   ```

   Kode ditampilkan satu kali, berlaku 10 menit, dan hanya hash-nya yang disimpan. Perintah ini menolak perangkat yang dinonaktifkan. Setelah perangkat diaktifkan kembali di website, jalankan perintah provisioning kembali.

3. Klien perangkat menukar kode aktivasi:

   ```sh
   curl -X POST http://127.0.0.1:8000/api/v1/devices/activate \
     -H "Accept: application/json" \
     -H "Content-Type: application/json" \
     -d '{"device_identifier":"<uuid>","activation_code":"<one-time-code>"}'
   ```

   Simpan `access_token` dari respons hanya di penyimpanan aman perangkat. Token tidak dikirim ke halaman Vue/Inertia. Gunakan HTTPS di jaringan non-lokal; jangan menaruh kode/token di source code, URL, atau log.

Kirim header berikut untuk setiap route perangkat terautentikasi:

```text
X-Device-Identifier: <uuid>
Authorization: Bearer <access_token>
Accept: application/json
```

### Endpoint

| Method | Path | Auth | Fungsi |
| --- | --- | --- | --- |
| `POST` | `/api/v1/devices/activate` | Kode aktivasi satu kali | Aktivasi dan tukar kode menjadi bearer token |
| `POST` | `/api/v1/device/authenticate` | Device bearer | Memvalidasi token dan mengembalikan identitas perangkat |
| `POST` | `/api/v1/device/heartbeat` | Device bearer | Mencatat komunikasi nyata dan waktu terakhir terlihat |
| `GET` | `/api/v1/device/reminders` | Device bearer | Mengambil pengingat channel perangkat yang telah diproses backend |
| `PUT` | `/api/v1/device/reminders/{reminder}/accepted` | Device bearer | Mengonfirmasi pengingat diterima perangkat |
| `PUT` | `/api/v1/device/reminders/{reminder}/playback` | Device bearer | Melaporkan `played` atau `failed` |
| `POST` | `/api/v1/device/errors` | Device bearer | Mencatat error perangkat |
| `POST` | `/api/v1/device/credentials/rotate` | Device bearer | Mengganti token; token baru dikembalikan sekali |
| `POST` | `/api/v1/device/credentials/revoke` | Device bearer | Mencabut token perangkat saat ini |

Respons aktivasi berisi `access_token` dan informasi perangkat. Respons autentikasi tidak mengembalikan token. Kredensial disimpan sebagai SHA-256 hash dari secret acak 256-bit; token lama langsung tidak berlaku setelah rotasi atau pencabutan. Aktivasi dibatasi 5 request per IP per menit; API perangkat dibatasi per identitas perangkat dan per IP.

### Mengambil dan melaporkan pengingat

```sh
curl http://127.0.0.1:8000/api/v1/device/reminders \
  -H "X-Device-Identifier: <uuid>" \
  -H "Authorization: Bearer <access-token>" \
  -H "Accept: application/json"
```

Contoh item yang tersedia:

```json
{
  "delivery_id": 12,
  "reminder_id": 8,
  "status": "available",
  "attempt": 1,
  "available_at": "2026-12-10T11:00:00+00:00",
  "scheduled_at": "2026-12-10T10:59:00+00:00",
  "task": {
    "id": 4,
    "title": "Persiapan ujian",
    "description": null,
    "due_date": "2026-12-20",
    "due_time": "09:30:00",
    "course": "Matematika"
  }
}
```

Timestamp API memakai UTC RFC 3339; respons daftar juga menyertakan `task_timezone` untuk tanggal/jam deadline lokal. Polling berulang aman: item tetap `available` sampai diakui dan tidak membuat log duplikat. Setelah perangkat menerima item, kirim:

```sh
curl -X PUT http://127.0.0.1:8000/api/v1/device/reminders/8/accepted \
  -H "X-Device-Identifier: <uuid>" \
  -H "Authorization: Bearer <access-token>" \
  -H "Accept: application/json"
```

Setelah proses playback pada perangkat benar-benar selesai atau gagal, laporkan hasilnya:

```sh
curl -X PUT http://127.0.0.1:8000/api/v1/device/reminders/8/playback \
  -H "X-Device-Identifier: <uuid>" \
  -H "Authorization: Bearer <access-token>" \
  -H "Content-Type: application/json" \
  -d '{"status":"failed","error_code":"AUDIO_UNAVAILABLE","message":"Audio output could not be opened."}'
```

`status` dapat bernilai `played` atau `failed`; laporan gagal wajib menyertakan `error_code` dan `message`. PUT status dapat diulang dengan aman dan tidak menambah log untuk transisi yang sama. Kegagalan playback mendapat maksimal 3 attempt dengan jeda 1 menit lalu 5 menit. Jika perangkat mengakui penerimaan tetapi tidak melaporkan playback dalam 2 menit, item tersedia kembali; setelah 3 attempt tanpa laporan playback, status delivery menjadi `expired`. Catatan `played` berarti perangkat melaporkan playback selesai—bukan verifikasi sensor independen bahwa suara terdengar oleh pengguna. API tidak mengubah `reminders.sent_at`.

Untuk error perangkat, kirim `error_code`, `message`, dan opsional `severity` (`info`, `warning`, `error`, `critical`) serta `occurred_at` berformat ISO 8601. Sertakan `Idempotency-Key` berupa UUID yang unik untuk error tersebut; pengiriman ulang dengan key dan payload sama tidak membuat log baru, sedangkan pemakaian ulang key dengan payload berbeda mendapat HTTP 409. Waktu penerimaan server tetap dicatat terpisah dalam UTC.

```sh
curl -X POST http://127.0.0.1:8000/api/v1/device/errors \
  -H "X-Device-Identifier: <uuid>" \
  -H "Authorization: Bearer <access-token>" \
  -H "Idempotency-Key: <unique-uuid-for-this-error>" \
  -H "Content-Type: application/json" \
  -d '{"error_code":"WIFI_DISCONNECTED","message":"Network connection was lost.","severity":"warning","occurred_at":"2026-12-10T12:00:00+07:00"}'
```

Endpoint dapat diuji dengan Postman menggunakan base URL `http://127.0.0.1:8000`, header di atas, dan request JSON contoh. Untuk pengujian di jaringan luar komputer lokal, konfigurasi TLS/HTTPS terlebih dahulu. Pengingat hanya tersedia setelah Laravel Scheduler memproses jadwal dan pengaturan channel perangkat pengguna aktif.

API ini belum membuktikan hardware sudah terhubung atau pengingat sudah berbunyi. Firmware, penyimpanan secret di perangkat, koneksi TLS, konfigurasi Windows Task Scheduler/host scheduler, serta uji dengan perangkat fisik tetap diperlukan.
