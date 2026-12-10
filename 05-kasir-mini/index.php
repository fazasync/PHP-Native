<?php
declare(strict_types=1);

session_start();

require __DIR__ . '/config/database.php';
require __DIR__ . '/src/helpers.php';

$page = (string) ($_GET['page'] ?? 'dashboard');
$allowed = ['dashboard', 'produk', 'transaksi', 'riwayat', 'struk'];
if (!in_array($page, $allowed, true)) {
    $page = '404';
}

/* ---------------------------------------------------------------- POST */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'produk-simpan') {
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $id = $id === false ? 0 : $id;
        $nama = trim((string) ($_POST['nama'] ?? ''));
        $harga = filter_var($_POST['harga'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $stok = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        if ($nama === '' || strlen($nama) > 150 || $harga === false || $stok === false) {
            flash('danger', 'Data produk tidak valid. Nama wajib diisi, harga dan stok harus angka ≥ 0.');
            redirect(url('produk', $id > 0 ? ['edit' => $id] : []));
        }

        if ($id > 0) {
            $stmt = db()->prepare('UPDATE products SET nama = ?, harga = ?, stok = ? WHERE id = ?');
            $stmt->bind_param('siii', $nama, $harga, $stok, $id);
            $stmt->execute();
            flash('success', 'Produk "' . $nama . '" diperbarui.');
        } else {
            $stmt = db()->prepare('INSERT INTO products (nama, harga, stok) VALUES (?, ?, ?)');
            $stmt->bind_param('sii', $nama, $harga, $stok);
            $stmt->execute();
            flash('success', 'Produk "' . $nama . '" ditambahkan.');
        }
        redirect(url('produk'));
    }

    if ($action === 'produk-hapus') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            flash('danger', 'Produk tidak ditemukan.');
            redirect(url('produk'));
        }

        $stmt = db()->prepare('SELECT nama, (SELECT COUNT(*) FROM transaction_items WHERE product_id = ?) AS dipakai FROM products WHERE id = ?');
        $stmt->bind_param('ii', $id, $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if (!$row) {
            flash('danger', 'Produk tidak ditemukan.');
        } elseif ((int) $row['dipakai'] > 0) {
            flash('danger', 'Produk "' . $row['nama'] . '" sudah muncul di riwayat transaksi, tidak bisa dihapus. Ubah stoknya saja.');
        } else {
            $stmt = db()->prepare('DELETE FROM products WHERE id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            flash('success', 'Produk "' . $row['nama'] . '" dihapus.');
        }
        redirect(url('produk'));
    }

    if ($action === 'transaksi-simpan') {
        $qtys = $_POST['qty'] ?? [];
        if (!is_array($qtys)) {
            $qtys = [];
        }

        $items = [];
        foreach ($qtys as $pid => $rawQty) {
            $pid = (int) $pid;
            if ($pid < 1) {
                continue;
            }
            $qty = filter_var($rawQty, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($qty === false) {
                continue; // baris kosong atau nol dilewati
            }

            $stmt = db()->prepare('SELECT id, nama, harga, stok FROM products WHERE id = ?');
            $stmt->bind_param('i', $pid);
            $stmt->execute();
            $product = $stmt->get_result()->fetch_assoc();

            if (!$product) {
                flash('danger', 'Ada produk yang tidak ditemukan. Muat ulang halaman.');
                redirect(url('transaksi'));
            }
            if ($qty > (int) $product['stok']) {
                flash('danger', 'Stok "' . $product['nama'] . '" tidak cukup (tersisa ' . $product['stok'] . ').');
                redirect(url('transaksi'));
            }

            $items[] = [
                'id' => (int) $product['id'],
                'nama' => $product['nama'],
                'harga' => (int) $product['harga'],
                'qty' => $qty,
                'subtotal' => (int) $product['harga'] * $qty,
            ];
        }

        if (!$items) {
            flash('danger', 'Keranjang masih kosong. Isi qty minimal satu produk.');
            redirect(url('transaksi'));
        }

        $total = (int) array_sum(array_column($items, 'subtotal'));
        $bayarRaw = trim((string) ($_POST['bayar'] ?? ''));
        $bayar = $bayarRaw === ''
            ? $total
            : filter_var($bayarRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => $total]]);

        if ($bayar === false) {
            flash('danger', 'Nominal bayar tidak valid atau kurang dari total ' . rupiah($total) . '.');
            redirect(url('transaksi'));
        }
        $kembali = $bayar - $total;

        $db = db();
        $db->begin_transaction();
        try {
            foreach ($items as $item) {
                // Guard stok di level query: aman dari perubahan stok bersamaan.
                $stmt = $db->prepare('UPDATE products SET stok = stok - ? WHERE id = ? AND stok >= ?');
                $stmt->bind_param('iii', $item['qty'], $item['id'], $item['qty']);
                $stmt->execute();
                if ($stmt->affected_rows !== 1) {
                    throw new RuntimeException('Stok "' . $item['nama'] . '" berubah saat transaksi. Ulangi.');
                }
            }

            $kode = 'TRX-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $stmt = $db->prepare('INSERT INTO transactions (kode, total, bayar, kembali) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('siii', $kode, $total, $bayar, $kembali);
            $stmt->execute();
            $trxId = (int) $db->insert_id;

            $stmt = $db->prepare('INSERT INTO transaction_items (transaction_id, product_id, nama_produk, harga, qty, subtotal) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($items as $item) {
                $stmt->bind_param('iisiii', $trxId, $item['id'], $item['nama'], $item['harga'], $item['qty'], $item['subtotal']);
                $stmt->execute();
            }

            $db->commit();
        } catch (Throwable $ex) {
            $db->rollback();
            flash('danger', $ex instanceof RuntimeException ? $ex->getMessage() : 'Transaksi gagal disimpan. Coba lagi.');
            redirect(url('transaksi'));
        }

        flash('success', 'Transaksi ' . $kode . ' tersimpan.');
        redirect(url('struk', ['id' => $trxId]));
    }

    flash('danger', 'Aksi tidak dikenali.');
    redirect(url('dashboard'));
}

