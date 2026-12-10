# 01 — Company Profile + Kontak

Website profil perusahaan untuk **Arunara Studio** (studio arsitektur & desain interior, fiksi) dengan formulir kontak publik yang menyimpan pesan ke database, plus **inbox admin** sederhana.

## Preview

![Preview](screenshots/preview.jpg)

## Fitur

- Halaman publik: **Beranda**, **Layanan**, **Portofolio**, **Kontak**.
- Form kontak dengan validasi server-side: nama, email, subjek, pesan wajib; format email; batas panjang.
- Pesan masuk disimpan dengan **prepared statement** (MySQLi).
- Proteksi **CSRF** pada form kontak, login admin, logout, dan aksi tandai dibaca.
- Login admin dengan `password_verify()` dan session (`admin` / `admin123`).
- Inbox admin: daftar pesan, status **Baru/Dibaca**, tombol **Tandai dibaca**, dan tautan balas via email.
- Semua output di-escape dengan `htmlspecialchars()` via helper `e()`.
- Responsive, mobile nav, `focus-visible`, dan dukungan `prefers-reduced-motion`.

## Tech Stack

- PHP 8 (native, tanpa framework)
- MySQLi (bukan PDO)
- MySQL / MariaDB
- HTML semantik + CSS native (custom properties)
- JavaScript vanilla (tanpa dependency)
- Tanpa Composer / build tool

## Requirement

- XAMPP (PHP 8.x + MySQL/MariaDB) atau PHP built-in server + MySQL aktif
- Browser modern

## Cara Install & Run (XAMPP)

1. Salin folder `01-company-profile` ke `htdocs`, contoh:
   `C:\xampp\htdocs\01-company-profile`
2. Nyalakan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin`, lalu import `database/schema.sql`.
   - File tersebut membuat database `company_profile_db` dan tabel `contacts`.
   - Alternatif via terminal: `mysql -u root -p < database/schema.sql`
4. Sesuaikan koneksi bila perlu di `config/database.php`:
   ```php
   const DB_HOST = 'localhost';
   const DB_USER = 'root';
   const DB_PASS = '';
   const DB_NAME = 'company_profile_db';
   ```
5. Buka `http://localhost/01-company-profile/`.

### Opsi PHP built-in server

Dari root repository:

```bash
php -S localhost:8000 -t 01-company-profile
```

Lalu buka `http://localhost:8000`. Database tetap harus aktif.

## Akun Demo

- URL login: `http://localhost/01-company-profile/?page=login`
- Username: `admin`
- Password: `admin123`

Akun ini hardcoded di `src/auth.php` dalam bentuk hash (`password_hash`/`password_verify`). Ganti hash-nya untuk penggunaan nyata.

## Struktur Folder

```text
01-company-profile/
├── index.php              # Entry point + routing ?page=
├── config/
│   └── database.php       # Konstanta koneksi MySQLi
├── database/
│   └── schema.sql         # CREATE DATABASE + tabel contacts
├── src/
│   ├── helpers.php        # e(), redirect(), CSRF, flash, old(), db()
│   └── auth.php           # Session + login admin (password_verify)
├── assets/
│   ├── css/style.css
│   └── js/app.js
└── README.md
```

## Catatan Keamanan

- Semua query yang memakai input user memakai prepared statement.
- Semua output di-escape; pesan inbox ditampilkan via `e()` dan `nl2br()`.
- Token CSRF diverifikasi dengan `hash_equals()` pada semua aksi POST.
- Session memakai cookie `HttpOnly` dan `SameSite=Lax`; ID di-regenerate saat login/logout.
- Akun admin demo bersifat hardcoded — ganti kredensial dan aktifkan HTTPS sebelum dipakai produksi.
- Folder `config/` dan `src/` sebaiknya tidak diakses langsung; di Apache produksi tambahkan aturan deny.
- Jangan commit kredensial database produksi.

## Lisensi & Hak Cipta

© 2026 Muhammad Faza Husnan

- GitHub: [https://github.com/fazasync](https://github.com/fazasync)
