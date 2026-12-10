<?php
declare(strict_types=1);

session_start();

require __DIR__ . '/config/database.php';
require __DIR__ . '/src/helpers.php';
require __DIR__ . '/src/auth.php';

$db = db();

/** @return array<string,mixed>|null */
function letter_find(mysqli $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT * FROM letters WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/** @return array<int, array<string,mixed>> */
function letter_attachments(mysqli $db, int $letterId): array
{
    $stmt = $db->prepare('SELECT id, original_name, stored_name, mime_type, size_bytes, created_at FROM attachments WHERE letter_id = ? ORDER BY id ASC');
    $stmt->bind_param('i', $letterId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function handle_login(mysqli $db): never
{
    if (current_user()) {
        redirect('index.php');
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        view_header(['title' => 'Masuk', 'active' => '']);
        ?>
        <section class="auth-shell">
          <div class="auth-card">
            <p class="eyebrow">Ruang Administrasi</p>
            <h1 class="auth-card__title">Masuk ke Arsip Surat</h1>
            <p class="auth-card__lead">Kelola surat masuk dan keluar secara tertata. Gunakan akun administrator untuk membuka arsip.</p>
            <form method="post" action="index.php?page=login" class="form" novalidate>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="login">
              <div class="field">
                <label class="field__label" for="username">Nama pengguna</label>
                <input class="field__input" id="username" name="username" type="text" autocomplete="username" required>
              </div>
              <div class="field">
                <label class="field__label" for="password">Kata sandi</label>
                <input class="field__input" id="password" name="password" type="password" autocomplete="current-password" required>
              </div>
              <button type="submit" class="btn btn--primary btn--full">Masuk</button>
            </form>
            <p class="auth-card__hint">Akun demo: <code>admin</code> / <code>admin123</code></p>
          </div>
        </section>
        <?php
        view_footer();
        exit;
    }

    csrf_verify();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        flash('error', 'Nama pengguna dan kata sandi wajib diisi.');
        redirect('index.php?page=login');
    }

    if (!auth_attempt($username, $password)) {
        flash('error', 'Nama pengguna atau kata sandi tidak sesuai.');
        redirect('index.php?page=login');
    }

    flash('success', 'Selamat datang. Arsip siap dikelola.');
    redirect('index.php');
}

function handle_logout(): never
{
    csrf_verify();
    auth_logout();
    session_start();
    flash('success', 'Anda telah keluar.');
    redirect('index.php?page=login');
}

function normalize_jenis(string $value): string
{
    return in_array($value, ['masuk', 'keluar'], true) ? $value : '';
}

/** @return array{ok:bool,data:array<string,string>,errors:array<int,string>} */
function validate_letter_input(array $input): array
{
    $data = [
        'nomor_surat'     => trim((string) ($input['nomor_surat'] ?? '')),
        'jenis'           => normalize_jenis((string) ($input['jenis'] ?? '')),
        'perihal'         => trim((string) ($input['perihal'] ?? '')),
        'pengirim_tujuan' => trim((string) ($input['pengirim_tujuan'] ?? '')),
        'tanggal_surat'   => trim((string) ($input['tanggal_surat'] ?? '')),
        'ringkasan'       => trim((string) ($input['ringkasan'] ?? '')),
    ];
    $errors = [];

    if ($data['nomor_surat'] === '' || mb_strlen($data['nomor_surat']) > 100) {
        $errors[] = 'Nomor surat wajib diisi (maks. 100 karakter).';
    }
    if ($data['jenis'] === '') {
        $errors[] = 'Jenis surat harus dipilih (masuk/keluar).';
    }
    if ($data['perihal'] === '' || mb_strlen($data['perihal']) > 200) {
        $errors[] = 'Perihal wajib diisi (maks. 200 karakter).';
    }
    if ($data['pengirim_tujuan'] === '' || mb_strlen($data['pengirim_tujuan']) > 150) {
        $errors[] = 'Pengirim/tujuan wajib diisi (maks. 150 karakter).';
    }
    if (!is_date($data['tanggal_surat'])) {
        $errors[] = 'Tanggal surat tidak valid.';
    }

    return ['ok' => !$errors, 'data' => $data, 'errors' => $errors];
}

function handle_save(mysqli $db): never
{
    require_admin();
    csrf_verify();

    $id = (int) ($_POST['id'] ?? 0);
    $isEdit = $id > 0;
    $existing = $isEdit ? letter_find($db, $id) : null;
    if ($isEdit && !$existing) {
        flash('error', 'Surat tidak ditemukan.');
        redirect('index.php');
    }

    $v = validate_letter_input($_POST);
    $data = $v['data'];

    // Simpan input untuk repopulate saat gagal.
    $_SESSION['form_old'] = $data;

    try {
        $uploads = collect_uploads('lampiran');
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
        redirect($isEdit ? 'index.php?page=form&id=' . $id : 'index.php?page=form');
    }

    if (!$v['ok']) {
        foreach ($v['errors'] as $err) {
            flash('error', $err);
        }
        redirect($isEdit ? 'index.php?page=form&id=' . $id : 'index.php?page=form');
    }

    $storedNew = [];
    try {
        foreach ($uploads as $u) {
            $storedNew[] = store_upload($u);
        }

        $db->begin_transaction();
        if ($isEdit) {
            $stmt = $db->prepare('UPDATE letters SET nomor_surat=?, jenis=?, perihal=?, pengirim_tujuan=?, tanggal_surat=?, ringkasan=? WHERE id=?');
            $stmt->bind_param('ssssssi', $data['nomor_surat'], $data['jenis'], $data['perihal'], $data['pengirim_tujuan'], $data['tanggal_surat'], $data['ringkasan'], $id);
            $stmt->execute();
            $stmt->close();
        } else {
            $stmt = $db->prepare('INSERT INTO letters (nomor_surat, jenis, perihal, pengirim_tujuan, tanggal_surat, ringkasan) VALUES (?,?,?,?,?,?)');
            $stmt->bind_param('ssssss', $data['nomor_surat'], $data['jenis'], $data['perihal'], $data['pengirim_tujuan'], $data['tanggal_surat'], $data['ringkasan']);
            $stmt->execute();
            $id = (int) $db->insert_id;
            $stmt->close();
        }

        if ($storedNew) {
            $stmt = $db->prepare('INSERT INTO attachments (letter_id, original_name, stored_name, mime_type, size_bytes) VALUES (?,?,?,?,?)');
            foreach ($storedNew as $f) {
                $stmt->bind_param('isssi', $id, $f['original'], $f['stored'], $f['mime'], $f['size']);
                $stmt->execute();
            }
            $stmt->close();
        }

        $db->commit();
        unset($_SESSION['form_old']);
        flash('success', $isEdit ? 'Surat berhasil diperbarui.' : 'Surat berhasil ditambahkan ke arsip.');
        redirect('index.php?page=detail&id=' . $id);
    } catch (Throwable $e) {
        try {
            $db->rollback();
        } catch (Throwable $ignored) {
        }
        foreach ($storedNew as $f) {
            delete_upload_file($f['stored']);
        }
        flash('error', 'Data gagal disimpan. Coba lagi.');
        redirect($isEdit ? 'index.php?page=form&id=' . $id : 'index.php?page=form');
    }
}

function handle_delete(mysqli $db): never
{
    require_admin();
    csrf_verify();

    $id = (int) ($_POST['id'] ?? 0);
    $letter = $id > 0 ? letter_find($db, $id) : null;
    if (!$letter) {
        flash('error', 'Surat tidak ditemukan.');
        redirect('index.php');
    }

    $attachments = letter_attachments($db, $id);
    $stmt = $db->prepare('DELETE FROM letters WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    foreach ($attachments as $a) {
        delete_upload_file((string) $a['stored_name']);
    }

    flash('success', 'Surat dan lampirannya telah dihapus dari arsip.');
    redirect('index.php');
}

function handle_download(mysqli $db): never
{
    require_admin();

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(404);
        exit('Lampiran tidak ditemukan.');
    }

    $stmt = $db->prepare('SELECT a.original_name, a.stored_name, a.mime_type, a.size_bytes FROM attachments a WHERE a.id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        http_response_code(404);
        exit('Lampiran tidak ditemukan.');
    }

    $stored = basename((string) $row['stored_name']);
    $path = UPLOAD_DIR . DIRECTORY_SEPARATOR . $stored;
    if (!is_file($path)) {
        http_response_code(404);
        exit('Berkas lampiran tidak tersedia di server.');
    }

    $mime = (string) $row['mime_type'];
    $allowedMimes = array_values(UPLOAD_ALLOWED);
    if (!in_array($mime, $allowedMimes, true)) {
        $mime = 'application/octet-stream';
    }

    $original = (string) $row['original_name'];
    $safeName = preg_replace('/[^\p{L}\p{N}\._ -]+/u', '_', $original) ?: 'lampiran';
    $asciiFallback = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $original) ?: 'lampiran';
    $utf8Name = rawurlencode($safeName);

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="' . $asciiFallback . '"; filename*=UTF-8\'\'' . $utf8Name);
    readfile($path);
    exit;
}

