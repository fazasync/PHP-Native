<?php
declare(strict_types=1);

require __DIR__ . '/src/helpers.php';
require __DIR__ . '/src/auth.php';
require __DIR__ . '/config/database.php';

$page = (string) ($_GET['page'] ?? 'home');
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : null;
$errors = [];
$old = ['event_id' => 0, 'name' => '', 'email' => '', 'phone' => ''];
$loginError = '';

/* -------------------------------------------------------------------------
 * POST handlers — dijalankan sebelum output apa pun.
 * ---------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    if ($action === 'register') {
        $old = [
            'event_id' => (int) ($_POST['event_id'] ?? 0),
            'name'     => trim((string) ($_POST['name'] ?? '')),
            'email'    => strtolower(trim((string) ($_POST['email'] ?? ''))),
            'phone'    => trim((string) ($_POST['phone'] ?? '')),
        ];
        $old['name'] = (string) preg_replace('/\s+/', ' ', $old['name']);
        $old['phone'] = (string) preg_replace('/\s+/', ' ', $old['phone']);

        if ($old['event_id'] <= 0) {
            $errors[] = 'Pilih event yang ingin kamu ikuti.';
        }
        if (strlen($old['name']) < 3 || strlen($old['name']) > 120) {
            $errors[] = 'Nama lengkap harus 3–120 karakter.';
        }
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 180) {
            $errors[] = 'Alamat email tidak valid.';
        }
        if (preg_match('/^[0-9+()\-\s]{8,20}$/', $old['phone']) !== 1) {
            $errors[] = 'Nomor WhatsApp harus 8–20 digit dan hanya berisi angka, spasi, +, -, atau tanda kurung.';
        }

        if ($errors === []) {
            $conn = db();
            $started = false;

            try {
                $conn->begin_transaction();
                $started = true;

                $stmt = $conn->prepare('SELECT id, title, quota FROM events WHERE id = ? FOR UPDATE');
                $stmt->bind_param('i', $old['event_id']);
                $stmt->execute();
                $event = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($event === null) {
                    throw new RuntimeException('Event yang dipilih tidak ditemukan.');
                }

                $stmt = $conn->prepare('SELECT COUNT(*) AS total FROM registrations WHERE event_id = ?');
                $stmt->bind_param('i', $old['event_id']);
                $stmt->execute();
                $registered = (int) $stmt->get_result()->fetch_assoc()['total'];
                $stmt->close();

                if ($registered >= (int) $event['quota']) {
                    throw new RuntimeException('Kuota "' . $event['title'] . '" sudah penuh. Silakan pilih event lain.');
                }

                $stmt = $conn->prepare('SELECT id FROM registrations WHERE event_id = ? AND email = ? LIMIT 1');
                $stmt->bind_param('is', $old['event_id'], $old['email']);
                $stmt->execute();
                $duplicate = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($duplicate !== null) {
                    throw new RuntimeException('Email ini sudah terdaftar di event tersebut. Satu email hanya untuk satu tiket.');
                }

                $code = ticket_code();
                $stmt = $conn->prepare(
                    'INSERT INTO registrations (event_id, ticket_code, name, email, phone) VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->bind_param('issss', $old['event_id'], $code, $old['name'], $old['email'], $old['phone']);
                $stmt->execute();
                $stmt->close();

                $conn->commit();
                redirect('index.php?page=ticket&code=' . urlencode($code));
            } catch (RuntimeException $exception) {
                if ($started) {
                    $conn->rollback();
                }
                $errors[] = $exception->getMessage();
            } catch (mysqli_sql_exception $exception) {
                if ($started) {
                    $conn->rollback();
                }
                $errors[] = $exception->getCode() === 1062
                    ? 'Email ini sudah terdaftar di event tersebut.'
                    : 'Pendaftaran gagal disimpan. Silakan coba lagi.';
            }
        }

        $page = 'home';
    }

    if ($action === 'login') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (admin_login($username, $password)) {
            redirect('index.php?page=admin');
        }

        $loginError = 'Username atau password salah. Coba lagi.';
        $page = 'admin';
    }

    if ($action === 'logout') {
        admin_logout();
        flash('success', 'Kamu sudah keluar dari area admin.');
        redirect('index.php?page=admin');
    }

    if ($action === 'export') {
        require_admin();

        $eventId = (int) ($_POST['event_id'] ?? 0);
        $stmt = db()->prepare('SELECT slug, title, event_date, location FROM events WHERE id = ?');
        $stmt->bind_param('i', $eventId);
        $stmt->execute();
        $exportEvent = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($exportEvent === null) {
            flash('error', 'Event tidak ditemukan.');
            redirect('index.php?page=admin');
        }

        $stmt = db()->prepare(
            'SELECT ticket_code, name, email, phone, created_at
             FROM registrations WHERE event_id = ? ORDER BY created_at ASC'
        );
        $stmt->bind_param('i', $eventId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $filename = 'peserta-' . preg_replace('/[^a-z0-9-]+/', '-', strtolower($exportEvent['slug'])) . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');

        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Kode Tiket', 'Nama', 'Email', 'Telepon', 'Terdaftar'], ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($output, [
                csv_cell($row['ticket_code']),
                csv_cell($row['name']),
                csv_cell($row['email']),
                csv_cell($row['phone']),
                date('d/m/Y H:i', strtotime($row['created_at'])),
            ], ',', '"', '');
        }
        fclose($output);
        exit;
    }
}

$flash = take_flash();

/* -------------------------------------------------------------------------
 * Data per halaman.
 * ---------------------------------------------------------------------- */
