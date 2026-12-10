<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return is_string($value) ? $value : null;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function valid_date(string $date): bool
{
    $parsed = DateTime::createFromFormat('Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

function valid_time(string $time): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time);
}

function tanggal_id(string $ymd): string
{
    static $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    $ts = strtotime($ymd);
    if ($ts === false) {
        return $ymd;
    }
    return date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function status_label(string $status): string
{
    return [
        'pending' => 'Menunggu',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'cancelled' => 'Dibatalkan',
    ][$status] ?? $status;
}

function get_rooms(mysqli $db): array
{
    return $db->query("SELECT * FROM rooms WHERE status = 'aktif' ORDER BY nama ASC")
        ->fetch_all(MYSQLI_ASSOC);
}

function find_room(mysqli $db, int $id): ?array
{
    $stmt = $db->prepare("SELECT * FROM rooms WHERE id = ? AND status = 'aktif'");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $room = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $room ?: null;
}

function get_bookings(mysqli $db, ?string $tanggal = null): array
{
    $sql = 'SELECT b.*, r.nama AS ruangan, r.lokasi
            FROM bookings b
            JOIN rooms r ON r.id = b.room_id';

    if ($tanggal !== null) {
        $sql .= ' WHERE b.tanggal = ?';
    }
    $sql .= ' ORDER BY b.tanggal DESC, b.jam_mulai ASC, b.id DESC';

    $stmt = $db->prepare($sql);
    if ($tanggal !== null) {
        $stmt->bind_param('s', $tanggal);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function has_conflict(mysqli $db, int $roomId, string $tanggal, string $mulai, string $selesai): bool
{
    // ponytail: cek-lalu-insert tanpa lock. Cukup untuk demo single-server;
    // tambah transaksi + SELECT ... FOR UPDATE bila traffic booking tinggi.
    $stmt = $db->prepare(
        "SELECT COUNT(*)
         FROM bookings
         WHERE room_id = ?
           AND tanggal = ?
           AND status IN ('pending', 'approved')
           AND jam_mulai < ?
           AND jam_selesai > ?"
    );
    $stmt->bind_param('isss', $roomId, $tanggal, $selesai, $mulai);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    return $count > 0;
}

function create_booking(mysqli $db, array $data): int
{
    $stmt = $db->prepare(
        'INSERT INTO bookings (room_id, nama_peminjam, tanggal, jam_mulai, jam_selesai, keperluan)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param(
        'isssss',
        $data['room_id'],
        $data['nama_peminjam'],
        $data['tanggal'],
        $data['jam_mulai'],
        $data['jam_selesai'],
        $data['keperluan']
    );
    $stmt->execute();
    $id = (int) $stmt->insert_id;
    $stmt->close();
    return $id;
}
