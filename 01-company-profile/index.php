<?php

declare(strict_types=1);

require __DIR__ . '/src/helpers.php';
require __DIR__ . '/src/auth.php';

/* ---------------------------------------------------------------
 * Routing sederhana: index.php?page=...
 * ------------------------------------------------------------- */
$allowedPages = ['home', 'layanan', 'portfolio', 'kontak', 'admin', 'login'];
$page = $_GET['page'] ?? 'home';
if (!is_string($page) || !in_array($page, $allowedPages, true)) {
    $page = 'home';
}

function url(string $page = 'home'): string
{
    return 'index.php?page=' . $page;
}

/* ---------------------------------------------------------------
 * Handler POST
 * ------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    /* --- Form kontak publik --- */
    if ($action === 'contact') {
        csrf_verify();

        $name    = trim((string) ($_POST['name'] ?? ''));
        $email   = trim((string) ($_POST['email'] ?? ''));
        $phone   = trim((string) ($_POST['phone'] ?? ''));
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));
        $len     = static fn (string $s): int => function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);

        $errors = [];
        if ($len($name) < 2) {
            $errors['name'] = 'Nama minimal 2 karakter.';
        } elseif ($len($name) > 100) {
            $errors['name'] = 'Nama maksimal 100 karakter.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Format email tidak valid.';
        } elseif ($len($email) > 150) {
            $errors['email'] = 'Email maksimal 150 karakter.';
        }
        if ($phone !== '' && $len($phone) > 30) {
            $errors['phone'] = 'Nomor telepon maksimal 30 karakter.';
        }
        if ($len($subject) < 3) {
            $errors['subject'] = 'Subjek minimal 3 karakter.';
        } elseif ($len($subject) > 150) {
            $errors['subject'] = 'Subjek maksimal 150 karakter.';
        }
        if ($len($message) < 10) {
            $errors['message'] = 'Pesan minimal 10 karakter.';
        } elseif ($len($message) > 2000) {
            $errors['message'] = 'Pesan maksimal 2000 karakter.';
        }

        if ($errors) {
            flash_set('errors', $errors);
            $_SESSION['old'] = compact('name', 'email', 'phone', 'subject', 'message');
            redirect(url('kontak'));
        }

        $stmt = db()->prepare(
            "INSERT INTO contacts (name, email, phone, subject, message, status)
             VALUES (?, ?, ?, ?, ?, 'new')"
        );
        $stmt->bind_param('sssss', $name, $email, $phone, $subject, $message);
        $stmt->execute();
        $stmt->close();

        flash_set('success', 'Terima kasih, ' . $name . '. Pesan Anda sudah masuk. Kami membalas dalam 1–2 hari kerja.');
        redirect(url('kontak'));
    }

    /* --- Login admin --- */
    if ($action === 'login') {
        csrf_verify();
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (auth_attempt($username, $password)) {
            flash_set('success', 'Selamat datang kembali, ' . ADMIN_USERNAME . '.');
            redirect(url('admin'));
        }
        flash_set('error', 'Username atau password salah.');
        $_SESSION['old'] = ['username' => $username];
        redirect(url('login'));
    }

    /* --- Logout admin --- */
    if ($action === 'logout') {
        csrf_verify();
        auth_logout();
        flash_set('success', 'Anda sudah keluar dari inbox.');
        redirect(url('home'));
    }

    /* --- Tandai pesan sudah dibaca --- */
    if ($action === 'mark_read') {
        require_admin();
        csrf_verify();
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($id) {
            $stmt = db()->prepare("UPDATE contacts SET status = 'read' WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();
            flash_set('success', 'Pesan #' . $id . ' ditandai sudah dibaca.');
        }
        redirect(url('admin'));
    }

    flash_set('error', 'Aksi tidak dikenali.');
    redirect(url('home'));
}

/* ---------------------------------------------------------------
 * Proteksi halaman admin
 * ------------------------------------------------------------- */
if ($page === 'admin') {
    require_admin();
}
if ($page === 'login' && auth_check()) {
    redirect(url('admin'));
}

