<?php
declare(strict_types=1);

session_start();

require __DIR__ . '/config/database.php';
require __DIR__ . '/src/helpers.php';
require __DIR__ . '/src/auth.php';

$page = $_GET['page'] ?? 'ruangan';
$validPages = ['ruangan', 'booking', 'daftar', 'login', 'admin'];
if (!in_array($page, $validPages, true)) {
    http_response_code(404);
    $page = 'ruangan';
}
if ($page === 'admin' && !admin_is()) {
    flash('error', 'Silakan login sebagai admin terlebih dahulu.');
    redirect('index.php?page=login');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'login') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($username === '' || $password === '') {
            flash('error', 'Nama pengguna dan kata sandi wajib diisi.');
            redirect('index.php?page=login');
        }
        if (!admin_login($username, $password)) {
            flash('error', 'Nama pengguna atau kata sandi salah.');
            redirect('index.php?page=login');
        }
        session_regenerate_id(true);
        $_SESSION['admin'] = ADMIN_USER;
        flash('success', 'Selamat datang, Admin. Kelola status peminjaman dari sini.');
        redirect('index.php?page=admin');
    }

    if ($action === 'logout') {
        unset($_SESSION['admin']);
        session_regenerate_id(true);
        flash('success', 'Anda telah keluar.');
        redirect('index.php');
    }

    if ($action === 'create_booking') {
        $roomId = (int) ($_POST['room_id'] ?? 0);
        $nama = trim((string) ($_POST['nama_peminjam'] ?? ''));
        $tanggal = trim((string) ($_POST['tanggal'] ?? ''));
        $jamMulai = trim((string) ($_POST['jam_mulai'] ?? ''));
        $jamSelesai = trim((string) ($_POST['jam_selesai'] ?? ''));
        $keperluan = trim((string) ($_POST['keperluan'] ?? ''));

        $errors = [];
        $room = $roomId > 0 ? find_room($db, $roomId) : null;
        if ($room === null) {
            $errors[] = 'Pilih ruangan yang valid.';
        }
        $namaLen = mb_strlen($nama);
        if ($namaLen < 3 || $namaLen > 100) {
            $errors[] = 'Nama peminjam wajib 3-100 karakter.';
        }
        if (!valid_date($tanggal)) {
            $errors[] = 'Tanggal tidak valid (format YYYY-MM-DD).';
        } elseif ($tanggal < date('Y-m-d')) {
            $errors[] = 'Tanggal peminjaman tidak boleh di masa lalu.';
        }
        if (!valid_time($jamMulai) || !valid_time($jamSelesai)) {
            $errors[] = 'Jam mulai/selesai tidak valid.';
        } elseif ($jamMulai >= $jamSelesai) {
            $errors[] = 'Jam mulai harus lebih awal dari jam selesai.';
        }
        $kepLen = mb_strlen($keperluan);
        if ($kepLen < 5 || $kepLen > 500) {
            $errors[] = 'Keperluan wajib 5-500 karakter.';
        }

        $form = [
            'room_id' => $roomId,
            'nama_peminjam' => $nama,
            'tanggal' => $tanggal,
            'jam_mulai' => $jamMulai,
            'jam_selesai' => $jamSelesai,
            'keperluan' => $keperluan,
        ];

        if ($errors === [] && has_conflict($db, $roomId, $tanggal, $jamMulai, $jamSelesai)) {
            $errors[] = 'Jadwal bentrok. Ruangan ini sudah dipinjam pada rentang waktu tersebut (status menunggu/disetujui).';
        }

        if ($errors !== []) {
            $_SESSION['booking_errors'] = $errors;
            $_SESSION['booking_form'] = $form;
            redirect('index.php?page=booking&room=' . $roomId);
        }

        $id = create_booking($db, $form);
        $_SESSION['booking_last_id'] = $id;
        flash('success', 'Peminjaman berhasil diajukan (#' . $id . '). Status awal: Menunggu persetujuan admin.');
        redirect('index.php?page=daftar&tanggal=' . urlencode($tanggal));
    }

    if ($action === 'update_status') {
        require_admin();
        $id = (int) ($_POST['booking_id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        $allowed = ['approved', 'rejected', 'cancelled', 'pending'];
        $redirDate = preg_replace('/[^0-9\-]/', '', (string) ($_POST['redirect_date'] ?? '')) ?? '';

        if ($id <= 0 || !in_array($status, $allowed, true)) {
            flash('error', 'Permintaan tidak valid.');
            redirect('index.php?page=admin');
        }

        $stmt = $db->prepare('SELECT b.*, r.nama AS ruangan FROM bookings b JOIN rooms r ON r.id = b.room_id WHERE b.id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$booking) {
            flash('error', 'Data peminjaman tidak ditemukan.');
            redirect('index.php?page=admin');
        }

        if ($status === 'approved' && in_array($booking['status'], ['pending', 'rejected', 'cancelled'], true)) {
            // Cek bentrok lagi saat menyetujui (data bisa berubah sejak pengajuan).
            $stmt = $db->prepare(
                "SELECT COUNT(*) FROM bookings
                 WHERE room_id = ? AND tanggal = ? AND status IN ('pending','approved')
                   AND id <> ? AND jam_mulai < ? AND jam_selesai > ?"
            );
            $stmt->bind_param(
                'isiss',
                $booking['room_id'],
                $booking['tanggal'],
                $id,
                $booking['jam_selesai'],
                $booking['jam_mulai']
            );
            $stmt->execute();
            $stmt->bind_result($count);
            $stmt->fetch();
            $stmt->close();
            if ($count > 0) {
                flash('error', 'Tidak bisa menyetujui: jadwal bentrok dengan peminjaman lain yang sudah aktif.');
                redirect('index.php?page=admin' . ($redirDate ? '&tanggal=' . urlencode($redirDate) : ''));
            }
        }

        $stmt = $db->prepare('UPDATE bookings SET status = ? WHERE id = ?');
        $stmt->bind_param('si', $status, $id);
        $stmt->execute();
        $stmt->close();

        flash('success', 'Status peminjaman #' . $id . ' (' . $booking['ruangan'] . ') diperbarui menjadi "' . status_label($status) . '".');
        redirect('index.php?page=admin' . ($redirDate ? '&tanggal=' . urlencode($redirDate) : ''));
    }

    http_response_code(400);
    exit('Aksi tidak dikenal.');
}

$rooms = get_rooms($db);
$roomMap = [];
foreach ($rooms as $r) {
    $roomMap[(int) $r['id']] = $r;
}

$filterDate = isset($_GET['tanggal']) && is_string($_GET['tanggal']) && valid_date($_GET['tanggal'])
    ? $_GET['tanggal']
    : '';

$bookings = get_bookings($db, $filterDate !== '' ? $filterDate : null);

$bookingErrors = $_SESSION['booking_errors'] ?? [];
$bookingForm = $_SESSION['booking_form'] ?? [];
unset($_SESSION['booking_errors'], $_SESSION['booking_form']);

$success = flash('success');
$error = flash('error');
$lastId = $_SESSION['booking_last_id'] ?? null;
unset($_SESSION['booking_last_id']);

$prefillRoom = isset($_GET['room']) ? (int) $_GET['room'] : (int) ($bookingForm['room_id'] ?? 0);
if (!isset($bookingForm['room_id'])) {
    $bookingForm = [
        'room_id' => $prefillRoom,
        'nama_peminjam' => '',
        'tanggal' => date('Y-m-d'),
        'jam_mulai' => '08:00',
        'jam_selesai' => '10:00',
        'keperluan' => '',
    ];
}

$pageTitles = [
    'ruangan' => 'Daftar Ruangan',
    'booking' => 'Ajukan Peminjaman',
    'daftar' => 'Jadwal & Daftar Booking',
    'login' => 'Login Admin',
    'admin' => 'Kelola Status Peminjaman',
];
$title = $pageTitles[$page] ?? 'SIPERU';

function nav_active(string $current, string $page): string
{
    return $current === $page ? ' is-active' : '';
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> - SIPERU</title>
    <meta name="description" content="SIPERU - Sistem Peminjaman Ruangan. Ajukan peminjaman ruangan dengan mudah dan transparan.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <a class="skip-link" href="#main">Lewati ke konten</a>

    <header class="site-header">
        <div class="container header-inner">
            <a class="brand" href="index.php" aria-label="SIPERU beranda">
                <span class="brand-mark" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="4" width="18" height="18" rx="2"/>
                        <line x1="16" y1="2" x2="16" y2="6"/>
                        <line x1="8" y1="2" x2="8" y2="6"/>
                        <line x1="3" y1="10" x2="21" y2="10"/>
                        <path d="M9 16l2 2 4-4"/>
                    </svg>
                </span>
                <span class="brand-text">
                    <span class="brand-name">SIPERU</span>
                    <span class="brand-tag">Sistem Peminjaman Ruangan</span>
                </span>
            </a>

            <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="main-nav" data-nav-toggle>
                <span class="nav-toggle-bar"></span>
                <span class="nav-toggle-bar"></span>
                <span class="sr-only">Buka menu</span>
            </button>

            <nav id="main-nav" class="main-nav" data-nav>
                <a class="nav-link<?= nav_active($page, 'ruangan') ?>" href="index.php?page=ruangan">Ruangan</a>
                <a class="nav-link<?= nav_active($page, 'booking') ?>" href="index.php?page=booking">Ajukan Peminjaman</a>
                <a class="nav-link<?= nav_active($page, 'daftar') ?>" href="index.php?page=daftar">Jadwal Booking</a>
                <?php if (admin_is()): ?>
                    <a class="nav-link nav-link-admin<?= nav_active($page, 'admin') ?>" href="index.php?page=admin">
                        <span class="dot-admin" aria-hidden="true"></span>Kelola
                    </a>
                    <form method="post" action="index.php" class="nav-logout">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="logout">
                        <button type="submit" class="btn btn-ghost btn-sm">Keluar</button>
                    </form>
                <?php else: ?>
                    <a class="nav-link<?= nav_active($page, 'login') ?>" href="index.php?page=login">Login Admin</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main id="main" class="site-main">
        <div class="container">
            <?php if ($success): ?>
                <div class="alert alert-success" role="status">
                    <span class="alert-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path d="M8 12l3 3 5-6"/></svg>
                    </span>
                    <span><?= e($success) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-error" role="alert">
                    <span class="alert-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><circle cx="12" cy="16" r=".8" fill="currentColor"/></svg>
                    </span>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($page === 'ruangan'): ?>
                <section class="page-head">
                    <p class="eyebrow">Ruang kerja bersama</p>
                    <h1 class="page-title">Temukan ruangan yang tepat</h1>
                    <p class="page-lead">Pilih ruangan sesuai kebutuhan, lalu ajukan peminjaman. Jadwal terbuka dan prosesnya transparan.</p>
                </section>

                <div class="stats-row">
                    <div class="stat-card">
                        <span class="stat-num"><?= count($rooms) ?></span>
                        <span class="stat-label">Ruangan aktif</span>
                    </div>
                    <div class="stat-card">
                        <span class="stat-num"><?= array_sum(array_map('intval', array_column($rooms, 'kapasitas'))) ?></span>
                        <span class="stat-label">Total kapasitas</span>
                    </div>
                    <div class="stat-card stat-card-mint">
                        <span class="stat-num">
                            <?php
                            $todayCount = 0;
                            $stmtC = $db->prepare("SELECT COUNT(*) FROM bookings WHERE tanggal = ? AND status IN ('pending','approved')");
                            $today = date('Y-m-d');
                            $stmtC->bind_param('s', $today);
                            $stmtC->execute();
                            $stmtC->bind_result($todayCount);
                            $stmtC->fetch();
                            $stmtC->close();
                            echo (int) $todayCount;
                            ?>
                        </span>
                        <span class="stat-label">Booking hari ini</span>
                    </div>
                </div>

                <div class="room-grid">
                    <?php foreach ($rooms as $room): ?>
                        <article class="room-card">
                            <div class="room-card-top">
                                <div class="room-icon" aria-hidden="true">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l1-5h16l1 5"/><path d="M3 9v10a1 1 0 001 1h16a1 1 0 001-1V9"/><path d="M9 20v-6h6v6"/></svg>
                                </div>
                                <span class="pill pill-soft"><?= (int) $room['kapasitas'] ?> orang</span>
                            </div>
                            <h2 class="room-name"><?= e($room['nama']) ?></h2>
                            <p class="room-loc">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true" style="vertical-align:-2px"><path d="M21 10c0 7-9 12-9 12S3 17 3 10a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                <?= e($room['lokasi']) ?>
                            </p>
                            <div class="room-facilities">
                                <?php foreach (array_filter(array_map('trim', explode(',', (string) $room['fasilitas']))) as $f): ?>
                                    <span class="tag"><?= e($f) ?></span>
                                <?php endforeach; ?>
                            </div>
                            <div class="room-card-foot">
                                <a class="btn btn-primary btn-sm" href="index.php?page=booking&room=<?= (int) $room['id'] ?>">Pinjam ruangan</a>
                                <a class="btn btn-ghost btn-sm" href="index.php?page=daftar">Lihat jadwal</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                    <?php if ($rooms === []): ?>
                        <div class="empty-state">
                            <p>Belum ada ruangan aktif. Tambahkan data ruangan melalui database.</p>
                        </div>
                    <?php endif; ?>
                </div>

            <?php elseif ($page === 'booking'): ?>
                <section class="page-head page-head-narrow">
                    <p class="eyebrow">Formulir peminjaman</p>
                    <h1 class="page-title">Ajukan peminjaman ruangan</h1>
                    <p class="page-lead">Isi detail kegiatan. Sistem akan mengecek bentrok jadwal secara otomatis sebelum menyimpan.</p>
                </section>

                <div class="form-layout">
                    <div class="card form-card">
                        <?php if ($bookingErrors): ?>
                            <div class="alert alert-error" role="alert">
                                <div>
                                    <strong>Periksa kembali isian Anda:</strong>
                                    <ul class="error-list">
                                        <?php foreach ($bookingErrors as $err): ?>
                                            <li><?= e($err) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="index.php?page=booking" class="form-stack">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="create_booking">

                            <div class="field">
                                <label class="label" for="room_id">Ruangan <span class="req">*</span></label>
                                <select class="input" id="room_id" name="room_id" required>
                                    <option value="">-- Pilih ruangan --</option>
                                    <?php foreach ($rooms as $room): ?>
                                        <option value="<?= (int) $room['id'] ?>" <?= (int) $bookingForm['room_id'] === (int) $room['id'] ? 'selected' : '' ?>>
                                            <?= e($room['nama']) ?> (<?= (int) $room['kapasitas'] ?> orang, <?= e($room['lokasi']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="field">
                                <label class="label" for="nama_peminjam">Nama peminjam <span class="req">*</span></label>
                                <input class="input" type="text" id="nama_peminjam" name="nama_peminjam" required minlength="3" maxlength="100"
                                       placeholder="Nama lengkap / unit"
                                       value="<?= e($bookingForm['nama_peminjam']) ?>" autocomplete="name">
                                <p class="field-hint">Nama orang atau unit yang bertanggung jawab.</p>
                            </div>

                            <div class="field-row">
                                <div class="field">
                                    <label class="label" for="tanggal">Tanggal <span class="req">*</span></label>
                                    <input class="input" type="date" id="tanggal" name="tanggal" required
                                           min="<?= e(date('Y-m-d')) ?>"
                                           value="<?= e($bookingForm['tanggal']) ?>">
                                </div>
                                <div class="field">
                                    <label class="label" for="jam_mulai">Jam mulai <span class="req">*</span></label>
                                    <input class="input" type="time" id="jam_mulai" name="jam_mulai" required
                                           value="<?= e($bookingForm['jam_mulai']) ?>">
                                </div>
                                <div class="field">
                                    <label class="label" for="jam_selesai">Jam selesai <span class="req">*</span></label>
                                    <input class="input" type="time" id="jam_selesai" name="jam_selesai" required
                                           value="<?= e($bookingForm['jam_selesai']) ?>">
                                </div>
                            </div>

                            <div class="field">
                                <label class="label" for="keperluan">Keperluan <span class="req">*</span></label>
                                <textarea class="input input-textarea" id="keperluan" name="keperluan" required minlength="5" maxlength="500"
                                          rows="4" placeholder="Contoh: Rapat koordinasi tim program Q3"><?= e($bookingForm['keperluan']) ?></textarea>
                                <p class="field-hint">Jelaskan singkat agenda kegiatan (5-500 karakter).</p>
                            </div>

                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">Kirim pengajuan</button>
                                <a class="btn btn-ghost" href="index.php?page=ruangan">Batal</a>
                            </div>
                        </form>
                    </div>

                    <aside class="form-aside">
                        <div class="aside-card">
                            <h2 class="aside-title">Sebelum mengajukan</h2>
                            <ul class="check-list">
                                <li><span class="check-dot" aria-hidden="true"></span><span>Pastikan tanggal dan jam tidak bentrok dengan jadwal yang masih aktif (menunggu/disetujui).</span></li>
                                <li><span class="check-dot" aria-hidden="true"></span><span>Pengajuan berstatus <strong>Menunggu</strong> sampai admin memverifikasi.</span></li>
                                <li><span class="check-dot" aria-hidden="true"></span><span>Gunakan nama peminjam yang bisa dihubungi.</span></li>
                            </ul>
                        </div>
                        <div class="aside-card aside-card-mint">
                            <p class="aside-label">Butuh cek jadwal dulu?</p>
                            <p class="aside-text">Lihat papan jadwal untuk melihat slot yang sudah terisi.</p>
                            <a class="btn btn-ghost btn-sm" href="index.php?page=daftar">Buka jadwal booking</a>
                        </div>
                    </aside>
                </div>

            <?php elseif ($page === 'daftar'): ?>
                <section class="page-head page-head-row">
                    <div>
                        <p class="eyebrow">Papan jadwal</p>
                        <h1 class="page-title">Jadwal & daftar peminjaman</h1>
                        <p class="page-lead">Pantau peminjaman yang masuk. Filter per tanggal untuk melihat kepadatan ruangan.</p>
                    </div>
                    <form method="get" action="index.php" class="filter-bar">
                        <input type="hidden" name="page" value="daftar">
                        <label class="filter-label" for="filter-tanggal">Filter tanggal</label>
                        <div class="filter-controls">
                            <input class="input input-sm" type="date" id="filter-tanggal" name="tanggal" value="<?= e($filterDate) ?>">
                            <button type="submit" class="btn btn-primary btn-sm">Tampilkan</button>
                            <?php if ($filterDate !== ''): ?>
                                <a class="btn btn-ghost btn-sm" href="index.php?page=daftar">Reset</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </section>

                <?php if ($filterDate !== ''): ?>
                    <p class="filter-note">Menampilkan peminjaman untuk <strong><?= e(tanggal_id($filterDate)) ?></strong>.</p>
                <?php endif; ?>

                <div class="table-wrap card">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Ruangan</th>
                                <th>Peminjam</th>
                                <th>Tanggal</th>
                                <th>Waktu</th>
                                <th>Keperluan</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bookings as $b): ?>
                                <tr class="<?= $lastId !== null && (int) $lastId === (int) $b['id'] ? 'row-highlight' : '' ?>">
                                    <td class="td-id"><?= (int) $b['id'] ?></td>
                                    <td>
                                        <span class="td-room"><?= e($b['ruangan']) ?></span>
                                        <span class="td-sub"><?= e($b['lokasi']) ?></span>
                                    </td>
                                    <td><?= e($b['nama_peminjam']) ?></td>
                                    <td class="td-date"><?= e(tanggal_id((string) $b['tanggal'])) ?></td>
                                    <td class="td-time">
                                        <span class="time-range"><?= e(substr((string) $b['jam_mulai'], 0, 5)) ?> - <?= e(substr((string) $b['jam_selesai'], 0, 5)) ?></span>
                                    </td>
                                    <td class="td-purpose"><?= e($b['keperluan']) ?></td>
                                    <td><span class="badge badge-<?= e($b['status']) ?>"><?= e(status_label((string) $b['status'])) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if ($bookings === []): ?>
                                <tr>
                                    <td colspan="7" class="td-empty">
                                        <div class="empty-inline">
                                            <p class="empty-title">Belum ada peminjaman</p>
                                            <p class="empty-desc"><?= $filterDate !== '' ? 'Tidak ada data untuk tanggal ini.' : 'Jadwal masih kosong. Jadilah yang pertama mengajukan.' ?></p>
                                            <a class="btn btn-primary btn-sm" href="index.php?page=booking">Ajukan peminjaman</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            <?php elseif ($page === 'login'): ?>
                <section class="page-head page-head-narrow" style="text-align:center; margin-left:auto; margin-right:auto;">
                    <p class="eyebrow">Area admin</p>
                    <h1 class="page-title">Masuk ke dashboard</h1>
                    <p class="page-lead">Login untuk menyetujui, menolak, atau membatalkan peminjaman.</p>
                </section>

                <div class="card form-card form-card-narrow">
                    <?php if (admin_is()): ?>
                        <p>Anda sudah login sebagai <strong><?= e(admin_user() ?? 'admin') ?></strong>.</p>
                        <p><a class="btn btn-primary" href="index.php?page=admin">Buka kelola peminjaman</a></p>
                    <?php else: ?>
                        <form method="post" action="index.php?page=login" class="form-stack">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="login">
                            <div class="field">
                                <label class="label" for="username">Nama pengguna</label>
                                <input class="input" type="text" id="username" name="username" required autocomplete="username" placeholder="admin">
                            </div>
                            <div class="field">
                                <label class="label" for="password">Kata sandi</label>
                                <input class="input" type="password" id="password" name="password" required autocomplete="current-password" placeholder="••••••••">
                            </div>
                            <button type="submit" class="btn btn-primary btn-block">Masuk</button>
                        </form>
                        <p class="demo-note">Demo: <code>admin</code> / <code>admin123</code></p>
                    <?php endif; ?>
                </div>

            <?php elseif ($page === 'admin'): ?>
                <?php require_admin(); ?>
                <section class="page-head page-head-row">
                    <div>
                        <p class="eyebrow">Dashboard admin</p>
                        <h1 class="page-title">Kelola peminjaman</h1>
                        <p class="page-lead">Tinjau pengajuan masuk dan perbarui statusnya. Persetujuan otomatis dicek ulang terhadap bentrok jadwal.</p>
                    </div>
                    <form method="get" action="index.php" class="filter-bar">
                        <input type="hidden" name="page" value="admin">
                        <label class="filter-label" for="filter-tanggal-admin">Filter tanggal</label>
                        <div class="filter-controls">
                            <input class="input input-sm" type="date" id="filter-tanggal-admin" name="tanggal" value="<?= e($filterDate) ?>">
                            <button type="submit" class="btn btn-primary btn-sm">Tampilkan</button>
                            <?php if ($filterDate !== ''): ?>
                                <a class="btn btn-ghost btn-sm" href="index.php?page=admin">Reset</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </section>

                <?php
                $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'cancelled' => 0];
                foreach ($bookings as $b) {
                    $s = (string) $b['status'];
                    if (isset($counts[$s])) { $counts[$s]++; }
                }
                ?>
                <div class="stats-row stats-row-4">
                    <div class="stat-card"><span class="stat-num"><?= $counts['pending'] ?></span><span class="stat-label">Menunggu</span></div>
                    <div class="stat-card"><span class="stat-num"><?= $counts['approved'] ?></span><span class="stat-label">Disetujui</span></div>
                    <div class="stat-card"><span class="stat-num"><?= $counts['rejected'] ?></span><span class="stat-label">Ditolak</span></div>
                    <div class="stat-card"><span class="stat-num"><?= $counts['cancelled'] ?></span><span class="stat-label">Dibatalkan</span></div>
                </div>

                <div class="table-wrap card">
                    <table class="data-table data-table-admin">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Ruangan</th>
                                <th>Peminjam</th>
                                <th>Tanggal</th>
                                <th>Waktu</th>
                                <th>Keperluan</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bookings as $b): ?>
                                <tr>
                                    <td class="td-id"><?= (int) $b['id'] ?></td>
                                    <td>
                                        <span class="td-room"><?= e($b['ruangan']) ?></span>
                                        <span class="td-sub"><?= e($b['lokasi']) ?></span>
                                    </td>
                                    <td><?= e($b['nama_peminjam']) ?></td>
                                    <td class="td-date"><?= e(tanggal_id((string) $b['tanggal'])) ?></td>
                                    <td class="td-time"><span class="time-range"><?= e(substr((string) $b['jam_mulai'], 0, 5)) ?> - <?= e(substr((string) $b['jam_selesai'], 0, 5)) ?></span></td>
                                    <td class="td-purpose"><?= e($b['keperluan']) ?></td>
                                    <td><span class="badge badge-<?= e($b['status']) ?>"><?= e(status_label((string) $b['status'])) ?></span></td>
                                    <td class="td-actions">
                                        <form method="post" action="index.php?page=admin" class="inline-actions">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                                            <input type="hidden" name="redirect_date" value="<?= e($filterDate) ?>">
                                            <?php if ($b['status'] !== 'approved'): ?>
                                                <button type="submit" name="status" value="approved" class="btn btn-xs btn-approve" data-confirm="Setujui peminjaman #<?= (int) $b['id'] ?>?">Setujui</button>
                                            <?php endif; ?>
                                            <?php if ($b['status'] !== 'rejected'): ?>
                                                <button type="submit" name="status" value="rejected" class="btn btn-xs btn-reject" data-confirm="Tolak peminjaman #<?= (int) $b['id'] ?>?">Tolak</button>
                                            <?php endif; ?>
                                            <?php if ($b['status'] !== 'cancelled'): ?>
                                                <button type="submit" name="status" value="cancelled" class="btn btn-xs btn-cancel" data-confirm="Batalkan peminjaman #<?= (int) $b['id'] ?>?">Batalkan</button>
                                            <?php endif; ?>
                                            <?php if ($b['status'] !== 'pending'): ?>
                                                <button type="submit" name="status" value="pending" class="btn btn-xs btn-pending" data-confirm="Kembalikan #<?= (int) $b['id'] ?> ke status menunggu?">Tunda</button>
                                            <?php endif; ?>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if ($bookings === []): ?>
                                <tr>
                                    <td colspan="8" class="td-empty">
                                        <div class="empty-inline">
                                            <p class="empty-title">Tidak ada data</p>
                                            <p class="empty-desc"><?= $filterDate !== '' ? 'Tidak ada peminjaman pada tanggal ini.' : 'Belum ada peminjaman masuk.' ?></p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <footer class="site-footer">
        <div class="container footer-inner">
            <div class="footer-brand">
                <span class="brand-name">SIPERU</span>
                <span class="footer-tag">Peminjaman ruangan yang tertib dan transparan.</span>
            </div>
            <p class="footer-copy">&copy; 2026 Muhammad Faza Husnan - <a class="footer-link" href="https://github.com/fazasync" target="_blank" rel="noopener noreferrer">https://github.com/fazasync</a></p>
        </div>
    </footer>

    <script src="assets/js/app.js"></script>
</body>
</html>