/* ------------------------------------------------------------- LAYOUT */

function page_head(string $title, string $active): void
{
    ?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Kasir Mini</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= e(url('dashboard')) ?>">Kasir<span>//</span>Mini</a>
    <nav class="nav">
        <a class="nav__link<?= $active === 'dashboard' ? ' is-active' : '' ?>" href="<?= e(url('dashboard')) ?>">Dasbor</a>
        <a class="nav__link<?= $active === 'transaksi' ? ' is-active' : '' ?>" href="<?= e(url('transaksi')) ?>">Transaksi Baru</a>
        <a class="nav__link<?= $active === 'riwayat' ? ' is-active' : '' ?>" href="<?= e(url('riwayat')) ?>">Riwayat</a>
        <a class="nav__link<?= $active === 'produk' ? ' is-active' : '' ?>" href="<?= e(url('produk')) ?>">Produk</a>
    </nav>
    <div class="topbar__status"><span class="dot"></span>Shift aktif</div>
</header>

<main class="wrap">
<?php foreach (flashes() as $f): ?>
    <div class="flash flash--<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
<?php endforeach; ?>
<?php
}

function page_foot(): void
{
    ?>
</main>

<footer class="footer">
    © 2026 Muhammad Faza Husnan - <a href="https://github.com/fazasync" target="_blank" rel="noopener">https://github.com/fazasync</a>
</footer>

<script src="assets/js/app.js"></script>
</body>
</html>
<?php
}

/* ----------------------------------------------------------- ROUTING */

