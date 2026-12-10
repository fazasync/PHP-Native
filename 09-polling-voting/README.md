# 09 — Polling / Voting

Aplikasi polling sederhana dengan PHP 8 native + MySQLi (tanpa framework, tanpa Composer). Admin bisa membuat polling dengan opsi dinamis, pengunjung memilih satu opsi, dan hasil ditampilkan sebagai bar chart CSS murni.

Gaya visual: **bold modern** — near-black, off-white, dan aksen **electric lime**, tipografi tebal ala poster, blok tajam.

## Preview

![Preview](screenshots/preview.jpg)

## Fitur

- Daftar polling aktif di beranda.
- Admin membuat polling baru dengan pertanyaan, deskripsi opsional, dan 2–8 opsi.
- Voting publik satu opsi per polling.
- Aturan **1 vote** berbasis session + hash IP/user-agent (best effort).
- Halaman hasil dengan jumlah suara, persentase, dan bar chart CSS/SVG (tanpa library chart eksternal).
- CSRF token pada semua form mutasi, prepared statement, dan output di-escape (`htmlspecialchars`).
- Login admin dengan password ter-hash.

## Kebutuhan

- PHP 8.x
- MySQL / MariaDB (XAMPP)
- Browser modern

## Cara Install

1. Salin folder `09-polling-voting` ke `htdocs` XAMPP.
2. Nyalakan **Apache** dan **MySQL**.
3. Import database lewat phpMyAdmin: buka tab **Import**, pilih `database/schema.sql`, lalu **Go**.
   Atau lewat terminal:
   ```bash
   mysql -u root < database/schema.sql
   ```
4. Sesuaikan `config/database.php` bila kredensial MySQL Anda berbeda (default `root` tanpa password).
5. Buka `http://localhost/09-polling-voting`.

Opsi cepat dengan built-in server:

```bash
php -S localhost:8000 -t 09-polling-voting
```

lalu buka `http://localhost:8000`.

## Akun Demo Admin

- Username: `admin`
- Password: `admin123`

Hash password ada di `src/auth.php` (`ADMIN_PASS_HASH`). Untuk produksi, ganti dengan hasil `password_hash('password-baru', PASSWORD_DEFAULT)`.

## Struktur Folder

```text
09-polling-voting/
  README.md
  index.php              # router + semua halaman (list, vote, hasil, admin)
  config/database.php    # koneksi MySQLi (db polling_db)
  database/schema.sql    # tabel polls, poll_options, votes + seed 1 polling
  src/helpers.php        # e(), csrf, flash, db(), fetch_poll()
  src/auth.php           # login admin
  assets/css/style.css   # tema bold modern
  assets/js/app.js       # tambah opsi + cegah double submit
```

## Skema Database

- `polls` — pertanyaan, deskripsi, status aktif.
- `poll_options` — opsi jawaban, terhubung ke polling (cascade delete).
- `votes` — satu baris per suara; menyimpan `voter_hash` dan `ip_hash` untuk cek duplikat.

## Catatan Keamanan & Batasan

Prepared statement dipakai untuk semua query berparameter, output selalu di-escape, dan setiap form POST memverifikasi CSRF token.

Aturan **1 vote per perangkat** di sini **best effort**, bukan anti-fraud sejati:

- Penanda disimpan pada **session** dan **hash IP + user-agent**.
- IP bisa berubah (jaringan mobile/ganti Wi-Fi).
- IP bisa dipakai bersama banyak orang (NAT, kantor, kampus).
- User bisa menghapus cookie session atau memakai mode incognito untuk memilih lagi.

Untuk pemilihan yang serius (butuh satu suara per orang), gunakan login/akun, verifikasi email/OTP, atau sistem identitas eksternal. Ini didokumentasikan agar jelas, bukan disembunyikan.

## Lisensi

© 2026 Muhammad Faza Husnan - [https://github.com/fazasync](https://github.com/fazasync)
