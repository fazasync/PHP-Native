<?php
declare(strict_types=1);

session_start();

require __DIR__ . '/config/database.php';
require __DIR__ . '/src/helpers.php';
require __DIR__ . '/src/auth.php';

$db = db();

if (isset($_GET['admin'])) {
    admin_route($db, (string) $_GET['admin']);
    exit;
}

public_route($db);

/* ---------------------------------------------------------------- Public */

function public_route(mysqli $db): void
{
    if (isset($_GET['post'])) {
        show_post($db, (string) $_GET['post']);
        return;
    }

    show_home($db);
}

function show_home(mysqli $db): void
{
    $q = trim((string) ($_GET['q'] ?? ''));

    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $stmt = $db->prepare(
            "SELECT id, title, slug, excerpt, content, published_at
             FROM posts
             WHERE status = 'published' AND (title LIKE ? OR content LIKE ?)
             ORDER BY published_at DESC, id DESC"
        );
        $stmt->bind_param('ss', $like, $like);
        $stmt->execute();
        $posts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } else {
        $posts = $db->query(
            "SELECT id, title, slug, excerpt, content, published_at
             FROM posts
             WHERE status = 'published'
             ORDER BY published_at DESC, id DESC"
        )->fetch_all(MYSQLI_ASSOC);
    }

    view_header(['title' => $q !== '' ? 'Pencarian: ' . $q : 'Terbitan Terbaru', 'active' => 'home']);
    ?>
    <section class="hero">
      <p class="kicker">Edisi Desember 2026</p>
      <h1 class="hero__title">Gagasan yang<br><em>layak dibaca pelan.</em></h1>
      <p class="hero__lede">Rembulan adalah majalah digital kecil tentang budaya, kerja, dan cara kita membaca dunia — satu tulisan panjang setiap pekan.</p>

      <form class="search" action="index.php" method="get" role="search">
        <label class="sr-only" for="q">Cari tulisan</label>
        <input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari judul atau isi tulisan…">
        <button type="submit">Cari</button>
      </form>
    </section>

    <?php if ($q !== ''): ?>
      <div class="section-head">
        <h2>Hasil untuk “<?= e($q) ?>”</h2>
        <span class="section-head__meta"><?= count($posts) ?> tulisan</span>
      </div>
      <?php if (!$posts): ?>
        <p class="empty">Tidak ada tulisan yang cocok. Coba kata kunci lain.</p>
      <?php else: ?>
        <?php render_post_grid($posts); ?>
      <?php endif; ?>
    <?php elseif (!$posts): ?>
      <p class="empty">Belum ada tulisan yang diterbitkan. Redaksi sedang menyiapkan edisi perdana.</p>
    <?php else: ?>
      <?php $lead = array_shift($posts); ?>
      <article class="lead">
        <div class="lead__body">
          <p class="kicker">Laporan Utama</p>
          <h2 class="lead__title"><a href="index.php?post=<?= e($lead['slug']) ?>"><?= e($lead['title']) ?></a></h2>
          <p class="lead__excerpt"><?= e($lead['excerpt'] ?: excerpt_from($lead['content'])) ?></p>
          <p class="meta"><?= e(format_date($lead['published_at'])) ?> · <?= reading_time($lead['content']) ?> menit baca</p>
          <a class="text-link" href="index.php?post=<?= e($lead['slug']) ?>">Baca selengkapnya</a>
        </div>
      </article>

      <?php if ($posts): ?>
        <div class="section-head">
          <h2>Juga di edisi ini</h2>
          <span class="section-head__meta"><?= count($posts) ?> tulisan</span>
        </div>
        <?php render_post_grid($posts); ?>
      <?php endif; ?>
    <?php endif; ?>
    <?php
    view_footer();
}

/** @param array<int, array<string, mixed>> $posts */
function render_post_grid(array $posts): void
{
    ?>
    <div class="grid">
      <?php foreach ($posts as $p): ?>
        <article class="card">
          <p class="meta"><?= e(format_date($p['published_at'])) ?></p>
          <h3 class="card__title"><a href="index.php?post=<?= e($p['slug']) ?>"><?= e($p['title']) ?></a></h3>
          <p class="card__excerpt"><?= e($p['excerpt'] ?: excerpt_from($p['content'])) ?></p>
          <a class="text-link" href="index.php?post=<?= e($p['slug']) ?>">Baca</a>
        </article>
      <?php endforeach; ?>
    </div>
    <?php
}