if ($page === 'dashboard') {
    $produkCount = (int) db()->query('SELECT COUNT(*) FROM products')->fetch_row()[0];
    $today = db()->query('SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS omzet FROM transactions WHERE DATE(created_at) = CURDATE()')->fetch_assoc();
    $lowStock = db()->query('SELECT id, nama, stok FROM products WHERE stok <= 10 ORDER BY stok ASC, nama ASC LIMIT 8')->fetch_all(MYSQLI_ASSOC);
    $recent = db()->query('SELECT id, kode, total, created_at FROM transactions ORDER BY id DESC LIMIT 6')->fetch_all(MYSQLI_ASSOC);

    page_head('Dasbor', 'dashboard');
    ?>
    <div class="page-head">
        <div>
            <p class="eyebrow">Ringkasan hari ini</p>
            <h1>Dasbor Kasir</h1>
        </div>
        <a class="btn btn--primary" href="<?= e(url('transaksi')) ?>">+ Transaksi Baru</a>
    </div>

    <section class="stats">
        <article class="stat stat--accent">
            <span class="stat__label">Omzet hari ini</span>
            <strong class="stat__value num"><?= e(rupiah((int) $today['omzet'])) ?></strong>
            <span class="stat__hint"><?= (int) $today['n'] ?> transaksi selesai</span>
        </article>
        <article class="stat">
            <span class="stat__label">Transaksi hari ini</span>
            <strong class="stat__value num"><?= (int) $today['n'] ?></strong>
            <span class="stat__hint">Sejak 00:00</span>
        </article>
        <article class="stat">
            <span class="stat__label">Produk terdaftar</span>
            <strong class="stat__value num"><?= $produkCount ?></strong>
            <span class="stat__hint">Total item menu</span>
        </article>
        <article class="stat<?= $lowStock ? ' stat--warn' : '' ?>">
            <span class="stat__label">Stok perlu dicek</span>
            <strong class="stat__value num"><?= count($lowStock) ?></strong>
            <span class="stat__hint">Stok ≤ 10</span>
        </article>
    </section>

    <div class="grid-2">
        <section class="panel">
            <div class="panel__head">
                <h2>Transaksi terakhir</h2>
                <a class="link" href="<?= e(url('riwayat')) ?>">Lihat semua</a>
            </div>
            <?php if (!$recent): ?>
                <p class="empty">Belum ada transaksi. Mulai dari tombol <b>Transaksi Baru</b>.</p>
            <?php else: ?>
                <table class="table table--compact">
                    <thead><tr><th>Kode</th><th>Waktu</th><th class="ta-r">Total</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $t): ?>
                        <tr>
                            <td class="mono"><?= e($t['kode']) ?></td>
                            <td class="muted"><?= e(tgl($t['created_at'])) ?></td>
                            <td class="ta-r num strong"><?= e(rupiah((int) $t['total'])) ?></td>
                            <td class="ta-r"><a class="link" href="<?= e(url('struk', ['id' => $t['id']])) ?>">Struk</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel__head">
                <h2>Stok kritis</h2>
                <a class="link" href="<?= e(url('produk')) ?>">Kelola</a>
            </div>
            <?php if (!$lowStock): ?>
                <p class="empty">Semua stok aman. Tidak ada yang di bawah 10.</p>
            <?php else: ?>
                <ul class="list">
                <?php foreach ($lowStock as $p): ?>
                    <li class="list__item">
                        <span><?= e($p['nama']) ?></span>
                        <span class="badge <?= (int) $p['stok'] === 0 ? 'badge--danger' : 'badge--warn' ?>"><?= (int) $p['stok'] ?> tersisa</span>
                    </li>
                <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
    <?php
    page_foot();
    exit;
}

if ($page === 'produk') {
    $editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $edit = null;
    if ($editId) {
        $stmt = db()->prepare('SELECT id, nama, harga, stok FROM products WHERE id = ?');
        $stmt->bind_param('i', $editId);
        $stmt->execute();
        $edit = $stmt->get_result()->fetch_assoc() ?: null;
    }
    $products = db()->query('SELECT id, nama, harga, stok FROM products ORDER BY nama ASC')->fetch_all(MYSQLI_ASSOC);

    page_head('Produk', 'produk');
    ?>
    <div class="page-head">
        <div>
            <p class="eyebrow">Master data</p>
            <h1>Produk</h1>
        </div>
        <a class="btn btn--ghost" href="<?= e(url('transaksi')) ?>">Buka Kasir</a>
    </div>

    <div class="grid-side">
        <section class="panel">
            <div class="panel__head">
                <h2><?= $edit ? 'Ubah produk' : 'Tambah produk' ?></h2>
                <?php if ($edit): ?><a class="link" href="<?= e(url('produk')) ?>">Batal</a><?php endif; ?>
            </div>
            <form method="post" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="produk-simpan">
                <input type="hidden" name="id" value="<?= $edit ? (int) $edit['id'] : 0 ?>">

                <label class="field">
                    <span>Nama produk</span>
                    <input type="text" name="nama" maxlength="150" required value="<?= e($edit['nama'] ?? '') ?>" placeholder="mis. Kopi Susu">
                </label>
                <div class="form__row">
                    <label class="field">
                        <span>Harga (Rp)</span>
                        <input type="number" name="harga" min="0" step="100" required value="<?= e($edit['harga'] ?? '') ?>" placeholder="15000">
                    </label>
                    <label class="field">
                        <span>Stok</span>
                        <input type="number" name="stok" min="0" step="1" required value="<?= e($edit['stok'] ?? '') ?>" placeholder="20">
                    </label>
                </div>
                <button class="btn btn--primary btn--block" type="submit"><?= $edit ? 'Simpan perubahan' : 'Tambah produk' ?></button>
            </form>
        </section>

        <section class="panel">
            <div class="panel__head">
                <h2>Daftar produk</h2>
                <span class="muted small"><?= count($products) ?> item</span>
            </div>
            <?php if (!$products): ?>
                <p class="empty">Belum ada produk. Tambahkan lewat form di samping.</p>
            <?php else: ?>
                <table class="table">
                    <thead><tr><th>Produk</th><th class="ta-r">Harga</th><th class="ta-r">Stok</th><th class="ta-r">Aksi</th></tr></thead>
                    <tbody>
                    <?php foreach ($products as $p): ?>
                        <?php
                        $stok = (int) $p['stok'];
                        $badge = $stok === 0 ? 'badge--danger' : ($stok <= 10 ? 'badge--warn' : 'badge--ok');
                        ?>
                        <tr>
                            <td class="strong"><?= e($p['nama']) ?></td>
                            <td class="ta-r num"><?= e(rupiah((int) $p['harga'])) ?></td>
                            <td class="ta-r"><span class="badge <?= $badge ?>"><?= $stok ?></span></td>
                            <td class="ta-r nowrap">
                                <a class="btn btn--tiny btn--ghost" href="<?= e(url('produk', ['edit' => $p['id']])) ?>">Ubah</a>
                                <form method="post" class="inline" data-confirm="Hapus produk &quot;<?= e($p['nama']) ?>&quot;?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="produk-hapus">
                                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                    <button class="btn btn--tiny btn--danger" type="submit">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </div>
    <?php
    page_foot();
    exit;
}

