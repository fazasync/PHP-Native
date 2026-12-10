# PHP Native Project Collection

Kumpulan project **PHP Native** (tanpa framework, tanpa Composer) untuk latihan, referensi tugas kuliah, dan bahan belajar. Setiap project berdiri sendiri, punya dokumentasi sendiri, dan bisa dijalankan di XAMPP.

## Daftar Project

| No | Folder | Nama | Tipe | Deskripsi Singkat |
|---|---|---|---|---|
| 01 | `01-company-profile` | Company Profile + Kontak | Frontend/Lead | Landing page profil usaha dengan form kontak tersimpan ke database dan halaman admin inbox. |
| 02 | `02-guestbook` | Buku Tamu Digital | CRUD | Buku tamu publik dengan validasi, pagination, dan hapus pesan. |
| 03 | `03-todo-mysqli` | Todo App + Auth | Fullstack | Aplikasi todo dengan register/login, session, CRUD task, status, dan filter. |
| 04 | `04-blog-cms` | Blog CMS Sederhana | Fullstack | CMS blog dengan login admin, CRUD post, slug, draft/publish, search, dan halaman publik. |
| 05 | `05-kasir-mini` | Kasir Mini / POS | Fullstack | Aplikasi kasir sederhana: produk, transaksi, hitung total, riwayat, dan struk cetak. |
| 06 | `06-inventory-barang` | Inventory Barang | Fullstack | Manajemen stok barang dengan riwayat masuk/keluar dan peringatan stok menipis. |
| 07 | `07-event-registration` | Pendaftaran Event | Fullstack | Pendaftaran event dengan kuota, kode tiket unik, daftar peserta, dan export CSV. |
| 08 | `08-booking-ruangan` | Booking Ruangan | Fullstack | Pemesanan ruangan dengan cek bentrok jadwal, status booking, dan riwayat. |
| 09 | `09-polling-voting` | Polling / Voting | Fullstack | Polling dengan opsi dinamis, aturan 1 vote, dan hasil visual berbasis CSS/SVG. |
| 10 | `10-surat-menyurat` | Arsip Surat Masuk/Keluar | Fullstack | Arsip surat dengan kategori, filter, pencarian, dan upload lampiran aman. |

> Daftar ini wajib diperbarui setiap kali ada project baru.

## Kebutuhan Umum

- PHP 8.x (disarankan sesuai XAMPP terbaru)
- MySQL / MariaDB (via XAMPP)
- Browser modern
- Web server Apache (XAMPP) atau PHP built-in server untuk preview UI

## Cara Menjalankan (XAMPP)

1. Clone/download repository ini.
2. Letakkan folder project yang ingin dijalankan ke `htdocs` XAMPP, contoh:
   - `C:\xampp\htdocs\01-company-profile`
3. Nyalakan **Apache** dan **MySQL** dari XAMPP Control Panel.
4. Buat database sesuai instruksi di `README.md` masing-masing project.
5. Import file `database/schema.sql` project terkait lewat phpMyAdmin.
6. Sesuaikan koneksi database di `config/database.php` bila perlu.
7. Buka browser:
   - `http://localhost/01-company-profile` (sesuaikan nama folder)

### Opsi: PHP Built-in Server

Untuk cek tampilan cepat (tanpa Apache):

```bash
php -S localhost:8000 -t 01-company-profile
```

Lalu buka `http://localhost:8000`.

Catatan: fitur database tetap butuh MySQL/MariaDB yang aktif.

## Konvensi Project

- **PHP Native**: tanpa framework, tanpa dependency Composer.
- **Database**: MySQL/MariaDB dengan koneksi **MySQLi**.
- **Keamanan dasar**: prepared statement untuk input user, `htmlspecialchars()` saat output, CSRF token pada form mutasi, password hash untuk akun.
- **Struktur umum**:

```text
nn-nama-project/
  README.md
  index.php
  config/database.php
  database/schema.sql
  src/
  assets/css/
  assets/js/
```

- Setiap project punya `README.md` sendiri (deskripsi, fitur, cara install, akun demo bila ada).
- Data sensitif/lokal (mis. config lokal, upload runtime) tidak disarankan di-commit mentah tanpa kebutuhan.

## Akun Demo (untuk project dengan login)

Jika project memiliki fitur autentikasi, akun demo default:

- Username: `admin`
- Password: `admin123`
- Email (jika dipakai): `admin@local.test`

Detail final tetap lihat `README.md` masing-masing project.

## Catatan untuk Kontributor/Pemilik

- Tambah project baru = tambah folder baru + `README.md` project + update tabel daftar project di README ini.
- Gunakan nama folder dengan format `nn-nama-project`.
- Jaga kode tetap sederhana, mudah dipahami, dan bisa dijalankan lokal.

## Lisensi & Hak Cipta

© 2026 Muhammad Faza Husnan. All rights reserved.

- GitHub: [https://github.com/fazasync](https://github.com/fazasync)

Konten dan kode dalam repository ini dibuat oleh **Muhammad Faza Husnan**. Silakan gunakan sebagai referensi belajar/tugas dengan tetap mencantumkan atribusi yang sesuai.
