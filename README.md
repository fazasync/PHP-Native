# PHP Native Project Collection

Repository ini berisi kumpulan project **PHP Native** yang aku buat untuk belajar, latihan coding, referensi tugas kuliah, dan mengembangkan kemampuan web development.

Semua project di sini dibuat menggunakan PHP Native tanpa framework dan tanpa Composer. Jadi, kodenya bisa dipelajari secara langsung, mulai dari proses PHP, pengelolaan database, sampai bagaimana sebuah fitur website bekerja.

Setiap project memiliki folder dan dokumentasinya masing-masing, sehingga kamu bisa mencoba project yang kamu inginkan tanpa harus menjalankan semuanya sekaligus.

## 📂 Daftar Project

Berikut adalah project yang tersedia di repository ini:

| No. | Folder | Nama Project | Deskripsi |
|---|---|---|---|
| 01 | `01-company-profile` | Company Profile + Kontak | Website profil usaha dengan halaman kontak, penyimpanan pesan ke database, dan halaman admin untuk melihat pesan masuk. |
| 02 | `02-guestbook` | Buku Tamu Digital | Buku tamu online untuk menyimpan pesan pengunjung, dilengkapi validasi, pagination, dan fitur hapus pesan. |
| 03 | `03-todo-mysqli` | Todo App + Auth | Aplikasi pengelola tugas dengan register, login, tambah tugas, edit, hapus, dan filter status. |
| 04 | `04-blog-cms` | Blog CMS Sederhana | Website blog dengan halaman admin untuk mengelola artikel, draft, publish, slug, dan pencarian. |
| 05 | `05-kasir-mini` | Kasir Mini / POS | Aplikasi kasir sederhana untuk mengelola produk, mencatat transaksi, menghitung total belanja, dan mencetak struk. |
| 06 | `06-inventory-barang` | Inventory Barang | Aplikasi pengelolaan stok barang dengan pencatatan barang masuk, barang keluar, dan peringatan stok menipis. |
| 07 | `07-event-registration` | Pendaftaran Event | Sistem pendaftaran peserta event dengan kuota, kode tiket unik, daftar peserta, dan export data ke CSV. |
| 08 | `08-booking-ruangan` | Booking Ruangan | Aplikasi pemesanan ruangan dengan pengecekan jadwal agar tidak terjadi bentrok, status booking, dan riwayat pemesanan. |
| 09 | `09-polling-voting` | Polling / Voting | Sistem polling dengan pilihan yang bisa ditambahkan secara dinamis, aturan satu kali voting, dan tampilan hasil voting. |
| 10 | `10-surat-menyurat` | Arsip Surat Masuk/Keluar | Aplikasi untuk mengelola arsip surat masuk dan keluar, lengkap dengan kategori, pencarian, filter, dan upload lampiran. |

> **Catatan:** Daftar project ini akan terus diperbarui setiap kali ada project baru yang ditambahkan ke repository.

## 🛠️ Teknologi yang Digunakan

Project-project di repository ini menggunakan teknologi yang cukup umum dan mudah ditemukan, yaitu:

- **PHP 8.x** sebagai bahasa pemrograman utama.
- **MySQL / MariaDB** untuk menyimpan data.
- **MySQLi** untuk menghubungkan PHP dengan database.
- **HTML, CSS, dan JavaScript** untuk membangun tampilan website.
- **Apache** sebagai web server (menggunakan XAMPP).
- **phpMyAdmin** untuk mengelola database.

Tidak perlu menginstal framework atau dependency Composer tambahan.

## 🚀 Cara Menjalankan Project

Kalau kamu ingin mencoba salah satu project di repository ini, ikuti langkah berikut.

### 1. Download Repository

Clone repository menggunakan Git:

```bash
git clone https://github.com/fazasync/php-native-project-collection.git
```

Atau download repository dalam bentuk ZIP melalui GitHub.

### 2. Pindahkan ke Folder htdocs

Setelah selesai, pindahkan folder project yang ingin dijalankan ke dalam folder `htdocs` milik XAMPP.

Contoh:

```text
C:\xampp\htdocs\01-company-profile
```

### 3. Jalankan XAMPP

Buka XAMPP Control Panel, kemudian aktifkan:

- Apache
- MySQL

Pastikan keduanya berjalan dengan normal.

### 4. Buat Database

Buka phpMyAdmin melalui:

