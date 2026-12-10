# SIPERU — Sistem Peminjaman Ruangan (PHP Native)

Aplikasi web peminjaman ruangan berbasis **PHP 8 native** (tanpa framework, tanpa Composer) dengan **MySQLi** + **MySQL**. Nuansa desain: *calm institutional* (blue-gray + aksen mint), layout lapang, nuansa papan jadwal, terpercaya.

## Preview

![Preview](screenshots/preview.jpg)

## Fitur

- **Daftar ruangan** — kartu ruangan (kapasitas, lokasi, fasilitas) + ringkasan statistik.
- **Form peminjaman** — pilih ruangan, nama peminjam, tanggal, jam mulai/selesai, keperluan.
- **Cek bentrok jadwal** — server menolak peminjaman bila rentang waktu bertabrakan dengan booking lain di ruangan & tanggal yang sama berstatus `pending`/`approved` (overlap check). Saat admin menyetujui, bentrok dicek ulang.
- **Daftar/jadwal booking** — papan jadwal publik, filter per tanggal.
- **Admin** — login, kelola status: setujui / tolak / batalkan / kembalikan ke menunggu.
- **Keamanan dasar**: CSRF token (semua form POST), prepared statements (semua query dengan data user), output di-escape (`htmlspecialchars`), validasi rentang waktu & tanggal, session regenerate saat login.

## Struktur

```
08-booking-ruangan/
├── index.php               # Router + halaman (ruangan, booking, daftar, login, admin)
├── config/
│   └── database.php        # Koneksi MySQLi (db: booking_ruangan_db)
├── database/
│   └── schema.sql          # Skema + seed 6 ruangan
├── src/
│   ├── helpers.php         # e(), csrf, flash, validasi, query helper
│   └── auth.php            # Login admin (demo)
├── assets/
│   ├── css/style.css
│   └── js/app.js
└── README.md
```

## Prasyarat

- PHP 8.0+ dengan ekstensi `mysqli` aktif
- MySQL / MariaDB
- Web server (Apache/Nginx) atau PHP built-in server

## Cara menjalankan

1. **Impor database**
   ```bash
   mysql -u root -p < database/schema.sql
   ```
   Atau impor `database/schema.sql` lewat phpMyAdmin. Ini membuat database `booking_ruangan_db`, tabel `rooms` & `bookings`, dan 6 data ruangan contoh.

2. **Sesuaikan koneksi** (bila perlu) di `config/database.php`:
   ```php
   const DB_HOST = '127.0.0.1';
   const DB_USER = 'root';
   const DB_PASS = '';
   const DB_NAME = 'booking_ruangan_db';
   ```

3. **Jalankan**
   - Taruh folder di document root web server (mis. `htdocs`/`www`), lalu buka `http://localhost/08-booking-ruangan/`.
   - Atau pakai PHP built-in server dari dalam folder proyek:
     ```bash
     php -S localhost:8000
     ```
     Lalu buka `http://localhost:8000`.

## Akun demo admin

- Username: `admin`
- Password: `admin123`

Admin bisa mengubah status peminjaman (Setujui / Tolak / Batalkan / Tunda). Akun demo didefinisikan di `src/auth.php` (hash password, bukan plaintext).

## Catatan teknis

- Status booking: `pending` (menunggu), `approved` (disetujui), `rejected` (ditolak), `cancelled` (dibatalkan).
- Deteksi bentrok: dua booking bertabrakan bila berada di ruangan & tanggal yang sama, keduanya `pending/approved`, dan interval waktunya overlap (`mulai_baru < selesai_lama` DAN `selesai_baru > mulai_lama`).
- Validasi waktu: format `HH:MM` 24 jam, `jam_mulai < jam_selesai`, tanggal tidak boleh lampau.
- Untuk beban tinggi, tambah transaksi + `SELECT ... FOR UPDATE` di sekitar cek bentrok & insert (ditandai `ponytail:` di kode).

## Lisensi / kredit

© 2026 Muhammad Faza Husnan - https://github.com/fazasync