/* ---------------------------------------------------------------
 * Judul halaman
 * ------------------------------------------------------------- */
$titles = [
    'home'      => 'Arunara Studio — Arsitektur & Desain Interior',
    'layanan'   => 'Layanan — Arunara Studio',
    'portfolio' => 'Portofolio — Arunara Studio',
    'kontak'    => 'Kontak — Arunara Studio',
    'admin'     => 'Inbox — Arunara Studio',
    'login'     => 'Masuk Admin — Arunara Studio',
];
$pageTitle = $titles[$page];

function nav_class(string $current, string $target): string
{
    return $current === $target ? 'nav-link is-active' : 'nav-link';
}

/** Data portofolio statis. */
$projects = [
    ['slug' => 'rumah-teduh', 'name' => 'Rumah Teduh', 'category' => 'Hunian', 'location' => 'Bandung', 'year' => '2025', 'desc' => 'Rumah 240 m² dengan halaman dalam dan material kayu lokal.'],
    ['slug' => 'studio-kedai', 'name' => 'Kedai Sekali', 'category' => 'Komersial', 'location' => 'Jakarta', 'year' => '2024', 'desc' => 'Kafe 90 m² dengan dapur terbuka dan sirkulasi alami.'],
    ['slug' => 'kantor-arun', 'name' => 'Kantor Arun', 'category' => 'Kantor', 'location' => 'Surabaya', 'year' => '2024', 'desc' => 'Ruang kerja 600 m² untuk 45 orang dengan zona tenang.'],
    ['slug' => 'galeri-tanah', 'name' => 'Galeri Tanah', 'category' => 'Publik', 'location' => 'Yogyakarta', 'year' => '2023', 'desc' => 'Galeri seni 320 m² dengan pencahayaan tidak langsung.'],
    ['slug' => 'rumah-panjang', 'name' => 'Rumah Panjang', 'category' => 'Hunian', 'location' => 'Semarang', 'year' => '2023', 'desc' => 'Rumah 180 m² yang memanjang mengikuti kontur lahan.'],
    ['slug' => 'perpustakaan-kecil', 'name' => 'Perpustakaan Kecil', 'category' => 'Publik', 'location' => 'Malang', 'year' => '2022', 'desc' => 'Ruang baca 150 m² dengan rak setinggi dinding.'],
];

$services = [
    ['title' => 'Arsitektur Hunian', 'desc' => 'Desain rumah dari konsep sampai gambar kerja. Kami mulai dari cara Anda tinggal, bukan dari gaya bangunan.', 'meta' => 'Konsep · Gambar kerja · Pengawasan'],
    ['title' => 'Desain Interior', 'desc' => 'Tata ruang, material, pencahayaan, dan furnitur custom yang menyatu dengan arsitektur.', 'meta' => 'Layout · Material board · Furnitur'],
    ['title' => 'Renovasi & Adaptasi', 'desc' => 'Membaca ulang bangunan lama: apa yang dipertahankan, apa yang dibongkar, dan mengapa.', 'meta' => 'Survei · Feasibility · Pelaksanaan'],
    ['title' => 'Studi & Masterplan', 'desc' => 'Kajian lahan dan program ruang untuk proyek komersial, kampus, dan ruang publik.', 'meta' => 'Analisis tapak · Program ruang · Tahapan'],
];

$unread = 0;
$messages = [];
if ($page === 'admin') {
    $unread = (int) db()->query("SELECT COUNT(*) FROM contacts WHERE status = 'new'")->fetch_row()[0];
    $messages = db()->query("SELECT id, name, email, phone, subject, message, status, created_at FROM contacts ORDER BY created_at DESC, id DESC")->fetch_all(MYSQLI_ASSOC);
}

$formErrors = flash_get('errors', []);
$flashSuccess = flash_get('success');
$flashError = flash_get('error');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="Arunara Studio — studio arsitektur dan desain interior di Jakarta. Ruang yang tenang, dirancang dengan maksud.">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<a class="skip-link" href="#main">Lompat ke konten</a>

