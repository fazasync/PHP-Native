<?php
declare(strict_types=1);

/*
 * Koneksi database — MySQLi (bukan PDO).
 * Ubah kredensial di bawah sesuai server lokal Anda.
 */
const DB_HOST = 'localhost';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'inventory_db';

if (!extension_loaded('mysqli')) {
    http_response_code(500);
    exit('Ekstensi PHP <code>mysqli</code> belum aktif. Aktifkan di php.ini.');
}

if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
}

try {
    $db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $db->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    exit('Koneksi database gagal. Pastikan MySQL berjalan dan database <code>inventory_db</code> sudah diimpor. Detail: ' . htmlspecialchars($e->getMessage()));
}
