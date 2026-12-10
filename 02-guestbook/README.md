# Buku Tamu Digital

Buku tamu sederhana bergaya kertas hangat: tamu menulis nama, email (opsional), dan pesan singkat; pesan tampil terbaru di atas dengan pagination. Dibuat dengan PHP 8 native + MySQLi, tanpa framework dan tanpa Composer.

## Preview

![Preview](screenshots/preview.jpg)

## Fitur

- Kirim entri baru: nama & pesan wajib, email opsional dan divalidasi.
- Daftar entri terbaru di atas, 5 per halaman.
- Hapus entri lewat POST + CSRF, dengan konfirmasi di browser.
- Mode pengelola dilindungi PIN (default `1234`, konstanta `ADMIN_PIN` di `config/database.php`).
- Proteksi CSRF di semua aksi yang mengubah data, prepared statement, output di-escape.
- Penghitung karakter pesan (maks. 500) dan flash message.
- Responsif, mobile-friendly, palet biru debu + lilac di atas latar kertas hangat.

## Kebutuhan

- PHP 8.0+ dengan ekstensi `mysqli`
- MySQL / MariaDB (XAMPP, Laragon, atau server lain)

## Instalasi (XAMPP)

1. Salin folder `02-guestbook` ke `C:\xampp\htdocs\` (Windows) atau `/opt/lampp/htdocs/` (Linux).
2. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Impor database:
   - Buka `http://localhost/phpmyadmin`, tab **Import**, pilih `database/schema.sql`, klik **Go**.
   - Atau lewat terminal: `mysql -u root < database/schema.sql`.
4. Cek `config/database.php`. Default: host `localhost`, user `root`, password kosong, database `guestbook_db`. Sesuaikan jika perlu.
5. Buka `http://localhost/02-guestbook/`.

### Mode pengelola

Klik **Mode pengelola** di bawah formulir, masukkan PIN `1234`. Tombol **Hapus** akan muncul di setiap entri. Ganti `ADMIN_PIN` di `config/database.php` sebelum dipakai di internet.

> Catatan: PIN disimpan sebagai konstanta (bukan hash) karena tujuannya sekadar gerbang sederhana untuk demo/portofolio. Untuk produksi, gunakan autentikasi pengguna sungguhan dan PIN yang di-hash.

## Struktur

```
02-guestbook/
├─ index.php              # routing sederhana + tampilan
├─ config/
│  └─ database.php        # kredensial DB, PIN, jumlah per halaman
├─ database/
│  └─ schema.sql          # CREATE DATABASE + tabel guestbook_entries
├─ src/
│  └─ helpers.php         # e, redirect, CSRF, flash, old, db, paginate
├─ assets/
│  ├─ css/style.css
│  └─ js/app.js
└─ README.md
```

## Alur singkat

- `POST index.php` dengan `action=create` → validasi → insert → redirect (pola POST/Redirect/GET).
- `POST index.php` dengan `action=delete` → cek mode pengelola + CSRF → hapus → redirect.
- `GET index.php?page=2` → daftar entri halaman 2.

## Lisensi & hak cipta

© 2026 Muhammad Faza Husnan — [github.com/fazasync](https://github.com/fazasync)
