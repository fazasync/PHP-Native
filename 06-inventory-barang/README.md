# Inventaris Barang — Gudang // CTRL

Aplikasi inventaris stok barang berbasis **PHP 8 native + MySQLi** (tanpa framework, tanpa Composer). Mencatat master barang, transaksi stok masuk/keluar, peringatan stok menipis, dan riwayat pergerakan stok.

Tampilan: admin industrial — palet cool gray dengan aksen safety orange, tabel terstruktur, badge status, tipografi utilitarian.

## Preview

![Preview](screenshots/preview.jpg)

## Fitur

- CRUD master barang: kode, nama, satuan, stok minimum (kode unik).
- Catat stok masuk dan stok keluar dengan catatan.
- Stok diperbarui otomatis dalam satu transaksi database (`SELECT ... FOR UPDATE` + commit/rollback).
- Validasi jumlah > 0 dan stok tidak boleh minus saat keluar.
- Peringatan stok menipis di dashboard saat `stok <= stok_minimum`, termasuk perhitungan defisit.
- Riwayat transaksi dengan filter berdasarkan barang dan tipe (masuk/keluar).
- CSRF token, prepared statement MySQLi, output di-escape dengan `htmlspecialchars`.
- Barang yang sudah punya riwayat transaksi tidak bisa dihapus (riwayat tetap utuh).

## Kebutuhan

- PHP 8.1+ dengan ekstensi `mysqli`
- MySQL 8 / MariaDB 10.4+

## Instalasi

1. Salin folder `06-inventory-barang` ke direktori web server (mis. `htdocs`).
2. Impor skema dan data contoh:

   ```bash
   mysql -u root -p < database/schema.sql
   ```

   Atau lewat phpMyAdmin: buat/impor file `database/schema.sql`.
3. Sesuaikan kredensial di `config/database.php` bila perlu (default: host `localhost`, user `root`, password kosong, database `inventory_db`).
4. Jalankan:

   ```bash
   php -S localhost:8000
   ```

   lalu buka `http://localhost:8000`.

## Struktur

```
06-inventory-barang/
├── index.php              # router halaman + aksi POST (dashboard, barang, transaksi, riwayat)
├── config/
│   └── database.php       # koneksi MySQLi
├── database/
│   └── schema.sql         # tabel items, stock_movements, seed contoh
├── src/
│   └── helpers.php        # escape, CSRF, flash, format angka/tanggal, badge stok
├── assets/
│   ├── css/style.css
│   └── js/app.js
└── README.md
```

## Alur kerja

1. Tambah barang di **Master Barang** (stok awal 0).
2. Catat **stok masuk** untuk mengisi stok dari pembelian/restock.
3. Catat **stok keluar** untuk pemakaian; sistem menolak jika jumlah melebihi stok.
4. Pantau **Dashboard** untuk barang berstatus `MENIPIS`/`HABIS`.
5. Telusuri **Riwayat Stok** dengan filter barang/tipe.

## Catatan teknis

- Semua query memakai prepared statement; tidak ada string SQL yang disusun dari input pengguna (kecuali klausa filter yang dibangun dari daftar tetap).
- Transaksi stok berjalan di dalam `begin_transaction()`; baris barang dikunci dengan `FOR UPDATE`, sehingga dua transaksi keluar bersamaan tidak bisa membuat stok negatif.
- Kolom `stok` memakai `INT UNSIGNED` dan `CHECK (quantity > 0)` pada log.
- Skema tidak menyimpan snapshot stok di log — stok berjalan ada di `items`, log bersifat append-only.

---

© 2026 Muhammad Faza Husnan — [https://github.com/fazasync](https://github.com/fazasync)
