<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');
session_start();

const DB_HOST = '127.0.0.1';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'todo_app_db';
const APP_NAME = 'Todo Produktif';

function db(): mysqli
{
    static $conn = null;
    if ($conn instanceof mysqli) {
        return $conn;
    }

    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($conn->connect_errno) {
        http_response_code(500);
        exit('Koneksi database gagal. Periksa config/database.php dan pastikan MySQL aktif.');
    }
    $conn->set_charset('utf8mb4');
    return $conn;
}
