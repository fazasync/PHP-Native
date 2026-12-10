<?php
declare(strict_types=1);

require __DIR__ . '/config/database.php';
require __DIR__ . '/src/helpers.php';
require __DIR__ . '/src/auth.php';
require __DIR__ . '/src/todo.php';

$conn = db();
$page = str_clean($_GET['page'] ?? '');

if (is_post()) {
    csrf_verify();
    $action = str_clean($_POST['action'] ?? '');

    switch ($action) {
        case 'register':
            require_guest();
            handle_register($conn);
            break;
        case 'login':
            require_guest();
            handle_login($conn);
            break;
        case 'logout':
            require_login();
            handle_logout();
            break;
        case 'todo_create':
            require_login();
            $user = auth_user();
            todo_create($conn, (int) $user['id']);
            break;
        case 'todo_update':
            require_login();
            $user = auth_user();
            todo_update($conn, (int) $user['id']);
            break;
        case 'todo_toggle':
            require_login();
            $user = auth_user();
            todo_toggle($conn, (int) $user['id']);
            break;
        case 'todo_delete':
            require_login();
            $user = auth_user();
            todo_delete($conn, (int) $user['id']);
            break;
        default:
            http_response_code(400);
            exit('Aksi tidak dikenal.');
    }
}

if ($page === '') {
    redirect(is_logged_in() ? 'index.php?page=dashboard' : 'index.php?page=login');
}

if ($page === 'logout') {
    // logout harus via POST; tampilkan halaman kecil fallback
    require_login();
    $page = 'logout_confirm';
}

$publicPages = ['login', 'register'];
$protectedPages = ['dashboard', 'logout_confirm'];

if (!in_array($page, array_merge($publicPages, $protectedPages), true)) {
    http_response_code(404);
    $page = '404';
}

if (in_array($page, $publicPages, true)) {
    require_guest();
}
if (in_array($page, $protectedPages, true)) {
    require_login();
}

function format_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '-';
    }
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt) {
        return $date;
    }
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $m = (int) $dt->format('n');
    return $dt->format('j') . ' ' . ($bulan[$m - 1] ?? $dt->format('M')) . ' ' . $dt->format('Y');
}

function is_overdue(?string $date, string $status): bool
{
    if ($status === 'selesai' || $date === null || $date === '') {
        return false;
    }
    return $date < date('Y-m-d');
}

$viewData = [];
if ($page === 'dashboard') {
    $user = auth_user();
    $userId = (int) $user['id'];
    $filter = valid_filter(str_clean($_GET['filter'] ?? 'all'));
    $editId = (int) ($_GET['edit'] ?? 0);
    $editTodo = $editId > 0 ? todo_find($conn, $userId, $editId) : null;
    $viewData = [
        'user' => $user,
        'filter' => $filter,
        'todos' => todos_list($conn, $userId, $filter),
        'counts' => todo_counts($conn, $userId),
        'editTodo' => $editTodo,
    ];
}

$success = flash_get('success');
$error = flash_get('error');
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(APP_NAME) ?></title>
    <meta name="description" content="Todo App PHP Native - fokus kerja harian dengan tenang.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="page-<?= e($page) ?>">
<div class="ambient ambient-a"></div>
<div class="ambient ambient-b"></div>

