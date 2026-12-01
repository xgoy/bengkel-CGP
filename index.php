<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

$page_title = 'Dashboard Operasional';
$active_menu = 'dashboard';
$page_subtitle = 'PT Cahaya Gratia Pratama';
$topbar_action = [
    'label' => 'Buat Service Order',
    'href' => app_url('service_order/create.php'),
];

$so_view = (isset($_GET['view']) && $_GET['view'] === 'semua') ? 'semua' : 'aktif';
$batas_stok_menipis = 30;
$active_cabang = ($conn instanceof mysqli && $db_connection_error === null) ? get_active_cabang($conn) : null;
$active_cabang_id = $active_cabang !== null ? (string) $active_cabang['id_cabang'] : '';

$so_stats = [
    'total_semua' => 0,
    'total_aktif' => 0,
    'total_diterima' => 0,
    'total_dikerjakan' => 0,
    'total_selesai' => 0,
];
$master_stats = [
    'total_pelanggan' => 0,
    'total_kendaraan' => 0,
    'total_cabang' => 0,
];
$stok_menipis = [];
$invoice_belum_lunas = [];
$total_tagihan_belum_lunas = 0.0;
$antrean_so = [];
$beban_mekanik = [];
$query_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $row_so = db_select_one(
            $conn,
            "SELECT
                COUNT(*) AS total_semua,
                COALESCE(SUM(CASE WHEN status IN ('Diterima', 'Dikerjakan') THEN 1 ELSE 0 END), 0) AS total_aktif,
                COALESCE(SUM(CASE WHEN status = 'Diterima' THEN 1 ELSE 0 END), 0) AS total_diterima,
                COALESCE(SUM(CASE WHEN status = 'Dikerjakan' THEN 1 ELSE 0 END), 0) AS total_dikerjakan,
                COALESCE(SUM(CASE WHEN status IN ('Selesai', 'Diambil') THEN 1 ELSE 0 END), 0) AS total_selesai
             FROM SERVICE_ORDER
             WHERE (? = '' OR id_cabang = ?)",
            'ss',
            [$active_cabang_id, $active_cabang_id]
        );
        if ($row_so !== null) {
            $so_stats = [
                'total_semua' => (int) $row_so['total_semua'],
                'total_aktif' => (int) $row_so['total_aktif'],
                'total_diterima' => (int) $row_so['total_diterima'],
                'total_dikerjakan' => (int) $row_so['total_dikerjakan'],
                'total_selesai' => (int) $row_so['total_selesai'],
            ];
        }

        $row_master = db_select_one(
            $conn,
            "SELECT
                (SELECT COUNT(*) FROM PELANGGAN) AS total_pelanggan,
                (SELECT COUNT(*) FROM KENDARAAN) AS total_kendaraan,
                (SELECT COUNT(*) FROM CABANG) AS total_cabang"
        );
        if ($row_master !== null) {
            $master_stats = [
                'total_pelanggan' => (int) $row_master['total_pelanggan'],
                'total_kendaraan' => (int) $row_master['total_kendaraan'],
                'total_cabang' => (int) $row_master['total_cabang'],
            ];
        }

        $stok_menipis = db_select(
            $conn,
            "SELECT sc.kode_item,
                    ik.nama_item,
                    sc.stok,
                    ik.harga_standar
             FROM SUKU_CADANG sc
             JOIN ITEM_KATALOG ik ON ik.kode_item = sc.kode_item
             WHERE sc.stok <= ?
             ORDER BY sc.stok ASC, ik.kode_item ASC",
            'i',
            [$batas_stok_menipis]
        );

        $invoice_belum_lunas = db_select(
            $conn,
            "SELECT iv.id_invoice,
                    iv.id_so,
                    iv.tgl_terbit,
                    iv.tgl_jatuh_tempo,
                    iv.total,
                    COALESCE(SUM(p.jumlah), 0) AS terbayar,
                    (iv.total - COALESCE(SUM(p.jumlah), 0)) AS sisa_tagihan,
                    pl.nama AS nama_pelanggan,
                    kd.no_polisi
             FROM INVOICE iv
             LEFT JOIN PEMBAYARAN p ON p.id_invoice = iv.id_invoice
             JOIN SERVICE_ORDER so ON so.id_so = iv.id_so
             JOIN KENDARAAN kd ON kd.no_rangka = so.no_rangka
             JOIN PELANGGAN pl ON pl.id_pelanggan = kd.id_pelanggan
             WHERE (? = '' OR so.id_cabang = ?)
             GROUP BY iv.id_invoice, iv.id_so, iv.tgl_terbit, iv.tgl_jatuh_tempo, iv.total, pl.nama, kd.no_polisi
             HAVING sisa_tagihan > 0
             ORDER BY iv.tgl_jatuh_tempo ASC, iv.id_invoice ASC",
            'ss',
            [$active_cabang_id, $active_cabang_id]
        );
        foreach ($invoice_belum_lunas as $inv) {
            $total_tagihan_belum_lunas += (float) $inv['sisa_tagihan'];
        }

        $so_conds = ['(? = "" OR so.id_cabang = ?)'];
        $so_types = 'ss';
        $so_params = [$active_cabang_id, $active_cabang_id];
        if ($so_view !== 'semua') {
            $so_conds[] = 'so.status IN (?, ?)';
            $so_types .= 'ss';
            $so_params[] = 'Diterima';
            $so_params[] = 'Dikerjakan';
        }
        $so_where = 'WHERE ' . implode(' AND ', $so_conds);
        $so_order = $so_view === 'semua'
            ? "ORDER BY FIELD(so.status, 'Diterima', 'Dikerjakan', 'Selesai', 'Diambil'), so.tgl_masuk DESC"
            : 'ORDER BY so.tgl_masuk ASC';

        $antrean_so = db_select(
            $conn,
            "SELECT so.id_so,
                    so.tgl_masuk,
                    so.tgl_selesai,
                    so.odometer,
                    so.status,
                    c.nama_cabang,
                    kd.no_rangka,
                    kd.no_polisi,
                    mk.nama_model,
                    p.nama AS nama_pelanggan,
                    sa.nama AS nama_sa
             FROM SERVICE_ORDER so
             JOIN CABANG c ON c.id_cabang = so.id_cabang
             JOIN KENDARAAN kd ON kd.no_rangka = so.no_rangka
             JOIN MODEL_KENDARAAN mk ON mk.id_model = kd.id_model
             JOIN PELANGGAN p ON p.id_pelanggan = kd.id_pelanggan
             JOIN KARYAWAN sa ON sa.id_karyawan = so.id_sa
             $so_where
             $so_order",
            $so_types,
            $so_params
        );

        $beban_mekanik = db_select(
            $conn,
            "SELECT m.id_karyawan,
                    k.nama AS nama_mekanik,
                    m.spesialisasi,
                    c.nama_cabang,
                    COUNT(pm.id_so) AS jumlah_so,
                    COALESCE(SUM(CASE WHEN pm.id_so IS NOT NULL AND pm.jam_selesai IS NULL THEN 1 ELSE 0 END), 0) AS sedang_aktif
             FROM MEKANIK m
             JOIN KARYAWAN k ON k.id_karyawan = m.id_karyawan
             JOIN CABANG c ON c.id_cabang = k.id_cabang
             LEFT JOIN PENUGASAN_MEKANIK pm ON pm.id_mekanik = m.id_karyawan
             WHERE (? = '' OR k.id_cabang = ?)
             GROUP BY m.id_karyawan, k.nama, m.spesialisasi, c.nama_cabang
             ORDER BY jumlah_so DESC, k.nama ASC",
            'ss',
            [$active_cabang_id, $active_cabang_id]
        );
    } catch (mysqli_sql_exception $e) {
        $query_error = format_db_error($e);
    }
}

