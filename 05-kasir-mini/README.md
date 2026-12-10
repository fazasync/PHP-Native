# Kasir Mini (POS Sederhana)

Aplikasi kasir/point-of-sale sederhana berbasis **PHP 8 native** + **MySQLi** + **MySQL**. Tanpa framework, tanpa Composer. Fokus pada alur kasir yang cepat: pilih produk, hitung total, simpan transaksi, cetak struk.

## Preview

![Preview](screenshots/preview.jpg)

## Fitur

- **Dashboard**: omzet & jumlah transaksi hari ini, produk terdaftar, peringatan stok kritis, 6 transaksi terakhir.
- **CRUD Produk**: tambah/ubah/hapus (nama, harga, stok). Produk yang sudah punya riwayat transaksi tidak dihapus (dilindungi foreign key) — ubah stoknya saja.
- **Transaksi Baru (Kasir)**:
  - Pilih produk dengan isi qty (produk stok 0 tidak ditampilkan).
  - Total & kembalian dihitung otomatis (JavaScript) saat mengetik.
  - Pencarian produk di layar kasir.
  - Nominal bayar default = total; bisa diubah.
- **Riwayat Transaksi**: daftar 100 transaksi terakhir.
- **Struk Pembayaran**: detail item, total, bayar, kembali; tampilan seperti struk; tombol cetak (CSS print-friendly).
- **Keamanan dasar**: CSRF token, prepared statement (MySQLi), output di-escape (`htmlspecialchars`), validasi qty/harga/stok/bayar, pengurangan stok aman (query `stok >= qty`) dalam transaksi DB.

## Nuansa Desain

POS utilitarian: dark charcoal + aksen teal, kontras tinggi, angka besar yang mudah dibaca, panel ringkas, dan detail struk bergaya receipt. Fungsional, cepat dipindai.

## Struktur Folder

```text
05-kasir-mini/
├── index.php               # router + controller + tampilan (dashboard/produk/transaksi/riwayat/struk)
├── config/
│   └── database.php        # koneksi MySQLi
├── database/
│   └── schema.sql          # skema DB + seed produk contoh
├── src/
│   └── helpers.php         # e, redirect, csrf, flash, db, url, rupiah, tgl
├── assets/
│   ├── css/style.css       # tema POS + CSS cetak struk
│   └── js/app.js           # hitung total/kembalian, filter produk, konfirmasi hapus, print
└── README.md
```

## Persyaratan

- PHP 8.0+ (disarankan 8.1+) dengan ekstensi `mysqli`.
- MySQL / MariaDB.
- Web server lokal (Laragon / XAMPP / WAMP) atau PHP built-in server.

## Cara Menjalankan

1. **Letakkan folder proyek** di document root web server Anda (mis. `htdocs` / `www`), atau jalankan dari folder ini.
2. **Buat database & impor skema**:
   ```bash
   mysql -u root -p < database/schema.sql
   ```
   Perintah ini membuat database `kasir_mini_db` beserta tabel `products`, `transactions`, `transaction_items` dan data contoh.
3. **Sesuaikan koneksi** di `config/database.php` bila perlu:
   ```php
   const DB_HOST = 'localhost';
   const DB_USER = 'root';
   const DB_PASS = '';
   const DB_NAME = 'kasir_mini_db';
   ```
4. **Jalankan**:
   - Laragon/XAMPP: buka `http://localhost/05-kasir-mini/`
   - PHP built-in server (dari folder proyek):
     ```bash
     php -S localhost:8000
     ```
     lalu buka `http://localhost:8000`.

## Alur Pakai Singkat

1. Buka **Produk** → tambah/atur produk & stok.
2. Buka **Transaksi Baru** → isi qty pada produk yang dibeli.
3. Cek total (otomatis) → isi uang diterima bila perlu → klik **Bayar & Simpan**.
4. Struk terbuka otomatis → klik **Cetak struk** untuk print.
5. Lihat kembali di **Riwayat**.

## Catatan Keamanan

- Semua query tulis/baca data user memakai prepared statement (`$stmt->bind_param`).
- Semua output HTML di-escape dengan `e()` / `htmlspecialchars`.
- Form POST diverifikasi token CSRF.
- Qty, harga, stok, bayar divalidasi sebagai integer. Qty transaksi harus ≥ 1.
- Pengurangan stok dilakukan di dalam transaksi SQL dan memakai guard `WHERE stok >= ?` agar stok tidak minus saat kondisi balapan.

## Lisensi

Bebas dipakai untuk belajar.

© 2026 Muhammad Faza Husnan - https://github.com/fazasync