<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('home')) ?>" aria-label="Arunara Studio, ke beranda">
            <span class="brand-mark">Arunara</span><span class="brand-dot">®</span>
        </a>

        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav" data-nav-toggle>
            <span class="nav-toggle-bar"></span>
            <span class="sr-only">Buka menu</span>
        </button>

        <nav class="site-nav" id="site-nav" aria-label="Navigasi utama" data-nav>
            <a class="<?= nav_class($page, 'home') ?>" href="<?= e(url('home')) ?>" <?= $page === 'home' ? 'aria-current="page"' : '' ?>>Beranda</a>
            <a class="<?= nav_class($page, 'layanan') ?>" href="<?= e(url('layanan')) ?>" <?= $page === 'layanan' ? 'aria-current="page"' : '' ?>>Layanan</a>
            <a class="<?= nav_class($page, 'portfolio') ?>" href="<?= e(url('portfolio')) ?>" <?= $page === 'portfolio' ? 'aria-current="page"' : '' ?>>Portofolio</a>
            <a class="<?= nav_class($page, 'kontak') ?>" href="<?= e(url('kontak')) ?>" <?= $page === 'kontak' ? 'aria-current="page"' : '' ?>>Kontak</a>
            <?php if (auth_check()): ?>
                <a class="<?= nav_class($page, 'admin') ?>" href="<?= e(url('admin')) ?>" <?= $page === 'admin' ? 'aria-current="page"' : '' ?>>Inbox</a>
            <?php else: ?>
                <a class="nav-link nav-link--muted" href="<?= e(url('login')) ?>">Admin</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<?php if ($flashSuccess || $flashError): ?>
    <div class="container flash-wrap">
        <?php if ($flashSuccess): ?>
            <div class="alert alert--success" role="status" data-flash><?= e($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError): ?>
            <div class="alert alert--error" role="alert" data-flash><?= e($flashError) ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<main id="main">
<?php /* =========================================================
 * BERANDA
 * ======================================================= */ ?>
