<?php
declare(strict_types=1);

session_start();

require __DIR__ . '/config/database.php';
require __DIR__ . '/src/helpers.php';

$page = (string) ($_GET['page'] ?? 'dashboard');
$allowedPages = ['dashboard', 'items', 'item-form', 'movement', 'history'];
if (!in_array($page, $allowedPages, true)) {
    $page = 'dashboard';
}

$errors = $_SESSION['_errors'] ?? [];
$old = $_SESSION['_old'] ?? [];
unset($_SESSION['_errors'], $_SESSION['_old']);

/* ---------------------------------------------------------------------------
 * Aksi POST
 * ------------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');

    /* Simpan barang (tambah / ubah) */
    if ($action === 'item_save') {
        $id = (int) ($_POST['id'] ?? 0);
        $kode = strtoupper(trim((string) ($_POST['kode'] ?? '')));
        $nama = trim((string) ($_POST['nama'] ?? ''));
        $satuan = trim((string) ($_POST['satuan'] ?? ''));
        $minimum = (int) ($_POST['stok_minimum'] ?? 0);

        $back = url(['page' => 'item-form'] + ($id > 0 ? ['id' => $id] : []));
        $err = [];
        if ($kode === '') {
            $err['kode'] = 'Kode barang wajib diisi.';
        } elseif (!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $kode)) {
            $err['kode'] = 'Kode 2–30 karakter, hanya huruf, angka, strip, atau garis bawah.';
        }
        if ($nama === '') {
            $err['nama'] = 'Nama barang wajib diisi.';
        } elseif (mb_strlen($nama) > 150) {
            $err['nama'] = 'Nama maksimal 150 karakter.';
        }
        if ($satuan === '') {
            $err['satuan'] = 'Satuan wajib diisi.';
        } elseif (mb_strlen($satuan) > 20) {
            $err['satuan'] = 'Satuan maksimal 20 karakter.';
        }
        if ($minimum < 0) {
            $err['stok_minimum'] = 'Stok minimum tidak boleh negatif.';
        }

        if ($err) {
            $_SESSION['_errors'] = $err;
            $_SESSION['_old'] = compact('kode', 'nama', 'satuan', 'minimum');
            redirect($back);
        }

        try {
            if ($id > 0) {
                $stmt = $db->prepare('UPDATE items SET kode = ?, nama = ?, satuan = ?, stok_minimum = ? WHERE id = ?');
                $stmt->bind_param('sssii', $kode, $nama, $satuan, $minimum, $id);
                $stmt->execute();
                flash('ok', 'Data barang ' . $kode . ' berhasil diperbarui.');
            } else {
                $stmt = $db->prepare('INSERT INTO items (kode, nama, satuan, stok, stok_minimum) VALUES (?, ?, ?, 0, ?)');
                $stmt->bind_param('sssi', $kode, $nama, $satuan, $minimum);
                $stmt->execute();
                flash('ok', 'Barang baru ditambahkan. Stok awal 0 — catat stok masuk untuk mengisi.');
            }
            redirect(url(['page' => 'items']));
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                $_SESSION['_errors'] = ['kode' => 'Kode "' . $kode . '" sudah dipakai barang lain.'];
                $_SESSION['_old'] = compact('kode', 'nama', 'satuan', 'minimum');
                redirect($back);
            }
            throw $e;
        }
    }

    /* Hapus barang */
    if ($action === 'item_delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $db->prepare('SELECT COUNT(*) FROM stock_movements WHERE item_id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $jumlah = (int) $stmt->get_result()->fetch_row()[0];

        if ($jumlah > 0) {
            flash('err', 'Barang tidak bisa dihapus: sudah memiliki ' . nf($jumlah) . ' riwayat transaksi. Riwayat wajib dipertahankan.');
        } else {
            $stmt = $db->prepare('DELETE FROM items WHERE id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            flash('ok', 'Barang berhasil dihapus.');
        }
        redirect(url(['page' => 'items']));
    }

    /* Catat stok masuk / keluar */
    if ($action === 'movement_add') {
        $itemId = (int) ($_POST['item_id'] ?? 0);
        $type = (string) ($_POST['type'] ?? '');
        $qty = (int) ($_POST['quantity'] ?? 0);
        $note = trim((string) ($_POST['note'] ?? ''));

        $backParams = ['page' => 'movement'];
        if (in_array($type, ['masuk', 'keluar'], true)) {
            $backParams['type'] = $type;
        }
        if ($itemId > 0) {
            $backParams['item_id'] = $itemId;
        }
        $back = url($backParams);

        $err = [];
        if (!in_array($type, ['masuk', 'keluar'], true)) {
            $err['type'] = 'Jenis transaksi tidak valid.';
        }
        if ($itemId <= 0) {
            $err['item_id'] = 'Pilih barang terlebih dahulu.';
        }
        if ($qty <= 0) {
            $err['quantity'] = 'Jumlah harus lebih dari 0.';
        }
        if ($note !== '' && mb_strlen($note) > 255) {
            $err['note'] = 'Catatan maksimal 255 karakter.';
        }

        if ($err) {
            $_SESSION['_errors'] = $err;
            $_SESSION['_old'] = ['item_id' => $itemId, 'type' => $type, 'quantity' => $qty, 'note' => $note];
            redirect($back);
        }

        try {
            $db->begin_transaction();

            $stmt = $db->prepare('SELECT id, kode, nama, stok FROM items WHERE id = ? FOR UPDATE');
            $stmt->bind_param('i', $itemId);
            $stmt->execute();
            $item = $stmt->get_result()->fetch_assoc();
            if (!$item) {
                throw new RuntimeException('Barang tidak ditemukan.');
            }

            $stok = (int) $item['stok'];
            if ($type === 'keluar' && $qty > $stok) {
                throw new RuntimeException('Stok tidak mencukupi. Stok ' . $item['kode'] . ' saat ini ' . nf($stok) . ', diminta ' . nf($qty) . '.');
            }

            if ($type === 'masuk') {
                $stmt = $db->prepare('UPDATE items SET stok = stok + ? WHERE id = ?');
            } else {
                $stmt = $db->prepare('UPDATE items SET stok = stok - ? WHERE id = ?');
            }
            $stmt->bind_param('ii', $qty, $itemId);
            $stmt->execute();

            $stmt = $db->prepare('INSERT INTO stock_movements (item_id, type, quantity, note) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('isis', $itemId, $type, $qty, $note);
            $stmt->execute();

            $db->commit();

            $sisa = $type === 'masuk' ? $stok + $qty : $stok - $qty;
            flash('ok', 'Stok ' . $type . ' ' . nf($qty) . ' ' . $item['kode'] . ' dicatat. Stok sekarang ' . nf($sisa) . '.');
            redirect(url(['page' => 'history']));
        } catch (RuntimeException $e) {
            $db->rollback();
            $_SESSION['_errors'] = ['quantity' => $e->getMessage()];
            $_SESSION['_old'] = ['item_id' => $itemId, 'type' => $type, 'quantity' => $qty, 'note' => $note];
            redirect($back);
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
    }

    redirect(url(['page' => 'dashboard']));
}

/* ---------------------------------------------------------------------------
 * Data halaman (GET)
 * ------------------------------------------------------------------------- */
$pageTitle = 'Dashboard';
$pageKicker = 'Ringkasan operasional gudang';
$items = [];
$stats = ['total' => 0, 'unit' => 0, 'low' => 0, 'today' => 0];
$lowStock = [];
$recent = [];
$editItem = null;
$movements = [];
$filterItem = (int) ($_GET['item_id'] ?? 0);
$filterType = (string) ($_GET['type'] ?? '');
$totMasuk = 0;
$totKeluar = 0;

$items = $db->query('SELECT id, kode, nama, satuan, stok, stok_minimum FROM items ORDER BY kode ASC')->fetch_all(MYSQLI_ASSOC);

if ($page === 'dashboard') {
    $pageTitle = 'Dashboard';
    $pageKicker = 'Ringkasan operasional gudang';
    $row = $db->query('SELECT COUNT(*) AS total, COALESCE(SUM(stok), 0) AS unit,
                              COALESCE(SUM(stok <= stok_minimum), 0) AS low
                       FROM items')->fetch_assoc();
    $stats['total'] = (int) $row['total'];
    $stats['unit'] = (int) $row['unit'];
    $stats['low'] = (int) $row['low'];
    $stats['today'] = (int) $db->query('SELECT COUNT(*) FROM stock_movements WHERE DATE(created_at) = CURDATE()')->fetch_row()[0];

    $lowStock = $db->query('SELECT * FROM items WHERE stok <= stok_minimum ORDER BY (CAST(stok AS SIGNED) - CAST(stok_minimum AS SIGNED)) ASC, kode ASC')->fetch_all(MYSQLI_ASSOC);
    $recent = $db->query('SELECT m.*, i.kode, i.nama, i.satuan FROM stock_movements m
                          JOIN items i ON i.id = m.item_id
                          ORDER BY m.created_at DESC, m.id DESC LIMIT 8')->fetch_all(MYSQLI_ASSOC);
}

if ($page === 'items') {
    $pageTitle = 'Master Barang';
    $pageKicker = 'Katalog & kontrol stok';
}

if ($page === 'item-form') {
    $editId = (int) ($_GET['id'] ?? 0);
    $pageTitle = $editId > 0 ? 'Ubah Barang' : 'Tambah Barang';
    $pageKicker = 'Data master';
    if ($editId > 0) {
        $stmt = $db->prepare('SELECT * FROM items WHERE id = ?');
        $stmt->bind_param('i', $editId);
        $stmt->execute();
        $editItem = $stmt->get_result()->fetch_assoc();
        if (!$editItem) {
            flash('err', 'Barang tidak ditemukan.');
            redirect(url(['page' => 'items']));
        }
    }
}

if ($page === 'movement') {
    $pageTitle = 'Catat Transaksi';
    $pageKicker = 'Stok masuk / keluar';
    if (!in_array($filterType, ['masuk', 'keluar'], true)) {
        $filterType = 'masuk';
    }
}

if ($page === 'history') {
    $pageTitle = 'Riwayat Stok';
    $pageKicker = 'Log pergerakan barang';

    $where = [];
    $params = [];
    $typesStr = '';
    if ($filterItem > 0) {
        $where[] = 'm.item_id = ?';
        $params[] = $filterItem;
        $typesStr .= 'i';
    }
    if (in_array($filterType, ['masuk', 'keluar'], true)) {
        $where[] = 'm.type = ?';
        $params[] = $filterType;
        $typesStr .= 's';
    } else {
        $filterType = '';
    }
    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    $sql = 'SELECT m.*, i.kode, i.nama, i.satuan FROM stock_movements m
            JOIN items i ON i.id = m.item_id' . $whereSql . '
            ORDER BY m.created_at DESC, m.id DESC LIMIT 300';
    $stmt = $db->prepare($sql);
    if ($params) {
        $stmt->bind_param($typesStr, ...$params);
    }
    $stmt->execute();
    $movements = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $sumSql = 'SELECT
                 COALESCE(SUM(CASE WHEN m.type = "masuk" THEN m.quantity END), 0) AS masuk,
                 COALESCE(SUM(CASE WHEN m.type = "keluar" THEN m.quantity END), 0) AS keluar
               FROM stock_movements m' . $whereSql;
    $stmt = $db->prepare($sumSql);
    if ($params) {
        $stmt->bind_param($typesStr, ...$params);
    }
    $stmt->execute();
    $sum = $stmt->get_result()->fetch_assoc();
    $totMasuk = (int) $sum['masuk'];
    $totKeluar = (int) $sum['keluar'];
}

$nav = [
    'dashboard' => ['Dashboard', 'M4 13h6V4H4v9Zm0 7h6v-5H4v5Zm10 0h6V11h-6v9Zm0-16v5h6V4h-6Z'],
    'items'     => ['Master Barang', 'M3 7l9-4 9 4-9 4-9-4Zm0 5l9 4 9-4M3 17l9 4 9-4'],
    'movement'  => ['Catat Transaksi', 'M12 3v12m0 0 4-4m-4 4-4-4M4 19h16'],
    'history'   => ['Riwayat Stok', 'M12 8v4l3 2M3 12a9 9 0 1 0 3-6.7L3 8m0-5v5h5'],
];

$formKode = (string) ($old['kode'] ?? $editItem['kode'] ?? '');
$formNama = (string) ($old['nama'] ?? $editItem['nama'] ?? '');
$formSatuan = (string) ($old['satuan'] ?? $editItem['satuan'] ?? '');
$formMinimum = (string) ($old['minimum'] ?? $editItem['stok_minimum'] ?? '0');
$formQty = (string) ($old['quantity'] ?? '');
$formNote = (string) ($old['note'] ?? '');
$formItemId = (int) ($old['item_id'] ?? ($_GET['item_id'] ?? 0));
$formType = (string) ($old['type'] ?? $filterType);

$satuanUmum = ['pcs', 'unit', 'set', 'box', 'roll', 'meter', 'kg', 'liter', 'jerigen', 'pasang', 'lembar', 'batang'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> — Inventaris Gudang</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="shell">

    <aside class="sidebar">
        <div class="brand">
            <span class="brand__mark">IB</span>
            <div class="brand__text">
                <strong>INVENTARIS</strong>
                <small>GUDANG // CTRL</small>
            </div>
        </div>

        <nav class="nav" aria-label="Navigasi utama">
            <?php foreach ($nav as $key => [$label, $icon]): ?>
                <?php $active = $page === $key || ($page === 'item-form' && $key === 'items'); ?>
                <a class="nav__link<?= $active ? ' is-active' : '' ?>" href="<?= e(url(['page' => $key])) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?= e($icon) ?>"/></svg>
                    <span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar__foot">
            <span class="dot"></span> Sistem aktif · PHP <?= e(PHP_VERSION) ?>
        </div>
    </aside>

    <div class="main">
        <header class="topbar">
            <div>
                <p class="kicker"><?= e($pageKicker) ?></p>
                <h1><?= e($pageTitle) ?></h1>
            </div>
            <div class="topbar__meta">
                <span class="mono"><?= e(tgl(date('Y-m-d H:i:s'), false)) ?></span>
                <?php if ($page === 'items'): ?>
                    <a class="btn btn--primary" href="<?= e(url(['page' => 'item-form'])) ?>">+ Tambah Barang</a>
                <?php elseif ($page === 'dashboard'): ?>
                    <a class="btn btn--primary" href="<?= e(url(['page' => 'movement'])) ?>">+ Catat Transaksi</a>
                <?php endif; ?>
            </div>
        </header>

        <main class="content">
            <?php foreach (flashes() as $f): ?>
                <div class="flash flash--<?= e($f['type']) ?>" role="status">
                    <span class="flash__mark"></span><?= e($f['msg']) ?>
                </div>
            <?php endforeach; ?>

            <?php if ($page === 'dashboard'): ?>
                <section class="stats" aria-label="Statistik gudang">
                    <article class="stat">
                        <span class="stat__label">Jenis Barang</span>
                        <strong class="stat__value"><?= e(nf($stats['total'])) ?></strong>
                        <span class="stat__hint">SKU terdaftar</span>
                    </article>
                    <article class="stat">
                        <span class="stat__label">Total Unit Stok</span>
                        <strong class="stat__value"><?= e(nf($stats['unit'])) ?></strong>
                        <span class="stat__hint">akumulasi semua satuan</span>
                    </article>
                    <article class="stat stat--warn">
                        <span class="stat__label">Stok Menipis</span>
                        <strong class="stat__value"><?= e(nf($stats['low'])) ?></strong>
                        <span class="stat__hint">stok &le; minimum</span>
                    </article>
                    <article class="stat">
                        <span class="stat__label">Transaksi Hari Ini</span>
                        <strong class="stat__value"><?= e(nf($stats['today'])) ?></strong>
                        <span class="stat__hint">masuk + keluar</span>
                    </article>
                </section>

                <section class="panel">
                    <div class="panel__head">
                        <h2>Peringatan Stok Rendah</h2>
                        <span class="panel__note"><?= e(nf(count($lowStock))) ?> barang perlu perhatian</span>
                    </div>
                    <?php if (!$lowStock): ?>
                        <div class="empty">
                            <span class="empty__mark">OK</span>
                            <p>Semua stok di atas batas minimum. Tidak ada peringatan.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Kode</th>
                                        <th>Barang</th>
                                        <th class="num">Stok</th>
                                        <th class="num">Minimum</th>
                                        <th class="num">Defisit</th>
                                        <th>Status</th>
                                        <th class="num">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($lowStock as $row): ?>
                                    <?php
                                    $stok = (int) $row['stok'];
                                    $min = (int) $row['stok_minimum'];
                                    [$badgeClass, $badgeLabel] = stock_status($stok, $min);
                                    ?>
                                    <tr>
                                        <td class="mono"><?= e($row['kode']) ?></td>
                                        <td>
                                            <strong><?= e($row['nama']) ?></strong>
                                            <span class="sub"><?= e($row['satuan']) ?></span>
                                        </td>
                                        <td class="num mono"><?= e(nf($stok)) ?></td>
                                        <td class="num mono"><?= e(nf($min)) ?></td>
                                        <td class="num mono<?= $stok < $min ? ' text-danger' : '' ?>"><?= e(nf(max(0, $min - $stok))) ?></td>
                                        <td><span class="badge <?= e($badgeClass) ?>"><?= e($badgeLabel) ?></span></td>
                                        <td class="num">
                                            <a class="btn btn--sm" href="<?= e(url(['page' => 'movement', 'type' => 'masuk', 'item_id' => $row['id']])) ?>">Stok Masuk</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="panel">
                    <div class="panel__head">
                        <h2>Aktivitas Terakhir</h2>
                        <a class="link" href="<?= e(url(['page' => 'history'])) ?>">Lihat semua riwayat &rarr;</a>
                    </div>
                    <?php if (!$recent): ?>
                        <div class="empty"><p>Belum ada transaksi tercatat.</p></div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Waktu</th>
                                        <th>Kode</th>
                                        <th>Barang</th>
                                        <th>Tipe</th>
                                        <th class="num">Jumlah</th>
                                        <th>Catatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($recent as $m): ?>
                                    <tr>
                                        <td class="mono nowrap"><?= e(tgl($m['created_at'])) ?></td>
                                        <td class="mono"><?= e($m['kode']) ?></td>
                                        <td><?= e($m['nama']) ?></td>
                                        <td><?= $m['type'] === 'masuk' ? '<span class="badge badge--ok">MASUK</span>' : '<span class="badge badge--warn">KELUAR</span>' ?></td>
                                        <td class="num mono"><?= $m['type'] === 'masuk' ? '+' : '&minus;' ?><?= e(nf((int) $m['quantity'])) ?> <span class="sub"><?= e($m['satuan']) ?></span></td>
                                        <td class="sub"><?= e($m['note'] !== '' ? $m['note'] : '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

            <?php elseif ($page === 'items'): ?>
                <section class="panel">
                    <div class="panel__head">
                        <h2>Daftar Barang</h2>
                        <span class="panel__note"><?= e(nf(count($items))) ?> SKU</span>
                    </div>
                    <?php if (!$items): ?>
                        <div class="empty">
                            <span class="empty__mark">0</span>
                            <p>Belum ada barang. Mulai dengan menambah barang pertama.</p>
                            <a class="btn btn--primary" href="<?= e(url(['page' => 'item-form'])) ?>">+ Tambah Barang</a>
                        </div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Kode</th>
                                        <th>Nama Barang</th>
                                        <th>Satuan</th>
                                        <th class="num">Stok</th>
                                        <th class="num">Minimum</th>
                                        <th>Status</th>
                                        <th class="num">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($items as $row): ?>
                                    <?php
                                    $stok = (int) $row['stok'];
                                    $min = (int) $row['stok_minimum'];
                                    [$badgeClass, $badgeLabel] = stock_status($stok, $min);
                                    ?>
                                    <tr class="<?= $stok <= $min ? 'row-alert' : '' ?>">
                                        <td class="mono"><?= e($row['kode']) ?></td>
                                        <td><strong><?= e($row['nama']) ?></strong></td>
                                        <td><?= e($row['satuan']) ?></td>
                                        <td class="num mono"><?= e(nf($stok)) ?></td>
                                        <td class="num mono"><?= e(nf($min)) ?></td>
                                        <td><span class="badge <?= e($badgeClass) ?>"><?= e($badgeLabel) ?></span></td>
                                        <td class="num">
                                            <div class="actions">
                                                <a class="btn btn--sm" href="<?= e(url(['page' => 'item-form', 'id' => $row['id']])) ?>">Ubah</a>
                                                <form method="post" class="inline js-confirm" data-message="Hapus barang <?= e($row['nama']) ?>? Aksi ini tidak bisa dibatalkan.">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="item_delete">
                                                    <input type="hidden" name="id" value="<?= e($row['id']) ?>">
                                                    <button class="btn btn--sm btn--danger" type="submit">Hapus</button>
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

            <?php elseif ($page === 'item-form'): ?>
                <?php $isEdit = $editItem !== null; ?>
                <section class="panel panel--narrow">
                    <div class="panel__head">
                        <h2><?= $isEdit ? 'Ubah data barang' : 'Barang baru' ?></h2>
                        <a class="link" href="<?= e(url(['page' => 'items'])) ?>">&larr; Kembali ke daftar</a>
                    </div>
                    <form method="post" class="form" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="item_save">
                        <input type="hidden" name="id" value="<?= e($isEdit ? $editItem['id'] : 0) ?>">

                        <div class="field-grid">
                            <div class="field">
                                <label for="kode">Kode Barang <span class="req">*</span></label>
                                <input type="text" id="kode" name="kode" value="<?= e($formKode) ?>" maxlength="30" required
                                       placeholder="mis. BRG-011" class="mono<?= isset($errors['kode']) ? ' is-invalid' : '' ?>">
                                <?php if (isset($errors['kode'])): ?><p class="field__error"><?= e($errors['kode']) ?></p><?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="satuan">Satuan <span class="req">*</span></label>
                                <input type="text" id="satuan" name="satuan" value="<?= e($formSatuan) ?>" maxlength="20" required
                                       list="satuan-umum" placeholder="pcs"<?= isset($errors['satuan']) ? ' class="is-invalid"' : '' ?>>
                                <datalist id="satuan-umum">
                                    <?php foreach ($satuanUmum as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?>
                                </datalist>
                                <?php if (isset($errors['satuan'])): ?><p class="field__error"><?= e($errors['satuan']) ?></p><?php endif; ?>
                            </div>
                        </div>

                        <div class="field">
                            <label for="nama">Nama Barang <span class="req">*</span></label>
                            <input type="text" id="nama" name="nama" value="<?= e($formNama) ?>" maxlength="150" required
                                   placeholder="mis. Baut Hex M12 x 60 mm"<?= isset($errors['nama']) ? ' class="is-invalid"' : '' ?>>
                            <?php if (isset($errors['nama'])): ?><p class="field__error"><?= e($errors['nama']) ?></p><?php endif; ?>
                        </div>

                        <div class="field-grid">
                            <div class="field">
                                <label for="stok_minimum">Stok Minimum <span class="req">*</span></label>
                                <input type="number" id="stok_minimum" name="stok_minimum" value="<?= e($formMinimum) ?>"
                                       min="0" step="1" required inputmode="numeric"<?= isset($errors['stok_minimum']) ? ' class="is-invalid"' : '' ?>>
                                <p class="field__hint">Peringatan muncul saat stok &le; nilai ini.</p>
                                <?php if (isset($errors['stok_minimum'])): ?><p class="field__error"><?= e($errors['stok_minimum']) ?></p><?php endif; ?>
                            </div>
                            <?php if ($isEdit): ?>
                                <div class="field">
                                    <label>Stok Saat Ini</label>
                                    <div class="readout">
                                        <strong class="mono"><?= e(nf((int) $editItem['stok'])) ?></strong>
                                        <span><?= e($editItem['satuan']) ?></span>
                                    </div>
                                    <p class="field__hint">Stok hanya berubah lewat transaksi masuk/keluar.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="form__foot">
                            <a class="btn" href="<?= e(url(['page' => 'items'])) ?>">Batal</a>
                            <button class="btn btn--primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Barang' ?></button>
                        </div>
                    </form>
                </section>

            <?php elseif ($page === 'movement'): ?>
                <?php $selItem = null; foreach ($items as $it) { if ((int) $it['id'] === $formItemId) { $selItem = $it; break; } } ?>
                <section class="panel panel--narrow">
                    <div class="panel__head">
                        <h2>Form transaksi stok</h2>
                        <a class="link" href="<?= e(url(['page' => 'history'])) ?>">Riwayat &rarr;</a>
                    </div>

                    <?php if (!$items): ?>
                        <div class="empty">
                            <p>Belum ada barang. Tambahkan master barang sebelum mencatat transaksi.</p>
                            <a class="btn btn--primary" href="<?= e(url(['page' => 'item-form'])) ?>">+ Tambah Barang</a>
                        </div>
                    <?php else: ?>
                    <form method="post" class="form" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="movement_add">

                        <div class="field">
                            <label>Jenis Transaksi <span class="req">*</span></label>
                            <div class="seg" role="radiogroup" aria-label="Jenis transaksi">
                                <label>
                                    <input type="radio" name="type" value="masuk" <?= $formType === 'masuk' ? 'checked' : '' ?>>
                                    <span class="seg__opt seg__opt--in">Stok Masuk</span>
                                </label>
                                <label>
                                    <input type="radio" name="type" value="keluar" <?= $formType === 'keluar' ? 'checked' : '' ?>>
                                    <span class="seg__opt seg__opt--out">Stok Keluar</span>
                                </label>
                            </div>
                            <?php if (isset($errors['type'])): ?><p class="field__error"><?= e($errors['type']) ?></p><?php endif; ?>
                        </div>

                        <div class="field">
                            <label for="item_id">Barang <span class="req">*</span></label>
                            <select id="item_id" name="item_id" required<?= isset($errors['item_id']) ? ' class="is-invalid"' : '' ?>>
                                <option value="">— Pilih barang —</option>
                                <?php foreach ($items as $it): ?>
                                    <option value="<?= e($it['id']) ?>" data-stok="<?= e($it['stok']) ?>" data-satuan="<?= e($it['satuan']) ?>"
                                        <?= (int) $it['id'] === $formItemId ? 'selected' : '' ?>>
                                        <?= e($it['kode'] . ' · ' . $it['nama']) ?> (stok: <?= e(nf((int) $it['stok'])) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['item_id'])): ?><p class="field__error"><?= e($errors['item_id']) ?></p><?php endif; ?>
                            <p class="field__hint" id="stok-info">
                                <?php if ($selItem): ?>
                                    Stok saat ini: <strong class="mono"><?= e(nf((int) $selItem['stok'])) ?></strong> <?= e($selItem['satuan']) ?>
                                <?php else: ?>
                                    Pilih barang untuk melihat stok saat ini.
                                <?php endif; ?>
                            </p>
                        </div>

                        <div class="field-grid">
                            <div class="field">
                                <label for="quantity">Jumlah <span class="req">*</span></label>
                                <div class="input-suffix">
                                    <input type="number" id="quantity" name="quantity" value="<?= e($formQty) ?>" min="1" step="1"
                                           inputmode="numeric" required placeholder="0"<?= isset($errors['quantity']) ? ' class="is-invalid"' : '' ?>>
                                    <span id="satuan-label"><?= e($selItem['satuan'] ?? 'satuan') ?></span>
                                </div>
                                <?php if (isset($errors['quantity'])): ?><p class="field__error"><?= e($errors['quantity']) ?></p><?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="note">Catatan</label>
                                <input type="text" id="note" name="note" value="<?= e($formNote) ?>" maxlength="255"
                                       placeholder="mis. Pemakaian lini produksi A"<?= isset($errors['note']) ? ' class="is-invalid"' : '' ?>>
                                <?php if (isset($errors['note'])): ?><p class="field__error"><?= e($errors['note']) ?></p><?php endif; ?>
                            </div>
                        </div>

                        <div class="form__foot">
                            <a class="btn" href="<?= e(url(['page' => 'dashboard'])) ?>">Batal</a>
                            <button class="btn btn--primary" type="submit">Simpan Transaksi</button>
                        </div>
                    </form>
                    <?php endif; ?>
                </section>

            <?php elseif ($page === 'history'): ?>
                <section class="panel">
                    <div class="panel__head">
                        <h2>Filter Riwayat</h2>
                        <span class="panel__note">Maks. 300 transaksi terakhir</span>
                    </div>
                    <form method="get" class="filter">
                        <input type="hidden" name="page" value="history">
                        <div class="field">
                            <label for="f-item">Barang</label>
                            <select id="f-item" name="item_id">
                                <option value="">Semua barang</option>
                                <?php foreach ($items as $it): ?>
                                    <option value="<?= e($it['id']) ?>" <?= (int) $it['id'] === $filterItem ? 'selected' : '' ?>>
                                        <?= e($it['kode'] . ' · ' . $it['nama']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="f-type">Tipe</label>
                            <select id="f-type" name="type">
                                <option value="">Semua tipe</option>
                                <option value="masuk" <?= $filterType === 'masuk' ? 'selected' : '' ?>>Stok Masuk</option>
                                <option value="keluar" <?= $filterType === 'keluar' ? 'selected' : '' ?>>Stok Keluar</option>
                            </select>
                        </div>
                        <div class="filter__actions">
                            <button class="btn btn--primary" type="submit">Terapkan</button>
                            <a class="btn" href="<?= e(url(['page' => 'history'])) ?>">Reset</a>
                        </div>
                    </form>
                </section>

                <section class="panel">
                    <div class="panel__head">
                        <h2>Log Pergerakan</h2>
                        <div class="summary">
                            <span class="summary__item summary__item--in">Masuk <strong class="mono"><?= e(nf($totMasuk)) ?></strong></span>
                            <span class="summary__item summary__item--out">Keluar <strong class="mono"><?= e(nf($totKeluar)) ?></strong></span>
                        </div>
                    </div>
                    <?php if (!$movements): ?>
                        <div class="empty">
                            <span class="empty__mark">0</span>
                            <p>Tidak ada transaksi yang cocok dengan filter.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Waktu</th>
                                        <th>Kode</th>
                                        <th>Barang</th>
                                        <th>Tipe</th>
                                        <th class="num">Jumlah</th>
                                        <th>Catatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($movements as $m): ?>
                                    <tr>
                                        <td class="mono nowrap"><?= e(tgl($m['created_at'])) ?></td>
                                        <td class="mono"><?= e($m['kode']) ?></td>
                                        <td><?= e($m['nama']) ?></td>
                                        <td><?= $m['type'] === 'masuk' ? '<span class="badge badge--ok">MASUK</span>' : '<span class="badge badge--warn">KELUAR</span>' ?></td>
                                        <td class="num mono <?= $m['type'] === 'masuk' ? 'text-in' : 'text-out' ?>">
                                            <?= $m['type'] === 'masuk' ? '+' : '&minus;' ?><?= e(nf((int) $m['quantity'])) ?> <span class="sub"><?= e($m['satuan']) ?></span>
                                        </td>
                                        <td class="sub"><?= e($m['note'] !== '' ? $m['note'] : '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </main>

        <footer class="footer">
            <span>&copy; 2026 Muhammad Faza Husnan — <a href="https://github.com/fazasync" target="_blank" rel="noopener">https://github.com/fazasync</a></span>
            <span class="footer__meta">Inventaris Gudang · PHP Native + MySQLi</span>
        </footer>
    </div>
</div>
<script src="assets/js/app.js"></script>
</body>
</html>