<?php if ($page === 'login' || $page === 'register'): ?>
    <main class="auth-shell">
        <section class="auth-brand">
            <p class="eyebrow">Ruang kerja pribadi</p>
            <h1 class="brand-title"><span class="brand-mark">â–£</span> <?= e(APP_NAME) ?></h1>
            <p class="brand-lead">Catat, atur, selesaikan. Satu papan yang tenang untuk pekerjaan yang benar-benar penting.</p>
            <div class="brand-points">
                <div class="point"><span class="point-dot"></span><div><strong>Fokus harian</strong><p>Filter cepat untuk tugas aktif dan selesai.</p></div></div>
                <div class="point"><span class="point-dot"></span><div><strong>Ringkas</strong><p>Judul, catatan, tenggat. Tanpa distraksi.</p></div></div>
                <div class="point"><span class="point-dot"></span><div><strong>Milik Anda</strong><p>Setiap akun punya daftar tugas sendiri.</p></div></div>
            </div>
            <div class="brand-demo">
                <p class="demo-label">Akun demo</p>
                <code>admin / admin123</code>
            </div>
        </section>

        <section class="auth-panel">
            <div class="panel-card">
                <div class="panel-head">
                    <p class="eyebrow"><?= $page === 'login' ? 'Masuk' : 'Daftar akun baru' ?></p>
                    <h2><?= $page === 'login' ? 'Lanjutkan kerja Anda' : 'Mulai dari yang sederhana' ?></h2>
                    <p class="muted"><?= $page === 'login' ? 'Gunakan username atau email yang terdaftar.' : 'Buat akun untuk menyimpan daftar tugas pribadi.' ?></p>
                </div>

                <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
                <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

                <?php if ($page === 'login'): ?>
                    <form method="post" class="form-stack" autocomplete="on">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="login">
                        <label class="field">
                            <span>Username atau Email</span>
                            <input type="text" name="identifier" value="<?= e(old_get('identifier')) ?>" required autofocus placeholder="admin atau admin@local.test">
                        </label>
                        <label class="field">
                            <span>Password</span>
                            <input type="password" name="password" required placeholder="Masukkan password">
                        </label>
                        <button type="submit" class="btn btn-primary btn-block">Masuk</button>
                    </form>
                    <p class="auth-switch">Belum punya akun? <a href="index.php?page=register">Daftar</a></p>
                <?php else: ?>
                    <form method="post" class="form-stack" autocomplete="on">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="register">
                        <label class="field">
                            <span>Nama</span>
                            <input type="text" name="name" value="<?= e(old_get('name')) ?>" required maxlength="80" placeholder="Nama lengkap">
                        </label>
                        <div class="field-row">
                            <label class="field">
                                <span>Username</span>
                                <input type="text" name="username" value="<?= e(old_get('username')) ?>" required maxlength="30" pattern="[a-zA-Z0-9_]{3,30}" placeholder="nama_pengguna">
                            </label>
                            <label class="field">
                                <span>Email</span>
                                <input type="email" name="email" value="<?= e(old_get('email')) ?>" required maxlength="120" placeholder="nama@email.com">
                            </label>
                        </div>
                        <div class="field-row">
                            <label class="field">
                                <span>Password</span>
                                <input type="password" name="password" required minlength="6" placeholder="Min. 6 karakter">
                            </label>
                            <label class="field">
                                <span>Konfirmasi Password</span>
                                <input type="password" name="password_confirm" required minlength="6" placeholder="Ulangi password">
                            </label>
                        </div>
                        <button type="submit" class="btn btn-primary btn-block">Buat akun</button>
                    </form>
                    <p class="auth-switch">Sudah punya akun? <a href="index.php?page=login">Masuk</a></p>
                <?php endif; ?>
            </div>
            <footer class="auth-footer">Â© 2026 Muhammad Faza Husnan - <a href="https://github.com/fazasync" target="_blank" rel="noopener noreferrer">https://github.com/fazasync</a></footer>
        </section>
    </main>

