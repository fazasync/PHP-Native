<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/** Escape output HTML. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Redirect lalu hentikan eksekusi. */
function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

/** Ambil CSRF token dari session (buat jika belum ada). */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Verifikasi CSRF token dari POST; hentikan request jika tidak valid. */
function csrf_verify(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Sesi formulir kedaluwarsa. Muat ulang halaman dan coba lagi.');
    }
}

function flash_set(string $key, mixed $value): void
{
    $_SESSION['flash'][$key] = $value;
}

function flash_get(string $key, mixed $default = null): mixed
{
    if (!isset($_SESSION['flash'][$key])) {
        return $default;
    }
    $value = $_SESSION['flash'][$key];
    unset($_SESSION['flash'][$key]);
    return $value;
}

/** Nilai lama input form setelah validasi gagal. */
function old(string $field, string $default = ''): string
{
    return (string) ($_SESSION['old'][$field] ?? $default);
}

/** Koneksi MySQLi tunggal (lazy). */
function db(): mysqli
{
    static $conn = null;
    if ($conn instanceof mysqli) {
        return $conn;
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        $conn->set_charset('utf8mb4');
    } catch (mysqli_sql_exception $ex) {
        http_response_code(500);
        exit('Koneksi database gagal. Periksa config/database.php dan pastikan MySQL berjalan.');
    }

    return $conn;
}
