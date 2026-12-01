<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$allowed_statuses = ['Diterima', 'Dikerjakan', 'Selesai', 'Diambil'];
$active_cabang = ($conn instanceof mysqli && $db_connection_error === null) ? get_active_cabang($conn) : null;
$active_cabang_id = $active_cabang !== null ? (string) $active_cabang['id_cabang'] : '';
$page_title = 'Service Order';
$active_menu = 'service_order';
$page_subtitle = $active_cabang !== null
    ? 'Penerimaan kendaraan, penugasan mekanik, item servis, dan status cabang ' . $active_cabang['nama_cabang']
    : 'Kelola penerimaan kendaraan, penugasan mekanik, item servis, dan status seluruh cabang';
$topbar_action = [
    'label' => 'Buat Service Order',
    'href' => app_url('service_order/create.php'),
];
$filter_cabang = $active_cabang_id !== '' ? $active_cabang_id : trim((string) ($_GET['cabang'] ?? ''));
$filter_status = trim((string) ($_GET['status'] ?? ''));
if ($filter_status !== '' && !in_array($filter_status, $allowed_statuses, true)) {
    $filter_status = '';
}
$q = trim((string) ($_GET['q'] ?? ''));

$cabang_list = [];
$so_list = [];
$stats = [
    'total_so' => 0,
    'aktif' => 0,
    'selesai_diambil' => 0,
];
$query_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $cabang_list = db_select($conn, 'SELECT id_cabang, nama_cabang FROM CABANG ORDER BY id_cabang ASC');

        $row_stats = db_select_one(
            $conn,
            "SELECT
                COUNT(*) AS total_so,
                COALESCE(SUM(CASE WHEN status IN ('Diterima', 'Dikerjakan') THEN 1 ELSE 0 END), 0) AS aktif,
                COALESCE(SUM(CASE WHEN status IN ('Selesai', 'Diambil') THEN 1 ELSE 0 END), 0) AS selesai_diambil
             FROM SERVICE_ORDER
             WHERE (? = '' OR id_cabang = ?)",
            'ss',
            [$active_cabang_id, $active_cabang_id]
        );
        if ($row_stats !== null) {
            $stats = [
                'total_so' => (int) $row_stats['total_so'],
                'aktif' => (int) $row_stats['aktif'],
                'selesai_diambil' => (int) $row_stats['selesai_diambil'],
            ];
        }

        $like = '%' . $q . '%';
        $so_list = db_select(
            $conn,
            "SELECT so.id_so,
                    so.tgl_masuk,
                    so.tgl_selesai,
                    so.odometer,
                    so.status,
                    c.id_cabang,
                    c.nama_cabang,
                    kd.no_rangka,
                    kd.no_polisi,
                    mk.nama_model,
                    p.nama AS nama_pelanggan,
                    sa.nama AS nama_sa,
                    pk.nama_paket,
                    asr.nama_asuransi,
                    iv.id_invoice
             FROM SERVICE_ORDER so
             JOIN CABANG c ON c.id_cabang = so.id_cabang
             JOIN KENDARAAN kd ON kd.no_rangka = so.no_rangka
             JOIN MODEL_KENDARAAN mk ON mk.id_model = kd.id_model
             JOIN PELANGGAN p ON p.id_pelanggan = kd.id_pelanggan
             JOIN KARYAWAN sa ON sa.id_karyawan = so.id_sa
             LEFT JOIN PAKET_SERVIS pk ON pk.id_paket = so.id_paket
             LEFT JOIN ASURANSI asr ON asr.id_asuransi = so.id_asuransi
             LEFT JOIN INVOICE iv ON iv.id_so = so.id_so
             WHERE (? = '' OR so.id_cabang = ?)
               AND (? = '' OR so.status = ?)
               AND (? = '' OR so.id_so LIKE ? OR kd.no_polisi LIKE ?)
             ORDER BY FIELD(so.status, 'Diterima', 'Dikerjakan', 'Selesai', 'Diambil'), so.tgl_masuk DESC",
            'sssssss',
            [$filter_cabang, $filter_cabang, $filter_status, $filter_status, $q, $like, $like]
        );
    } catch (mysqli_sql_exception $e) {
        $query_error = format_db_error($e);
    }
}