<?php elseif ($page === 'dashboard'): ?>
    <?php
        $user = $viewData['user'];
        $filter = $viewData['filter'];
        $todos = $viewData['todos'];
        $counts = $viewData['counts'];
        $editTodo = $viewData['editTodo'];
        $initial = str_upper_first((string) $user['name']);
        $openCount = $counts['active'];
    ?>
    <div class="app-shell">
        <aside class="sidebar">
            <div class="sidebar-top">
                <div class="brand-compact">
                    <span class="brand-mark">â–£</span>
                    <div>
                        <p class="brand-name"><?= e(APP_NAME) ?></p>
                        <p class="brand-sub">papan kerja harian</p>
                    </div>
                </div>

                <nav class="side-nav" aria-label="Filter tugas">
                    <a class="side-link <?= $filter === 'all' ? 'active' : '' ?>" href="index.php?page=dashboard&filter=all">
                        <span class="side-link-label">Semua tugas</span>
                        <span class="side-count"><?= (int) $counts['total'] ?></span>
                    </a>
                    <a class="side-link <?= $filter === 'active' ? 'active' : '' ?>" href="index.php?page=dashboard&filter=active">
                        <span class="side-link-label">Aktif</span>
                        <span class="side-count"><?= (int) $counts['active'] ?></span>
                    </a>
                    <a class="side-link <?= $filter === 'done' ? 'active' : '' ?>" href="index.php?page=dashboard&filter=done">
                        <span class="side-link-label">Selesai</span>
                        <span class="side-count"><?= (int) $counts['done'] ?></span>
                    </a>
                </nav>
            </div>

            <div class="sidebar-foot">
                <div class="user-card">
                    <div class="avatar" aria-hidden="true"><?= e($initial) ?></div>
                    <div class="user-meta">
                        <p class="user-name"><?= e((string) $user['name']) ?></p>
                        <p class="user-handle">@<?= e((string) $user['username']) ?></p>
                    </div>
                </div>
                <form method="post" class="logout-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="btn btn-ghost btn-block">Keluar</button>
                </form>
            </div>
        </aside>

        <main class="workspace">
            <header class="workspace-head">
                <div>
                    <p class="eyebrow">Dasbor</p>
                    <h1 class="page-title">Tugas Anda</h1>
                    <p class="muted"><?= $openCount > 0 ? $openCount . ' tugas masih menunggu.' : 'Semua beres. Ruang bernapas.' ?></p>
                </div>
                <div class="head-date">
                    <span class="date-label">Hari ini</span>
                    <strong><?= e(date('d M Y')) ?></strong>
                </div>
            </header>

            <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

            <section class="stats-grid" aria-label="Ringkasan">
                <div class="stat-card">
                    <p class="stat-label">Total</p>
                    <p class="stat-value"><?= (int) $counts['total'] ?></p>
                    <p class="stat-note">semua tugas</p>
                </div>
                <div class="stat-card">
                    <p class="stat-label">Aktif</p>
                    <p class="stat-value accent"><?= (int) $counts['active'] ?></p>
                    <p class="stat-note">perlu dikerjakan</p>
                </div>
                <div class="stat-card">
                    <p class="stat-label">Selesai</p>
                    <p class="stat-value"><?= (int) $counts['done'] ?></p>
                    <p class="stat-note">sudah tuntas</p>
                </div>
            </section>

            <section class="work-grid">
                <div class="panel-card compose-card">
                    <div class="panel-head compact">
                        <p class="eyebrow"><?= $editTodo ? 'Ubah tugas' : 'Tugas baru' ?></p>
                        <h2><?= $editTodo ? 'Perbarui detail' : 'Tambah ke daftar' ?></h2>
                    </div>

                    <?php if ($editTodo): ?>
                        <form method="post" class="form-stack">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="todo_update">
                            <input type="hidden" name="id" value="<?= (int) $editTodo['id'] ?>">
                            <input type="hidden" name="filter" value="<?= e($filter) ?>">
                            <label class="field">
                                <span>Judul <i>*</i></span>
                                <input type="text" name="title" required maxlength="120" value="<?= e((string) $editTodo['title']) ?>" placeholder="Apa yang perlu diselesaikan?">
                            </label>
                            <label class="field">
                                <span>Deskripsi</span>
                                <textarea name="description" rows="4" maxlength="1000" placeholder="Catatan tambahan (opsional)"><?= e((string) ($editTodo['description'] ?? '')) ?></textarea>
                            </label>
                            <div class="field-row">
                                <label class="field">
                                    <span>Tenggat</span>
                                    <input type="date" name="due_date" value="<?= e((string) ($editTodo['due_date'] ?? '')) ?>">
                                </label>
                                <label class="field">
                                    <span>Status</span>
                                    <select name="status">
                                        <option value="belum" <?= $editTodo['status'] === 'belum' ? 'selected' : '' ?>>Belum</option>
                                        <option value="selesai" <?= $editTodo['status'] === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                                    </select>
                                </label>
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">Simpan perubahan</button>
                                <a class="btn btn-ghost" href="<?= e(dashboard_url($filter)) ?>">Batal</a>
                            </div>
                        </form>
                    <?php else: ?>
                        <form method="post" class="form-stack">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="todo_create">
                            <input type="hidden" name="filter" value="<?= e($filter) ?>">
                            <label class="field">
                                <span>Judul <i>*</i></span>
                                <input type="text" name="title" required maxlength="120" value="<?= e(old_get('title')) ?>" placeholder="Apa yang perlu diselesaikan?">
                            </label>
                            <label class="field">
                                <span>Deskripsi</span>
                                <textarea name="description" rows="4" maxlength="1000" placeholder="Catatan tambahan (opsional)"><?= e(old_get('description')) ?></textarea>
                            </label>
                            <label class="field">
                                <span>Tenggat</span>
                                <input type="date" name="due_date" value="<?= e(old_get('due_date')) ?>">
                            </label>
                            <button type="submit" class="btn btn-primary">Tambah tugas</button>
                        </form>
                    <?php endif; ?>
                </div>

                <div class="panel-card list-card">
                    <div class="list-head">
                        <div>
                            <p class="eyebrow">Daftar</p>
                            <h2>
                                <?php
                                    echo $filter === 'active' ? 'Tugas aktif' : ($filter === 'done' ? 'Tugas selesai' : 'Semua tugas');
                                ?>
                            </h2>
                        </div>
                        <div class="filter-pills" aria-label="Filter">
                            <a class="pill <?= $filter === 'all' ? 'active' : '' ?>" href="index.php?page=dashboard&filter=all">Semua</a>
                            <a class="pill <?= $filter === 'active' ? 'active' : '' ?>" href="index.php?page=dashboard&filter=active">Aktif</a>
                            <a class="pill <?= $filter === 'done' ? 'active' : '' ?>" href="index.php?page=dashboard&filter=done">Selesai</a>
                        </div>
                    </div>

                    <?php if (!$todos): ?>
                        <div class="empty-state">
                            <div class="empty-icon">â˜‘</div>
                            <p class="empty-title">Belum ada tugas di sini</p>
                            <p class="muted">
                                <?= $filter === 'all' ? 'Tulis satu tugas kecil untuk mulai bergerak.' : 'Coba ganti filter atau tambah tugas baru.' ?>
                            </p>
                        </div>
                    <?php else: ?>
                        <ul class="todo-list">
                            <?php foreach ($todos as $todo): ?>
                                <?php
                                    $done = $todo['status'] === 'selesai';
                                    $overdue = is_overdue($todo['due_date'] ?? null, (string) $todo['status']);
                                ?>
                                <li class="todo-item <?= $done ? 'is-done' : '' ?> <?= $editTodo && (int) $editTodo['id'] === (int) $todo['id'] ? 'is-editing' : '' ?>">
                                    <div class="todo-main">
                                        <form method="post" class="toggle-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="todo_toggle">
                                            <input type="hidden" name="id" value="<?= (int) $todo['id'] ?>">
                                            <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                            <button type="submit" class="check-btn <?= $done ? 'checked' : '' ?>" title="<?= $done ? 'Tandai belum selesai' : 'Tandai selesai' ?>" aria-label="<?= $done ? 'Tandai belum selesai' : 'Tandai selesai' ?>">
                                                <span class="check-mark" aria-hidden="true"><?= $done ? 'âœ“' : '' ?></span>
                                            </button>
                                        </form>
                                        <div class="todo-body">
                                            <div class="todo-title-row">
                                                <p class="todo-title"><?= e((string) $todo['title']) ?></p>
                                                <span class="badge <?= $done ? 'badge-done' : 'badge-active' ?>"><?= $done ? 'Selesai' : 'Belum' ?></span>
                                                <?php if ($overdue): ?><span class="badge badge-overdue">Terlambat</span><?php endif; ?>
                                            </div>
                                            <?php if (!empty($todo['description'])): ?>
                                                <p class="todo-desc"><?= e((string) $todo['description']) ?></p>
                                            <?php endif; ?>
                                            <div class="todo-meta">
                                                <span class="meta-item">Tenggat: <strong><?= e(format_date($todo['due_date'] ?? null)) ?></strong></span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="todo-actions">
                                        <a class="btn-icon" href="<?= e(dashboard_url($filter, (int) $todo['id'])) ?>" title="Edit">Edit</a>
                                        <form method="post" class="inline-form" onsubmit="return confirm('Hapus tugas ini?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="todo_delete">
                                            <input type="hidden" name="id" value="<?= (int) $todo['id'] ?>">
                                            <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                            <button type="submit" class="btn-icon danger" title="Hapus">Hapus</button>
                                        </form>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </section>

            <footer class="app-footer">Â© 2026 Muhammad Faza Husnan - <a href="https://github.com/fazasync" target="_blank" rel="noopener noreferrer">https://github.com/fazasync</a></footer>
        </main>
    </div>