$persen_selesai = $so_stats['total_semua'] > 0
    ? (int) round(($so_stats['total_selesai'] / $so_stats['total_semua']) * 100)
    : 0;
$gauge_circumference = 339.29;
$gauge_offset = round($gauge_circumference * (1 - ($persen_selesai / 100)), 2);

$max_beban_mekanik = 1;
foreach ($beban_mekanik as $mk) {
    if ((int) $mk['jumlah_so'] > $max_beban_mekanik) {
        $max_beban_mekanik = (int) $mk['jumlah_so'];
    }
}

require_once __DIR__ . '/layout/header.php';
?>

<?php if ($query_error !== null): ?>
    <div class="flash-alert flash-error" role="alert">
        <div class="flash-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
        </div>
        <div class="flash-body">
            <strong class="flash-title">Gagal Memuat Data Dashboard</strong>
            <p class="flash-text"><?= h($query_error) ?> Periksa struktur tabel pada <code>Database_BengkelCGP.sql</code> lalu muat ulang halaman.</p>
        </div>
    </div>
<?php endif; ?>

<section class="spotlight-band" aria-label="Ringkasan status bengkel">
    <article class="hero-spotlight">
        <div class="hero-copy">
            <p class="hero-greeting">
                <?= h(sapaan_waktu()) ?>, Tim Operasional <?= $active_cabang !== null ? 'Cabang ' . h($active_cabang['nama_cabang']) : 'PT Cahaya Gratia Pratama' ?>
            </p>
            <h2 class="hero-headline">
                <?php if ($so_stats['total_aktif'] > 0): ?>
                    <?= $so_stats['total_aktif'] ?> Service Order sedang berjalan<?= $active_cabang !== null ? ' di cabang ' . h($active_cabang['nama_cabang']) : ' di bengkel' ?>.
                <?php else: ?>
                    Seluruh Service Order tercatat<?= $active_cabang !== null ? ' pada cabang ' . h($active_cabang['nama_cabang']) : '' ?> sudah selesai ditangani.
                <?php endif; ?>
            </h2>
            <p class="hero-summary">
                Terpantau <?= count($stok_menipis) ?> item suku cadang dengan stok 30 unit atau kurang,
                serta <?= count($invoice_belum_lunas) ?> invoice<?= $active_cabang !== null ? ' cabang ' . h($active_cabang['nama_cabang']) : '' ?> dengan sisa tagihan <?= h(format_rupiah($total_tagihan_belum_lunas)) ?>.
            </p>

            <div class="hero-stats-inline">
                <div class="hero-inline-item">
                    <span class="hero-inline-val"><?= $so_stats['total_semua'] ?></span>
                    <span class="hero-inline-lbl">Total SO Tercatat</span>
                </div>
                <div class="hero-inline-item">
                    <span class="hero-inline-val"><?= $so_stats['total_selesai'] ?></span>
                    <span class="hero-inline-lbl">Selesai &amp; Diambil</span>
                </div>
                <div class="hero-inline-item">
                    <?php if ($active_cabang !== null): ?>
                        <span class="hero-inline-val"><?= h($active_cabang['id_cabang']) ?></span>
                        <span class="hero-inline-lbl">Cabang <?= h($active_cabang['nama_cabang']) ?></span>
                    <?php else: ?>
                        <span class="hero-inline-val"><?= $master_stats['total_cabang'] ?></span>
                        <span class="hero-inline-lbl">Cabang Terhubung</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="hero-gauge" aria-label="Rasio penyelesaian service order <?= $persen_selesai ?> persen">
            <div class="gauge-ring-wrap">
                <svg class="gauge-svg" viewBox="0 0 128 128" aria-hidden="true">
                    <circle class="gauge-track" cx="64" cy="64" r="54"></circle>
                    <circle
                        class="gauge-fill"
                        cx="64"
                        cy="64"
                        r="54"
                        stroke-dasharray="<?= $gauge_circumference ?>"
                        stroke-dashoffset="<?= $gauge_offset ?>"
                    ></circle>
                </svg>
                <div class="gauge-center">
                    <span class="gauge-percent"><?= $persen_selesai ?>%</span>
                    <span class="gauge-caption">Tuntas</span>
                </div>
            </div>
            <p class="gauge-note"><?= $so_stats['total_selesai'] ?> dari <?= $so_stats['total_semua'] ?> SO selesai</p>
        </div>
    </article>

    <aside class="attention-card" aria-label="Item perlu tindak lanjut">
        <div class="attention-header">
            <div>
                <h2 class="card-heading">Perlu Tindak Lanjut</h2>
                <p class="card-sub">
                    <?= $active_cabang !== null
                        ? 'Stok gudang pusat &amp; tagihan ' . h($active_cabang['nama_cabang'])
                        : 'Data langsung dari stok &amp; invoice' ?>
                </p>
            </div>
            <div class="segmented-tabs" role="tablist" aria-label="Pilih kategori peringatan">
                <button
                    type="button"
                    role="tab"
                    id="tab-stok"
                    class="seg-tab is-active"
                    aria-selected="true"
                    aria-controls="panel-stok"
                    data-attention-tab="panel-stok"
                >
                    Stok (<?= count($stok_menipis) ?>)
                </button>
                <button
                    type="button"
                    role="tab"
                    id="tab-tagihan"
                    class="seg-tab"
                    aria-selected="false"
                    aria-controls="panel-tagihan"
                    data-attention-tab="panel-tagihan"
                >
                    Tagihan (<?= count($invoice_belum_lunas) ?>)
                </button>
            </div>
        </div>

        <div id="panel-stok" role="tabpanel" aria-labelledby="tab-stok">
            <?php if ($stok_menipis === []): ?>
                <div class="empty-state">
                    <p class="empty-state-title">Stok suku cadang aman</p>
                    <p class="empty-state-desc">Tidak ada suku cadang dengan jumlah stok di bawah atau sama dengan 30 unit.</p>
                </div>
            <?php else: ?>
                <ul class="attention-list">
                    <?php foreach ($stok_menipis as $item): ?>
                        <li class="attention-item">
                            <div class="attention-item-main">
                                <span class="attention-item-title"><?= h($item['nama_item']) ?></span>
                                <span class="attention-item-meta">Kode <?= h($item['kode_item']) ?> &middot; <?= h(format_rupiah($item['harga_standar'])) ?></span>
                            </div>
                            <div class="attention-item-value">
                                <span class="status-badge status-badge--stok">Sisa <?= (int) $item['stok'] ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div id="panel-tagihan" role="tabpanel" aria-labelledby="tab-tagihan" hidden>
            <?php if ($invoice_belum_lunas === []): ?>
                <div class="empty-state">
                    <p class="empty-state-title">Semua invoice sudah lunas</p>
                    <p class="empty-state-desc">Seluruh total invoice yang diterbitkan telah dibayar penuh oleh pelanggan atau asuransi.</p>
                </div>
            <?php else: ?>
                <ul class="attention-list">
                    <?php foreach ($invoice_belum_lunas as $inv): ?>
                        <li class="attention-item">
                            <div class="attention-item-main">
                                <span class="attention-item-title"><?= h($inv['id_invoice']) ?> &middot; <?= h($inv['nama_pelanggan']) ?></span>
                                <span class="attention-item-meta"><?= h($inv['no_polisi']) ?> &middot; Jatuh tempo <?= h(format_tanggal_singkat($inv['tgl_jatuh_tempo'])) ?></span>
                            </div>
                            <div class="attention-item-value">
                                <span class="status-badge status-badge--unpaid"><?= h(format_rupiah($inv['sisa_tagihan'])) ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </aside>