$has_filter = (($active_cabang_id === '' && $filter_cabang !== '') || $filter_status !== '' || $q !== '');

require_once dirname(__DIR__) . '/layout/header.php';
?>

<?php if ($query_error !== null): ?>
    <div class="flash-alert flash-error" role="alert">
        <div class="flash-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
        </div>
        <div class="flash-body">
            <strong class="flash-title">Gagal Memuat Daftar Service Order</strong>
            <p class="flash-text"><?= h($query_error) ?></p>
        </div>
    </div>
<?php endif; ?>

<section class="summary-strip" aria-label="Ringkasan Service Order">
    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Total Service Order</p>
            <p class="summary-tile-value"><?= $stats['total_so'] ?></p>
        </div>
        <span class="metric-tag metric-tag--blue">
            <?= $active_cabang !== null ? 'Cabang ' . h($active_cabang['nama_cabang']) : 'Semua Cabang' ?>
        </span>
    </article>

    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Sedang Berjalan</p>
            <p class="summary-tile-value"><?= $stats['aktif'] ?></p>
        </div>
        <span class="metric-tag <?= $stats['aktif'] > 0 ? 'metric-tag--amber' : 'metric-tag--emerald' ?>">
            Diterima / Dikerjakan
        </span>
    </article>

    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Selesai &amp; Diambil</p>
            <p class="summary-tile-value"><?= $stats['selesai_diambil'] ?></p>
        </div>
        <span class="metric-tag metric-tag--emerald">Tuntas</span>
    </article>
</section>

