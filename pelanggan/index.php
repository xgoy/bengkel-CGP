<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$page_title = 'Pelanggan';
$active_menu = 'pelanggan';
$page_subtitle = 'Data pelanggan, kepemilikan kendaraan, dan saldo Member Card';
$topbar_action = [
    'label' => 'Tambah Pelanggan',
    'href' => app_url('pelanggan/create.php'),
];

$q = trim((string) ($_GET['q'] ?? ''));
$pelanggan_list = [];
$cards_by_pelanggan = [];
$stats = [
    'total_pelanggan' => 0,
    'total_member' => 0,
    'total_kendaraan' => 0,
];
$query_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $row_stats = db_select_one(
            $conn,
            "SELECT
                (SELECT COUNT(*) FROM PELANGGAN) AS total_pelanggan,
                (SELECT COUNT(DISTINCT id_pelanggan) FROM MEMBER_CARD) AS total_member,
                (SELECT COUNT(*) FROM KENDARAAN) AS total_kendaraan"
        );
        if ($row_stats !== null) {
            $stats = [
                'total_pelanggan' => (int) $row_stats['total_pelanggan'],
                'total_member' => (int) $row_stats['total_member'],
                'total_kendaraan' => (int) $row_stats['total_kendaraan'],
            ];
        }

        $like = '%' . $q . '%';
        $pelanggan_list = db_select(
            $conn,
            "SELECT p.id_pelanggan,
                    p.nama,
                    p.telepon,
                    COUNT(k.no_rangka) AS jumlah_kendaraan
             FROM PELANGGAN p
             LEFT JOIN KENDARAAN k ON k.id_pelanggan = p.id_pelanggan
             WHERE (? = '' OR p.nama LIKE ? OR p.id_pelanggan LIKE ?)
             GROUP BY p.id_pelanggan, p.nama, p.telepon
             ORDER BY p.id_pelanggan ASC",
            'sss',
            [$q, $like, $like]
        );

        $all_cards = db_select(
            $conn,
            "SELECT id_kartu, id_pelanggan, limit_kartu, sisa_limit
             FROM MEMBER_CARD
             ORDER BY id_kartu ASC"
        );
        foreach ($all_cards as $card) {
            $pid = (string) $card['id_pelanggan'];
            $cards_by_pelanggan[$pid][] = $card;
        }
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
            <strong class="flash-title">Gagal Memuat Daftar Pelanggan</strong>
            <p class="flash-text"><?= h($query_error) ?></p>
        </div>
    </div>
<?php endif; ?>

<section class="summary-strip" aria-label="Ringkasan data pelanggan">
    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Total Pelanggan</p>
            <p class="summary-tile-value"><?= $stats['total_pelanggan'] ?></p>
        </div>
        <span class="metric-tag metric-tag--blue">Master Data</span>
    </article>

    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Pemilik Member Card</p>
            <p class="summary-tile-value"><?= $stats['total_member'] ?></p>
        </div>
        <span class="metric-tag metric-tag--emerald">Kartu Aktif</span>
    </article>

    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Total Kendaraan Dimiliki</p>
            <p class="summary-tile-value"><?= $stats['total_kendaraan'] ?></p>
        </div>
        <span class="metric-tag">Terdaftar</span>
    </article>
</section>