<?php elseif ($page === 'logout_confirm'): ?>
    <main class="auth-shell single">
        <section class="auth-panel">
            <div class="panel-card">
                <div class="panel-head">
                    <p class="eyebrow">Keluar</p>
                    <h2>Konfirmasi logout</h2>
                    <p class="muted">Gunakan tombol di bawah agar logout melewati proteksi CSRF.</p>
                </div>
                <form method="post" class="form-stack">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="logout">
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Logout</button>
                        <a class="btn btn-ghost" href="index.php?page=dashboard">Kembali</a>
                    </div>
                </form>
            </div>
        </section>
    </main>

<?php else: ?>
    <main class="auth-shell single">
        <section class="auth-panel">
            <div class="panel-card">
                <div class="panel-head">
                    <p class="eyebrow">404</p>
                    <h2>Halaman tidak ditemukan</h2>
                    <p class="muted">Halaman yang Anda cari tidak tersedia.</p>
                </div>
                <a class="btn btn-primary" href="index.php">Kembali ke beranda</a>
            </div>
            <footer class="auth-footer">Â© 2026 Muhammad Faza Husnan - <a href="https://github.com/fazasync" target="_blank" rel="noopener noreferrer">https://github.com/fazasync</a></footer>
        </section>
    </main>
<?php endif; ?>

<script src="assets/js/app.js"></script>
</body>
</html>
<?php
// bersihkan old input setelah render halaman GET agar tidak nyangkut
if (!is_post()) {
    old_clear();
}




