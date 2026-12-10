<?php
declare(strict_types=1);

/** Escape output HTML. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals($_SESSION['_csrf'] ?? '', $sent)) {
        http_response_code(419);
        exit('Sesi kedaluwarsa atau token CSRF tidak valid. Muat ulang halaman.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'msg' => $message];
}

/** @return list<array{type:string,msg:string}> */
function flashes(): array
{
    $items = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $items;
}

/** Format angka ribuan gaya Indonesia. */
function nf(int|float $number): string
{
    return number_format((float) $number, 0, ',', '.');
}

/** Bangun URL halaman dengan query tambahan. */
function url(array $params = []): string
{
    return 'index.php' . ($params ? '?' . http_build_query($params) : '');
}

/** Format tanggal Indonesia, mis. 10 Des 2026 · 14:05 */
function tgl(?string $datetime, bool $withTime = true): string
{
    if (!$datetime) {
        return '—';
    }
    static $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $ts = strtotime($datetime);
    $out = date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    return $withTime ? $out . ' · ' . date('H:i', $ts) : $out;
}

/** @return array{0:string,1:string} kelas badge + label status stok */
function stock_status(int $stok, int $minimum): array
{
    if ($stok <= 0) {
        return ['badge--danger', 'HABIS'];
    }
    if ($stok <= $minimum) {
        return ['badge--warn', 'MENIPIS'];
    }
    return ['badge--ok', 'AMAN'];
}
