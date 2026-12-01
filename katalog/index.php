<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$allowed_categories = ['semua', 'layanan', 'suku_cadang'];
$kategori = trim((string) ($_GET['kategori'] ?? $_POST['redirect_kategori'] ?? 'semua'));
if (!in_array($kategori, $allowed_categories, true)) {
    $kategori = 'semua';
}
$q = trim((string) ($_GET['q'] ?? $_POST['redirect_q'] ?? ''));

function katalog_redirect_path(string $kategori, string $q): string
{
    $params = [];
    if ($kategori !== 'semua') {
        $params['kategori'] = $kategori;
    }
    if ($q !== '') {
        $params['q'] = $q;
    }
    return 'katalog/index.php' . ($params !== [] ? '?' . http_build_query($params) : '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn instanceof mysqli && $db_connection_error === null) {
    $action = trim((string) ($_POST['action'] ?? ''));
    if ($action === 'restock') {
        if (!verify_csrf($_POST['csrf_token'] ?? null)) {
            set_flash('error', 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.', 'Permintaan Ditolak');
            redirect(katalog_redirect_path($kategori, $q));
        }

        $kode_item = trim((string) ($_POST['kode_item'] ?? ''));
        $qty_raw = trim((string) ($_POST['qty_masuk'] ?? ''));

        if ($kode_item === '') {
            set_flash('error', 'Kode suku cadang tidak valid.', 'Validasi Restock');
            redirect(katalog_redirect_path($kategori, $q));
        }
        if ($qty_raw === '' || !ctype_digit($qty_raw) || (int) $qty_raw <= 0) {
            set_flash('error', 'Jumlah restock (qty_masuk) harus berupa bilangan bulat lebih dari 0.', 'Validasi Restock');
            redirect(katalog_redirect_path($kategori, $q));
        }
        $qty_masuk = (int) $qty_raw;

        $in_tx = false;
        try {
            $conn->begin_transaction();
            $in_tx = true;

            $part = db_select_one(
                $conn,
                "SELECT sc.kode_item, ik.nama_item, sc.stok
                 FROM SUKU_CADANG sc
                 JOIN ITEM_KATALOG ik ON ik.kode_item = sc.kode_item
                 WHERE sc.kode_item = ?
                 FOR UPDATE",
                's',
                [$kode_item]
            );
            if ($part === null) {
                throw new RuntimeException('Item "' . $kode_item . '" bukan merupakan suku cadang terdaftar.');
            }

            $stmt = $conn->prepare('UPDATE SUKU_CADANG SET stok = stok + ? WHERE kode_item = ?');
            $stmt->bind_param('is', $qty_masuk, $kode_item);
            $stmt->execute();
            $stmt->close();

            $stok_baru = (int) $part['stok'] + $qty_masuk;
            $conn->commit();
            $in_tx = false;

            set_flash(
                'success',
                'Restock ' . $part['nama_item'] . ' (' . $kode_item . ') sebanyak +' . $qty_masuk
                . ' unit berhasil. Stok kini ' . $stok_baru . ' unit.',
                'Stok Diperbarui'
            );
        } catch (mysqli_sql_exception $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', format_db_error($e), 'Gagal Melakukan Restock');
        } catch (RuntimeException $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', $e->getMessage(), 'Gagal Melakukan Restock');
        }
        redirect(katalog_redirect_path($kategori, $q));
    }
}

$active_cabang = ($conn instanceof mysqli && $db_connection_error === null) ? get_active_cabang($conn) : null;
$active_cabang_id = $active_cabang !== null ? (string) $active_cabang['id_cabang'] : '';

$page_title = 'Katalog & Stok';
$active_menu = 'katalog';
$page_subtitle = $active_cabang !== null
    ? 'Katalog jasa, stok gudang pusat, dan pemakaian item cabang ' . $active_cabang['nama_cabang']
    : 'Katalog jasa layanan, stok gudang pusat, dan pemakaian seluruh cabang';
$topbar_action = null;

$stats = [
    'total_item' => 0,
    'total_layanan' => 0,
    'total_suku_cadang' => 0,
    'stok_menipis' => 0,
    'total_pemakaian' => 0,
];
$katalog_rows = [];
$query_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $row_stats = db_select_one(
            $conn,
            "SELECT
                (SELECT COUNT(*) FROM ITEM_KATALOG) AS total_item,
                (SELECT COUNT(*) FROM LAYANAN) AS total_layanan,
                (SELECT COUNT(*) FROM SUKU_CADANG) AS total_suku_cadang,
                (SELECT COUNT(*) FROM SUKU_CADANG WHERE stok <= 30) AS stok_menipis,
                (SELECT COALESCE(SUM(isv.qty), 0)
                 FROM ITEM_SERVIS isv
                 JOIN SERVICE_ORDER so ON so.id_so = isv.id_so
                 WHERE (? = '' OR so.id_cabang = ?)) AS total_pemakaian",
            'ss',
            [$active_cabang_id, $active_cabang_id]
        );
        if ($row_stats !== null) {
            $stats = [
                'total_item' => (int) $row_stats['total_item'],
                'total_layanan' => (int) $row_stats['total_layanan'],
                'total_suku_cadang' => (int) $row_stats['total_suku_cadang'],
                'stok_menipis' => (int) $row_stats['stok_menipis'],
                'total_pemakaian' => (int) $row_stats['total_pemakaian'],
            ];
        }

        $like = '%' . $q . '%';
        $katalog_rows = db_select(
            $conn,
            "SELECT ik.kode_item,
                    ik.nama_item,
                    ik.harga_standar,
                    CASE
                        WHEN sc.kode_item IS NOT NULL THEN 'Suku Cadang'
                        WHEN l.kode_item IS NOT NULL THEN 'Layanan'
                        ELSE 'Katalog'
                    END AS jenis,
                    l.durasi_menit,
                    sc.stok,
                    COALESCE(u.total_dipakai, 0) AS total_dipakai
             FROM ITEM_KATALOG ik
             LEFT JOIN LAYANAN l ON l.kode_item = ik.kode_item
             LEFT JOIN SUKU_CADANG sc ON sc.kode_item = ik.kode_item
             LEFT JOIN (
                 SELECT isv.kode_item, SUM(isv.qty) AS total_dipakai
                 FROM ITEM_SERVIS isv
                 JOIN SERVICE_ORDER so ON so.id_so = isv.id_so
                 WHERE (? = '' OR so.id_cabang = ?)
                 GROUP BY isv.kode_item
             ) u ON u.kode_item = ik.kode_item
             WHERE (? = 'semua'
                    OR (? = 'layanan' AND l.kode_item IS NOT NULL)
                    OR (? = 'suku_cadang' AND sc.kode_item IS NOT NULL))
               AND (? = '' OR ik.kode_item LIKE ? OR ik.nama_item LIKE ?)
             ORDER BY jenis ASC, ik.kode_item ASC",
            'ssssssss',
            [$active_cabang_id, $active_cabang_id, $kategori, $kategori, $kategori, $q, $like, $like]
        );
    } catch (mysqli_sql_exception $e) {
        $query_error = format_db_error($e);
    }
}