<?php if ($page === 'home'): ?>
    <section class="hero">
        <div class="container hero-grid">
            <div class="hero-copy">
                <p class="eyebrow">Studio Arsitektur &amp; Interior · Jakarta</p>
                <h1 class="display">Ruang yang tenang, dirancang dengan maksud.</h1>
                <p class="lede">Kami merancang rumah, tempat kerja, dan ruang publik yang terasa tepat sejak pintu pertama dibuka. Bukan lebih ramai — lebih jelas.</p>
                <div class="hero-actions">
                    <a class="btn" href="<?= e(url('kontak')) ?>">Mulai percakapan</a>
                    <a class="btn btn--ghost" href="<?= e(url('portfolio')) ?>">Lihat portofolio</a>
                </div>
                <dl class="hero-meta">
                    <div><dt>Berdiri</dt><dd>2016</dd></div>
                    <div><dt>Proyek</dt><dd>48 selesai</dd></div>
                    <div><dt>Berbasis</dt><dd>Jakarta</dd></div>
                </dl>
            </div>

            <figure class="hero-figure" aria-hidden="true">
                <div class="hero-art">
                    <span class="hero-art-index">A—01</span>
                </div>
                <figcaption>
                    <span>Rumah Teduh, Bandung</span>
                    <span>2025</span>
                </figcaption>
            </figure>
        </div>
    </section>

    <section class="section">
        <div class="container">
            <div class="section-head">
                <p class="eyebrow">Karya terpilih</p>
                <div class="section-head-row">
                    <h2 class="h2">Beberapa ruang yang kami tinggali lebih dulu.</h2>
                    <a class="text-link" href="<?= e(url('portfolio')) ?>">Semua proyek <span aria-hidden="true">→</span></a>
                </div>
            </div>

            <div class="work-grid">
                <?php foreach (array_slice($projects, 0, 3) as $p): ?>
                    <article class="work-card">
                        <div class="thumb thumb--<?= e($p['slug']) ?>" role="img" aria-label="Ilustrasi proyek <?= e($p['name']) ?>"></div>
                        <div class="work-card-body">
                            <p class="work-meta"><?= e($p['category']) ?> · <?= e($p['location']) ?> · <?= e($p['year']) ?></p>
                            <h3 class="work-title"><?= e($p['name']) ?></h3>
                            <p class="work-desc"><?= e($p['desc']) ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="section section--bordered">
        <div class="container split">
            <div class="split-aside">
                <p class="eyebrow">Cara kami bekerja</p>
                <h2 class="h2">Dengar dulu. Baru gambar.</h2>
            </div>
            <div class="split-body">
                <p class="body-lg">Setiap proyek dimulai dengan percakapan panjang: bagaimana Anda memakai pagi, di mana Anda meletakkan buku, kapan ruang terasa penuh. Dari situ kami menyusun keputusan — bukan sebaliknya.</p>
                <p>Kami bekerja dalam tim kecil dan sengaja membatasi jumlah proyek. Satu proyek, satu arsitek penanggung jawab, dari sketsa sampai serah terima.</p>
                <ol class="process-list">
                    <li><span class="step-no">01</span><div><strong>Percakapan</strong><p>Kebutuhan, kebiasaan, anggaran, dan batas lahan.</p></div></li>
                    <li><span class="step-no">02</span><div><strong>Konsep</strong><p>Sketsa massa, tata ruang, dan arah material.</p></div></li>
                    <li><span class="step-no">03</span><div><strong>Detail</strong><p>Gambar kerja, spesifikasi, dan koordinasi pelaksana.</p></div></li>
                    <li><span class="step-no">04</span><div><strong>Pengawasan</strong><p>Kunjungan berkala sampai bangunan selesai.</p></div></li>
                </ol>
            </div>
        </div>
    </section>

    <section class="quote-section">
        <div class="container">
            <blockquote class="quote">
                <p>“Mereka tidak menambahkan hal-hal yang tidak kami minta. Rumah ini terasa seperti kami — hanya lebih teratur.”</p>
                <footer>— Klien Rumah Teduh, Bandung</footer>
            </blockquote>
        </div>
    </section>

    <section class="cta-band">
        <div class="container cta-inner">
            <div>
                <p class="eyebrow eyebrow--light">Proyek berikutnya</p>
                <h2 class="h2">Punya lahan, ruang, atau rencana yang belum berbentuk?</h2>
            </div>
            <a class="btn btn--light" href="<?= e(url('kontak')) ?>">Kirim brief singkat</a>
        </div>
    </section>

<?php /* =========================================================
 * LAYANAN
 * ======================================================= */ ?>
<?php elseif ($page === 'layanan'): ?>
    <section class="page-head">
        <div class="container">
            <p class="eyebrow">Layanan</p>
            <h1 class="display display--sm">Empat cara kami membantu, dari sketsa sampai kunci.</h1>
            <p class="lede">Lingkup kerja disesuaikan dengan kebutuhan. Anda bisa memulai dari kajian kecil, lalu berlanjut ke desain penuh bila arahnya sudah jelas.</p>
        </div>
    </section>

    <section class="section">
        <div class="container">
            <div class="service-list">
                <?php foreach ($services as $i => $s): ?>
                    <article class="service-row">
                        <span class="service-no"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
                        <div class="service-main">
                            <h2 class="h3"><?= e($s['title']) ?></h2>
                            <p><?= e($s['desc']) ?></p>
                        </div>
                        <p class="service-meta"><?= e($s['meta']) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="section section--bordered">
        <div class="container split">
            <div class="split-aside">
                <p class="eyebrow">Tahapan</p>
                <h2 class="h2">Satu alur, tanpa kejutan.</h2>
            </div>
            <div class="split-body">
                <ol class="timeline">
                    <li><span class="timeline-week">Minggu 1–2</span><div><strong>Kajian awal</strong><p>Pertemuan, survei tapak, dan ringkasan kebutuhan.</p></div></li>
                    <li><span class="timeline-week">Minggu 3–6</span><div><strong>Konsep desain</strong><p>Denah alternatif, tampak, dan studi material.</p></div></li>
                    <li><span class="timeline-week">Minggu 7–12</span><div><strong>Pengembangan</strong><p>Gambar kerja, RAB indikatif, dan tender pelaksana.</p></div></li>
                    <li><span class="timeline-week">Pelaksanaan</span><div><strong>Pengawasan berkala</strong><p>Kontrol mutu, jadwal, dan penyelesaian detail.</p></div></li>
                </ol>
                <p class="note">Durasi aktual bergantung skala proyek dan kecepatan persetujuan.</p>
            </div>
        </div>
    </section>

    <section class="cta-band">
        <div class="container cta-inner">
            <div>
                <p class="eyebrow eyebrow--light">Mulai dari mana?</p>
                <h2 class="h2">Ceritakan rencana Anda. Kami bantu petakan langkahnya.</h2>
            </div>
            <a class="btn btn--light" href="<?= e(url('kontak')) ?>">Hubungi studio</a>
        </div>
    </section>