$ticket = null;
$ticketCode = trim((string) ($_GET['code'] ?? ''));

if ($page === 'ticket' && $ticketCode !== '') {
    $stmt = db()->prepare(
        'SELECT r.name, r.email, r.phone, r.ticket_code, r.created_at,
                e.title, e.category, e.location, e.event_date
         FROM registrations r
         INNER JOIN events e ON e.id = r.event_id
         WHERE r.ticket_code = ? LIMIT 1'
    );
    $stmt->bind_param('s', $ticketCode);
    $stmt->execute();
    $ticket = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$events = [];
$totalRegistered = 0;
$totalQuota = 0;

if ($page === 'home' || $page === 'admin') {
    $events = db()->query(
        'SELECT e.*, (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) AS registered
         FROM events e ORDER BY e.event_date ASC'
    )->fetch_all(MYSQLI_ASSOC);

    foreach ($events as $event) {
        $totalRegistered += (int) $event['registered'];
        $totalQuota += (int) $event['quota'];
    }
}

$selectedEvent = null;
$participants = [];

if ($page === 'admin' && is_admin() && $events !== []) {
    $requestedEvent = (int) ($_GET['event'] ?? 0);
    foreach ($events as $event) {
        if ((int) $event['id'] === $requestedEvent) {
            $selectedEvent = $event;
            break;
        }
    }
    $selectedEvent ??= $events[0];

    $stmt = db()->prepare(
        'SELECT id, ticket_code, name, email, phone, created_at
         FROM registrations WHERE event_id = ? ORDER BY created_at ASC'
    );
    $stmt->bind_param('i', $selectedEvent['id']);
    $stmt->execute();
    $participants = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$title = match ($page) {
    'ticket' => 'Tiket Kamu — Festiva',
    'admin'  => 'Admin Peserta — Festiva',
    default  => 'Festiva — Pendaftaran Event',
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#120a24">
    <meta name="description" content="Festiva — pendaftaran event musik, kreatif, dan komunitas. Amankan kursimu, dapatkan kode tiket instan.">
    <title><?= e($title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,400;0,9..144,600;0,9..144,800;1,9..144,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="page-glow" aria-hidden="true"></div>

<header class="site-header">
    <a class="brand" href="index.php" aria-label="Festiva, kembali ke beranda">
        <span class="brand-mark" aria-hidden="true">✦</span>
        <span class="brand-text">Festiva<span class="brand-dot">.</span></span>
    </a>
    <nav class="site-nav" aria-label="Navigasi utama">
        <a href="index.php#events">Event</a>
        <?php if (is_admin()): ?>
            <a href="index.php?page=admin">Dashboard</a>
            <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="logout">
                <button type="submit" class="nav-button">Keluar</button>
            </form>
        <?php else: ?>
            <a href="index.php?page=admin">Admin</a>
        <?php endif; ?>
        <a class="btn btn-small btn-warm" href="index.php#events">Daftar</a>
    </nav>
</header>

<?php if ($flash !== null): ?>
    <div class="flash-wrap">
        <div class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div>
    </div>
<?php endif; ?>

<?php if ($page === 'ticket'): ?>
<main class="ticket-page">
    <?php if ($ticket === null): ?>
        <section class="empty-ticket">
            <p class="eyebrow">Tiket tidak ditemukan</p>
            <h1>Kode tiket tidak cocok.</h1>
            <p>Periksa kembali tautan tiketmu, atau daftar ulang dari halaman event.</p>
            <a class="btn btn-warm" href="index.php#events">Lihat daftar event</a>
        </section>
    <?php else: ?>
        <div class="ticket-card">
            <section class="ticket-body">
                <p class="eyebrow">Pendaftaran terkonfirmasi</p>
                <h1 class="ticket-title">Sampai jumpa di<br><em><?= e($ticket['title']) ?></em></h1>
                <p class="ticket-category"><?= e($ticket['category']) ?></p>

                <div class="ticket-code" aria-label="Kode tiket">
                    <span>Kode tiket</span>
                    <strong><?= e($ticket['ticket_code']) ?></strong>
                </div>

                <dl class="ticket-details">
                    <div>
                        <dt>Nama</dt>
                        <dd><?= e($ticket['name']) ?></dd>
                    </div>
                    <div>
                        <dt>Email</dt>
                        <dd><?= e($ticket['email']) ?></dd>
                    </div>
                    <div>
                        <dt>WhatsApp</dt>
                        <dd><?= e($ticket['phone']) ?></dd>
                    </div>
                </dl>
                <p class="ticket-note">Simpan halaman ini. Tunjukkan kode tiket saat check-in di pintu masuk.</p>
            </section>

            <aside class="ticket-stub">
                <div class="stub-date">
                    <span><?= e(date('d', strtotime($ticket['event_date']))) ?></span>
                    <small><?= e(strtoupper(bulan_singkat_id($ticket['event_date']))) ?></small>
                </div>
                <div class="stub-meta">
                    <p><?= e(tanggal_indonesia($ticket['event_date'])) ?><br><?= e(jam_indonesia($ticket['event_date'])) ?></p>
                    <p><?= e($ticket['location']) ?></p>
                </div>
                <div class="stub-brand">
                    <span class="brand-mark" aria-hidden="true">✦</span>
                    <span>Festiva 2026</span>
                </div>
            </aside>
        </div>

        <div class="ticket-actions">
            <button type="button" class="btn btn-warm" data-print>Tiket cetak / simpan PDF</button>
            <a class="btn btn-ghost" href="index.php#events">Kembali ke daftar event</a>
        </div>
    <?php endif; ?>
</main>

<?php elseif ($page === 'admin' && !is_admin()): ?>
<main class="auth-page">
    <section class="auth-card">
        <p class="eyebrow">Area pengelola</p>
        <h1>Masuk untuk melihat peserta.</h1>
        <p class="auth-sub">Kelola pendaftar, pantau kuota, dan unduh data peserta per event.</p>

        <?php if ($loginError !== ''): ?>
            <div class="alert alert-error" role="alert"><?= e($loginError) ?></div>
        <?php endif; ?>

        <form method="post" class="auth-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">
            <label>
                Username
                <input type="text" name="username" autocomplete="username" required autofocus>
            </label>
            <label>
                Password
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <button type="submit" class="btn btn-warm btn-block">Masuk</button>
        </form>

        <p class="demo-note">Akun demo: <code>admin</code> / <code>admin123</code></p>
    </section>
</main>

<?php elseif ($page === 'admin'): ?>
<main class="admin-page">
    <section class="admin-head">
        <div>
            <p class="eyebrow">Dashboard peserta</p>
            <h1>Ringkasan pendaftaran.</h1>
        </div>
        <div class="admin-stats">
            <div><strong><?= count($events) ?></strong><span>Event</span></div>
            <div><strong><?= $totalRegistered ?></strong><span>Peserta</span></div>
            <div><strong><?= max(0, $totalQuota - $totalRegistered) ?></strong><span>Sisa kuota</span></div>
        </div>
    </section>

    <?php if ($events === []): ?>
        <section class="panel empty-state">
            <h2>Belum ada event.</h2>
            <p>Impor <code>database/schema.sql</code> untuk memuat data contoh.</p>
        </section>
    <?php else: ?>
        <div class="admin-layout">
            <aside class="panel event-picker">
                <h2>Pilih event</h2>
                <div class="event-picker-list">
                    <?php foreach ($events as $event): ?>
                        <?php $left = max(0, (int) $event['quota'] - (int) $event['registered']); ?>
                        <a class="event-pick <?= $selectedEvent !== null && (int) $selectedEvent['id'] === (int) $event['id'] ? 'is-active' : '' ?>"
                           href="index.php?page=admin&amp;event=<?= (int) $event['id'] ?>#peserta">
                            <span class="pick-title"><?= e($event['title']) ?></span>
                            <span class="pick-meta"><?= (int) $event['registered'] ?>/<?= (int) $event['quota'] ?> peserta · sisa <?= $left ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </aside>

            <section class="panel participants" id="peserta">
                <div class="panel-head">
                    <div>
                        <p class="eyebrow"><?= e(tanggal_indonesia($selectedEvent['event_date'])) ?> · <?= e($selectedEvent['location']) ?></p>
                        <h2><?= e($selectedEvent['title']) ?></h2>
                    </div>
                    <form method="post" class="inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="export">
                        <input type="hidden" name="event_id" value="<?= (int) $selectedEvent['id'] ?>">
                        <button type="submit" class="btn btn-small btn-warm">Export CSV</button>
                    </form>
                </div>

                <?php if ($participants === []): ?>
                    <div class="empty-state">
                        <h3>Belum ada peserta.</h3>
                        <p>Peserta yang mendaftar akan muncul di sini.</p>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="participant-table">
                            <thead>
                                <tr>
                                    <th scope="col">#</th>
                                    <th scope="col">Kode tiket</th>
                                    <th scope="col">Nama</th>
                                    <th scope="col">Email</th>
                                    <th scope="col">Telepon</th>
                                    <th scope="col">Terdaftar</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($participants as $index => $participant): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td><code class="ticket-code-inline"><?= e($participant['ticket_code']) ?></code></td>
                                        <td><?= e($participant['name']) ?></td>
                                        <td><?= e($participant['email']) ?></td>
                                        <td><?= e($participant['phone']) ?></td>
                                        <td class="nowrap"><?= e(date('d/m/Y H:i', strtotime($participant['created_at']))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
</main>

<?php else: ?>
<main>
    <section class="hero">
        <div class="hero-copy">
            <p class="eyebrow pill"><span class="pulse-dot" aria-hidden="true"></span> Season 2026 · Pendaftaran dibuka</p>
            <h1>Malam yang layak<br>kamu <em>datangi.</em></h1>
            <p class="hero-lead">Musik, karya, dan orang-orang yang bikin kota terasa hidup. Pilih event, isi formulir, dan kode tiketmu langsung terbit.</p>
            <div class="hero-actions">
                <a class="btn btn-warm" href="#events">Ambil kursimu</a>
                <a class="btn btn-ghost" href="#cara-daftar">Cara daftar</a>
            </div>
            <dl class="hero-stats">
                <div><dt>Event aktif</dt><dd><?= count($events) ?></dd></div>
                <div><dt>Peserta terdaftar</dt><dd><?= $totalRegistered ?></dd></div>
                <div><dt>Kuota tersisa</dt><dd><?= max(0, $totalQuota - $totalRegistered) ?></dd></div>
            </dl>
        </div>

        <?php $nextEvent = $events[0] ?? null; ?>
        <div class="hero-poster" aria-hidden="true">
            <div class="poster-glow"></div>
            <div class="hero-ticket">
                <p class="ticket-kicker">Next up</p>
                <?php if ($nextEvent !== null): ?>
                    <p class="hero-ticket-date"><?= e(date('d', strtotime($nextEvent['event_date']))) ?>.<?= e(date('m', strtotime($nextEvent['event_date']))) ?></p>
                    <h2><?= e($nextEvent['title']) ?></h2>
                    <p class="hero-ticket-meta"><?= e($nextEvent['location']) ?><br><?= e(jam_indonesia($nextEvent['event_date'])) ?></p>
                    <div class="ticket-perf"></div>
                    <div class="hero-ticket-foot">
                        <span>Admission</span>
                        <strong><?= (int) $nextEvent['quota'] ?> kursi</strong>
                    </div>
                <?php else: ?>
                    <p class="hero-ticket-date">Soon</p>
                    <h2>Event baru segera hadir</h2>
                <?php endif; ?>
            </div>
            <span class="poster-star poster-star-a">✦</span>
            <span class="poster-star poster-star-b">✧</span>
        </div>
    </section>

    <div class="ticker" aria-hidden="true">
        <div class="ticker-track">
            <span>Musik</span><i>✦</i><span>Kreatif</span><i>✦</i><span>Komunitas</span><i>✦</i><span>Teknologi</span><i>✦</i><span>Musik</span><i>✦</i><span>Kreatif</span><i>✦</i><span>Komunitas</span><i>✦</i><span>Teknologi</span><i>✦</i>
        </div>
    </div>

    <?php if ($errors !== []): ?>
        <section class="alert alert-error alert-page" role="alert" id="form-error">
            <strong>Pendaftaran belum bisa diproses.</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <section class="events-section" id="events">
        <div class="section-head">
            <div>
                <p class="eyebrow">Jadwal terdekat</p>
                <h2>Pilih panggungmu.</h2>
            </div>
            <p class="section-note">Kursi terbatas. Satu email berlaku untuk satu tiket di setiap event.</p>
        </div>

        <?php if ($events === []): ?>
            <div class="panel empty-state">
                <h3>Belum ada event yang dibuka.</h3>
                <p>Kembali lagi nanti, ya.</p>
            </div>
        <?php else: ?>
            <div class="event-grid">
                <?php foreach ($events as $index => $event): ?>
                    <?php
                    $registered = (int) $event['registered'];
                    $quota = (int) $event['quota'];
                    $left = max(0, $quota - $registered);
                    $percent = $quota > 0 ? min(100, (int) round($registered / $quota * 100)) : 100;
                    $isFull = $left === 0;
                    ?>
                    <article class="event-card" style="--i: <?= $index ?>">
                        <div class="event-date">
                            <span><?= e(date('d', strtotime($event['event_date']))) ?></span>
                            <small><?= e(strtoupper(bulan_singkat_id($event['event_date']))) ?></small>
                        </div>
                        <div class="event-content">
                            <p class="event-category"><?= e($event['category']) ?></p>
                            <h3><?= e($event['title']) ?></h3>
                            <p class="event-tagline"><?= e($event['tagline']) ?></p>
                            <p class="event-description"><?= e($event['description']) ?></p>

                            <ul class="event-meta">
                                <li>
                                    <span class="meta-label">Lokasi</span>
                                    <span><?= e($event['location']) ?></span>
                                </li>
                                <li>
                                    <span class="meta-label">Waktu</span>
                                    <span><?= e(tanggal_indonesia($event['event_date'])) ?> · <?= e(jam_indonesia($event['event_date'])) ?></span>
                                </li>
                                <li>
                                    <span class="meta-label">Tiket</span>
                                    <span><?= e(rupiah((int) $event['price'])) ?></span>
                                </li>
                            </ul>

                            <div class="quota-block">
                                <div class="quota-label">
                                    <span><?= $registered ?> dari <?= $quota ?> terisi</span>
                                    <span class="<?= $isFull ? 'quota-full' : '' ?>"><?= $isFull ? 'Kuota penuh' : 'Sisa ' . $left . ' kursi' ?></span>
                                </div>
                                <div class="quota-bar" role="img" aria-label="<?= $percent ?> persen kuota terisi">
                                    <span style="width: <?= $percent ?>%"></span>
                                </div>
                            </div>

                            <button type="button" class="btn btn-warm btn-block" data-register data-event="<?= (int) $event['id'] ?>" <?= $isFull ? 'disabled' : '' ?>>
                                <?= $isFull ? 'Kuota penuh' : 'Daftar sekarang' ?>
                            </button>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="steps-section" id="cara-daftar">
        <div class="section-head">
            <div>
                <p class="eyebrow">Cara daftar</p>
                <h2>Tiga langkah, satu tiket.</h2>
            </div>
        </div>
        <ol class="steps">
            <li>
                <span class="step-number">01</span>
                <h3>Pilih event</h3>
                <p>Cek tanggal, lokasi, dan sisa kuota. Tombol daftar aktif selama kursi masih ada.</p>
            </li>
            <li>
                <span class="step-number">02</span>
                <h3>Isi data</h3>
                <p>Nama lengkap, email aktif, dan nomor WhatsApp. Satu email untuk satu tiket per event.</p>
            </li>
            <li>
                <span class="step-number">03</span>
                <h3>Simpan tiket</h3>
                <p>Kode tiket unik langsung terbit. Screenshot, cetak, atau simpan sebagai PDF.</p>
            </li>
        </ol>
    </section>

    <dialog class="dialog" id="register-dialog" <?= $errors !== [] ? 'open' : '' ?>>
        <form method="post" class="dialog-form" action="index.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="register">
            <div class="dialog-head">
                <div>
                    <p class="eyebrow">Formulir pendaftaran</p>
                    <h2>Amankan kursimu.</h2>
                </div>
                <button type="button" class="icon-button" data-close aria-label="Tutup formulir">×</button>
            </div>

            <label>
                Event
                <select name="event_id" id="event-select" required>
                    <option value="">Pilih event</option>
                    <?php foreach ($events as $event): ?>
                        <?php $left = max(0, (int) $event['quota'] - (int) $event['registered']); ?>
                        <option value="<?= (int) $event['id'] ?>"
                                data-left="<?= $left ?>"
                                <?= (int) $old['event_id'] === (int) $event['id'] ? 'selected' : '' ?>
                                <?= $left === 0 ? 'disabled' : '' ?>>
                            <?= e($event['title']) ?><?= $left === 0 ? ' — kuota penuh' : ' — sisa ' . $left . ' kursi' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <div class="form-grid">
                <label>
                    Nama lengkap
                    <input type="text" name="name" value="<?= e($old['name']) ?>" minlength="3" maxlength="120" autocomplete="name" required placeholder="Nama sesuai identitas">
                </label>
                <label>
                    Email
                    <input type="email" name="email" value="<?= e($old['email']) ?>" maxlength="180" autocomplete="email" required placeholder="nama@email.com">
                </label>
            </div>

            <label>
                Nomor WhatsApp
                <input type="tel" name="phone" value="<?= e($old['phone']) ?>" minlength="8" maxlength="20" autocomplete="tel" required placeholder="08xxxxxxxxxx" pattern="[0-9+()\- ]{8,20}">
            </label>

            <p class="form-note" id="quota-note">Pilih event untuk melihat sisa kuota.</p>
            <button type="submit" class="btn btn-warm btn-block" data-submit>Daftar sekarang</button>
            <p class="privacy-note">Data hanya dipakai untuk keperluan event ini.</p>
        </form>
    </dialog>
</main>
<?php endif; ?>

<footer class="site-footer">
    <p>&copy; 2026 Muhammad Faza Husnan - <a href="https://github.com/fazasync" target="_blank" rel="noopener">https://github.com/fazasync</a></p>
    <p class="footer-note">Festiva · Pendaftaran event yang rapi.</p>
</footer>

<script src="assets/js/app.js" defer></script>
</body>
</html>
