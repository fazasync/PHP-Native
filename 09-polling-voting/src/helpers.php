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

/**
 * Identitas pemilih sederhana: hash dari IP + user-agent + salt aplikasi.
 * Dipakai bersama penanda session untuk memperkirakan "1 vote per perangkat".
 *
 * Keterbatasan (jujur saja): bukan anti-fraud sejati. IP bisa berubah (mobile),
 * IP bisa dibagi banyak orang (kantor/NAT), dan session/IP bisa dibersihkan.
 * Untuk produksi gunakan login/akun atau verifikasi eksternal.
 */
function voter_hash(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    return hash('sha256', $ip . '|' . $ua . '|polling-app-2026');
}

/** Ambil polls beserta total vote. */
function fetch_polls(bool $onlyActive = true): array
{
    $sql = "SELECT p.id, p.question, p.description, p.is_active, p.created_at,
                   COUNT(v.id) AS total_votes
            FROM polls p
            LEFT JOIN poll_options o ON o.poll_id = p.id
            LEFT JOIN votes v ON v.option_id = o.id
            " . ($onlyActive ? 'WHERE p.is_active = 1' : '') . "
            GROUP BY p.id
            ORDER BY p.created_at DESC";
    $result = db()->query($sql);
    return $result->fetch_all(MYSQLI_ASSOC);
}

/** Ambil satu poll beserta opsinya dan jumlah suara per opsi. */
function fetch_poll(int $pollId): ?array
{
    $stmt = db()->prepare('SELECT * FROM polls WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $pollId);
    $stmt->execute();
    $poll = $stmt->get_result()->fetch_assoc();
    if (!$poll) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT o.id, o.label, COUNT(v.id) AS votes
         FROM poll_options o
         LEFT JOIN votes v ON v.option_id = o.id
         WHERE o.poll_id = ?
         GROUP BY o.id
         ORDER BY o.id ASC'
    );
    $stmt->bind_param('i', $pollId);
    $stmt->execute();
    $poll['options'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $poll['total_votes'] = array_sum(array_map(static fn (array $o): int => (int) $o['votes'], $poll['options']));
    return $poll;
}
