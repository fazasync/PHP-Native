<?php
declare(strict_types=1);

/** Escape output HTML. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** @return array<int, array{type:string,message:string}> */
function take_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = $_POST['_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Sesi kedaluwarsa atau token CSRF tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

/** Slug URL: huruf kecil, angka, tanda hubung. */
function slugify(string $text): string
{
    $text = trim(mb_strtolower($text, 'UTF-8'));
    $text = preg_replace('/[^\p{L}\p{N}]+/u', '-', $text) ?? '';
    return trim($text, '-') ?: 'tanpa-judul';
}

/** Pastikan slug unik; tambahkan -2, -3, ... bila bentrok. */
function unique_slug(mysqli $db, string $slug, ?int $ignoreId = null): string
{
    $base = $slug;
    $n = 1;

    while (true) {
        $candidate = $n === 1 ? $base : $base . '-' . $n;
        $sql = 'SELECT id FROM posts WHERE slug = ?' . ($ignoreId ? ' AND id <> ?' : '') . ' LIMIT 1';
        $stmt = $db->prepare($sql);
        if ($ignoreId) {
            $stmt->bind_param('si', $candidate, $ignoreId);
        } else {
            $stmt->bind_param('s', $candidate);
        }
        $stmt->execute();
        $exists = (bool) $stmt->get_result()->fetch_row();
        $stmt->close();

        if (!$exists) {
            return $candidate;
        }
        $n++;
    }
}

function format_date(?string $datetime): string
{
    if (!$datetime) {
        return '—';
    }
    $months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $ts = strtotime($datetime);
    return date('j', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
}

/** @param array{title:string,active?:string} $opts */
function view_header(array $opts): void
{
    $title = $opts['title'];
    $active = $opts['active'] ?? '';
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> — Rembulan</title>
  <meta name="description" content="Rembulan — majalah digital tentang gagasan, budaya, dan cara membaca dunia.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,700;0,900;1,500&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <header class="masthead">
    <div class="wrap masthead__inner">
      <a class="brand" href="index.php">
        <span class="brand__name">Rembulan</span>
        <span class="brand__tag">Majalah Gagasan &amp; Budaya</span>
      </a>
      <nav class="nav" aria-label="Navigasi utama">
        <a class="<?= $active === 'home' ? 'is-active' : '' ?>" href="index.php">Terbitan</a>
        <a class="<?= $active === 'admin' ? 'is-active' : '' ?>" href="index.php?admin=dashboard">Redaksi</a>
      </nav>
    </div>
  </header>
  <?= render_flashes() ?>
  <main class="wrap">
<?php
}

function view_footer(): void
{
    ?>
  </main>
  <footer class="site-footer">
    <div class="wrap site-footer__inner">
      <p class="site-footer__brand">Rembulan</p>
      <p class="site-footer__copy">&copy; 2026 Muhammad Faza Husnan - <a href="https://github.com/fazasync">https://github.com/fazasync</a></p>
    </div>
  </footer>
  <script src="assets/js/app.js" defer></script>
</body>
</html>
<?php
}

/** @param array<int, array{type:string,message:string}> $flashes */
function render_flashes(?array $flashes = null): string
{
    $flashes ??= take_flashes();
    if (!$flashes) {
        return '';
    }
    $html = '<div class="wrap flash-stack">';
    foreach ($flashes as $f) {
        $html .= '<p class="flash flash--' . e($f['type']) . '" role="status">' . e($f['message']) . '</p>';
    }
    return $html . '</div>';
}