// --- Router aksi POST ---
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'login') {
        handle_login($db);
    }
    if ($action === 'logout') {
        handle_logout();
    }
    if ($action === 'save') {
        handle_save($db);
    }
    if ($action === 'delete') {
        handle_delete($db);
    }
    http_response_code(400);
    exit('Aksi tidak dikenal.');
}

// --- Router GET ---
$page = (string) ($_GET['page'] ?? 'list');

if ($page === 'login') {
    handle_login($db);
}

if ($page === 'download') {
    handle_download($db);
}

require_admin();

if ($page === 'form') {
    $id = (int) ($_GET['id'] ?? 0);
    $letter = $id > 0 ? letter_find($db, $id) : null;
    if ($id > 0 && !$letter) {
        flash('error', 'Surat tidak ditemukan.');
        redirect('index.php');
    }

    $old = $_SESSION['form_old'] ?? null;
    unset($_SESSION['form_old']);
    $form = $old ?: ($letter ? [
        'nomor_surat'     => (string) $letter['nomor_surat'],
        'jenis'           => (string) $letter['jenis'],
        'perihal'         => (string) $letter['perihal'],
        'pengirim_tujuan' => (string) $letter['pengirim_tujuan'],
        'tanggal_surat'   => (string) $letter['tanggal_surat'],
        'ringkasan'       => (string) ($letter['ringkasan'] ?? ''),
    ] : [
        'nomor_surat'     => '',
        'jenis'           => '',
        'perihal'         => '',
        'pengirim_tujuan' => '',
        'tanggal_surat'   => date('Y-m-d'),
        'ringkasan'       => '',
    ]);

    $isEdit = $letter !== null;
    view_header(['title' => $isEdit ? 'Ubah Surat' : 'Tambah Surat', 'active' => 'form']);
    ?>
    <section class="page-head">
      <div>
        <p class="eyebrow"><?= $isEdit ? 'Perbarui Data' : 'Pencatatan Baru' ?></p>
        <h1 class="page-title"><?= $isEdit ? 'Ubah Surat' : 'Tambah Surat' ?></h1>
        <p class="page-lead"><?= $isEdit ? 'Perbaiki data arsip. Lampiran baru akan ditambahkan tanpa menghapus lampiran lama.' : 'Catat surat masuk atau keluar beserta lampirannya.' ?></p>
      </div>
      <a class="btn btn--ghost" href="<?= $isEdit ? 'index.php?page=detail&id=' . (int) $letter['id'] : 'index.php' ?>">Kembali</a>
    </section>

    <section class="panel">
      <form method="post" action="index.php" enctype="multipart/form-data" class="form form--grid" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= $isEdit ? (int) $letter['id'] : 0 ?>">

        <div class="field">
          <label class="field__label" for="nomor_surat">Nomor surat <span class="req">*</span></label>
          <input class="field__input" id="nomor_surat" name="nomor_surat" type="text" maxlength="100" required value="<?= e($form['nomor_surat']) ?>" placeholder="Contoh: 001/UND/DPK/2026">
        </div>

        <div class="field">
          <label class="field__label" for="jenis">Jenis surat <span class="req">*</span></label>
          <select class="field__input" id="jenis" name="jenis" required>
            <option value="">— Pilih jenis —</option>
            <option value="masuk" <?= $form['jenis'] === 'masuk' ? 'selected' : '' ?>>Surat masuk</option>
            <option value="keluar" <?= $form['jenis'] === 'keluar' ? 'selected' : '' ?>>Surat keluar</option>
          </select>
        </div>

        <div class="field field--full">
          <label class="field__label" for="perihal">Perihal <span class="req">*</span></label>
          <input class="field__input" id="perihal" name="perihal" type="text" maxlength="200" required value="<?= e($form['perihal']) ?>" placeholder="Pokok isi surat">
        </div>

        <div class="field">
          <label class="field__label" for="pengirim_tujuan">Pengirim / Tujuan <span class="req">*</span></label>
          <input class="field__input" id="pengirim_tujuan" name="pengirim_tujuan" type="text" maxlength="150" required value="<?= e($form['pengirim_tujuan']) ?>" placeholder="Instansi atau nama pihak terkait">
          <p class="field__hint">Isi pengirim untuk surat masuk, atau tujuan untuk surat keluar.</p>
        </div>

        <div class="field">
          <label class="field__label" for="tanggal_surat">Tanggal surat <span class="req">*</span></label>
          <input class="field__input" id="tanggal_surat" name="tanggal_surat" type="date" required value="<?= e($form['tanggal_surat']) ?>">
        </div>

        <div class="field field--full">
          <label class="field__label" for="ringkasan">Ringkasan</label>
          <textarea class="field__input field__input--area" id="ringkasan" name="ringkasan" rows="4" placeholder="Catatan singkat isi surat (opsional)"><?= e($form['ringkasan']) ?></textarea>
        </div>

        <div class="field field--full">
          <label class="field__label" for="lampiran">Lampiran</label>
          <input class="field__input field__input--file" id="lampiran" name="lampiran[]" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" multiple>
          <p class="field__hint">PDF, JPG, atau PNG. Maks. 2 MB per berkas. Boleh lebih dari satu.</p>
          <div id="file-preview" class="file-preview" aria-live="polite"></div>
        </div>

        <?php if ($isEdit):
          $existingAtt = letter_attachments($db, (int) $letter['id']);
          if ($existingAtt): ?>
        <div class="field field--full">
          <p class="field__label">Lampiran tersimpan</p>
          <ul class="attach-list attach-list--compact">
            <?php foreach ($existingAtt as $a): ?>
              <li class="attach-list__item">
                <span class="attach-list__name"><?= e((string) $a['original_name']) ?></span>
                <span class="attach-list__meta"><?= e(format_bytes((int) $a['size_bytes'])) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
        <?php endif; endif; ?>

        <div class="form__actions field--full">
          <button type="submit" class="btn btn--primary"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan ke Arsip' ?></button>
          <a class="btn btn--ghost" href="<?= $isEdit ? 'index.php?page=detail&id=' . (int) $letter['id'] : 'index.php' ?>">Batal</a>
        </div>
      </form>
    </section>
    <?php
    view_footer();
    exit;
}