function show_post(mysqli $db, string $slug): void
{
    $stmt = $db->prepare(
        "SELECT p.*, u.name AS author
         FROM posts p
         JOIN users u ON u.id = p.user_id
         WHERE p.slug = ? AND p.status = 'published'
         LIMIT 1"
    );
    $stmt->bind_param('s', $slug);
    $stmt->execute();
    $post = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$post) {
        http_response_code(404);
        view_header(['title' => 'Tulisan tidak ditemukan', 'active' => 'home']);
        echo '<section class="not-found"><p class="kicker">404</p><h1>Tulisan tidak ditemukan.</h1><p>Mungkin tautannya salah, atau tulisan ini belum diterbitkan.</p><a class="text-link" href="index.php">Kembali ke terbitan</a></section>';
        view_footer();
        return;
    }

    view_header(['title' => $post['title'], 'active' => 'home']);
    ?>
    <article class="article">
      <header class="article__head">
        <p class="kicker"><?= e(format_date($post['published_at'])) ?> · <?= reading_time($post['content']) ?> menit baca</p>
        <h1 class="article__title"><?= e($post['title']) ?></h1>
        <?php if ($post['excerpt']): ?>
          <p class="article__lede"><?= e($post['excerpt']) ?></p>
        <?php endif; ?>
        <p class="byline">Oleh <?= e($post['author']) ?></p>
      </header>

      <div class="article__body">
        <?= nl2br(e($post['content'])) ?>
      </div>

      <footer class="article__foot">
        <a class="text-link" href="index.php">← Kembali ke terbitan</a>
      </footer>
    </article>
    <?php
    view_footer();
}

/* ----------------------------------------------------------------- Admin */

function admin_route(mysqli $db, string $route): void
{
    switch ($route) {
        case 'login':
            admin_login($db);
            break;
        case 'logout':
            admin_logout();
            break;
        case 'dashboard':
            require_admin();
            admin_dashboard($db);
            break;
        case 'posts':
            require_admin();
            admin_posts($db);
            break;
        case 'post-form':
            require_admin();
            admin_post_form($db);
            break;
        case 'post-save':
            require_admin();
            admin_post_save($db);
            break;
        case 'post-delete':
            require_admin();
            admin_post_delete($db);
            break;
        default:
            http_response_code(404);
            view_header(['title' => 'Halaman tidak ditemukan']);
            echo '<section class="not-found"><h1>Halaman tidak ditemukan.</h1><a class="text-link" href="index.php">Kembali ke beranda</a></section>';
            view_footer();
    }
}

function admin_login(mysqli $db): void
{
    if (current_user()) {
        redirect('index.php?admin=dashboard');
    }

    $error = null;
    $email = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_verify();
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (auth_attempt($db, $email, $password)) {
            flash('success', 'Selamat datang kembali di ruang redaksi.');
            redirect('index.php?admin=dashboard');
        }
        $error = 'Email atau kata sandi salah.';
    }

    view_header(['title' => 'Masuk Redaksi', 'active' => 'admin']);
    ?>
    <section class="auth">
      <div class="auth__card">
        <p class="kicker">Ruang Redaksi</p>
        <h1 class="auth__title">Masuk</h1>
        <p class="auth__lede">Kelola tulisan, simpan draf, dan terbitkan edisi baru.</p>

        <?php if ($error): ?>
          <p class="flash flash--error" role="alert"><?= e($error) ?></p>
        <?php endif; ?>

        <form method="post" action="index.php?admin=login" class="form">
          <?= csrf_field() ?>
          <div class="field">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="<?= e($email) ?>" required autocomplete="username" placeholder="admin@local.test">
          </div>
          <div class="field">
            <label for="password">Kata sandi</label>
            <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="••••••••">
          </div>
          <button class="btn btn--primary" type="submit">Masuk</button>
        </form>

        <p class="auth__demo">Akun demo: <code>admin@local.test</code> / <code>admin123</code></p>
      </div>
    </section>
    <?php
    view_footer();
}