if ($page === 'transaksi') {
    $products = db()->query('SELECT id, nama, harga, stok FROM products WHERE stok > 0 ORDER BY nama ASC')->fetch_all(MYSQLI_ASSOC);

    page_head('Transaksi Baru', 'transaksi');
    ?>
    <div class="page-head">
        <div>
            <p class="eyebrow">Meja kasir</p>
            <h1>Transaksi Baru</h1>
        </div>
        <span class="muted small"><?= count($products) ?> produk siap jual</span>
    </div>

    <?php if (!$products): ?>
        <section class="panel">
            <p class="empty">Tidak ada produk dengan stok tersedia. <a class="link" href="<?= e(url('produk')) ?>">Tambah stok produk</a> dulu.</p>
        </section>
    <?php else: ?>
    <form method="post" class="pos" data-pos>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="transaksi-simpan">

        <section class="panel pos__list">
            <div class="panel__head">
                <h2>Pilih produk</h2>
                <input class="pos__search" type="search" placeholder="Cari produk…" data-filter aria-label="Cari produk">
            </div>
            <div class="pos__rows">
            <?php foreach ($products as $p): ?>
                <label class="pos-row" data-row>
                    <span class="pos-row__info">
                        <span class="pos-row__name"><?= e($p['nama']) ?></span>
                        <span class="pos-row__meta"><?= e(rupiah((int) $p['harga'])) ?> · stok <?= (int) $p['stok'] ?></span>
                    </span>
                    <input class="pos-row__qty num" type="number" name="qty[<?= (int) $p['id'] ?>]"
                           min="0" max="<?= (int) $p['stok'] ?>" step="1" inputmode="numeric"
                           placeholder="0" value="" data-price="<?= (int) $p['harga'] ?>"
                           aria-label="Qty <?= e($p['nama']) ?>">
                    <span class="pos-row__sub num" data-line>Rp 0</span>
                </label>
            <?php endforeach; ?>
            </div>
        </section>

        <aside class="panel pos__cart">
            <div class="cart">
                <p class="eyebrow">Ringkasan</p>
                <div class="cart__total num" data-total>Rp 0</div>
                <p class="cart__count" data-count>0 item</p>

                <label class="field cart__field">
                    <span>Uang diterima</span>
                    <input class="num" type="number" name="bayar" min="0" step="500" inputmode="numeric" placeholder="0" data-bayar>
                </label>

                <div class="cart__change">
                    <span>Kembalian</span>
                    <strong class="num" data-change>Rp 0</strong>
                </div>

                <button class="btn btn--primary btn--block btn--big" type="submit">Bayar &amp; Simpan</button>
                <p class="cart__note">Total dihitung ulang di server. Stok dicek saat menyimpan.</p>
            </div>
        </aside>
    </form>
    <?php endif; ?>
    <?php
    page_foot();
    exit;
}

