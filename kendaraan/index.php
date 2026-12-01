<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$active_cabang = ($conn instanceof mysqli && $db_connection_error === null) ? get_active_cabang($conn) : null;
$active_cabang_id = $active_cabang !== null ? (string) $active_cabang['id_cabang'] : '';

$page_title = 'Kendaraan';
$active_menu = 'kendaraan';
$page_subtitle = $active_cabang !== null
    ? 'Unit kendaraan terdaftar bersama dan riwayat servis cabang ' . $active_cabang['nama_cabang']
    : 'Unit kendaraan terdaftar, model, pemilik, dan riwayat servis seluruh cabang';
$topbar_action = [
    'label' => 'Tambah Kendaraan',
    'href' => app_url('kendaraan/create.php'),
];

$q = trim((string) ($_GET['q'] ?? ''));
$kendaraan_list = [];
$stats = [
    'total_kendaraan' => 0,
    'total_model_dipakai' => 0,
    'total_servis' => 0,
];
$query_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $row_stats = db_select_one(
            $conn,
            "SELECT
                (SELECT COUNT(*) FROM KENDARAAN) AS total_kendaraan,
                (SELECT COUNT(DISTINCT id_model) FROM KENDARAAN) AS total_model_dipakai,
                (SELECT COUNT(*) FROM SERVICE_ORDER WHERE (? = '' OR id_cabang = ?)) AS total_servis",
            'ss',
            [$active_cabang_id, $active_cabang_id]
        );
        if ($row_stats !== null) {
            $stats = [
                'total_kendaraan' => (int) $row_stats['total_kendaraan'],
                'total_model_dipakai' => (int) $row_stats['total_model_dipakai'],
                'total_servis' => (int) $row_stats['total_servis'],
            ];
        }

        $like = '%' . $q . '%';
        $kendaraan_list = db_select(
            $conn,
            "SELECT kd.no_rangka,
                    kd.no_polisi,
                    kd.id_model,
                    mk.nama_model,
                    kd.id_pelanggan,
                    p.nama AS nama_pelanggan,
                    p.telepon,
                    COUNT(so.id_so) AS jumlah_servis
             FROM KENDARAAN kd
             JOIN MODEL_KENDARAAN mk ON mk.id_model = kd.id_model
             JOIN PELANGGAN p ON p.id_pelanggan = kd.id_pelanggan
             LEFT JOIN SERVICE_ORDER so ON so.no_rangka = kd.no_rangka AND (? = '' OR so.id_cabang = ?)
             WHERE (? = '' OR kd.no_polisi LIKE ? OR kd.no_rangka LIKE ? OR p.nama LIKE ?)
             GROUP BY kd.no_rangka, kd.no_polisi, kd.id_model, mk.nama_model, kd.id_pelanggan, p.nama, p.telepon
             ORDER BY kd.no_rangka ASC",
            'ssssss',
            [$active_cabang_id, $active_cabang_id, $q, $like, $like, $like]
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
            <strong class="flash-title">Gagal Memuat Daftar Kendaraan</strong>
            <p class="flash-text"><?= h($query_error) ?></p>
        </div>
    </div>
<?php endif; ?>

<section class="summary-strip" aria-label="Ringkasan data kendaraan">
    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Kendaraan Terdaftar</p>
            <p class="summary-tile-value"><?= $stats['total_kendaraan'] ?></p>
        </div>
        <span class="metric-tag metric-tag--blue">Unit</span>
    </article>

    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Model Kendaraan Aktif</p>
            <p class="summary-tile-value"><?= $stats['total_model_dipakai'] ?></p>
        </div>
        <span class="metric-tag">Varian</span>
    </article>

    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Total Riwayat Servis</p>
            <p class="summary-tile-value"><?= $stats['total_servis'] ?></p>
        </div>
        <span class="metric-tag metric-tag--emerald">
            <?= $active_cabang !== null ? 'Cabang ' . h($active_cabang['nama_cabang']) : 'Semua Cabang' ?>
        </span>
    </article>
</section>

<section class="panel-card" aria-label="Daftar kendaraan">
    <div class="panel-toolbar">
        <form method="GET" action="<?= h(app_url('kendaraan/index.php')) ?>" class="search-form" role="search">
            <label class="sr-only" for="q-kendaraan">Cari kendaraan berdasarkan nomor polisi, nomor rangka, atau nama pemilik</label>
            <div class="search-input-wrap">
                <svg class="search-input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                </svg>
                <input
                    type="search"
                    id="q-kendaraan"
                    name="q"
                    class="search-input"
                    value="<?= h($q) ?>"
                    placeholder="Cari no. polisi, no. rangka, atau nama pemilik..."
                    autocomplete="off"
                >
            </div>
            <button type="submit" class="btn-ghost">Cari</button>
            <?php if ($q !== ''): ?>
                <a href="<?= h(app_url('kendaraan/index.php')) ?>" class="btn-outline-sm">Reset</a>
            <?php endif; ?>
        </form>

        <span class="metric-tag">
            <strong><?= count($kendaraan_list) ?></strong> dari <?= $stats['total_kendaraan'] ?> unit
        </span>
    </div>

    <?php if ($kendaraan_list === []): ?>
        <div class="empty-state">
            <p class="empty-state-title">
                <?= $q !== '' ? 'Kendaraan tidak ditemukan' : 'Belum ada data kendaraan terdaftar' ?>
            </p>
            <p class="empty-state-desc">
                <?= $q !== ''
                    ? 'Tidak ada kendaraan yang cocok dengan kata kunci "' . h($q) . '". Coba cari dengan nomor polisi, nomor rangka, atau nama pemilik.'
                    : 'Tambahkan data kendaraan terlebih dahulu agar dapat menerima Service Order.' ?>
            </p>
            <?php if ($q !== ''): ?>
                <a href="<?= h(app_url('kendaraan/index.php')) ?>" class="btn-outline-sm">Tampilkan Semua Kendaraan</a>
            <?php else: ?>
                <a href="<?= h(app_url('kendaraan/create.php')) ?>" class="btn-primary">Tambah Kendaraan</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">No. Rangka</th>
                        <th scope="col">No. Polisi &amp; Model</th>
                        <th scope="col">Pemilik &amp; Telepon</th>
                        <th scope="col">Riwayat Servis (<?= $active_cabang !== null ? h($active_cabang['nama_cabang']) : 'Semua Cabang' ?>)</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($kendaraan_list as $row):
                        $no_rangka = (string) $row['no_rangka'];
                        $jml_servis = (int) $row['jumlah_servis'];
                    ?>
                        <tr>
                            <td>
                                <span class="code-chip"><?= h($no_rangka) ?></span>
                            </td>
                            <td>
                                <span class="plate-code"><?= h($row['no_polisi']) ?></span>
                                <span class="cell-secondary"><?= h($row['nama_model']) ?> (<?= h($row['id_model']) ?>)</span>
                            </td>
                            <td>
                                <span class="cell-primary"><?= h($row['nama_pelanggan']) ?></span>
                                <span class="cell-secondary">
                                    <?= h($row['id_pelanggan']) ?> &middot; <?= h($row['telepon'] ?: 'Telepon belum diisi') ?>
                                </span>
                            </td>
                            <td>
                                <span class="count-pill<?= $jml_servis > 0 ? ' count-pill--active' : '' ?>">
                                    <?= $jml_servis ?> Servis
                                </span>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a
                                        href="<?= h(app_url('kendaraan/edit.php?id=' . rawurlencode($no_rangka))) ?>"
                                        class="btn-outline-sm"
                                        aria-label="Edit kendaraan <?= h($row['no_polisi']) ?>"
                                    >
                                        Edit
                                    </a>
                                    <form
                                        method="POST"
                                        action="<?= h(app_url('kendaraan/delete.php')) ?>"
                                        class="inline-delete-form"
                                        data-confirm-delete="true"
                                        data-delete-entity="Kendaraan"
                                        data-delete-code="<?= h($no_rangka) ?>"
                                        data-delete-label="<?= h($row['no_polisi'] . ' - ' . $row['nama_model'] . ' (Milik ' . $row['nama_pelanggan'] . ')') ?>"
                                        data-delete-note="Jika kendaraan sudah memiliki riwayat Service Order, penghapusan akan ditolak otomatis oleh constraint ON DELETE RESTRICT."
                                    >
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="no_rangka" value="<?= h($no_rangka) ?>">
                                        <button
                                            type="submit"
                                            class="btn-danger-sm"
                                            aria-label="Hapus kendaraan <?= h($row['no_polisi']) ?>"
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