function admin_logout(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        redirect('index.php?admin=dashboard');
    }
    csrf_verify();
    auth_logout();
    flash('success', 'Anda telah keluar dari ruang redaksi.');
    redirect('index.php?admin=login');
}

function admin_nav(string $active): void
{
    ?>
    <div class="admin-bar">
      <nav class="admin-bar__nav" aria-label="Navigasi redaksi">
        <a class="<?= $active === 'dashboard' ? 'is-active' : '' ?>" href="index.php?admin=dashboard">Ringkasan</a>
        <a class="<?= $active === 'posts' ? 'is-active' : '' ?>" href="index.php?admin=posts">Tulisan</a>
        <a class="<?= $active === 'new' ? 'is-active' : '' ?>" href="index.php?admin=post-form">Tulisan Baru</a>
      </nav>
      <form method="post" action="index.php?admin=logout" class="admin-bar__logout">
        <?= csrf_field() ?>
        <span class="admin-bar__user"><?= e(current_user()['name'] ?? '') ?></span>
        <button class="btn btn--ghost" type="submit">Keluar</button>
      </form>
    </div>
    <?php
}

function admin_dashboard(mysqli $db): void
{
    $stats = $db->query(
        "SELECT
           COUNT(*) AS total,
           SUM(status = 'published') AS published,
           SUM(status = 'draft') AS draft
         FROM posts"
    )->fetch_assoc();

    $stmt = $db->query(
        "SELECT id, title, status, updated_at
         FROM posts
         ORDER BY updated_at DESC
         LIMIT 5"
    );
    $recent = $stmt->fetch_all(MYSQLI_ASSOC);

    view_header(['title' => 'Ringkasan Redaksi', 'active' => 'admin']);
    admin_nav('dashboard');
    ?>
    <section class="admin-head">
      <div>
        <p class="kicker">Ruang Redaksi</p>
        <h1>Ringkasan</h1>
      </div>
      <a class="btn btn--primary" href="index.php?admin=post-form">Tulis sesuatu</a>
    </section>

    <div class="stats">
      <div class="stat"><span class="stat__num"><?= (int) $stats['total'] ?></span><span class="stat__label">Total tulisan</span></div>
      <div class="stat"><span class="stat__num"><?= (int) $stats['published'] ?></span><span class="stat__label">Terbit</span></div>
      <div class="stat"><span class="stat__num"><?= (int) $stats['draft'] ?></span><span class="stat__label">Draf</span></div>
    </div>

    <div class="panel">
      <div class="section-head section-head--tight">
        <h2>Terakhir diperbarui</h2>
        <a class="text-link" href="index.php?admin=posts">Semua tulisan</a>
      </div>
      <?php if (!$recent): ?>
        <p class="empty">Belum ada tulisan. Mulai dari satu kalimat.</p>
      <?php else: ?>
        <ul class="post-list">
          <?php foreach ($recent as $p): ?>
            <li>
              <a class="post-list__title" href="index.php?admin=post-form&amp;id=<?= (int) $p['id'] ?>"><?= e($p['title']) ?></a>
              <span class="badge badge--<?= e($p['status']) ?>"><?= $p['status'] === 'published' ? 'Terbit' : 'Draf' ?></span>
              <span class="post-list__date"><?= e(format_date($p['updated_at'])) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
    <?php
    view_footer();
}