<?php /* =========================================================
 * PORTFOLIO
 * ======================================================= */ ?>
<?php elseif ($page === 'portfolio'): ?>
    <section class="page-head">
        <div class="container">
            <p class="eyebrow">Portofolio · 2019—2025</p>
            <h1 class="display display--sm">Enam proyek, satu sikap yang sama.</h1>
            <p class="lede">Hunian, komersial, dan ruang publik. Setiap proyek dikerjakan dengan tim kecil dan perhatian penuh pada detail yang terasa, bukan yang dipamerkan.</p>
        </div>
    </section>

    <section class="section section--tight">
        <div class="container">
            <div class="project-grid">
                <?php foreach ($projects as $p): ?>
                    <article class="project-card">
                        <div class="thumb thumb--<?= e($p['slug']) ?>" role="img" aria-label="Ilustrasi proyek <?= e($p['name']) ?>"></div>
                        <div class="project-body">
                            <div class="project-topline">
                                <span><?= e($p['category']) ?></span>
                                <span><?= e($p['year']) ?></span>
                            </div>
                            <h2 class="h3"><?= e($p['name']) ?></h2>
                            <p><?= e($p['desc']) ?></p>
                            <p class="project-location"><?= e($p['location']) ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="cta-band">
        <div class="container cta-inner">
            <div>
                <p class="eyebrow eyebrow--light">Arsip lengkap</p>
                <h2 class="h2">Ingin melihat studi kasus yang lebih rinci?</h2>
            </div>
            <a class="btn btn--light" href="<?= e(url('kontak')) ?>">Minta arsip proyek</a>
        </div>
    </section>

<?php /* =========================================================
 * KONTAK
 * ======================================================= */ ?>