</section>

<section class="metrics-band" aria-label="Empat metrik utama operasional">
    <article class="metric-card">
        <div class="metric-top">
            <div class="metric-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76Z"/></svg>
            </div>
            <span class="metric-tag <?= $so_stats['total_aktif'] > 0 ? 'metric-tag--blue' : 'metric-tag--emerald' ?>">
                <?= $so_stats['total_aktif'] > 0 ? 'Berjalan' : 'Antrean Kosong' ?>
            </span>
        </div>
        <div>
            <p class="metric-label">Service Order Aktif</p>
            <p class="metric-value"><?= $so_stats['total_aktif'] ?></p>
        </div>
        <p class="metric-foot">
            <?= $so_stats['total_diterima'] ?> Diterima &middot; <?= $so_stats['total_dikerjakan'] ?> Dikerjakan
        </p>
    </article>

    <article class="metric-card">
        <div class="metric-top">
            <div class="metric-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            </div>
            <span class="metric-tag">Terdaftar</span>
        </div>
        <div>
            <p class="metric-label">Pelanggan &amp; Kendaraan</p>
            <div class="metric-dual">
                <div class="metric-dual-box">
                    <span class="metric-dual-num"><?= $master_stats['total_pelanggan'] ?></span>
                    <span class="metric-dual-sub">Pelanggan</span>
                </div>
                <div class="metric-dual-box">
                    <span class="metric-dual-num"><?= $master_stats['total_kendaraan'] ?></span>
                    <span class="metric-dual-sub">Kendaraan</span>
                </div>
            </div>
        </div>
        <p class="metric-foot">
            <?= $active_cabang !== null
                ? 'Data master bersama &middot; Fokus cabang ' . h($active_cabang['nama_cabang'])
                : 'Basis data aktif pada ' . $master_stats['total_cabang'] . ' cabang' ?>
        </p>
    </article>

    <article class="metric-card">
        <div class="metric-top">
            <div class="metric-icon metric-icon--amber" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
            </div>
            <span class="metric-tag <?= count($stok_menipis) > 0 ? 'metric-tag--amber' : 'metric-tag--emerald' ?>">
                Batas &le; <?= $batas_stok_menipis ?>
            </span>
        </div>
        <div>
            <p class="metric-label">Suku Cadang Stok Menipis</p>
            <p class="metric-value"><?= count($stok_menipis) ?> Item</p>
        </div>
        <p class="metric-foot">
            <?php if ($active_cabang !== null): ?>
                Gudang pusat &middot;
            <?php endif; ?>
            <?php if ($stok_menipis !== []): ?>
                Terendah: <?= h($stok_menipis[0]['nama_item']) ?> (<?= (int) $stok_menipis[0]['stok'] ?>)
            <?php else: ?>
                Seluruh stok di atas ambang 30 unit
            <?php endif; ?>
        </p>
    </article>

    <article class="metric-card metric-card--finance">
        <div class="metric-top">
            <div class="metric-icon metric-icon--crimson" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8"/><path d="M8 11h8"/><path d="M8 15h5"/></svg>
            </div>
            <span class="metric-tag <?= count($invoice_belum_lunas) > 0 ? 'metric-tag--crimson' : 'metric-tag--emerald' ?>">
                <?= count($invoice_belum_lunas) ?> Invoice
            </span>
        </div>
        <div>
            <p class="metric-label">Tagihan Invoice Belum Lunas</p>
            <p class="metric-value metric-value--currency"><?= h(format_rupiah($total_tagihan_belum_lunas)) ?></p>
        </div>
        <p class="metric-foot">
            <?= count($invoice_belum_lunas) > 0 ? 'Akumulasi sisa setelah pembayaran tercatat' : 'Tidak ada tunggakan invoice aktif' ?>
        </p>
    </article>
