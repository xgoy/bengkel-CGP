<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$id_so = trim((string) ($_GET['id'] ?? ''));
if ($id_so === '') {
    set_flash('error', 'Parameter nomor Service Order tidak ditemukan.', 'Data Tidak Valid');
    redirect('service_order/index.php');
}

$page_title = 'Detail Service Order ' . $id_so;
$active_menu = 'service_order';
$page_subtitle = 'Rincian kendaraan, mekanik, item servis, timeline log, dan invoice';
$topbar_secondary = [
    'label' => 'Kembali ke Daftar',
    'href' => app_url('service_order/index.php'),
];
$topbar_action = [
    'label' => 'Edit / Proses SO',
    'href' => app_url('service_order/edit.php?id=' . rawurlencode($id_so)),
];

$so = null;
$penugasan = [];
$items = [];
$logs = [];
$invoice = null;
$pembayaran_list = [];
$grand_total = 0.0;
$query_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $so = db_select_one(
            $conn,
            "SELECT so.id_so,
                    so.tgl_masuk,
                    so.tgl_selesai,
                    so.odometer,
                    so.status,
                    so.no_rangka,
                    so.id_cabang,
                    so.id_sa,
                    so.id_asuransi,
                    so.id_paket,
                    so.id_kartu,
                    c.nama_cabang,
                    kd.no_polisi,
                    mk.nama_model,
                    p.id_pelanggan,
                    p.nama AS nama_pelanggan,
                    p.telepon AS telepon_pelanggan,
                    sa_k.nama AS nama_sa,
                    sa.sertifikasi AS sertifikasi_sa,
                    pk.nama_paket,
                    pk.interval_km,
                    asr.nama_asuransi,
                    mc.limit_kartu,
                    mc.sisa_limit
             FROM SERVICE_ORDER so
             JOIN CABANG c ON c.id_cabang = so.id_cabang
             JOIN KENDARAAN kd ON kd.no_rangka = so.no_rangka
             JOIN MODEL_KENDARAAN mk ON mk.id_model = kd.id_model
             JOIN PELANGGAN p ON p.id_pelanggan = kd.id_pelanggan
             JOIN SERVICE_ADVISOR sa ON sa.id_karyawan = so.id_sa
             JOIN KARYAWAN sa_k ON sa_k.id_karyawan = sa.id_karyawan
             LEFT JOIN PAKET_SERVIS pk ON pk.id_paket = so.id_paket
             LEFT JOIN ASURANSI asr ON asr.id_asuransi = so.id_asuransi
             LEFT JOIN MEMBER_CARD mc ON mc.id_kartu = so.id_kartu
             WHERE so.id_so = ?",
            's',
            [$id_so]
        );

        if ($so === null) {
            set_flash('error', 'Service Order "' . $id_so . '" tidak ditemukan pada database.', 'Data Tidak Ditemukan');
            redirect('service_order/index.php');
        }

        $active_cabang = get_active_cabang($conn);
        if ($active_cabang !== null && (string) $so['id_cabang'] !== (string) $active_cabang['id_cabang']) {
            set_flash(
                'warning',
                'Service Order ' . $id_so . ' milik cabang ' . $so['nama_cabang']
                . '. Ubah Cabang Aktif di sidebar ke ' . $so['nama_cabang'] . ' atau Semua Cabang untuk mengaksesnya.',
                'Beda Cabang Aktif'
            );
            redirect('service_order/index.php');
        }

        $penugasan = db_select(
            $conn,
            "SELECT pm.id_mekanik,
                    k.nama AS nama_mekanik,
                    m.spesialisasi,
                    pm.jam_mulai,
                    pm.jam_selesai,
                    TIMESTAMPDIFF(MINUTE, pm.jam_mulai, pm.jam_selesai) AS menit_kerja
             FROM PENUGASAN_MEKANIK pm
             JOIN MEKANIK m ON m.id_karyawan = pm.id_mekanik
             JOIN KARYAWAN k ON k.id_karyawan = m.id_karyawan
             WHERE pm.id_so = ?
             ORDER BY pm.jam_mulai ASC",
            's',
            [$id_so]
        );

        $items = db_select(
            $conn,
            "SELECT i.no_item,
                    i.kode_item,
                    ik.nama_item,
                    i.qty,
                    i.harga_satuan,
                    (i.qty * i.harga_satuan) AS subtotal,
                    CASE
                        WHEN sc.kode_item IS NOT NULL THEN 'Suku Cadang'
                        WHEN l.kode_item IS NOT NULL THEN 'Layanan'
                        ELSE 'Katalog'
                    END AS jenis_item
             FROM ITEM_SERVIS i
             JOIN ITEM_KATALOG ik ON ik.kode_item = i.kode_item
             LEFT JOIN SUKU_CADANG sc ON sc.kode_item = i.kode_item
             LEFT JOIN LAYANAN l ON l.kode_item = i.kode_item
             WHERE i.id_so = ?
             ORDER BY i.no_item ASC",
            's',
            [$id_so]
        );
        foreach ($items as $it) {
            $grand_total += (float) $it['subtotal'];
        }

        $logs = db_select(
            $conn,
            'SELECT waktu, status_baru FROM LOG_STATUS_SO WHERE id_so = ? ORDER BY waktu ASC',
            's',
            [$id_so]
        );

        $invoice = db_select_one(
            $conn,
            "SELECT iv.id_invoice,
                    iv.tgl_terbit,
                    iv.tgl_jatuh_tempo,
                    iv.total,
                    COALESCE(SUM(p.jumlah), 0) AS terbayar,
                    (iv.total - COALESCE(SUM(p.jumlah), 0)) AS sisa_tagihan
             FROM INVOICE iv
             LEFT JOIN PEMBAYARAN p ON p.id_invoice = iv.id_invoice
             WHERE iv.id_so = ?
             GROUP BY iv.id_invoice, iv.tgl_terbit, iv.tgl_jatuh_tempo, iv.total",
            's',
            [$id_so]
        );

        if ($invoice !== null) {
            $pembayaran_list = db_select(
                $conn,
                'SELECT no_bayar, tgl_bayar, jumlah, metode FROM PEMBAYARAN WHERE id_invoice = ? ORDER BY no_bayar ASC',
                's',
                [(string) $invoice['id_invoice']]
            );
        }
    } catch (mysqli_sql_exception $e) {
        $query_error = format_db_error($e);
    }
}

