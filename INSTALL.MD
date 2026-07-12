# Panduan Instalasi Bot Telegram PHP: Pemantau FTP `.htaccess`

Bot Telegram berbasis PHP ini dibuat untuk memantau keberadaan file `.htaccess` di dalam direktori `public_html` pada server web Anda lewat koneksi FTP. Jika file `.htaccess` hilang/tidak ditemukan, bot akan otomatis mengirimkan pesan notifikasi ke channel Telegram Anda dan mengunggah ulang konten dari template `htacess-content.txt` untuk membuat file `.htaccess` yang baru.

---

## 📋 Fitur Utama
1. **Pemantauan Otomatis (Setiap Jam):** Menghubungi FTP, memvalidasi eksistensi `.htaccess` (dan toleransi nama `.htacess`), lalu memperbaikinya secara otomatis jika terhapus/tidak ada.
2. **Notifikasi Channel Telegram:** Mengirim pesan `[HH:MM] .htacess tidak ada` ke channel Telegram ketika terjadi masalah.
3. **Bot Interaktif:** Mendukung perintah Telegram `/status`, `/check`, `/setftp`, dan `/setchannel` lewat Webhook ataupun Long Polling.

---

## 🛠️ Persyaratan Sistem
- PHP versi 8.0 ke atas.
- Modul PHP berikut harus aktif:
  - `php-ftp` (untuk komunikasi FTP)
  - `php-curl` (untuk integrasi Telegram API)
  - `php-json` (untuk membaca konfigurasi)
- Server dengan akses Cron Job (misal cPanel, VPS Linux, dll).

---

## ⚙️ Langkah-Langkah Instalasi

### 1. Buat Bot Telegram & Dapatkan Token
1. Buka Telegram dan cari **@BotFather**.
2. Kirim perintah `/newbot` dan ikuti instruksi untuk menentukan nama serta username bot Anda.
3. Simpan **Bot API Token** yang diberikan (contoh: `123456789:ABCdefGhIJKlmNoPQRsTUVwxyZ`).

### 2. Buat Channel Telegram & Hubungkan Bot
1. Buat sebuah **Channel Baru** di Telegram (Bisa Publik atau Privat).
2. Tambahkan bot yang baru Anda buat sebagai **Administrator** di channel tersebut dengan izin minimal **Post Messages (Mengirim Pesan)**.
3. Dapatkan **Channel ID**:
   - Jika channel Anda publik, Channel ID-nya adalah `@UsernameChannelAnda`.
   - Jika privat, Anda bisa mendapatkan ID-nya (biasanya diawali `-100...`) menggunakan bot pembantu seperti `@MissRose_bot` (kirim `/id` di channel tersebut) atau kirim pesan ke channel lalu panggil endpoint `https://api.telegram.org/bot<TOKEN>/getUpdates`.

### 3. Unggah File Projek ke Server
Unggah file-file berikut ke server Anda (disarankan di luar folder publik demi keamanan):
- `config.json`
- `htacess-content.txt`
- `check.php`
- `bot.php`

---

## 🔧 Mengonfigurasi Aplikasi

### Cara A: Edit `config.json` Secara Manual
Buka file `config.json` dan sesuaikan nilainya:
```json
{
    "telegram_bot_token": "TOKEN_BOT_TELEGRAM_ANDA",
    "telegram_channel_id": "@username_atau_id_channel_anda",
    "ftp_host": "ftp.namadomain.com",
    "ftp_username": "username_ftp_anda",
    "ftp_password": "password_ftp_anda",
    "ftp_port": 21,
    "ftp_ssl": false,
    "ftp_timeout": 90,
    "remote_dir": "public_html",
    "target_filename": ".htaccess",
    "timezone": "Asia/Jakarta"
}
```

### Cara B: Konfigurasi Lewat Perintah Chat Bot (Interaktif)
Anda juga dapat mengatur konfigurasi FTP dan Channel secara dinamis dengan mengirim pesan langsung ke Bot Telegram:
1. Jalankan `bot.php` (lihat bagian Cara Menjalankan Bot di bawah).
2. Chat bot secara privat dan jalankan perintah:
   - `/setftp <host> <username> <password> [port]`
     *Contoh:* `/setftp ftp.domain.com userftp passftp123 21`
   - `/setchannel <channel_id>`
     *Contoh:* `/setchannel -1001234567890` atau `/setchannel @MyChannelName`
   - Kirim `/status` untuk memverifikasi dan mengetes koneksi FTP secara real-time.
   - Kirim `/check` untuk memicu pengecekan manual dan melihat output log-nya.

---

## 🚀 Cara Menjalankan Program

### 1. Menjalankan Pengecekan Rutin (Setiap Jam) dengan Cron Job
Untuk menjalankan pengecekan otomatis **setiap jam**, buatlah Cron Job di server / cPanel Anda:

```bash
0 * * * * /usr/bin/php /path/to/your/project/check.php > /dev/null 2>&1
```
*Catatan: Sesuaikan `/usr/bin/php` dengan path binary PHP di server Anda dan `/path/to/your/project/check.php` dengan lokasi file check.php yang sebenarnya.*

### 2. Menjalankan Bot Telegram (Interaktif)

#### Metode A: Long Polling (Disarankan untuk CLI / VPS)
Jalankan script `bot.php` di terminal secara background:
```bash
php bot.php &
```
*Script ini akan terus berjalan di background, mendengarkan perintah dari Telegram secara real-time tanpa perlu konfigurasi SSL.*

#### Metode B: Webhook (Disarankan untuk Hosting/cPanel)
1. Pastikan server Anda menggunakan HTTPS/SSL.
2. Daftarkan URL file `bot.php` Anda sebagai Webhook ke Telegram API dengan mengakses URL berikut di browser Anda:
   ```text
   https://api.telegram.org/bot<TOKEN_BOT_TELEGRAM_ANDA>/setWebhook?url=https://domain-anda.com/path/to/bot.php
   ```
3. Telegram akan langsung mengirimkan setiap update/perintah ke script `bot.php` Anda secara otomatis.

---

## 📂 Struktur File Template `.htaccess`
Isi dari file `.htaccess` yang akan diunggah ulang jika hilang diambil dari file `htacess-content.txt`. Anda bebas mengedit isi file `htacess-content.txt` tersebut sesuai dengan kebutuhan konfigurasi website/server Anda.