function admin_posts(mysqli $db): void
{
    $posts = $db->query(
        "SELECT id, title, slug, status, updated_at, published_at
         FROM posts
         ORDER BY updated_at DESC"
    )->fetch_all(MYSQLI_ASSOC);

    view_header(['title' => 'Kelola Tulisan', 'active' => 'admin']);
    admin_nav('posts');
    ?>
    <section class="admin-head">
      <div>
        <p class="kicker">Ruang Redaksi</p>
        <h1>Kelola Tulisan</h1>
      </div>
      <a class="btn btn--primary" href="index.php?admin=post-form">Tulisan Baru</a>
    </section>

    <?php if (!$posts): ?>
      <p class="empty">Belum ada tulisan. <a class="text-link" href="index.php?admin=post-form">Tulis yang pertama</a>.</p>
    <?php else: ?>
      <div class="panel">
        <table class="table">
          <thead>
            <tr>
              <th>Judul</th>
              <th>Status</th>
              <th>Diperbarui</th>
              <th><span class="sr-only">Aksi</span></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($posts as $p): ?>
              <tr>
                <td>
                  <a class="table__title" href="index.php?admin=post-form&amp;id=<?= (int) $p['id'] ?>"><?= e($p['title']) ?></a>
                  <span class="table__slug">/<?= e($p['slug']) ?></span>
                </td>
                <td><span class="badge badge--<?= e($p['status']) ?>"><?= $p['status'] === 'published' ? 'Terbit' : 'Draf' ?></span></td>
                <td class="table__date"><?= e(format_date($p['updated_at'])) ?></td>
                <td class="table__actions">
                  <?php if ($p['status'] === 'published'): ?>
                    <a class="text-link" href="index.php?post=<?= e($p['slug']) ?>" target="_blank" rel="noopener">Lihat</a>
                  <?php endif; ?>
                  <a class="text-link" href="index.php?admin=post-form&amp;id=<?= (int) $p['id'] ?>">Ubah</a>
                  <form method="post" action="index.php?admin=post-delete" data-confirm="Hapus tulisan ini? Tindakan tidak bisa dibatalkan.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <button class="link-danger" type="submit">Hapus</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <?php
    view_footer();
}

function admin_post_form(mysqli $db): void
{
    $id = (int) ($_GET['id'] ?? 0);
    $post = [
        'id' => 0,
        'title' => '',
        'slug' => '',
        'excerpt' => '',
        'content' => '',
        'status' => 'draft',
    ];

    if ($id > 0) {
        $stmt = $db->prepare('SELECT id, title, slug, excerpt, content, status FROM posts WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $found = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$found) {
            http_response_code(404);
            view_header(['title' => 'Tulisan tidak ditemukan', 'active' => 'admin']);
            admin_nav('posts');
            echo '<p class="empty">Tulisan tidak ditemukan. <a class="text-link" href="index.php?admin=posts">Kembali</a>.</p>';
            view_footer();
            return;
        }
        $post = $found;
    }

    view_header(['title' => $id ? 'Ubah Tulisan' : 'Tulisan Baru', 'active' => 'admin']);
    admin_nav($id ? 'posts' : 'new');
    ?>
    <section class="admin-head">
      <div>
        <p class="kicker"><?= $id ? 'Suntingan' : 'Naskah Baru' ?></p>
        <h1><?= $id ? 'Ubah Tulisan' : 'Tulisan Baru' ?></h1>
      </div>
      <?php if ($id && $post['status'] === 'published'): ?>
        <a class="text-link" href="index.php?post=<?= e($post['slug']) ?>" target="_blank" rel="noopener">Lihat di situs ↗</a>
      <?php endif; ?>
    </section>

    <form method="post" action="index.php?admin=post-save" class="form form--editor">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">

      <div class="field">
        <label for="title">Judul</label>
        <input id="title" type="text" name="title" value="<?= e($post['title']) ?>" required maxlength="200" autofocus placeholder="Judul yang membuat orang berhenti menggulir">
      </div>

      <div class="field">
        <label for="slug">Slug <span class="hint">kosongkan untuk otomatis dari judul</span></label>
        <div class="slug-input">
          <span class="slug-input__prefix">index.php?post=</span>
          <input id="slug" type="text" name="slug" value="<?= e($post['slug']) ?>" maxlength="220" placeholder="judul-tulisan">
        </div>
      </div>

      <div class="field">
        <label for="excerpt">Ringkasan <span class="hint">opsional, maksimal 300 karakter</span></label>
        <textarea id="excerpt" name="excerpt" rows="2" maxlength="300" placeholder="Satu atau dua kalimat yang membuat pembaca ingin masuk."><?= e($post['excerpt']) ?></textarea>
      </div>

      <div class="field">
        <label for="content">Isi tulisan</label>
        <textarea id="content" name="content" rows="16" required placeholder="Tulis di sini. Teks biasa; baris baru dipertahankan."><?= e($post['content']) ?></textarea>
      </div>

      <div class="form__foot">
        <div class="field field--inline">
          <label for="status">Status</label>
          <select id="status" name="status">
            <option value="draft" <?= $post['status'] === 'draft' ? 'selected' : '' ?>>Draf</option>
            <option value="published" <?= $post['status'] === 'published' ? 'selected' : '' ?>>Terbit</option>
          </select>
        </div>
        <div class="form__actions">
          <a class="btn btn--ghost" href="index.php?admin=posts">Batal</a>
          <button class="btn btn--primary" type="submit">Simpan</button>
        </div>
      </div>
    </form>
    <?php
    view_footer();
}