<section class="panel-card" aria-label="Daftar Service Order">
    <div class="panel-toolbar">
        <form method="GET" action="<?= h(app_url('service_order/index.php')) ?>" class="filter-bar" role="search">
            <?php if ($active_cabang_id === ''): ?>
                <div class="filter-field">
                    <label class="filter-field-label" for="filter-cabang">Cabang</label>
                    <select id="filter-cabang" name="cabang" class="form-select">
                        <option value="">Semua Cabang</option>
                        <?php foreach ($cabang_list as $cb): ?>
                            <option
                                value="<?= h($cb['id_cabang']) ?>"
                                <?= $filter_cabang === (string) $cb['id_cabang'] ? 'selected' : '' ?>
                            >
                                <?= h($cb['id_cabang']) ?> - <?= h($cb['nama_cabang']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="filter-field">
                <label class="filter-field-label" for="filter-status">Status</label>
                <select id="filter-status" name="status" class="form-select">
                    <option value="">Semua Status</option>
                    <?php foreach ($allowed_statuses as $st): ?>
                        <option value="<?= h($st) ?>" <?= $filter_status === $st ? 'selected' : '' ?>>
                            <?= h($st) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-field filter-field--search">
                <label class="filter-field-label" for="q-so">Cari No. SO / No. Polisi</label>
                <div class="search-input-wrap">
                    <svg class="search-input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                    </svg>
                    <input
                        type="search"
                        id="q-so"
                        name="q"
                        class="search-input"
                        value="<?= h($q) ?>"
                        placeholder="Contoh: SO-001 atau DT 1234..."
                        autocomplete="off"
                    >
                </div>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn-ghost">Terapkan</button>
                <?php if ($has_filter): ?>
                    <a href="<?= h(app_url('service_order/index.php')) ?>" class="btn-outline-sm">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if ($so_list === []): ?>
        <div class="empty-state">
            <p class="empty-state-title">
                <?= $has_filter ? 'Service Order tidak ditemukan' : 'Belum ada data Service Order' ?>
            </p>
            <p class="empty-state-desc">
                <?= $has_filter
                    ? 'Tidak ada Service Order yang sesuai kombinasi filter cabang, status, atau pencarian saat ini.'
                    : 'Buat Service Order baru untuk mulai mencatat antrean bengkel, penugasan mekanik, dan pemakaian suku cadang.' ?>
            </p>
            <?php if ($has_filter): ?>
                <a href="<?= h(app_url('service_order/index.php')) ?>" class="btn-outline-sm">Reset Semua Filter</a>
            <?php else: ?>
                <a href="<?= h(app_url('service_order/create.php')) ?>" class="btn-primary">Buat Service Order</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">No. SO &amp; Masuk</th>
                        <th scope="col">Kendaraan &amp; Pemilik</th>
                        <th scope="col">Cabang &amp; Service Advisor</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($so_list as $row):
                        $id_so = (string) $row['id_so'];
                        $meta_tags = [];
                        if (!empty($row['nama_paket'])) {
                            $meta_tags[] = $row['nama_paket'];
                        }
                        if (!empty($row['nama_asuransi'])) {
                            $meta_tags[] = $row['nama_asuransi'];
                        }
                    ?>
                        <tr>
                            <td>
                                <span class="code-chip"><?= h($id_so) ?></span>
                                <span class="cell-secondary"><?= h(format_tanggal_singkat($row['tgl_masuk'], true)) ?></span>
                                <?php if ($meta_tags !== []): ?>
                                    <span class="cell-secondary"><?= h(implode(' · ', $meta_tags)) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="plate-code"><?= h($row['no_polisi']) ?></span>
                                <span class="cell-secondary"><?= h($row['nama_pelanggan']) ?> &middot; <?= h($row['nama_model']) ?></span>
                            </td>
                            <td>
                                <span class="cell-primary"><?= h($row['nama_cabang']) ?></span>
                                <span class="cell-secondary">Service Advisor: <?= h($row['nama_sa']) ?></span>
                            </td>
                            <td>
                                <?= so_status_badge((string) $row['status']) ?>
                                <?php if (!empty($row['id_invoice'])): ?>
                                    <span class="cell-secondary"><?= h($row['id_invoice']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a
                                        href="<?= h(app_url('service_order/detail.php?id=' . rawurlencode($id_so))) ?>"
                                        class="btn-outline-sm"
                                        aria-label="Detail dan log <?= h($id_so) ?>"
                                    >
                                        Detail &amp; Log
                                    </a>
                                    <a
                                        href="<?= h(app_url('service_order/edit.php?id=' . rawurlencode($id_so))) ?>"
                                        class="btn-outline-sm"
                                        aria-label="Edit dan proses <?= h($id_so) ?>"
                                    >
                                        Edit / Proses
                                    </a>
                                    <form
                                        method="POST"
                                        action="<?= h(app_url('service_order/delete.php')) ?>"
                                        class="inline-delete-form"
                                        data-confirm-delete="true"
                                        data-delete-entity="Service Order"
                                        data-delete-code="<?= h($id_so) ?>"
                                        data-delete-label="<?= h($row['no_polisi'] . ' - ' . $row['nama_pelanggan'] . ' (' . $row['nama_cabang'] . ', Status: ' . $row['status'] . ')') ?>"
                                        data-delete-note="Item servis, penugasan mekanik, dan log status terkait akan ikut terhapus (ON DELETE CASCADE), kecuali jika Invoice sudah terbit (ON DELETE RESTRICT)."
                                    >
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id_so" value="<?= h($id_so) ?>">
                                        <button
                                            type="submit"
                                            class="btn-danger-sm"
                                            aria-label="Hapus Service Order <?= h($id_so) ?>"
                                        >
                                            Hapus
                                        </button>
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

<?php require_once dirname(__DIR__) . '/layout/footer.php'; ?>