if ($page === 'riwayat') {
    $rows = db()->query(
        'SELECT t.id, t.kode, t.total, t.bayar, t.created_at, COALESCE(SUM(i.qty), 0) AS items
         FROM transactions t
         LEFT JOIN transaction_items i ON i.transaction_id = t.id
         GROUP BY t.id
         ORDER BY t.id DESC
         LIMIT 100'
    )->fetch_all(MYSQLI_ASSOC);

    page_head('Riwayat', 'riwayat');
    ?>
    <div class="page-head">
        <div>
            <p class="eyebrow">Buku kas</p>
            <h1>Riwayat Transaksi</h1>
        </div>
        <a class="btn btn--primary" href="<?= e(url('transaksi')) ?>">+ Transaksi Baru</a>
    </div>

    <section class="panel">
        <?php if (!$rows): ?>
            <p class="empty">Belum ada transaksi tercatat.</p>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Kode</th><th>Waktu</th><th class="ta-r">Item</th><th class="ta-r">Total</th><th class="ta-r">Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $t): ?>
                    <tr>
                        <td class="mono strong"><?= e($t['kode']) ?></td>
                        <td class="muted"><?= e(tgl($t['created_at'])) ?></td>
                        <td class="ta-r num"><?= (int) $t['items'] ?></td>
                        <td class="ta-r num strong"><?= e(rupiah((int) $t['total'])) ?></td>
                        <td class="ta-r"><a class="btn btn--tiny btn--ghost" href="<?= e(url('struk', ['id' => $t['id']])) ?>">Lihat struk</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="muted small table__note">Menampilkan maksimal 100 transaksi terakhir.</p>
        <?php endif; ?>
    </section>
    <?php
    page_foot();
    exit;
}

if ($page === 'struk') {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $trx = null;
    $items = [];

    if ($id) {
        $stmt = db()->prepare('SELECT id, kode, total, bayar, kembali, created_at FROM transactions WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $trx = $stmt->get_result()->fetch_assoc();
        if ($trx) {
            $stmt = db()->prepare('SELECT nama_produk, harga, qty, subtotal FROM transaction_items WHERE transaction_id = ? ORDER BY id ASC');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        }
    }

    page_head('Struk', 'riwayat');

    if (!$trx) {
        ?>
        <div class="page-head"><div><p class="eyebrow">404</p><h1>Struk tidak ditemukan</h1></div></div>
        <section class="panel"><p class="empty">Transaksi yang Anda cari tidak ada. <a class="link" href="<?= e(url('riwayat')) ?>">Kembali ke riwayat</a>.</p></section>
        <?php
        page_foot();
        exit;
    }
    ?>
    <div class="page-head no-print">
        <div>
            <p class="eyebrow">Transaksi <?= e($trx['kode']) ?></p>
            <h1>Struk Pembayaran</h1>
        </div>
        <div class="page-head__actions">
            <button class="btn btn--primary" type="button" data-print>Cetak struk</button>
            <a class="btn btn--ghost" href="<?= e(url('riwayat')) ?>">Riwayat</a>
        </div>
    </div>

    <div class="receipt-wrap">
        <article class="receipt">
            <div class="receipt__brand">KASIR//MINI</div>
            <p class="receipt__sub">Struk Pembayaran</p>
            <div class="receipt__rule"></div>
            <div class="receipt__meta"><span>No.</span><b><?= e($trx['kode']) ?></b></div>
            <div class="receipt__meta"><span>Tanggal</span><b><?= e(tgl($trx['created_at'])) ?></b></div>
            <div class="receipt__meta"><span>Kasir</span><b>Shift Aktif</b></div>
            <div class="receipt__rule"></div>

            <table class="receipt__items">
                <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td>
                            <span class="receipt__item"><?= e($it['nama_produk']) ?></span>
                            <span class="receipt__calc"><?= (int) $it['qty'] ?> x <?= e(rupiah((int) $it['harga'])) ?></span>
                        </td>
                        <td class="receipt__amount"><?= e(rupiah((int) $it['subtotal'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <div class="receipt__rule"></div>
            <div class="receipt__meta receipt__meta--total"><span>TOTAL</span><b><?= e(rupiah((int) $trx['total'])) ?></b></div>
            <div class="receipt__meta"><span>Bayar</span><b><?= e(rupiah((int) $trx['bayar'])) ?></b></div>
            <div class="receipt__meta"><span>Kembali</span><b><?= e(rupiah((int) $trx['kembali'])) ?></b></div>
            <div class="receipt__rule"></div>
            <p class="receipt__thanks">Terima kasih sudah mampir.<br>Barang yang sudah dibeli tidak dapat ditukar.</p>
            <div class="receipt__code"><?= e($trx['kode']) ?></div>
        </article>
    </div>
    <?php
    page_foot();
    exit;
}

http_response_code(404);
page_head('Tidak ditemukan', '');
?>
<div class="page-head"><div><p class="eyebrow">404</p><h1>Halaman tidak ditemukan</h1></div></div>
<section class="panel"><p class="empty"><a class="link" href="<?= e(url('dashboard')) ?>">Kembali ke dasbor</a>.</p></section>
<?php
page_foot();