<section class="panel-card" aria-label="Daftar pelanggan">
    <div class="panel-toolbar">
        <form method="GET" action="<?= h(app_url('pelanggan/index.php')) ?>" class="search-form" role="search">
            <label class="sr-only" for="q-pelanggan">Cari pelanggan berdasarkan nama atau ID pelanggan</label>
            <div class="search-input-wrap">
                <svg class="search-input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                </svg>
                <input
                    type="search"
                    id="q-pelanggan"
                    name="q"
                    class="search-input"
                    value="<?= h($q) ?>"
                    placeholder="Cari nama atau ID pelanggan (mis. P001)..."
                    autocomplete="off"
                >
            </div>
            <button type="submit" class="btn-ghost">Cari</button>
            <?php if ($q !== ''): ?>
                <a href="<?= h(app_url('pelanggan/index.php')) ?>" class="btn-outline-sm">Reset</a>
            <?php endif; ?>
        </form>

        <span class="metric-tag">
            <strong><?= count($pelanggan_list) ?></strong> dari <?= $stats['total_pelanggan'] ?> pelanggan
        </span>
    </div>

    <?php if ($pelanggan_list === []): ?>
        <div class="empty-state">
            <p class="empty-state-title">
                <?= $q !== '' ? 'Pelanggan tidak ditemukan' : 'Belum ada data pelanggan terdaftar' ?>
            </p>
            <p class="empty-state-desc">
                <?= $q !== ''
                    ? 'Tidak ada data pelanggan yang cocok dengan kata kunci "' . h($q) . '". Periksa ejaan nama atau ID pelanggan.'
                    : 'Tambahkan pelanggan pertama untuk mulai mencatat kendaraan dan Service Order.' ?>
            </p>
            <?php if ($q !== ''): ?>
                <a href="<?= h(app_url('pelanggan/index.php')) ?>" class="btn-outline-sm">Tampilkan Semua Pelanggan</a>
            <?php else: ?>
                <a href="<?= h(app_url('pelanggan/create.php')) ?>" class="btn-primary">Tambah Pelanggan</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Nama &amp; Telepon</th>
                        <th scope="col">Kendaraan</th>
                        <th scope="col">Member Card (Sisa / Limit)</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pelanggan_list as $row):
                        $pid = (string) $row['id_pelanggan'];
                        $jml_kendaraan = (int) $row['jumlah_kendaraan'];
                        $cards = $cards_by_pelanggan[$pid] ?? [];
                    ?>
                        <tr>
                            <td>
                                <span class="code-chip"><?= h($pid) ?></span>
                            </td>
                            <td>
                                <span class="cell-primary"><?= h($row['nama']) ?></span>
                                <span class="cell-secondary"><?= h($row['telepon'] ?: 'Telepon belum diisi') ?></span>
                            </td>
                            <td>
                                <span class="count-pill<?= $jml_kendaraan > 0 ? ' count-pill--active' : '' ?>">
                                    <?= $jml_kendaraan ?> Unit
                                </span>
                            </td>
                            <td>
                                <?php if ($cards === []): ?>
                                    <span class="muted-none">Belum terdaftar</span>
                                <?php else: ?>
                                    <div class="member-card-list">
                                        <?php foreach ($cards as $card):
                                            $limit = (float) $card['limit_kartu'];
                                            $sisa = (float) $card['sisa_limit'];
                                            $pct = $limit > 0 ? (int) round(($sisa / $limit) * 100) : 0;
                                        ?>
                                            <div class="member-card-pill">
                                                <div class="member-card-row">
                                                    <span class="member-card-id"><?= h($card['id_kartu']) ?></span>
                                                    <span class="member-card-limit"><?= h(format_rupiah($sisa)) ?></span>
                                                </div>
                                                <span class="member-card-sub">dari limit <?= h(format_rupiah($limit)) ?> (<?= $pct ?>%)</span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a
                                        href="<?= h(app_url('pelanggan/edit.php?id=' . rawurlencode($pid))) ?>"
                                        class="btn-outline-sm"
                                        aria-label="Edit pelanggan <?= h($row['nama']) ?>"
                                    >
                                        Edit
                                    </a>
                                    <form
                                        method="POST"
                                        action="<?= h(app_url('pelanggan/delete.php')) ?>"
                                        class="inline-delete-form"
                                        data-confirm-delete="true"
                                        data-delete-entity="Pelanggan"
                                        data-delete-code="<?= h($pid) ?>"
                                        data-delete-label="<?= h($row['nama'] . ' (' . ($row['telepon'] ?: 'tanpa telepon') . ')') ?>"
                                        data-delete-note="Jika pelanggan masih memiliki data kendaraan atau Member Card terdaftar, penghapusan akan ditolak otomatis oleh constraint ON DELETE RESTRICT."
                                    >
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id_pelanggan" value="<?= h($pid) ?>">
                                        <button
                                            type="submit"
                                            class="btn-danger-sm"
                                            aria-label="Hapus pelanggan <?= h($row['nama']) ?>"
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