```text
http://localhost/phpmyadmin
```

Buat database sesuai petunjuk pada README masing-masing project.

Setelah itu, import file `database/schema.sql` jika tersedia.

### 5. Atur Koneksi Database

Buka file konfigurasi database pada project:

```text
config/database.php
```

Sesuaikan pengaturan koneksi dengan konfigurasi MySQL di komputer kamu.

### 6. Jalankan di Browser

Buka browser dan akses alamat berikut:

```text
http://localhost/01-company-profile
```

Ganti `01-company-profile` sesuai folder project yang ingin kamu jalankan.

**Selesai!** Sekarang kamu sudah bisa mencoba project tersebut.

### Alternatif: PHP Built-in Server

Kalau hanya ingin menjalankan project untuk melihat tampilannya, kamu juga bisa menggunakan PHP Built-in Server.

```bash
php -S localhost:8000 -t 01-company-profile
```

Kemudian buka:

```text
http://localhost:8000
```

Perlu diingat, fitur yang membutuhkan database tetap memerlukan MySQL atau MariaDB yang aktif.

## 📁 Struktur Folder

Agar setiap project mudah dipahami dan dikembangkan, aku menggunakan struktur folder yang kurang lebih seperti ini:

```text
nama-project/
│
├── README.md
├── index.php
│
├── config/
│   └── database.php
│
├── database/
│   └── schema.sql
│
├── src/
│
└── assets/
    ├── css/
    └── js/
```

Struktur bisa sedikit berbeda tergantung kebutuhan masing-masing project.

## 🔐 Keamanan dan Penulisan Kode

Walaupun menggunakan PHP Native, bukan berarti keamanan aplikasi boleh diabaikan.

Beberapa hal yang diterapkan dalam project ini:

- Menggunakan prepared statement untuk mencegah SQL Injection.
- Menggunakan `htmlspecialchars()` untuk mengamankan output HTML.
- Menggunakan CSRF token pada form yang melakukan perubahan data.
- Menggunakan `password_hash()` dan `password_verify()` untuk pengelolaan password.
- Menggunakan session untuk mengelola autentikasi pengguna.
- Memisahkan konfigurasi database dari file utama aplikasi.

Tujuannya agar project tidak hanya bisa berjalan, tetapi juga memiliki dasar penulisan kode yang baik.

## 👤 Akun Demo

Untuk project yang memiliki fitur login, beberapa project mungkin menyediakan akun demo agar kamu bisa langsung mencoba fitur yang tersedia.

Akun default yang direncanakan:

| Keterangan | Akun |
|---|---|
| Username | `admin` |
| Password | `admin123` |
| Email | `admin@local.test` |

Namun, tidak semua project menggunakan akun yang sama. Silakan cek README di dalam folder project untuk mengetahui akun demo yang benar.

## 🤝 Ingin Mengembangkan Project?

Repository ini masih bisa terus dikembangkan. Kalau kamu ingin menambahkan project baru, ada beberapa hal yang perlu diperhatikan:

1. Buat folder baru dengan format `nn-nama-project`.
2. Tambahkan file `README.md` yang menjelaskan project.
3. Sertakan file database jika project membutuhkannya.
4. Pastikan project bisa dijalankan secara lokal.
5. Perbarui tabel daftar project pada README utama ini.

Aku ingin setiap project tetap sederhana, mudah dipahami, dan bisa dipelajari oleh developer yang masih dalam tahap belajar.

## 📌 Tentang Repository Ini

Repository ini merupakan kumpulan project pribadi yang dibuat sebagai bagian dari proses belajar dan pengembangan kemampuan di bidang **Web Development**, khususnya backend development menggunakan PHP.

Semua project di sini diharapkan bisa menjadi referensi bagi siapa saja yang sedang belajar PHP Native, mengerjakan tugas kuliah, atau ingin memahami cara kerja aplikasi web sederhana.

Kalau ada ide, saran, atau perbaikan, silakan sampaikan melalui GitHub.

## 🔗 Temukan Aku

- **GitHub:** https://github.com/fazasync
- **Portfolio:** https://fazasync.vercel.app
- **Instagram:** https://instagram.com/fazahsn_

---

© 2026 Muhammad Faza Husnan

Dibuat dengan semangat belajar, mencoba, dan terus berkembang.

**Happy Coding! 🚀**