<?php elseif ($page === 'kontak'): ?>
    <section class="page-head page-head--compact">
        <div class="container">
            <p class="eyebrow">Kontak</p>
            <h1 class="display display--sm">Mari mulai dengan percakapan singkat.</h1>
            <p class="lede">Isi formulir di bawah atau kirim email langsung. Kami membalas dalam 1–2 hari kerja.</p>
        </div>
    </section>

    <section class="section section--tight">
        <div class="container contact-grid">
            <aside class="contact-info">
                <div class="info-block">
                    <p class="info-label">Studio</p>
                    <p>Jl. Cikini Raya No. 24<br>Menteng, Jakarta Pusat 10330</p>
                    <p class="note">Kunjungan dengan perjanjian.</p>
                </div>
                <div class="info-block">
                    <p class="info-label">Email</p>
                    <p><a class="text-link" href="mailto:studio@arunara.id">studio@arunara.id</a></p>
                </div>
                <div class="info-block">
                    <p class="info-label">Telepon</p>
                    <p><a class="text-link" href="tel:+622131234567">+62 21 3123 4567</a></p>
                </div>
                <div class="info-block">
                    <p class="info-label">Jam kerja</p>
                    <p>Senin–Jumat, 09.00–17.00 WIB</p>
                </div>
            </aside>

            <div class="form-card">
                <h2 class="h3">Kirim brief</h2>
                <p class="note">Kolom bertanda <span aria-hidden="true">*</span> wajib diisi.</p>

                <form method="post" action="<?= e(url('kontak')) ?>" novalidate>
                    <input type="hidden" name="action" value="contact">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div class="form-row">
                        <div class="field">
                            <label for="name">Nama <span aria-hidden="true">*</span></label>
                            <input type="text" id="name" name="name" value="<?= e(old('name')) ?>" maxlength="100" autocomplete="name" required aria-describedby="<?= isset($formErrors['name']) ? 'err-name' : '' ?>">
                            <?php if (isset($formErrors['name'])): ?><p class="field-error" id="err-name"><?= e($formErrors['name']) ?></p><?php endif; ?>
                        </div>
                        <div class="field">
                            <label for="email">Email <span aria-hidden="true">*</span></label>
                            <input type="email" id="email" name="email" value="<?= e(old('email')) ?>" maxlength="150" autocomplete="email" required aria-describedby="<?= isset($formErrors['email']) ? 'err-email' : '' ?>">
                            <?php if (isset($formErrors['email'])): ?><p class="field-error" id="err-email"><?= e($formErrors['email']) ?></p><?php endif; ?>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="field">
                            <label for="phone">Telepon <span class="label-opt">(opsional)</span></label>
                            <input type="tel" id="phone" name="phone" value="<?= e(old('phone')) ?>" maxlength="30" autocomplete="tel" aria-describedby="<?= isset($formErrors['phone']) ? 'err-phone' : '' ?>">
                            <?php if (isset($formErrors['phone'])): ?><p class="field-error" id="err-phone"><?= e($formErrors['phone']) ?></p><?php endif; ?>
                        </div>
                        <div class="field">
                            <label for="subject">Subjek <span aria-hidden="true">*</span></label>
                            <input type="text" id="subject" name="subject" value="<?= e(old('subject')) ?>" maxlength="150" required aria-describedby="<?= isset($formErrors['subject']) ? 'err-subject' : '' ?>">
                            <?php if (isset($formErrors['subject'])): ?><p class="field-error" id="err-subject"><?= e($formErrors['subject']) ?></p><?php endif; ?>
                        </div>
                    </div>

                    <div class="field">
                        <label for="message">Pesan <span aria-hidden="true">*</span></label>
                        <textarea id="message" name="message" rows="6" maxlength="2000" required aria-describedby="msg-hint<?= isset($formErrors['message']) ? ' err-message' : '' ?>"><?= e(old('message')) ?></textarea>
                        <p class="field-hint" id="msg-hint">Ceritakan lokasi, luas, dan tahap rencana Anda (maks. 2000 karakter).</p>
                        <?php if (isset($formErrors['message'])): ?><p class="field-error" id="err-message"><?= e($formErrors['message']) ?></p><?php endif; ?>
                    </div>

                    <button class="btn btn--block" type="submit">Kirim pesan</button>
                    <p class="note form-note">Data hanya dipakai untuk membalas pesan Anda.</p>
                </form>
            </div>
        </div>
    </section>
    <?php unset($_SESSION['old']); ?>

<?php /* =========================================================
 * LOGIN ADMIN
 * ======================================================= */ ?>
<?php elseif ($page === 'login'): ?>
    <section class="section auth-section">
        <div class="container auth-wrap">
            <div class="auth-card">
                <p class="eyebrow">Area admin</p>
                <h1 class="h2">Masuk ke inbox</h1>
                <p class="note">Halaman ini hanya untuk pengelola pesan masuk dari formulir kontak.</p>

                <form method="post" action="<?= e(url('login')) ?>" novalidate>
                    <input type="hidden" name="action" value="login">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div class="field">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" value="<?= e(old('username', 'admin')) ?>" autocomplete="username" required>
                    </div>
                    <div class="field">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" autocomplete="current-password" required>
                    </div>

                    <button class="btn btn--block" type="submit">Masuk</button>
                </form>

                <p class="demo-hint">Akun demo: <code>admin</code> / <code>admin123</code></p>
            </div>
        </div>
    </section>
    <?php unset($_SESSION['old']); ?>

<?php /* =========================================================
 * ADMIN INBOX
 * ======================================================= */ ?>