$stages = ['Diterima', 'Dikerjakan', 'Selesai', 'Diambil'];
$stage_times = [];
foreach ($logs as $lg) {
    $stage_times[(string) $lg['status_baru']] = (string) $lg['waktu'];
}
$current_stage_idx = $so !== null ? array_search((string) $so['status'], $stages, true) : 0;
if ($current_stage_idx === false) {
    $current_stage_idx = 0;
}

require_once dirname(__DIR__) . '/layout/header.php';
?>

<?php if ($query_error !== null): ?>
    <div class="flash-alert flash-error" role="alert">
        <div class="flash-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
        </div>
        <div class="flash-body">
            <strong class="flash-title">Gagal Memuat Detail Service Order</strong>
            <p class="flash-text"><?= h($query_error) ?></p>
        </div>
    </div>
<?php elseif ($so !== null): ?>

<section class="panel-card" aria-label="Tahapan status Service Order">
    <div class="panel-header">
        <div>
            <h2 class="card-heading">
                <?= h($so['id_so']) ?> &middot; <?= h($so['no_polisi']) ?> (<?= h($so['nama_pelanggan']) ?>)
            </h2>
            <p class="card-sub">
                Cabang <?= h($so['nama_cabang']) ?> &middot; Service Advisor: <?= h($so['nama_sa']) ?> (<?= h($so['sertifikasi_sa']) ?>)
            </p>
        </div>
        <div class="table-actions">
            <?= so_status_badge((string) $so['status']) ?>
        </div>
    </div>

    <ol class="status-stepper" aria-label="Urutan tahapan pengerjaan">
        <?php foreach ($stages as $idx => $stage):
            $step_class = '';
            if ($idx < $current_stage_idx || ($idx === $current_stage_idx && $stage === 'Diambil')) {
                $step_class = ' is-done';
            } elseif ($idx === $current_stage_idx) {
                $step_class = ' is-current';
            }
        ?>
            <li class="stepper-step<?= $step_class ?>">
                <span class="stepper-num">Tahap <?= $idx + 1 ?></span>
                <span class="stepper-name"><?= h($stage) ?></span>
                <span class="stepper-time">
                    <?= isset($stage_times[$stage]) ? h(format_tanggal_singkat($stage_times[$stage], true)) : 'Belum tercatat' ?>
                </span>
            </li>
        <?php endforeach; ?>
    </ol>
