# 03 - Todo App + Auth (PHP Native + MySQLi)

Aplikasi **Todo List** sederhana dengan autentikasi, dibuat menggunakan **PHP 8 native** dan **MySQLi** (tanpa framework, tanpa Composer). Tampilan bernuansa minimal produktif (slate + aksen amber), padat namun tetap nyaman dibaca.

## Preview

![Preview](screenshots/preview.jpg)

## Fitur

- **Autentikasi**: register, login, logout (session).
- **Password aman**: `password_hash()` saat simpan, `password_verify()` saat login.
- **Todo per user**: setiap akun hanya melihat/mengelola tugas miliknya.
- **CRUD Todo**: tambah, edit, hapus, toggle selesai/belum.
- **Field tugas**: judul (wajib), deskripsi (opsional), tanggal jatuh tempo (opsional), status (`belum` / `selesai`).
- **Filter**: semua / aktif / selesai + ringkasan jumlah.
- **Keamanan dasar**: prepared statement (MySQLi), CSRF token di semua form POST, output di-escape dengan `htmlspecialchars()`.
- **UI**: dashboard ringan, responsif, bahasa Indonesia.

## Struktur Folder

```text
03-todo-mysqli/
├── index.php
├── config/
│   └── database.php
├── database/
│   └── schema.sql
├── src/
│   ├── helpers.php
│   ├── auth.php
│   └── todo.php
├── assets/
│   ├── css/style.css
│   └── js/app.js
└── README.md
```

## Persyaratan

- PHP 8.x (disarankan 8.1+)
- MySQL / MariaDB (XAMPP)
- Ekstensi PHP: `mysqli`, `session` (umumnya aktif di XAMPP)

## Cara Menjalankan (XAMPP)

1. Salin folder `03-todo-mysqli` ke `htdocs`, contoh:
   - `C:\xampp\htdocs\03-todo-mysqli`
2. Nyalakan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Buka **phpMyAdmin** lalu import:
   - `database/schema.sql`
   
   SQL ini akan membuat database `todo_app_db`, tabel `users` dan `todos`, serta akun demo.
4. Cek konfigurasi database di `config/database.php` (default XAMPP):
   - host: `127.0.0.1`
   - user: `root`
   - password: *(kosong)*
   - db: `todo_app_db`
5. Buka browser:
   - `http://localhost/03-todo-mysqli/`

## Akun Demo

- Username: `admin`
- Email: `admin@local.test`
- Password: `admin123`

## Catatan Keamanan

- Semua query tulis/baca data user memakai **prepared statement**.
- Semua form POST memakai **CSRF token**.
- Semua output teks ke HTML di-escape.
- Password tidak disimpan plain text (pakai hash).

## Lisensi

© 2026 Muhammad Faza Husnan - https://github.com/fazasync
