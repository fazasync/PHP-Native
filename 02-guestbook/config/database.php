<?php
declare(strict_types=1);

/**
 * Konfigurasi database + aplikasi.
 * Sesuaikan kalau MySQL kamu pakai password.
 */
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'guestbook_db');

// PIN untuk mode pengelola (hapus entri). Ganti sebelum dipakai online.
define('ADMIN_PIN', '1234');

// Jumlah entri per halaman.
define('PER_PAGE', 5);

return [
    'host' => DB_HOST,
    'user' => DB_USER,
    'pass' => DB_PASS,
    'name' => DB_NAME,
];
