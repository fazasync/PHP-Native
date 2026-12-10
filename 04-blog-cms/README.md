# Rembulan — Blog CMS Sederhana (PHP Native)

CMS blog kecil bergaya majalah/editorial. PHP 8 native + MySQLi, tanpa framework, tanpa Composer.

## Preview

![Preview](screenshots/preview.jpg)

## Fitur

- Halaman publik: daftar tulisan terbit, pencarian judul/isi, halaman baca per slug.
- Admin: login/logout, dashboard ringkasan, CRUD tulisan.
- Slug otomatis dari judul (bisa disunting manual), unik.
- Status `draft` / `published`; waktu terbit diisi saat pertama kali terbit.
- Keamanan dasar: CSRF token, prepared statement (MySQLi), output di-escape (`htmlspecialchars`), `password_hash`/`password_verify`.
- Konten disimpan teks biasa; dirender aman dengan `nl2br(e(...))`.

## Struktur

```
04-blog-cms/
├── index.php              # Router + halaman publik & admin
├── config/database.php    # Koneksi MySQLi (lazy)
├── database/schema.sql    # Skema + seed admin & contoh tulisan
├── src/
│   ├── helpers.php        # e(), csrf, flash, slug, view
│   └── auth.php           # Login/logout/session
├── assets/
│   ├── css/style.css      # Gaya editorial (off-white/ink/crimson)
│   └── js/app.js          # Konfirmasi hapus, auto-slug, guard naskah
└── README.md
```

## Persyaratan

- PHP 8+ dengan ekstensi `mysqli` aktif.
- MySQL / MariaDB.

Catatan Windows/XAMPP: bila `php` bawaan sistem tidak memuat `mysqli`, jalankan dengan PHP XAMPP (contoh `C:\xampp\php\php.exe`).

## Setup

1. Buat database dan tabel:
   ```bash
   mysql -u root -p < database/schema.sql
   ```
   (atau impor `database/schema.sql` lewat phpMyAdmin)

2. Sesuaikan kredensial bila perlu lewat environment variable (default sudah cocok untuk XAMPP lokal):
   - `DB_HOST` (default `127.0.0.1`)
   - `DB_PORT` (default `3306`)
   - `DB_USER` (default `root`)
   - `DB_PASS` (default kosong)
   - `DB_NAME` (default `blog_cms_db`)

3. Jalankan server PHP dari folder proyek:
   ```bash
   php -S 127.0.0.1:8000 -t .
   ```
   Buka `http://127.0.0.1:8000`.

## Akun Demo

- Email: `admin@local.test`
- Kata sandi: `admin123`

## Rute

| URL | Fungsi |
|---|---|
| `index.php` | Beranda / daftar tulisan terbit |
| `index.php?q=...` | Cari tulisan |
| `index.php?post={slug}` | Baca satu tulisan |
| `index.php?admin=login` | Login redaksi |
| `index.php?admin=dashboard` | Ringkasan |
| `index.php?admin=posts` | Kelola tulisan |
| `index.php?admin=post-form` | Tulis baru |
| `index.php?admin=post-form&id={id}` | Ubah tulisan |

## Catatan Desain

- Nuansa kertas off-white, tinta gelap, aksen crimson.
- Judul serif (`Playfair Display`), body sans (`Inter`).
- Hirarki tipografi kuat: masthead, hero edisi, lead story, grid kartu, halaman baca dengan drop cap.

---
© 2026 Muhammad Faza Husnan - https://github.com/fazasync