if ($page === 'detail') {
    $id = (int) ($_GET['id'] ?? 0);
    $letter = $id > 0 ? letter_find($db, $id) : null;
    if (!$letter) {
        flash('error', 'Surat tidak ditemukan.');
        redirect('index.php');
    }
    $attachments = letter_attachments($db, $id);
    $jenis = (string) $letter['jenis'];
    $isMasuk = $jenis === 'masuk';

    view_header(['title' => 'Detail Surat', 'active' => 'list']);
    ?>
    <section class="page-head">
      <div>
        <p class="eyebrow">Rincian Arsip</p>
        <h1 class="page-title">Detail Surat</h1>
        <p class="page-lead"><?= e((string) $letter['nomor_surat']) ?></p>
      </div>
      <div class="page-head__actions">
        <a class="btn btn--ghost" href="index.php">Kembali</a>
        <a class="btn btn--primary" href="index.php?page=form&id=<?= (int) $letter['id'] ?>">Ubah</a>
      </div>
    </section>

    <div class="detail-layout">
      <section class="panel">
        <div class="panel__head">
          <h2 class="panel__title">Data Surat</h2>
          <span class="badge <?= $isMasuk ? 'badge--masuk' : 'badge--keluar' ?>"><?= $isMasuk ? 'Surat Masuk' : 'Surat Keluar' ?></span>
        </div>
        <dl class="detail-grid">
          <div class="detail-grid__item">
            <dt>Nomor surat</dt>
            <dd><?= e((string) $letter['nomor_surat']) ?></dd>
          </div>
          <div class="detail-grid__item">
            <dt>Tanggal surat</dt>
            <dd><?= e(format_date((string) $letter['tanggal_surat'])) ?></dd>
          </div>
          <div class="detail-grid__item detail-grid__item--full">
            <dt>Perihal</dt>
            <dd><?= e((string) $letter['perihal']) ?></dd>
          </div>
          <div class="detail-grid__item">
            <dt><?= $isMasuk ? 'Pengirim' : 'Tujuan' ?></dt>
            <dd><?= e((string) $letter['pengirim_tujuan']) ?></dd>
          </div>
          <div class="detail-grid__item">
            <dt>Dicatat pada</dt>
            <dd><?= e(format_date(substr((string) $letter['created_at'], 0, 10))) ?></dd>
          </div>
          <div class="detail-grid__item detail-grid__item--full">
            <dt>Ringkasan</dt>
            <dd class="detail-grid__prose"><?= $letter['ringkasan'] !== null && trim((string) $letter['ringkasan']) !== '' ? nl2br(e((string) $letter['ringkasan']), false) : '<span class="muted">Tidak ada ringkasan.</span>' ?></dd>
          </div>
        </dl>
      </section>

      <section class="panel">
        <div class="panel__head">
          <h2 class="panel__title">Lampiran</h2>
          <span class="muted"><?= count($attachments) ?> berkas</span>
        </div>
        <?php if (!$attachments): ?>
          <p class="empty-note">Belum ada lampiran untuk surat ini.</p>
        <?php else: ?>
          <ul class="attach-list">
            <?php foreach ($attachments as $a): ?>
              <li class="attach-list__item">
                <div class="attach-list__main">
                  <span class="attach-list__icon" aria-hidden="true"><?= e(strtoupper(pathinfo((string) $a['original_name'], PATHINFO_EXTENSION))) ?></span>
                  <div>
                    <p class="attach-list__name"><?= e((string) $a['original_name']) ?></p>
                    <p class="attach-list__meta"><?= e(format_bytes((int) $a['size_bytes'])) ?> · <?= e((string) $a['mime_type']) ?></p>
                  </div>
                </div>
                <a class="btn btn--ghost btn--sm" href="index.php?page=download&id=<?= (int) $a['id'] ?>">Unduh</a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <div class="danger-zone">
          <p class="danger-zone__label">Tindakan</p>
          <form method="post" action="index.php" class="js-confirm-delete" data-name="<?= e((string) $letter['nomor_surat']) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int) $letter['id'] ?>">
            <button type="submit" class="btn btn--danger">Hapus Surat</button>
          </form>
        </div>
      </section>
    </div>
    <?php
    view_footer();
    exit;
}