require_once dirname(__DIR__) . '/layout/header.php';
?>

<?php if ($query_error !== null): ?>
    <div class="flash-alert flash-error" role="alert">
        <div class="flash-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
        </div>
        <div class="flash-body">
            <strong class="flash-title">Gagal Memuat Katalog &amp; Stok</strong>
            <p class="flash-text"><?= h($query_error) ?></p>
        </div>
    </div>
<?php endif; ?>

<section class="summary-strip" aria-label="Ringkasan katalog dan stok">
    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Total Item Katalog</p>
            <p class="summary-tile-value"><?= $stats['total_item'] ?></p>
        </div>
        <span class="metric-tag metric-tag--blue"><?= $stats['total_layanan'] ?> Layanan &middot; <?= $stats['total_suku_cadang'] ?> Part</span>
    </article>

    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Total Pemakaian Item</p>
            <p class="summary-tile-value"><?= $stats['total_pemakaian'] ?> Unit</p>
        </div>
        <span class="metric-tag<?= $active_cabang !== null ? ' metric-tag--blue' : '' ?>">
            <?= $active_cabang !== null ? 'Cabang ' . h($active_cabang['nama_cabang']) : 'Semua Cabang' ?>
        </span>
    </article>

    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Stok Gudang Pusat Menipis (&le; 30)</p>
            <p class="summary-tile-value"><?= $stats['stok_menipis'] ?> Item</p>
        </div>
        <span class="metric-tag <?= $stats['stok_menipis'] > 0 ? 'metric-tag--amber' : 'metric-tag--emerald' ?>">
            <?= $stats['stok_menipis'] > 0 ? 'Perlu Restock' : 'Stok Aman' ?>
        </span>
    </article>
</section>