function admin_post_save(mysqli $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        redirect('index.php?admin=posts');
    }
    csrf_verify();

    $id = (int) ($_POST['id'] ?? 0);
    $title = trim((string) ($_POST['title'] ?? ''));
    $slugInput = trim((string) ($_POST['slug'] ?? ''));
    $excerpt = trim((string) ($_POST['excerpt'] ?? ''));
    $content = trim((string) ($_POST['content'] ?? ''));
    $status = (string) ($_POST['status'] ?? 'draft');

    if (!in_array($status, ['draft', 'published'], true)) {
        $status = 'draft';
    }

    if ($title === '' || $content === '') {
        flash('error', 'Judul dan isi tulisan wajib diisi.');
        redirect($id ? 'index.php?admin=post-form&id=' . $id : 'index.php?admin=post-form');
    }

    $existing = null;
    if ($id > 0) {
        $stmt = $db->prepare('SELECT id, published_at FROM posts WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$existing) {
            flash('error', 'Tulisan tidak ditemukan.');
            redirect('index.php?admin=posts');
        }
    }

    $slug = unique_slug($db, slugify($slugInput !== '' ? $slugInput : $title), $id ?: null);
    if ($excerpt === '') {
        $excerpt = excerpt_from($content);
    }
    $excerpt = mb_substr($excerpt, 0, 300, 'UTF-8');

    $publishedAt = null;
    if ($status === 'published') {
        $publishedAt = $existing['published_at'] ?? null;
        $publishedAt ??= date('Y-m-d H:i:s');
    }

    $userId = (int) current_user()['id'];

    if ($id > 0) {
        $stmt = $db->prepare(
            'UPDATE posts
             SET title = ?, slug = ?, excerpt = ?, content = ?, status = ?, published_at = ?
             WHERE id = ?'
        );
        $stmt->bind_param('ssssssi', $title, $slug, $excerpt, $content, $status, $publishedAt, $id);
        $stmt->execute();
        $stmt->close();
        flash('success', 'Tulisan diperbarui.');
    } else {
        $stmt = $db->prepare(
            'INSERT INTO posts (user_id, title, slug, excerpt, content, status, published_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('issssss', $userId, $title, $slug, $excerpt, $content, $status, $publishedAt);
        $stmt->execute();
        $stmt->close();
        flash('success', 'Tulisan disimpan.');
    }

    redirect('index.php?admin=posts');
}

function admin_post_delete(mysqli $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        redirect('index.php?admin=posts');
    }
    csrf_verify();

    $id = (int) ($_POST['id'] ?? 0);
    if ($id > 0) {
        $stmt = $db->prepare('DELETE FROM posts WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        flash('success', 'Tulisan dihapus.');
    }

    redirect('index.php?admin=posts');
}

/* --------------------------------------------------------------- Utility */

function excerpt_from(string $content, int $length = 160): string
{
    $plain = trim(preg_replace('/\s+/u', ' ', $content) ?? '');
    if (mb_strlen($plain, 'UTF-8') <= $length) {
        return $plain;
    }
    return mb_substr($plain, 0, $length, 'UTF-8') . '…';
}

function reading_time(string $content): int
{
    $words = str_word_count(strip_tags($content));
    return max(1, (int) ceil($words / 200));
}
