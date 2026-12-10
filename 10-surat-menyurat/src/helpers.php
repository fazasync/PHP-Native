<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('UPLOAD_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'uploads');
const UPLOAD_MAX_BYTES = 2 * 1024 * 1024;
const UPLOAD_ALLOWED = [
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
];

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

/** @param array<int, array{type:string,message:string}>|null $flashes */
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

/** Tanggal valid berformat Y-m-d. */
function is_date(string $value): bool
{
    $dt = DateTime::createFromFormat('!Y-m-d', $value);
    return $dt !== false && $dt->format('Y-m-d') === $value;
}

function format_date(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $ts = strtotime($date);
    if ($ts === false) {
        return '—';
    }
    return date('j', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
}

function format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
    }
    return number_format($bytes / 1024, 0, ',', '.') . ' KB';
}

/**
 * Kumpulkan dan validasi berkas dari $_FILES (single maupun multiple).
 *
 * @return array<int, array{tmp:string,original:string,ext:string,mime:string,size:int}>
 * @throws RuntimeException pesan siap tampil bila ada berkas tidak valid
 */
function collect_uploads(string $field): array
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return [];
    }

    $raw = $_FILES[$field];
    $files = [];
    if (is_array($raw['name'])) {
        foreach (array_keys($raw['name']) as $i) {
            $files[] = [
                'name'     => $raw['name'][$i],
                'type'     => $raw['type'][$i],
                'tmp_name' => $raw['tmp_name'][$i],
                'error'    => $raw['error'][$i],
                'size'     => $raw['size'][$i],
            ];
        }
    } else {
        $files[] = $raw;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $result = [];

    foreach ($files as $file) {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Berkas gagal diunggah. Kode kesalahan: ' . $error . '.');
        }

        $name = basename((string) $file['name']);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(UPLOAD_ALLOWED[$ext])) {
            throw new RuntimeException('Lampiran "' . $name . '" ditolak. Hanya PDF, JPG, atau PNG yang diperbolehkan.');
        }

        $size = (int) $file['size'];
        if ($size <= 0 || $size > UPLOAD_MAX_BYTES) {
            throw new RuntimeException('Lampiran "' . $name . '" melebihi batas 2 MB.');
        }

        $tmp = (string) $file['tmp_name'];
        if (!is_uploaded_file($tmp)) {
            throw new RuntimeException('Berkas "' . $name . '" tidak valid.');
        }

        $mime = (string) $finfo->file($tmp);
        if ($mime !== UPLOAD_ALLOWED[$ext]) {
            throw new RuntimeException('Isi berkas "' . $name . '" tidak cocok dengan ekstensinya.');
        }
        if (in_array($ext, ['jpg', 'jpeg', 'png'], true) && @getimagesize($tmp) === false) {
            throw new RuntimeException('Gambar "' . $name . '" rusak atau tidak dapat dibaca.');
        }

        $result[] = [
            'tmp'      => $tmp,
            'original' => mb_substr($name, 0, 255),
            'ext'      => $ext,
            'mime'     => $mime,
            'size'     => $size,
        ];
    }

    return $result;
}

/** Pindahkan berkas tervalidasi ke uploads/ dengan nama acak. */
function store_upload(array $file): array
{
    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0775, true) && !is_dir(UPLOAD_DIR)) {
        throw new RuntimeException('Folder uploads tidak tersedia.');
    }

    $stored = bin2hex(random_bytes(16)) . '.' . $file['ext'];
    $dest = UPLOAD_DIR . DIRECTORY_SEPARATOR . $stored;

    if (!move_uploaded_file($file['tmp'], $dest)) {
        throw new RuntimeException('Gagal menyimpan lampiran "' . $file['original'] . '".');
    }

    return [
        'original' => $file['original'],
        'stored'   => $stored,
        'mime'     => $file['mime'],
        'size'     => $file['size'],
    ];
}

function delete_upload_file(string $stored): void
{
    $stored = basename($stored);
    if ($stored === '' || $stored === '.' || $stored === '..') {
        return;
    }
    $path = UPLOAD_DIR . DIRECTORY_SEPARATOR . $stored;
    if (is_file($path)) {
        @unlink($path);
    }
}

/** @param array{title:string,active?:string} $opts */
function view_header(array $opts): void
{
    $title = $opts['title'];
    $active = $opts['active'] ?? '';
    $user = function_exists('current_user') ? current_user() : null;
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> — Arsip Surat</title>
  <meta name="description" content="Arsip surat masuk dan keluar yang tertata, aman, dan mudah ditelusuri.">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <header class="topbar">
    <div class="wrap topbar__inner">
      <a class="brand" href="index.php">
        <span class="brand__mark" aria-hidden="true">AR</span>
        <span class="brand__text">
          <span class="brand__name">Arsip Surat</span>
          <span class="brand__tag">Tata Usaha &amp; Kearsipan</span>
        </span>
      </a>
      <?php if ($user): ?>
      <nav class="nav" aria-label="Navigasi utama">
        <a class="<?= $active === 'list' ? 'is-active' : '' ?>" href="index.php">Daftar Arsip</a>
        <a class="<?= $active === 'form' ? 'is-active' : '' ?>" href="index.php?page=form">Tambah Surat</a>
      </nav>
      <div class="userbox">
        <span class="userbox__name"><?= e($user['name']) ?></span>
        <form method="post" action="index.php" class="inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="logout">
          <button type="submit" class="btn btn--ghost btn--sm">Keluar</button>
        </form>
      </div>
      <?php endif; ?>
    </div>
  </header>
  <?= render_flashes() ?>
  <main class="wrap page">
<?php
}

function view_footer(): void
{
    ?>
  </main>
  <footer class="site-footer">
    <div class="wrap site-footer__inner">
      <p class="site-footer__note">Arsip surat masuk dan keluar — tertata, terlacak, terpercaya.</p>
      <p class="site-footer__copy">&copy; 2026 Muhammad Faza Husnan - <a href="https://github.com/fazasync">https://github.com/fazasync</a></p>
    </div>
  </footer>
  <script src="assets/js/app.js" defer></script>
</body>
</html>
<?php
}