</section>

<section class="operations-band" aria-label="Tabel antrean service order dan beban mekanik">
    <article class="panel-card" id="antrean-so">
        <div class="panel-header">
            <div>
                <h2 class="card-heading">
                    <?= $so_view === 'semua' ? 'Riwayat Service Order' : 'Antrean Service Order Berjalan' ?>
                </h2>
            </div>
            <span class="metric-tag">
                <strong id="so-visible-count"><?= count($antrean_so) ?></strong> data
            </span>
        </div>

        <div class="panel-toolbar">
            <div class="filter-pills" role="navigation" aria-label="Filter daftar Service Order">
                <a
                    href="<?= h(app_url('index.php')) ?>#antrean-so"
                    class="filter-pill<?= $so_view === 'aktif' ? ' is-active' : '' ?>"
                    <?= $so_view === 'aktif' ? 'aria-current="true"' : '' ?>
                >
                    <span>Aktif Berjalan</span>
                    <span class="filter-count"><?= $so_stats['total_aktif'] ?></span>
                </a>
                <a
                    href="<?= h(app_url('index.php?view=semua')) ?>#antrean-so"
                    class="filter-pill<?= $so_view === 'semua' ? ' is-active' : '' ?>"
                    <?= $so_view === 'semua' ? 'aria-current="true"' : '' ?>
                >
                    <span>Semua Riwayat</span>
                    <span class="filter-count"><?= $so_stats['total_semua'] ?></span>
                </a>
            </div>

            <div class="search-field">
                <label class="sr-only" for="so-search">Cari Service Order berdasarkan nomor SO, polisi, pelanggan, atau cabang</label>
                <div class="search-input-wrap">
                    <svg class="search-input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                    </svg>
                    <input
                        type="search"
                        id="so-search"
                        class="search-input"
                        placeholder="Cari SO, no. polisi, pelanggan..."
                        autocomplete="off"
                    >
                </div>
            </div>
        </div>

        <?php if ($antrean_so === []): ?>
            <div class="empty-state empty-state--fill">
                <p class="empty-state-title">
                    <?= $so_view === 'semua'
                        ? 'Belum ada data Service Order pada database'
                        : 'Tidak ada antrean Service Order berjalan saat ini' ?>
                </p>
                <p class="empty-state-desc">
                    <?= $so_view === 'semua'
                        ? 'Impor data awal dari Database_BengkelCGP.sql atau tambahkan Service Order baru.'
                        : 'Seluruh ' . $so_stats['total_semua'] . ' Service Order yang tersimpan sudah berstatus Selesai atau Diambil.' ?>
                </p>
                <?php if ($so_view === 'aktif' && $so_stats['total_semua'] > 0): ?>
                    <a href="<?= h(app_url('index.php?view=semua')) ?>#antrean-so" class="btn-outline-sm">
                        Lihat <?= $so_stats['total_semua'] ?> Riwayat SO
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">No. SO</th>
                            <th scope="col">Kendaraan &amp; Pelanggan</th>
                            <th scope="col">Cabang &amp; Service Advisor</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="so-table-body">
                        <?php foreach ($antrean_so as $so):
                            $edit_href = app_url('service_order/edit.php?id=' . rawurlencode((string) $so['id_so']));
                            $search_blob = implode(' ', [
                                $so['id_so'],
                                $so['no_polisi'],
                                $so['nama_model'],
                                $so['nama_pelanggan'],
                                $so['nama_cabang'],
                                $so['nama_sa'],
                                $so['status'],
                            ]);
                        ?>
                            <tr data-search-text="<?= h($search_blob) ?>">
                                <td>
                                    <span class="code-chip"><?= h($so['id_so']) ?></span>
                                    <span class="cell-secondary"><?= h(format_tanggal_singkat($so['tgl_masuk'], true)) ?></span>
                                </td>
                                <td>
                                    <span class="plate-code"><?= h($so['no_polisi']) ?></span>
                                    <span class="cell-secondary"><?= h($so['nama_pelanggan']) ?> &middot; <?= h($so['nama_model']) ?></span>
                                </td>
                                <td>
                                    <span class="cell-primary"><?= h($so['nama_cabang']) ?></span>
                                    <span class="cell-secondary">Service Advisor: <?= h($so['nama_sa']) ?></span>
                                </td>
                                <td>
                                    <?= so_status_badge((string) $so['status']) ?>
                                </td>
                                <td>
                                    <a
                                        href="<?= h($edit_href) ?>"
                                        class="btn-outline-sm"
                                        aria-label="Detail dan edit <?= h($so['id_so']) ?>"
                                    >
                                        Detail
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="empty-state" id="so-search-empty" hidden>
                <p class="empty-state-title">Tidak ada Service Order yang cocok</p>
                <p class="empty-state-desc">Ubah kata kunci pencarian nomor SO, nomor polisi, nama pelanggan, atau cabang.</p>
            </div>
        <?php endif; ?>
    </article>

    <article class="panel-card" aria-label="Beban kerja mekanik">
        <div class="panel-header">
            <div>
                <h2 class="card-heading">Beban Kerja Mekanik</h2>
            </div>
            <span class="metric-tag"><?= count($beban_mekanik) ?> Mekanik</span>
        </div>

        <?php if ($beban_mekanik === []): ?>
            <div class="empty-state empty-state--fill">
                <p class="empty-state-title">Belum ada data mekanik</p>
                <p class="empty-state-desc">Pastikan tabel <code>MEKANIK</code> dan <code>KARYAWAN</code> pada database sudah terisi.</p>
            </div>
        <?php else: ?>
            <div class="table-scroll table-scroll--workload">
                <table class="data-table data-table--compact">
                    <thead>
                        <tr>
                            <th scope="col">Mekanik &amp; Cabang</th>
                            <th scope="col" class="col-beban">Beban SO</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($beban_mekanik as $mk):
                            $jml = (int) $mk['jumlah_so'];
                            $aktif = (int) $mk['sedang_aktif'];
                            $bar_pct = $max_beban_mekanik > 0 ? (int) round(($jml / $max_beban_mekanik) * 100) : 0;
                        ?>
                            <tr>
                                <td>
                                    <span class="cell-primary"><?= h($mk['nama_mekanik']) ?></span>
                                    <span class="cell-secondary">
                                        <?= h($mk['spesialisasi'] ?: 'Umum') ?> &middot; <?= h($mk['nama_cabang']) ?><?= $aktif > 0 ? ' · ' . $aktif . ' aktif' : '' ?>
                                    </span>
                                </td>
                                <td class="col-beban">
                                    <div class="workload-count">
                                        <span class="workload-num"><?= $jml ?> SO</span>
                                    </div>
                                    <div class="workload-bar-track" aria-hidden="true">
                                        <div class="workload-bar-fill" style="width: <?= $bar_pct ?>%;"></div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>
</section>

<?php require_once __DIR__ . '/layout/footer.php'; ?>