// --- List / Dashboard ---
$q = trim((string) ($_GET['q'] ?? ''));
$jenisFilter = normalize_jenis((string) ($_GET['jenis'] ?? ''));
$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
if ($from !== '' && !is_date($from)) { $from = ''; }
if ($to !== '' && !is_date($to)) { $to = ''; }
if ($from !== '' && $to !== '' && $from > $to) {
    [$from, $to] = [$to, $from];
}

$where = [];
$params = [];
$types = '';

if ($q !== '') {
    $where[] = '(nomor_surat LIKE ? OR perihal LIKE ? OR pengirim_tujuan LIKE ? OR ringkasan LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
    $types .= 'ssss';
}
if ($jenisFilter !== '') {
    $where[] = 'jenis = ?';
    $params[] = $jenisFilter;
    $types .= 's';
}
if ($from !== '') {
    $where[] = 'tanggal_surat >= ?';
    $params[] = $from;
    $types .= 's';
}
if ($to !== '') {
    $where[] = 'tanggal_surat <= ?';
    $params[] = $to;
    $types .= 's';
}

$whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

// Stats (global, not filtered) for dashboard feel.
$stats = [
    'total' => 0,
    'masuk' => 0,
    'keluar' => 0,
    'bulan_ini' => 0,
];
$res = $db->query("SELECT
    COUNT(*) AS total,
    SUM(jenis='masuk') AS masuk,
    SUM(jenis='keluar') AS keluar,
    SUM(DATE_FORMAT(tanggal_surat,'%Y-%m') = DATE_FORMAT(CURDATE(),'%Y-%m')) AS bulan_ini
  FROM letters");
if ($res) {
    $row = $res->fetch_assoc();
    if ($row) {
        $stats['total'] = (int) $row['total'];
        $stats['masuk'] = (int) $row['masuk'];
        $stats['keluar'] = (int) $row['keluar'];
        $stats['bulan_ini'] = (int) $row['bulan_ini'];
    }
    $res->free();
}

$sql = "SELECT l.id, l.nomor_surat, l.jenis, l.perihal, l.pengirim_tujuan, l.tanggal_surat,
               (SELECT COUNT(*) FROM attachments a WHERE a.letter_id = l.id) AS att_count
        FROM letters l" . $whereSql . " ORDER BY l.tanggal_surat DESC, l.id DESC";
$stmt = $db->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$letters = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$hasFilter = $q !== '' || $jenisFilter !== '' || $from !== '' || $to !== '';

view_header(['title' => 'Daftar Arsip', 'active' => 'list']);
?>
<section class="page-head">
  <div>
    <p class="eyebrow">Buku Agenda</p>
    <h1 class="page-title">Arsip Surat Masuk &amp; Keluar</h1>
    <p class="page-lead">Catatan surat yang rapi, mudah ditelusuri, dan aman disimpan.</p>
  </div>
  <a class="btn btn--primary" href="index.php?page=form">+ Tambah Surat</a>
</section>

<section class="stats" aria-label="Ringkasan arsip">
  <div class="stat-card">
    <p class="stat-card__label">Total arsip</p>
    <p class="stat-card__value"><?= $stats['total'] ?></p>
  </div>
  <div class="stat-card">
    <p class="stat-card__label">Surat masuk</p>
    <p class="stat-card__value stat-card__value--masuk"><?= $stats['masuk'] ?></p>
  </div>
  <div class="stat-card">
    <p class="stat-card__label">Surat keluar</p>
    <p class="stat-card__value stat-card__value--keluar"><?= $stats['keluar'] ?></p>
  </div>
  <div class="stat-card">
    <p class="stat-card__label">Bulan ini</p>
    <p class="stat-card__value"><?= $stats['bulan_ini'] ?></p>
  </div>
</section>

<section class="panel">
  <div class="panel__head panel__head--stack">
    <div>
      <h2 class="panel__title">Daftar Surat</h2>
      <p class="muted"><?= count($letters) ?> surat<?= $hasFilter ? ' (hasil filter)' : '' ?></p>
    </div>
  </div>

  <form method="get" action="index.php" class="filterbar">
    <input type="hidden" name="page" value="list">
    <div class="field filterbar__grow">
      <label class="field__label" for="q">Cari</label>
      <input class="field__input" id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="Nomor, perihal, pengirim/tujuan...">
    </div>
    <div class="field">
      <label class="field__label" for="f-jenis">Jenis</label>
      <select class="field__input" id="f-jenis" name="jenis">
        <option value="">Semua</option>
        <option value="masuk" <?= $jenisFilter === 'masuk' ? 'selected' : '' ?>>Masuk</option>
        <option value="keluar" <?= $jenisFilter === 'keluar' ? 'selected' : '' ?>>Keluar</option>
      </select>
    </div>
    <div class="field">
      <label class="field__label" for="from">Dari tanggal</label>
      <input class="field__input" id="from" name="from" type="date" value="<?= e($from) ?>">
    </div>
    <div class="field">
      <label class="field__label" for="to">Sampai tanggal</label>
      <input class="field__input" id="to" name="to" type="date" value="<?= e($to) ?>">
    </div>
    <div class="filterbar__actions">
      <button type="submit" class="btn btn--primary">Terapkan</button>
      <?php if ($hasFilter): ?>
        <a class="btn btn--ghost" href="index.php">Reset</a>
      <?php endif; ?>
    </div>
  </form>

  <?php if (!$letters): ?>
    <div class="empty-state">
      <p class="empty-state__title"><?= $hasFilter ? 'Tidak ada surat yang cocok.' : 'Belum ada arsip surat.' ?></p>
      <p class="muted"><?= $hasFilter ? 'Coba longgarkan kata kunci atau rentang tanggal.' : 'Mulai catat surat masuk atau keluar pertama Anda.' ?></p>
      <?php if (!$hasFilter): ?>
        <a class="btn btn--primary" href="index.php?page=form">Tambah surat pertama</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Tanggal</th>
            <th>Nomor Surat</th>
            <th>Jenis</th>
            <th>Perihal</th>
            <th>Pengirim/Tujuan</th>
            <th class="col-center">Lampiran</th>
            <th class="col-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($letters as $l):
            $isMasuk = $l['jenis'] === 'masuk';
            $att = (int) $l['att_count'];
          ?>
          <tr>
            <td class="nowrap"><?= e(format_date((string) $l['tanggal_surat'])) ?></td>
            <td>
              <a class="link-strong" href="index.php?page=detail&id=<?= (int) $l['id'] ?>"><?= e((string) $l['nomor_surat']) ?></a>
            </td>
            <td>
              <span class="badge <?= $isMasuk ? 'badge--masuk' : 'badge--keluar' ?>"><?= $isMasuk ? 'Masuk' : 'Keluar' ?></span>
            </td>
            <td class="col-perihal"><?= e((string) $l['perihal']) ?></td>
            <td><?= e((string) $l['pengirim_tujuan']) ?></td>
            <td class="col-center"><?= $att > 0 ? '<span class="att-pill">' . $att . ' berkas</span>' : '<span class="muted">—</span>' ?></td>
            <td class="col-right">
              <div class="row-actions">
                <a class="btn btn--ghost btn--sm" href="index.php?page=detail&id=<?= (int) $l['id'] ?>">Detail</a>
                <a class="btn btn--ghost btn--sm" href="index.php?page=form&id=<?= (int) $l['id'] ?>">Ubah</a>
                <form method="post" action="index.php" class="inline-form js-confirm-delete" data-name="<?= e((string) $l['nomor_surat']) ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                  <button type="submit" class="btn btn--ghost btn--sm btn--danger-ghost">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php
view_footer();