<?php elseif ($page === 'admin'): ?>
    <section class="section section--tight">
        <div class="container">
            <div class="admin-head">
                <div>
                    <p class="eyebrow">Inbox</p>
                    <h1 class="h2">Pesan masuk</h1>
                    <p class="note">
                        <?= count($messages) ?> pesan · <?= $unread ?> belum dibaca · Masuk sebagai <strong><?= e((string) auth_user()['username']) ?></strong>
                    </p>
                </div>
                <form method="post" action="<?= e(url('admin')) ?>">
                    <input type="hidden" name="action" value="logout">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button class="btn btn--ghost btn--sm" type="submit">Keluar</button>
                </form>
            </div>

            <?php if (!$messages): ?>
                <div class="empty-state">
                    <p class="empty-mark">—</p>
                    <h2 class="h3">Belum ada pesan</h2>
                    <p>Pesan dari formulir kontak akan muncul di sini.</p>
                </div>
            <?php else: ?>
                <div class="inbox">
                    <?php foreach ($messages as $m): ?>
                        <details class="msg <?= $m['status'] === 'new' ? 'msg--new' : '' ?>" <?= $m['status'] === 'new' ? 'open' : '' ?>>
                            <summary class="msg-summary">
                                <span class="msg-status <?= $m['status'] === 'new' ? 'is-new' : '' ?>">
                                    <?= $m['status'] === 'new' ? 'Baru' : 'Dibaca' ?>
                                </span>
                                <span class="msg-main">
                                    <span class="msg-subject"><?= e($m['subject']) ?></span>
                                    <span class="msg-from"><?= e($m['name']) ?> · <?= e($m['email']) ?></span>
                                </span>
                                <span class="msg-date"><?= e(date('d M Y, H:i', strtotime($m['created_at']))) ?></span>
                            </summary>
                            <div class="msg-body">
                                <p class="msg-meta">
                                    <span>#<?= (int) $m['id'] ?></span>
                                    <?php if ($m['phone'] !== ''): ?><span><?= e($m['phone']) ?></span><?php endif; ?>
                                    <span><?= e($m['email']) ?></span>
                                </p>
                                <p class="msg-text"><?= nl2br(e($m['message'])) ?></p>
                                <div class="msg-actions">
                                    <a class="text-link" href="mailto:<?= e($m['email']) ?>?subject=Re: <?= e(rawurlencode($m['subject'])) ?>">Balas via email</a>
                                    <?php if ($m['status'] === 'new'): ?>
                                        <form method="post" action="<?= e(url('admin')) ?>">
                                            <input type="hidden" name="action" value="mark_read">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                            <button class="btn btn--ghost btn--sm" type="submit">Tandai dibaca</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>
</main>

<footer class="site-footer">
    <div class="container footer-grid">
        <div class="footer-brand">
            <p class="brand brand--footer">Arunara<span class="brand-dot">®</span></p>
            <p class="footer-desc">Studio arsitektur &amp; desain interior. Jakarta, Indonesia.</p>
        </div>
        <nav class="footer-nav" aria-label="Navigasi footer">
            <p class="footer-label">Halaman</p>
            <a href="<?= e(url('home')) ?>">Beranda</a>
            <a href="<?= e(url('layanan')) ?>">Layanan</a>
            <a href="<?= e(url('portfolio')) ?>">Portofolio</a>
            <a href="<?= e(url('kontak')) ?>">Kontak</a>
        </nav>
        <div class="footer-contact">
            <p class="footer-label">Kontak</p>
            <a href="mailto:studio@arunara.id">studio@arunara.id</a>
            <a href="tel:+622131234567">+62 21 3123 4567</a>
            <p>Jl. Cikini Raya No. 24, Jakarta Pusat</p>
        </div>
    </div>
    <div class="container footer-bottom">
        <p>© 2026 Muhammad Faza Husnan</p>
        <p><a href="https://github.com/fazasync" target="_blank" rel="noopener noreferrer">github.com/fazasync</a></p>
    </div>
</footer>

<script src="assets/js/app.js" defer></script>
</body>
</html>