</section>

<section class="detail-grid" aria-label="Rincian Service Order">
    <div class="detail-stack">
        <article class="panel-card">
            <div class="panel-header">
                <div>
                    <h2 class="card-heading">Informasi Order &amp; Kendaraan</h2>
                    <p class="card-sub">Data kendaraan, pemilik, paket servis, penjamin asuransi, dan Member Card.</p>
                </div>
            </div>

            <dl class="meta-kv-grid">
                <div class="meta-kv-item">
                    <dt>Tanggal &amp; Jam Masuk</dt>
                    <dd><?= h(format_tanggal_indo($so['tgl_masuk'], true)) ?></dd>
                </div>
                <div class="meta-kv-item">
                    <dt>Tanggal &amp; Jam Selesai</dt>
                    <dd><?= $so['tgl_selesai'] ? h(format_tanggal_indo($so['tgl_selesai'], true)) : 'Belum selesai' ?></dd>
                </div>
                <div class="meta-kv-item">
                    <dt>Kendaraan</dt>
                    <dd><?= h($so['no_polisi']) ?> &middot; <?= h($so['nama_model']) ?> (<?= h($so['no_rangka']) ?>)</dd>
                </div>
                <div class="meta-kv-item">
                    <dt>Pemilik</dt>
                    <dd><?= h($so['nama_pelanggan']) ?> (<?= h($so['id_pelanggan']) ?>) &middot; <?= h($so['telepon_pelanggan'] ?: '-') ?></dd>
                </div>
                <div class="meta-kv-item">
                    <dt>Odometer</dt>
                    <dd><?= $so['odometer'] !== null ? number_format((int) $so['odometer'], 0, ',', '.') . ' km' : '-' ?></dd>
                </div>
                <div class="meta-kv-item">
                    <dt>Paket Servis</dt>
                    <dd>
                        <?= $so['id_paket']
                            ? h($so['id_paket'] . ' - ' . $so['nama_paket'] . ' (' . number_format((int) $so['interval_km'], 0, ',', '.') . ' km)')
                            : 'Tidak menggunakan paket' ?>
                    </dd>
                </div>
                <div class="meta-kv-item">
                    <dt>Asuransi Penjamin</dt>
                    <dd><?= $so['id_asuransi'] ? h($so['id_asuransi'] . ' - ' . $so['nama_asuransi']) : 'Pelanggan Umum' ?></dd>
                </div>
                <div class="meta-kv-item">
                    <dt>Member Card</dt>
                    <dd>
                        <?= $so['id_kartu']
                            ? h($so['id_kartu'] . ' (Sisa ' . format_rupiah($so['sisa_limit']) . ' / ' . format_rupiah($so['limit_kartu']) . ')')
                            : 'Tidak memakai Member Card' ?>
                    </dd>
                </div>
            </dl>
        </article>

        <article class="panel-card">
            <div class="panel-header">
                <div>
                    <h2 class="card-heading">Rincian Item Servis</h2>
                    <p class="card-sub">Daftar jasa layanan dan suku cadang pada tabel <code>ITEM_SERVIS</code>.</p>
                </div>
                <span class="metric-tag"><?= count($items) ?> Item</span>
            </div>

            <?php if ($items === []): ?>
                <div class="empty-state">
                    <p class="empty-state-title">Belum ada item servis tercatat</p>
                    <p class="empty-state-desc">Tambahkan layanan atau suku cadang melalui halaman Edit / Proses SO.</p>
                    <a href="<?= h(app_url('service_order/edit.php?id=' . rawurlencode($id_so))) ?>" class="btn-outline-sm">Tambah Item Servis</a>
                </div>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">Item Katalog</th>
                                <th scope="col">Jenis</th>
                                <th scope="col" class="num-cell">Qty</th>
                                <th scope="col" class="num-cell">Harga Satuan</th>
                                <th scope="col" class="num-cell">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $it): ?>
                                <tr>
                                    <td><?= (int) $it['no_item'] ?></td>
                                    <td>
                                        <span class="cell-primary"><?= h($it['nama_item']) ?></span>
                                        <span class="cell-secondary"><?= h($it['kode_item']) ?></span>
                                    </td>
                                    <td>
                                        <span class="count-pill<?= $it['jenis_item'] === 'Suku Cadang' ? ' count-pill--active' : '' ?>">
                                            <?= h($it['jenis_item']) ?>
                                        </span>
                                    </td>
                                    <td class="num-cell"><?= (int) $it['qty'] ?></td>
                                    <td class="num-cell"><?= h(format_rupiah($it['harga_satuan'])) ?></td>
                                    <td class="num-cell"><strong><?= h(format_rupiah($it['subtotal'])) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="table-total-row">
                                <td colspan="5">Grand Total Item Servis</td>
                                <td class="num-cell"><?= h(format_rupiah($grand_total)) ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </article>

        <article class="panel-card">
            <div class="panel-header">
                <div>
                    <h2 class="card-heading">Penugasan Mekanik</h2>
                    <p class="card-sub">Durasi kerja dihitung langsung melalui <code>TIMESTAMPDIFF(MINUTE, jam_mulai, jam_selesai)</code>.</p>
                </div>
                <span class="metric-tag"><?= count($penugasan) ?> Mekanik</span>
            </div>

            <?php if ($penugasan === []): ?>
                <div class="empty-state">
                    <p class="empty-state-title">Belum ada mekanik ditugaskan</p>
                    <p class="empty-state-desc">Tugaskan mekanik pada halaman Edit / Proses SO sebelum memulai pengerjaan.</p>
                    <a href="<?= h(app_url('service_order/edit.php?id=' . rawurlencode($id_so))) ?>" class="btn-outline-sm">Tugaskan Mekanik</a>
                </div>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th scope="col">Mekanik</th>
                                <th scope="col">Jam Mulai</th>
                                <th scope="col">Jam Selesai</th>
                                <th scope="col">Durasi Kerja</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($penugasan as $pm): ?>
                                <tr>
                                    <td>
                                        <span class="cell-primary"><?= h($pm['nama_mekanik']) ?></span>
                                        <span class="cell-secondary"><?= h($pm['id_mekanik']) ?> &middot; <?= h($pm['spesialisasi']) ?></span>
                                    </td>
                                    <td><?= h(format_tanggal_singkat($pm['jam_mulai'], true)) ?></td>
                                    <td><?= $pm['jam_selesai'] ? h(format_tanggal_singkat($pm['jam_selesai'], true)) : '<span class="status-badge status-badge--dikerjakan">Aktif</span>' ?></td>
                                    <td><?= h(format_durasi_menit($pm['menit_kerja'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </article>
    </div>

    <div class="detail-stack">
        <aside class="panel-card" aria-label="Timeline log status Service Order">
            <div class="panel-header">
                <div>
                    <h2 class="card-heading">Timeline Log Status</h2>
                    <p class="card-sub">Riwayat kronologis dari <code>LOG_STATUS_SO</code>.</p>
                </div>
                <span class="metric-tag"><?= count($logs) ?> Catatan</span>
            </div>

            <?php if ($logs === []): ?>
                <div class="empty-state">
                    <p class="empty-state-title">Belum ada riwayat log status</p>
                    <p class="empty-state-desc">Setiap perubahan status akan tercatat otomatis beserta stempel waktunya.</p>
                </div>
            <?php else: ?>
                <ol class="timeline-list">
                    <?php foreach ($logs as $lg): ?>
                        <li class="timeline-item">
                            <div class="timeline-head">
                                <?= so_status_badge((string) $lg['status_baru']) ?>
                                <span class="timeline-time"><?= h(format_tanggal_indo($lg['waktu'], true)) ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </aside>

        <aside class="panel-card" aria-label="Informasi invoice terkait">
            <div class="panel-header">
                <div>
                    <h2 class="card-heading">Informasi Invoice</h2>
                    <p class="card-sub">Status penagihan dan riwayat pembayaran untuk SO ini.</p>
                </div>
                <?php if ($invoice !== null): ?>
                    <div class="table-actions">
                        <span class="code-chip"><?= h($invoice['id_invoice']) ?></span>
                        <a
                            href="<?= h(app_url('invoice/print.php?id=' . rawurlencode((string) $invoice['id_invoice']))) ?>"
                            class="btn-outline-sm"
                            aria-label="Cetak invoice <?= h($invoice['id_invoice']) ?>"
                        >
                            Cetak Invoice
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($invoice === null): ?>
                <div class="empty-state">
                    <p class="empty-state-title">Invoice belum diterbitkan</p>
                    <p class="empty-state-desc">
                        Sesuai aturan bisnis, invoice hanya dapat diterbitkan setelah Service Order berstatus Selesai.
                    </p>
                </div>
            <?php else:
                $sisa = (float) $invoice['sisa_tagihan'];
                $lunas = $sisa <= 0.0;
            ?>
                <dl class="meta-kv-grid">
                    <div class="meta-kv-item">
                        <dt>Status Tagihan</dt>
                        <dd>
                            <span class="status-badge <?= $lunas ? 'status-badge--selesai' : 'status-badge--unpaid' ?>">
                                <?= $lunas ? 'Lunas' : 'Belum Lunas' ?>
                            </span>
                        </dd>
                    </div>
                    <div class="meta-kv-item">
                        <dt>Tanggal Terbit</dt>
                        <dd><?= h(format_tanggal_singkat($invoice['tgl_terbit'])) ?></dd>
                    </div>
                    <div class="meta-kv-item">
                        <dt>Jatuh Tempo</dt>
                        <dd><?= h(format_tanggal_singkat($invoice['tgl_jatuh_tempo'])) ?></dd>
                    </div>
                    <div class="meta-kv-item">
                        <dt>Total Invoice</dt>
                        <dd><?= h(format_rupiah($invoice['total'])) ?></dd>
                    </div>
                    <div class="meta-kv-item">
                        <dt>Sudah Dibayar</dt>
                        <dd><?= h(format_rupiah($invoice['terbayar'])) ?></dd>
                    </div>
                    <div class="meta-kv-item">
                        <dt>Sisa Tagihan</dt>
                        <dd><?= h(format_rupiah($sisa)) ?></dd>
                    </div>
                </dl>

                <?php if ($pembayaran_list !== []): ?>
                    <div class="table-scroll" style="margin-top: 14px;">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th scope="col">#</th>
                                    <th scope="col">Tanggal</th>
                                    <th scope="col">Metode</th>
                                    <th scope="col" class="num-cell">Jumlah</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pembayaran_list as $pb): ?>
                                    <tr>
                                        <td><?= (int) $pb['no_bayar'] ?></td>
                                        <td><?= h(format_tanggal_singkat($pb['tgl_bayar'])) ?></td>
                                        <td><?= h($pb['metode'] ?: '-') ?></td>
                                        <td class="num-cell"><?= h(format_rupiah($pb['jumlah'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </aside>
    </div>
</section>

<?php endif; ?>

<?php require_once dirname(__DIR__) . '/layout/footer.php'; ?>
