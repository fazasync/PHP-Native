<?php
declare(strict_types=1);

/** Escape output HTML. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Redirect lalu berhenti. */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Ambil / set CSRF token milik sesi. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Validasi token dari POST. */
function csrf_verify(): bool
{
    $token = $_POST['csrf'] ?? '';
    return is_string($token)
        && isset($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $token);
}

/**
 * flash('error')        -> ambil pesan (sekali pakai)
 * flash('error', 'isi') -> simpan pesan
 */
function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}

/** Nilai form lama setelah validasi gagal. */
function old(string $key, string $default = ''): string
{
    return (string) ($_SESSION['old'][$key] ?? $default);
}

function clear_old(): void
{
    unset($_SESSION['old']);
}

/** Panjang teks tanpa mewajibkan ekstensi mbstring. */
function panjang_teks(string $text): int
{
    return function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);
}

/** Huruf awal nama untuk avatar, aman untuk UTF-8. */
function inisial(string $name): string
{
    if (function_exists('mb_substr')) {
        return mb_strtoupper(mb_substr($name, 0, 1));
    }
    return preg_match('/^./u', $name, $match) === 1 ? strtoupper($match[0]) : '?';
}

/** Koneksi MySQLi tunggal. */
function db(): mysqli
{
    static $conn = null;
    if ($conn instanceof mysqli) {
        return $conn;
    }

    if (!defined('DB_HOST')) {
        require __DIR__ . '/../config/database.php';
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset('utf8mb4');

    return $conn;
}

/**
 * Hitung halaman aman.
 * @return array{page:int,pages:int,offset:int,total:int,per_page:int}
 */
function paginate(int $total, int $perPage, int $page): array
{
    $perPage = max(1, $perPage);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);

    return [
        'page' => $page,
        'pages' => $pages,
        'offset' => ($page - 1) * $perPage,
        'total' => $total,
        'per_page' => $perPage,
    ];
}

/** Tanggal ramah baca: 10 Des 2026, 18.35 */function tanggal_id(string $datetime): string
{
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    return date('j', $ts) . ' ' . $bulan[(int) date('n', $ts) - 1] . ' ' . date('Y, H.i', $ts);
}
