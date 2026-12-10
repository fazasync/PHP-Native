<?php
declare(strict_types=1);

/**
 * Koneksi MySQLi tunggal (lazy).
 * Ubah kredensial lewat environment variable bila perlu.
 */
function db(): mysqli
{
    static $conn = null;

    if ($conn instanceof mysqli) {
        return $conn;
    }

    if (!extension_loaded('mysqli')) {
        http_response_code(500);
        exit('Ekstensi PHP mysqli belum aktif. Aktifkan mysqli di php.ini.');
    }

    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') ?: '';
    $name = getenv('DB_NAME') ?: 'blog_cms_db';
    $port = (int) (getenv('DB_PORT') ?: 3306);

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        $conn = new mysqli($host, $user, $pass, $name, $port);
        $conn->set_charset('utf8mb4');
    } catch (mysqli_sql_exception $e) {
        http_response_code(500);
        exit('Koneksi database gagal. Periksa config/database.php dan pastikan schema.sql sudah diimpor.');
    }

    return $conn;
}
