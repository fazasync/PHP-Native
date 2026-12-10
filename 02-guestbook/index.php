<?php
declare(strict_types=1);

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/src/helpers.php';

$db = null;
$dbError = null;

try {
    $db = db();
} catch (Throwable $ex) {
    $dbError = 'Database belum bisa dihubungi. Pastikan MySQL menyala dan schema sudah diimpor.';
}

/* ---------------------------------------------------------------
   Aksi (POST) — semua lewat CSRF lalu redirect (pola POST/Redirect/GET)
---------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $db !== null) {
    if (!csrf_verify()) {
        flash('error', 'Sesi kedaluwarsa. Coba kirim lagi, ya.');
        redirect('index.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));
        $errors = [];

        if ($name === '') {
            $errors[] = 'Nama wajib diisi.';
        } elseif (panjang_teks($name) > 60) {
            $errors[] = 'Nama maksimal 60 karakter.';
        }

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Format email belum benar.';
        } elseif (panjang_teks($email) > 120) {
            $errors[] = 'Email maksimal 120 karakter.';
        }

        if ($message === '') {
            $errors[] = 'Pesan wajib diisi.';
        } elseif (panjang_teks($message) > 500) {
            $errors[] = 'Pesan maksimal 500 karakter.';
        }

        if ($errors !== []) {
            $_SESSION['old'] = ['name' => $name, 'email' => $email, 'message' => $message];
            flash('error', implode(' ', $errors));
            redirect('index.php#form');
        }

        $stmt = $db->prepare('INSERT INTO guestbook_entries (name, email, message) VALUES (?, ?, ?)');
        $emailValue = $email === '' ? null : $email;
        $stmt->bind_param('sss', $name, $emailValue, $message);
        $stmt->execute();

        flash('success', 'Terima kasih, ' . $name . '! Jejakmu sudah tersimpan.');
        redirect('index.php');
    }

    if ($action === 'delete') {
        if (empty($_SESSION['is_admin'])) {
            flash('error', 'Mode pengelola diperlukan untuk menghapus entri.');
            redirect('index.php');
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $db->prepare('DELETE FROM guestbook_entries WHERE id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            flash('success', 'Entri sudah dihapus.');
        }
        redirect('index.php');
    }

    if ($action === 'login') {
        $pin = (string) ($_POST['pin'] ?? '');
        if (hash_equals(ADMIN_PIN, $pin)) {
            session_regenerate_id(true);
            $_SESSION['is_admin'] = true;
            flash('success', 'Mode pengelola aktif. Hati-hati menghapus, ya.');
        } else {
            flash('error', 'PIN belum tepat.');
        }
        redirect('index.php');
    }

    if ($action === 'logout') {
        unset($_SESSION['is_admin']);
        session_regenerate_id(true);
        flash('success', 'Mode pengelola dimatikan.');
        redirect('index.php');
    }

    redirect('index.php');
}

/* ---------------------
   Data untuk halaman
--------------------- */
$entries = [];
$pager = paginate(0, PER_PAGE, 1);

