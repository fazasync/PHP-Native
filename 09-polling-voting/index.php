<?php

declare(strict_types=1);

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/src/auth.php';

$page   = $_GET['page'] ?? 'list';
$action = $_POST['action'] ?? null;

/* ---------------------------------------------------------------------------
 * Handler POST
 * ------------------------------------------------------------------------- */

if ($action === 'login') {
    csrf_verify();
    $user = trim((string) ($_POST['username'] ?? ''));
    $pass = (string) ($_POST['password'] ?? '');
    if (admin_login($user, $pass)) {
        flash_set('success', 'Berhasil masuk. Selamat datang, admin.');
        redirect('index.php?page=admin');
    }
    flash_set('error', 'Username atau password salah.');
    redirect('index.php?page=login');
}

if ($action === 'logout') {
    csrf_verify();
    admin_logout();
    flash_set('success', 'Kamu sudah keluar.');
    redirect('index.php');
}

if ($action === 'vote') {
    csrf_verify();
    $pollId   = (int) ($_POST['poll_id'] ?? 0);
    $optionId = (int) ($_POST['option_id'] ?? 0);

    $poll = fetch_poll($pollId);
    if (!$poll || !(int) $poll['is_active']) {
        flash_set('error', 'Polling tidak ditemukan atau sudah ditutup.');
        redirect('index.php');
    }

    // Pastikan opsi memang milik polling ini.
    $validOption = false;
    foreach ($poll['options'] as $option) {
        if ((int) $option['id'] === $optionId) {
            $validOption = true;
            break;
        }
    }
    if (!$validOption) {
        flash_set('error', 'Opsi yang dipilih tidak valid.');
        redirect('index.php?page=vote&id=' . $pollId);
    }

    // Aturan 1 vote: cek penanda session, lalu cek voter_hash / ip_hash di DB.
    $ipHash    = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0') . '|ip|polling-app-2026');
    $voterHash = voter_hash();

    if (!empty($_SESSION['voted'][$pollId])) {
        flash_set('error', 'Perangkat ini sudah memilih di polling ini.');
        redirect('index.php?page=results&id=' . $pollId);
    }

    $stmt = db()->prepare('SELECT id FROM votes WHERE poll_id = ? AND (voter_hash = ? OR ip_hash = ?) LIMIT 1');
    $stmt->bind_param('iss', $pollId, $voterHash, $ipHash);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $_SESSION['voted'][$pollId] = true;
        flash_set('error', 'Kamu sudah pernah memilih di polling ini.');
        redirect('index.php?page=results&id=' . $pollId);
    }

    $stmt = db()->prepare('INSERT INTO votes (poll_id, option_id, voter_hash, ip_hash) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('iiss', $pollId, $optionId, $voterHash, $ipHash);
    $stmt->execute();
    $_SESSION['voted'][$pollId] = true;

    flash_set('success', 'Suara tersimpan. Terima kasih sudah memilih!');
    redirect('index.php?page=results&id=' . $pollId);
}

