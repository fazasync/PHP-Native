# Festiva — Pendaftaran Event

Aplikasi pendaftaran event berbasis **PHP 8 native** (tanpa framework, tanpa Composer) dengan **MySQLi**. Nuansa visual festif namun profesional (deep violet/ink + aksen hangat), fokus pada alur daftar yang cepat dan tiket yang jelas.

## Preview

![Preview](screenshots/preview.jpg)

## Fitur

**Publik**
- Lihat daftar event, tanggal/lokasi, harga, dan sisa kuota real-time.
- Daftar event (nama, email, nomor WhatsApp).
- Kode tiket unik dibuat otomatis per pendaftaran (`FST-...`) dan ditampilkan di halaman tiket.
- Validasi: kuota penuh ditolak, satu email hanya bisa daftar satu kali per event, input wajib tervalidasi.

**Admin**
- Login admin untuk melihat daftar peserta per event.
- Ringkasan jumlah event, total peserta, dan sisa kuota.
- Export peserta per event ke CSV (aman dari CSV formula injection).

**Keamanan**
- CSRF token pada semua form POST.
- Query database memakai prepared statement (MySQLi).
- Output HTML di-escape (`htmlspecialchars`).
- Password admin diverifikasi dengan `password_hash`/`password_verify`.
- Session ID diregenerasi saat login.

## Struktur

```text
07-event-registration/
├── index.php               # Halaman publik, tiket, dan admin (satu entry point)
├── config/
│   └── database.php        # Koneksi MySQLi (db: event_registration_db)
├── database/
│   └── schema.sql          # Skema + seed 2 event contoh
├── src/
│   ├── helpers.php         # Helper (escape, CSRF, flash, format, tiket)
│   └── auth.php            # Login/logout admin
├── assets/
│   ├── css/style.css       # Gaya tampilan
│   └── js/app.js           # Dialog daftar, info kuota, cetak tiket
└── README.md
```

## Persyaratan

- PHP 8.x dengan ekstensi `mysqli` aktif.
- MySQL / MariaDB.

## Cara menjalankan

1. Buat database dan impor skema + data contoh:

   ```bash
   mysql -u root -p < database/schema.sql
   ```

2. Sesuaikan kredensial database di `config/database.php` bila perlu (`DB_HOST`, `DB_USER`, `DB_PASS`).

3. Jalankan server PHP bawaan dari folder proyek:

   ```bash
   cd "07-event-registration"
   php -S localhost:8000
   ```

4. Buka `http://localhost:8000`.

## Akun admin (demo)

- Username: `admin`
- Password: `admin123`

## Catatan

- Halaman peserta admin: `index.php?page=admin`.
- Export CSV tersedia di dashboard admin (per event).
- Jika melihat error koneksi database, pastikan MySQL aktif dan `database/schema.sql` sudah diimpor.

---
&copy; 2026 Muhammad Faza Husnan - https://github.com/fazasync