if ($db !== null) {
    $total = (int) $db->query('SELECT COUNT(*) FROM guestbook_entries')->fetch_row()[0];
    $pager = paginate($total, PER_PAGE, (int) ($_GET['page'] ?? 1));

    $stmt = $db->prepare(
        'SELECT id, name, email, message, created_at
         FROM guestbook_entries
         ORDER BY created_at DESC, id DESC
         LIMIT ? OFFSET ?'
    );
    $stmt->bind_param('ii', $pager['per_page'], $pager['offset']);
    $stmt->execute();
    $entries = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

$isAdmin = !empty($_SESSION['is_admin']);
$success = flash('success');
$error = flash('error');
$pageTitle = 'Buku Tamu Digital';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#faf5ec">
    <meta name="description" content="Buku tamu digital — tinggalkan pesan singkat sebelum kamu pergi.">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="shell">
        <header class="hero">
            <p class="hero__eyebrow">Buku tamu digital</p>
            <h1>Mampir dulu, tinggalkan jejak.</h1>
            <p class="hero__lead">
                Tulis satu-dua kalimat: kesan, doa, atau sekadar sapaan.
                Nggak perlu panjang — yang penting hangat.
            </p>
        </header>

        <?php if ($success !== null): ?>
            <div class="flash flash--success" role="status"><?= e($success) ?></div>
        <?php endif; ?>
        <?php if ($error !== null): ?>
            <div class="flash flash--error" role="alert"><?= e($error) ?></div>
        <?php endif; ?>
        <?php if ($dbError !== null): ?>
            <div class="flash flash--error" role="alert"><?= e($dbError) ?></div>
        <?php endif; ?>

        <div class="layout">
            <aside class="sidebar">
                <section class="card form-card" id="form">
                    <h2 class="card__title">Titip pesan</h2>
                    <p class="card__hint">Nama dan pesan wajib diisi. Email opsional, tidak dipublikasikan sebagai tautan.</p>

                    <form method="post" action="index.php" class="form">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="create">

                        <div class="field">
                            <label for="name">Nama</label>
                            <input type="text" id="name" name="name" maxlength="60" required
                                   placeholder="Misal: Rani" value="<?= e(old('name')) ?>">
                        </div>

                        <div class="field">
                            <label for="email">Email <span class="optional">(opsional)</span></label>
                            <input type="email" id="email" name="email" maxlength="120"
                                   placeholder="rani@contoh.com" value="<?= e(old('email')) ?>">
                        </div>

                        <div class="field">
                            <label for="message">Pesan</label>
                            <textarea id="message" name="message" rows="5" maxlength="500" required
                                      placeholder="Halo! Situsnya enak dilihat, sukses terus ya."
                                      data-counter><?= e(old('message')) ?></textarea>
                            <p class="counter" aria-hidden="true"><span data-counter-output>0</span>/500</p>
                        </div>

                        <button type="submit" class="btn btn--primary">Kirim pesan</button>
                    </form>
                </section>

                <details class="card admin" <?= $isAdmin ? 'open' : '' ?>>
                    <summary><?= $isAdmin ? 'Mode pengelola aktif' : 'Mode pengelola' ?></summary>
                    <?php if ($isAdmin): ?>
                        <p class="card__hint">Tombol hapus muncul di tiap entri. Gunakan dengan bijak.</p>
                        <form method="post" action="index.php">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="logout">
                            <button type="submit" class="btn btn--ghost">Keluar mode pengelola</button>
                        </form>
                    <?php else: ?>
                        <p class="card__hint">Masukkan PIN untuk membuka tombol hapus.</p>
                        <form method="post" action="index.php" class="form form--inline">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="login">
                            <div class="field">
                                <label for="pin">PIN</label>
                                <input type="password" id="pin" name="pin" inputmode="numeric"
                                       autocomplete="off" placeholder="••••" required>
                            </div>
                            <button type="submit" class="btn btn--ghost">Buka</button>
                        </form>
                    <?php endif; ?>
                </details>
            </aside>

            <main class="entries" id="daftar">
                <div class="entries__head">
                    <h2>Jejak yang sudah mampir</h2>
                    <p class="entries__count">
                        <?= $pager['total'] > 0
                            ? 'Ada ' . e((string) $pager['total']) . ' pesan, terbaru di atas.'
                            : 'Belum ada pesan. Kamu bisa jadi yang pertama.' ?>
                    </p>
                </div>

                <?php if ($entries === []): ?>
                    <div class="empty">
                        <p class="empty__mark">✳</p>
                        <p><strong>Masih sepi.</strong> Tulis pesan pertamamu di formulir sebelah.</p>
                    </div>
                <?php else: ?>
                    <ul class="entry-list">
                        <?php foreach ($entries as $entry): ?>
                            <li class="entry">
                                <div class="entry__avatar" aria-hidden="true">
                                    <?= e(inisial($entry['name'])) ?>
                                </div>
                                <div class="entry__body">
                                    <div class="entry__top">
                                        <div>
                                            <p class="entry__name"><?= e($entry['name']) ?></p>
                                            <p class="entry__meta">
                                                <time datetime="<?= e($entry['created_at']) ?>">
                                                    <?= e(tanggal_id($entry['created_at'])) ?>
                                                </time>
                                                <?php if (!empty($entry['email'])): ?>
                                                    <span class="dot" aria-hidden="true">·</span>
                                                    <span class="entry__email"><?= e($entry['email']) ?></span>
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                        <?php if ($isAdmin): ?>
                                            <form method="post" action="index.php" class="delete-form"
                                                  data-confirm="Hapus pesan dari <?= e($entry['name']) ?>? Tindakan ini tidak bisa dibatalkan.">
                                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int) $entry['id'] ?>">
                                                <button type="submit" class="btn btn--danger btn--small">Hapus</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                    <p class="entry__message"><?= nl2br(e($entry['message'])) ?></p>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <?php if ($pager['pages'] > 1): ?>
                        <nav class="pager" aria-label="Navigasi halaman">
                            <?php if ($pager['page'] > 1): ?>
                                <a class="btn btn--ghost btn--small" href="index.php?page=<?= $pager['page'] - 1 ?>#daftar">← Sebelumnya</a>
                            <?php else: ?>
                                <span class="btn btn--ghost btn--small is-disabled" aria-disabled="true">← Sebelumnya</span>
                            <?php endif; ?>

                            <span class="pager__info">Halaman <?= $pager['page'] ?> dari <?= $pager['pages'] ?></span>

                            <?php if ($pager['page'] < $pager['pages']): ?>
                                <a class="btn btn--ghost btn--small" href="index.php?page=<?= $pager['page'] + 1 ?>#daftar">Berikutnya →</a>
                            <?php else: ?>
                                <span class="btn btn--ghost btn--small is-disabled" aria-disabled="true">Berikutnya →</span>
                            <?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </main>
        </div>

        <footer class="footer">
            <p>&copy; 2026 Muhammad Faza Husnan &mdash; <a href="https://github.com/fazasync" rel="noopener noreferrer nofollow" target="_blank">github.com/fazasync</a></p>
        </footer>
    </div>

    <script src="assets/js/app.js" defer></script>
</body>
</html>
<?php clear_old(); ?>