if ($action === 'create_poll') {
    require_admin();
    csrf_verify();

    $question    = trim((string) ($_POST['question'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $rawOptions  = $_POST['options'] ?? [];
    $options     = [];

    if (is_array($rawOptions)) {
        foreach ($rawOptions as $opt) {
            $label = trim((string) $opt);
            if ($label !== '') {
                $options[] = mb_substr($label, 0, 120);
            }
        }
    }

    $errors = [];
    if ($question === '' || mb_strlen($question) > 200) {
        $errors[] = 'Pertanyaan wajib diisi (maksimal 200 karakter).';
    }
    if (count($options) < 2) {
        $errors[] = 'Isi minimal 2 opsi jawaban.';
    }
    if (count($options) > 8) {
        $errors[] = 'Maksimal 8 opsi jawaban.';
    }

    if ($errors) {
        $_SESSION['old'] = [
            'question'    => $question,
            'description' => $description,
            'options'     => $options,
        ];
        flash_set('error', implode(' ', $errors));
        redirect('index.php?page=admin');
    }

    $description = mb_substr($description, 0, 500);

    $conn = db();
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('INSERT INTO polls (question, description) VALUES (?, ?)');
        $stmt->bind_param('ss', $question, $description);
        $stmt->execute();
        $newId = $conn->insert_id;

        $stmt = $conn->prepare('INSERT INTO poll_options (poll_id, label) VALUES (?, ?)');
        foreach ($options as $label) {
            $stmt->bind_param('is', $newId, $label);
            $stmt->execute();
        }
        $conn->commit();
    } catch (Throwable $ex) {
        $conn->rollback();
        flash_set('error', 'Gagal menyimpan polling. Coba lagi.');
        redirect('index.php?page=admin');
    }

    unset($_SESSION['old']);
    flash_set('success', 'Polling baru berhasil dibuat.');
    redirect('index.php?page=admin');
}

/* ---------------------------------------------------------------------------
 * Data untuk tampilan
 * ------------------------------------------------------------------------- */

// Proteksi halaman admin harus SEBELUM output HTML agar redirect() valid.
if ($page === 'admin') {
    require_admin();
}

$flashSuccess = flash_get('success');
$flashError   = flash_get('error');

$currentPoll = null;
if (in_array($page, ['vote', 'results'], true)) {
    $currentPoll = fetch_poll((int) ($_GET['id'] ?? 0));
    if (!$currentPoll) {
        http_response_code(404);
    }
}

function percent(int $part, int $total): float
{
    return $total > 0 ? round($part / $total * 100, 1) : 0.0;
}

$pageTitle = match ($page) {
    'vote'    => 'Pilih Jawaban',
    'results' => 'Hasil Polling',
    'login'   => 'Masuk Admin',
    'admin'   => 'Kelola Polling',
    default   => 'Polling',
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — Polling</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;700&family=Archivo+Black&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php">
        <span class="brand-mark">P</span>
        <span class="brand-text">POLLING<em>S</em></span>
    </a>
    <nav class="site-nav">
        <a href="index.php">Polling</a>
        <?php if (is_admin()): ?>
            <a href="index.php?page=admin">Kelola</a>
            <form method="post" class="inline-form">
                <input type="hidden" name="action" value="logout">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="btn btn-ghost">Keluar</button>
            </form>
        <?php else: ?>
            <a href="index.php?page=login">Admin</a>
        <?php endif; ?>
    </nav>
</header>

<main class="wrap">
<?php if ($flashSuccess): ?>
    <div class="flash flash-success"><?= e($flashSuccess) ?></div>
<?php endif; ?>
<?php if ($flashError): ?>
    <div class="flash flash-error"><?= e($flashError) ?></div>
<?php endif; ?>

<?php if ($page === 'list'): ?>
    <?php $polls = fetch_polls(); ?>
    <section class="hero">
        <p class="eyebrow">SUARA KAMU. SATU KALI. DETERMINAN.</p>
        <h1 class="display">Polling<br>yang <span class="accent">berani</span>.</h1>
        <p class="lede">Pilih satu jawaban, lihat hasilnya seketika. Tanpa akun, tanpa ribet — satu perangkat, satu suara.</p>
        <?php if (is_admin()): ?>
            <a href="index.php?page=admin" class="btn btn-primary">+ Buat polling baru</a>
        <?php endif; ?>
    </section>

    <?php if (!$polls): ?>
        <div class="empty-block">
            <h2>Belum ada polling aktif.</h2>
            <p>Masuk sebagai admin untuk membuat polling pertama.</p>
            <a href="index.php?page=login" class="btn btn-primary">Masuk admin</a>
        </div>
    <?php else: ?>
        <div class="poll-grid">
        <?php foreach ($polls as $i => $poll): ?>
            <article class="poll-card" style="--idx: <?= $i ?>">
                <div class="poll-card-top">
                    <span class="tag"><?= (int) $poll['total_votes'] ?> suara</span>
                    <span class="tag tag-lime"><?= (int) $poll['is_active'] ? 'AKTIF' : 'DITUTUP' ?></span>
                </div>
                <h2 class="poll-question"><?= e($poll['question']) ?></h2>
                <?php if ($poll['description'] !== ''): ?>
                    <p class="poll-desc"><?= e($poll['description']) ?></p>
                <?php endif; ?>
                <div class="poll-actions">
                    <?php if ((int) $poll['is_active']): ?>
                        <a href="index.php?page=vote&id=<?= (int) $poll['id'] ?>" class="btn btn-primary">Vote sekarang</a>
                    <?php endif; ?>
                    <a href="index.php?page=results&id=<?= (int) $poll['id'] ?>" class="btn btn-ghost">Lihat hasil</a>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php elseif ($page === 'vote' && $currentPoll): ?>
    <a class="back-link" href="index.php">‹ Semua polling</a>
    <section class="vote-panel">
        <p class="eyebrow"><?= (int) $currentPoll['total_votes'] ?> suara masuk</p>
        <h1 class="display-sm"><?= e($currentPoll['question']) ?></h1>
        <?php if ($currentPoll['description'] !== ''): ?>
            <p class="lede"><?= e($currentPoll['description']) ?></p>
        <?php endif; ?>

        <?php if (!(int) $currentPoll['is_active']): ?>
            <div class="empty-block">
                <h2>Polling sudah ditutup.</h2>
                <a href="index.php?page=results&id=<?= (int) $currentPoll['id'] ?>" class="btn btn-primary">Lihat hasil</a>
            </div>
        <?php elseif (!empty($_SESSION['voted'][$currentPoll['id']])): ?>
            <div class="empty-block">
                <h2>Kamu sudah memilih di polling ini.</h2>
                <a href="index.php?page=results&id=<?= (int) $currentPoll['id'] ?>" class="btn btn-primary">Lihat hasil</a>
            </div>
        <?php else: ?>
            <form method="post" class="vote-form">
                <input type="hidden" name="action" value="vote">
                <input type="hidden" name="poll_id" value="<?= (int) $currentPoll['id'] ?>">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="option-list">
                <?php foreach ($currentPoll['options'] as $option): ?>
                    <label class="option-row">
                        <input type="radio" name="option_id" value="<?= (int) $option['id'] ?>" required>
                        <span class="option-label"><?= e($option['label']) ?></span>
                        <span class="option-marker"></span>
                    </label>
                <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Kirim suara</button>
                <p class="hint">Satu perangkat satu suara. Pilih dengan yakin — suara tidak bisa diubah.</p>
            </form>
        <?php endif; ?>
        <p class="hint"><a href="index.php?page=results&id=<?= (int) $currentPoll['id'] ?>">Lihat hasil tanpa memilih →</a></p>
    </section>

<?php elseif ($page === 'results' && $currentPoll): ?>
    <a class="back-link" href="index.php">‹ Semua polling</a>
    <section class="results-panel">
        <div class="results-head">
            <div>
                <p class="eyebrow">HASIL REAL-TIME</p>
                <h1 class="display-sm"><?= e($currentPoll['question']) ?></h1>
            </div>
            <div class="total-badge">
                <span class="total-num"><?= (int) $currentPoll['total_votes'] ?></span>
                <span class="total-label">total suara</span>
            </div>
        </div>

        <div class="chart">
        <?php foreach ($currentPoll['options'] as $option): ?>
            <?php $votes = (int) $option['votes']; $pct = percent($votes, (int) $currentPoll['total_votes']); ?>
            <div class="chart-row">
                <div class="chart-meta">
                    <span class="chart-label"><?= e($option['label']) ?></span>
                    <span class="chart-value"><?= $pct ?>% <small>(<?= $votes ?>)</small></span>
                </div>
                <div class="chart-track">
                    <div class="chart-bar" style="--pct: <?= $pct ?>%"></div>
                </div>
            </div>
        <?php endforeach; ?>
        </div>

        <div class="poll-actions">
            <?php if ((int) $currentPoll['is_active'] && empty($_SESSION['voted'][$currentPoll['id']])): ?>
                <a href="index.php?page=vote&id=<?= (int) $currentPoll['id'] ?>" class="btn btn-primary">Vote sekarang</a>
            <?php endif; ?>
            <a href="index.php" class="btn btn-ghost">Semua polling</a>
        </div>
    </section>

<?php elseif ($page === 'login'): ?>
    <section class="auth-panel">
        <p class="eyebrow">AREA ADMIN</p>
        <h1 class="display-sm">Masuk</h1>
        <p class="lede">Kelola dan buat polling baru.</p>
        <form method="post" class="stack-form">
            <input type="hidden" name="action" value="login">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <label class="field">
                <span>Username</span>
                <input type="text" name="username" autocomplete="username" required>
            </label>
            <label class="field">
                <span>Password</span>
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <button type="submit" class="btn btn-primary btn-block">Masuk</button>
        </form>
        <p class="hint">Akun demo: <code>admin</code> / <code>admin123</code></p>
    </section>

<?php elseif ($page === 'admin'): ?>
    <a class="back-link" href="index.php">‹ Semua polling</a>
    <section class="admin-panel">
        <p class="eyebrow">BUAT POLLING</p>
        <h1 class="display-sm">Polling baru</h1>
        <?php
            $oldOptions = $_SESSION['old']['options'] ?? ['', ''];
            if (!is_array($oldOptions) || count($oldOptions) < 2) {
                $oldOptions = ['', ''];
            }
        ?>
        <form method="post" class="stack-form" id="create-poll-form">
            <input type="hidden" name="action" value="create_poll">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <label class="field">
                <span>Pertanyaan</span>
                <input type="text" name="question" maxlength="200" required value="<?= e(old('question')) ?>" placeholder="Contoh: Makanan favoritmu?">
            </label>
            <label class="field">
                <span>Deskripsi (opsional)</span>
                <textarea name="description" maxlength="500" rows="3" placeholder="Konteks singkat polling ini."><?= e(old('description')) ?></textarea>
            </label>
            <div class="field">
                <span>Opsi jawaban</span>
                <div id="option-fields" class="option-fields">
                <?php foreach ($oldOptions as $opt): ?>
                    <input type="text" name="options[]" maxlength="120" value="<?= e((string) $opt) ?>" placeholder="Opsi jawaban">
                <?php endforeach; ?>
                </div>
                <button type="button" class="btn btn-ghost btn-small" id="add-option">+ Tambah opsi</button>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Simpan polling</button>
        </form>
    </section>

    <?php $allPolls = fetch_polls(false); ?>
    <section class="admin-list">
        <h2 class="section-title">Semua polling (<?= count($allPolls) ?>)</h2>
        <?php if (!$allPolls): ?>
            <p class="hint">Belum ada polling.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th>#</th><th>Pertanyaan</th><th>Suara</th><th>Status</th><th>Dibuat</th><th></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($allPolls as $poll): ?>
                        <tr>
                            <td><?= (int) $poll['id'] ?></td>
                            <td><?= e($poll['question']) ?></td>
                            <td><?= (int) $poll['total_votes'] ?></td>
                            <td><span class="tag <?= (int) $poll['is_active'] ? 'tag-lime' : '' ?>"><?= (int) $poll['is_active'] ? 'AKTIF' : 'DITUTUP' ?></span></td>
                            <td><?= e(date('d M Y', strtotime($poll['created_at']))) ?></td>
                            <td><a href="index.php?page=results&id=<?= (int) $poll['id'] ?>">Hasil →</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <?php unset($_SESSION['old']); ?>

<?php else: ?>
    <section class="empty-block">
        <h2>Halaman tidak ditemukan.</h2>
        <a href="index.php" class="btn btn-primary">Kembali ke beranda</a>
    </section>
<?php endif; ?>
</main>

<footer class="site-footer">
    <p>Polling — PHP Native + MySQLi. Satu perangkat, satu suara (best effort).</p>
    <p class="copyright">© 2026 Muhammad Faza Husnan - <a href="https://github.com/fazasync">https://github.com/fazasync</a></p>
</footer>

<script src="assets/js/app.js"></script>
</body>
</html>