<section class="panel-card" aria-label="Daftar item katalog layanan dan suku cadang">
    <div class="panel-toolbar">
        <div class="filter-pills" role="navigation" aria-label="Filter kategori katalog">
            <a
                href="<?= h(app_url(katalog_redirect_path('semua', $q))) ?>"
                class="filter-pill<?= $kategori === 'semua' ? ' is-active' : '' ?>"
                <?= $kategori === 'semua' ? 'aria-current="true"' : '' ?>
            >
                <span>Semua</span>
                <span class="filter-count"><?= $stats['total_item'] ?></span>
            </a>
            <a
                href="<?= h(app_url(katalog_redirect_path('layanan', $q))) ?>"
                class="filter-pill<?= $kategori === 'layanan' ? ' is-active' : '' ?>"
                <?= $kategori === 'layanan' ? 'aria-current="true"' : '' ?>
            >
                <span>Layanan</span>
                <span class="filter-count"><?= $stats['total_layanan'] ?></span>
            </a>
            <a
                href="<?= h(app_url(katalog_redirect_path('suku_cadang', $q))) ?>"
                class="filter-pill<?= $kategori === 'suku_cadang' ? ' is-active' : '' ?>"
                <?= $kategori === 'suku_cadang' ? 'aria-current="true"' : '' ?>
            >
                <span>Suku Cadang</span>
                <span class="filter-count"><?= $stats['total_suku_cadang'] ?></span>
            </a>
        </div>

        <form method="GET" action="<?= h(app_url('katalog/index.php')) ?>" class="search-form" role="search">
            <?php if ($kategori !== 'semua'): ?>
                <input type="hidden" name="kategori" value="<?= h($kategori) ?>">
            <?php endif; ?>
            <label class="sr-only" for="q-katalog">Cari item katalog berdasarkan kode atau nama</label>
            <div class="search-input-wrap">
                <svg class="search-input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                </svg>
                <input
                    type="search"
                    id="q-katalog"
                    name="q"
                    class="search-input"
                    value="<?= h($q) ?>"
                    placeholder="Cari kode (J01/S01) atau nama item..."
                    autocomplete="off"
                >
            </div>
            <button type="submit" class="btn-ghost">Cari</button>
            <?php if ($q !== '' || $kategori !== 'semua'): ?>
                <a href="<?= h(app_url('katalog/index.php')) ?>" class="btn-outline-sm">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($katalog_rows === []): ?>
        <div class="empty-state">
            <p class="empty-state-title">Item katalog tidak ditemukan</p>
            <p class="empty-state-desc">Tidak ada layanan atau suku cadang yang sesuai filter kategori atau pencarian saat ini.</p>
            <a href="<?= h(app_url('katalog/index.php')) ?>" class="btn-outline-sm">Tampilkan Semua Item</a>
        </div>
    <?php else: ?>
        <div class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Kode &amp; Nama Item</th>
                        <th scope="col">Kategori</th>
                        <th scope="col" class="num-cell">Harga Standar</th>
                        <th scope="col">Durasi / Stok Pusat</th>
                        <th scope="col" class="num-cell">Dipakai (<?= $active_cabang !== null ? h($active_cabang['nama_cabang']) : 'Semua Cabang' ?>)</th>
                        <th scope="col">Restock Suku Cadang</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($katalog_rows as $row):
                        $is_part = ($row['jenis'] === 'Suku Cadang');
                        $stok = $is_part ? (int) $row['stok'] : null;
                        $menipis = $is_part && $stok <= 30;
                    ?>
                        <tr>
                            <td>
                                <span class="code-chip"><?= h($row['kode_item']) ?></span>
                                <span class="cell-primary" style="margin-top: 3px;"><?= h($row['nama_item']) ?></span>
                            </td>
                            <td>
                                <span class="count-pill<?= $is_part ? ' count-pill--active' : '' ?>">
                                    <?= h($row['jenis']) ?>
                                </span>
                            </td>
                            <td class="num-cell">
                                <strong><?= h(format_rupiah($row['harga_standar'])) ?></strong>
                            </td>
                            <td>
                                <?php if ($is_part): ?>
                                    <?php if ($menipis): ?>
                                        <span class="status-badge status-badge--stok">Sisa <?= $stok ?> &middot; Menipis</span>
                                    <?php else: ?>
                                        <span class="status-badge status-badge--selesai"><?= $stok ?> unit</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="cell-primary"><?= (int) $row['durasi_menit'] ?> menit</span>
                                    <span class="cell-secondary">Estimasi pengerjaan</span>
                                <?php endif; ?>
                            </td>
                            <td class="num-cell">
                                <strong><?= (int) $row['total_dipakai'] ?></strong>
                                <span class="cell-secondary"><?= $is_part ? 'unit' : 'kali' ?></span>
                            </td>
                            <td>
                                <?php if ($is_part): ?>
                                    <form method="POST" action="<?= h(app_url('katalog/index.php')) ?>" class="restock-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="restock">
                                        <input type="hidden" name="kode_item" value="<?= h($row['kode_item']) ?>">
                                        <input type="hidden" name="redirect_kategori" value="<?= h($kategori) ?>">
                                        <input type="hidden" name="redirect_q" value="<?= h($q) ?>">
                                        <label class="sr-only" for="qty-<?= h($row['kode_item']) ?>">
                                            Jumlah restock untuk <?= h($row['nama_item']) ?>
                                        </label>
                                        <input
                                            type="number"
                                            id="qty-<?= h($row['kode_item']) ?>"
                                            name="qty_masuk"
                                            class="restock-input"
                                            min="1"
                                            step="1"
                                            placeholder="+Qty"
                                            required
                                        >
                                        <button type="submit" class="btn-success-sm">Restock</button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted-none">Jasa (non-stok)</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__) . '/layout/footer.php'; ?>
