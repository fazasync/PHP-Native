<?php
declare(strict_types=1);

const DB_HOST = '127.0.0.1';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'event_registration_db';

/**
 * Koneksi MySQLi tunggal (lazy) untuk seluruh aplikasi.
 */
function db(): mysqli
{
    static $connection = null;

    if ($connection instanceof mysqli) {
        return $connection;
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        $connection = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        $connection->set_charset('utf8mb4');
    } catch (mysqli_sql_exception $exception) {
        http_response_code(500);
        exit('Koneksi database gagal. Pastikan MySQL berjalan dan database/schema.sql sudah diimpor.');
    }

    return $connection;
}
