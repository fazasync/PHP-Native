# Arsip Surat Masuk/Keluar (PHP Native)

Aplikasi arsip surat masuk dan keluar berbasis PHP 8 native + MySQLi. Tanpa framework, tanpa Composer.

## Preview

![Preview](screenshots/preview.jpg)

## Fitur

- Login admin (demo: `admin` / `admin123`).
- Dashboard ringkasan + daftar arsip.
- CRUD surat: nomor surat, jenis (masuk/keluar), perihal, pengirim/tujuan, tanggal surat, ringkasan.
- Upload lampiran aman: hanya PDF/JPG/PNG, maks. 2 MB per berkas, validasi ekstensi + MIME (`finfo`) + cek gambar, nama file acak di server.
- Pencarian/filter: kata kunci, jenis, rentang tanggal.
- Detail surat + unduh lampiran.
- Hapus surat sekaligus menghapus file lampirannya.
- Keamanan dasar: CSRF token, prepared statements (MySQLi), output di-escape (`htmlspecialchars`), session regenerate saat login.

## Struktur

```text
10-surat-menyurat/
├── assets/
│   ├── css/style.css
│   └── js/app.js
├── config/
│   └── database.php
├── database/
│   └── schema.sql
├── src/
│   ├── auth.php
│   └── helpers.php
├── uploads/
│   └── .gitignore
├── index.php
└── README.md
```

## Persyaratan

- PHP 8.0+ (ekstensi: `mysqli`, `fileinfo`, `mbstring`).
- MySQL / MariaDB.

## Cara Menjalankan

1. Impor skema database:

   ```bash
   mysql -u root -p < database/schema.sql
   ```

   Perintah ini membuat database `surat_menyurat_db` beserta tabel dan data contoh.

2. Sesuaikan koneksi database bila perlu. Default ada di `config/database.php`:

   - `DB_HOST` (default `127.0.0.1`)
   - `DB_USER` (default `root`)
   - `DB_PASS` (default kosong)
   - `DB_NAME` (default `surat_menyurat_db`)

   Bisa juga lewat environment variable.

3. Jalankan server PHP bawaan dari folder proyek:

   ```bash
   php -S localhost:8000
   ```

4. Buka `http://localhost:8000` lalu masuk dengan:

   - Nama pengguna: `admin`
   - Kata sandi: `admin123`

## Catatan Keamanan

- Ganti kata sandi admin sebelum dipakai nyata. Buat hash baru:

  ```bash
  php -r "echo password_hash('sandi-baru', PASSWORD_DEFAULT), PHP_EOL;"
  ```

  Lalu tempel hasilnya ke konstanta `ADMIN_PASSWORD_HASH` di `src/auth.php`.

- Folder `uploads/` harus bisa ditulis oleh web server/PHP.
- Lampiran disimpan dengan nama acak (bukan nama asli) untuk menghindari penebakan path/eksekusi nama berbahaya. Nama asli hanya disimpan di database untuk tampilan/unduh.
- Untuk produksi: pakai HTTPS, set `session.cookie_secure=1`, dan letakkan `uploads/` di luar document root bila memungkinkan (lalu sesuaikan `UPLOAD_DIR` di `src/helpers.php`).

## Lisensi / Kredit

© 2026 Muhammad Faza Husnan - https://github.com/fazasync
