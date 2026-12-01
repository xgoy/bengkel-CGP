<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$allowed_methods = ['Tunai', 'Transfer', 'QRIS', 'Member Card', 'Klaim Asuransi'];
$allowed_filters = ['semua', 'belum_lunas', 'lunas'];
$filter = trim((string) ($_GET['status'] ?? 'semua'));
if (!in_array($filter, $allowed_filters, true)) {
    $filter = 'semua';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn instanceof mysqli && $db_connection_error === null) {
    $action = trim((string) ($_POST['action'] ?? ''));

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.', 'Permintaan Ditolak');
        redirect('invoice/index.php');
    }

    $active_cabang_post = get_active_cabang($conn);

    if ($action === 'create_invoice') {
        $id_so = trim((string) ($_POST['id_so'] ?? ''));
        $tgl_terbit = trim((string) ($_POST['tgl_terbit'] ?? ''));
        $tgl_jatuh_tempo = trim((string) ($_POST['tgl_jatuh_tempo'] ?? ''));

        if ($id_so === '') {
            set_flash('error', 'Pilih Service Order berstatus Selesai yang akan diterbitkan invoicenya.', 'Validasi Invoice');
            redirect('invoice/index.php');
        }
        if ($tgl_terbit === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_terbit)) {
            set_flash('error', 'Tanggal terbit invoice wajib diisi dengan format tanggal valid.', 'Validasi Tanggal');
            redirect('invoice/index.php');
        }
        $tempo_param = null;
        if ($tgl_jatuh_tempo !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_jatuh_tempo)) {
                set_flash('error', 'Format tanggal jatuh tempo tidak valid.', 'Validasi Tanggal');
                redirect('invoice/index.php');
            }
            if ($tgl_jatuh_tempo < $tgl_terbit) {
                set_flash('error', 'Tanggal jatuh tempo tidak boleh lebih awal dari tanggal terbit (ck_invoice_tempo).', 'Validasi Tanggal');
                redirect('invoice/index.php');
            }
            $tempo_param = $tgl_jatuh_tempo;
        }

        $in_tx = false;
        try {
            $conn->begin_transaction();
            $in_tx = true;

            $so_row = db_select_one(
                $conn,
                'SELECT id_so, id_cabang, status FROM SERVICE_ORDER WHERE id_so = ? FOR UPDATE',
                's',
                [$id_so]
            );
            if ($so_row === null) {
                throw new RuntimeException('Service Order "' . $id_so . '" tidak ditemukan.');
            }
            if ($active_cabang_post !== null && (string) $so_row['id_cabang'] !== (string) $active_cabang_post['id_cabang']) {
                throw new RuntimeException(
                    'Akses cabang ditolak: Service Order ' . $id_so . ' bukan milik cabang ' . $active_cabang_post['nama_cabang'] . '.'
                );
            }
            if ((string) $so_row['status'] !== 'Selesai') {
                throw new RuntimeException(
                    'Aturan bisnis menolak penerbitan: Invoice hanya dapat diterbitkan untuk Service Order berstatus Selesai (status saat ini: '
                    . $so_row['status'] . ').'
                );
            }

            $existing_inv = db_select_one(
                $conn,
                'SELECT id_invoice FROM INVOICE WHERE id_so = ? FOR UPDATE',
                's',
                [$id_so]
            );
            if ($existing_inv !== null) {
                throw new RuntimeException('Service Order ' . $id_so . ' sudah memiliki invoice ' . $existing_inv['id_invoice'] . '.');
            }

            $sum_row = db_select_one(
                $conn,
                'SELECT COUNT(*) AS jml_item, COALESCE(SUM(qty * harga_satuan), 0) AS total_servis FROM ITEM_SERVIS WHERE id_so = ?',
                's',
                [$id_so]
            );
            if ((int) ($sum_row['jml_item'] ?? 0) <= 0) {
                throw new RuntimeException(
                    'Service Order ' . $id_so . ' belum memiliki item servis (total Rp 0). Tambahkan layanan atau suku cadang pada halaman Edit Service Order terlebih dahulu.'
                );
            }
            $total_invoice = round((float) ($sum_row['total_servis'] ?? 0), 2);
            $created_inv = next_invoice_id($conn, true);

            $stmt_ins = $conn->prepare(
                'INSERT INTO INVOICE (id_invoice, id_so, tgl_terbit, tgl_jatuh_tempo, total) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt_ins->bind_param('ssssd', $created_inv, $id_so, $tgl_terbit, $tempo_param, $total_invoice);
            $stmt_ins->execute();
            $stmt_ins->close();

            $conn->commit();
            $in_tx = false;
            record_id_counter('invoice', extract_id_number($created_inv, '/^INV-(\d+)$/'));

            set_flash(
                'success',
                'Invoice ' . $created_inv . ' untuk ' . $id_so . ' berhasil diterbitkan dengan total ' . format_rupiah($total_invoice) . '.',
                'Invoice Diterbitkan'
            );
        } catch (mysqli_sql_exception $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', format_db_error($e), 'Gagal Menerbitkan Invoice');
        } catch (RuntimeException $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', $e->getMessage(), 'Penerbitan Invoice Ditolak');
        }
        redirect('invoice/index.php');
    }

    if ($action === 'add_payment') {
        $id_invoice = trim((string) ($_POST['id_invoice'] ?? ''));
        $tgl_bayar = trim((string) ($_POST['tgl_bayar'] ?? ''));
        $jumlah_raw = trim((string) ($_POST['jumlah'] ?? ''));
        $metode = trim((string) ($_POST['metode'] ?? ''));

        if ($id_invoice === '') {
            set_flash('error', 'Pilih invoice belum lunas yang akan dibayar.', 'Validasi Pembayaran');
            redirect('invoice/index.php');
        }
        if ($tgl_bayar === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_bayar)) {
            set_flash('error', 'Tanggal pembayaran wajib diisi dengan format tanggal valid.', 'Validasi Tanggal');
            redirect('invoice/index.php');
        }
        if ($jumlah_raw === '' || !is_numeric($jumlah_raw) || (float) $jumlah_raw <= 0) {
            set_flash('error', 'Jumlah pembayaran harus lebih dari 0 (CHECK jumlah > 0).', 'Validasi Nominal');
            redirect('invoice/index.php');
        }
        if (!in_array($metode, $allowed_methods, true)) {
            set_flash('error', 'Pilih metode pembayaran yang valid (Tunai, Transfer, QRIS, Member Card, atau Klaim Asuransi).', 'Validasi Metode');
            redirect('invoice/index.php');
        }

        $jumlah_val = round((float) $jumlah_raw, 2);

        $in_tx = false;
        try {
            $conn->begin_transaction();
            $in_tx = true;

            $inv_row = db_select_one(
                $conn,
                'SELECT iv.id_invoice, iv.id_so, iv.total, so.id_cabang, so.id_kartu
                 FROM INVOICE iv
                 JOIN SERVICE_ORDER so ON so.id_so = iv.id_so
                 WHERE iv.id_invoice = ?
                 FOR UPDATE',
                's',
                [$id_invoice]
            );
            if ($inv_row === null) {
                throw new RuntimeException('Invoice "' . $id_invoice . '" tidak ditemukan.');
            }
            if ($active_cabang_post !== null && (string) $inv_row['id_cabang'] !== (string) $active_cabang_post['id_cabang']) {
                throw new RuntimeException(
                    'Akses cabang ditolak: Invoice ' . $id_invoice . ' bukan milik cabang ' . $active_cabang_post['nama_cabang'] . '.'
                );
            }

            $pay_row = db_select_one(
                $conn,
                'SELECT COALESCE(SUM(jumlah), 0) AS terbayar, COALESCE(MAX(no_bayar), 0) + 1 AS next_no
                 FROM PEMBAYARAN
                 WHERE id_invoice = ?
                 FOR UPDATE',
                's',
                [$id_invoice]
            );
            $terbayar_lama = round((float) ($pay_row['terbayar'] ?? 0), 2);
            $next_no_bayar = (int) ($pay_row['next_no'] ?? 1);
            $sisa_tagihan = round((float) $inv_row['total'] - $terbayar_lama, 2);

            if ($sisa_tagihan <= 0.0) {
                throw new RuntimeException('Invoice ' . $id_invoice . ' sudah berstatus LUNAS.');
            }
            if ($jumlah_val > $sisa_tagihan) {
                throw new RuntimeException(
                    'Pembayaran ditolak: Nominal bayar (' . format_rupiah($jumlah_val)
                    . ') melebihi sisa tagihan (' . format_rupiah($sisa_tagihan) . ').'
                );
            }
            if ($next_no_bayar > 255) {
                throw new RuntimeException('Batas jumlah cicilan TINYINT UNSIGNED (255) untuk invoice ini telah tercapai.');
            }

            $mc_note = '';
            $id_kartu_use = null;
            if ($metode === 'Member Card') {
                $id_kartu_so = trim((string) ($inv_row['id_kartu'] ?? ''));
                if ($id_kartu_so === '') {
                    throw new RuntimeException(
                        'Pembayaran Member Card ditolak: Service Order ' . $inv_row['id_so'] . ' tidak menggunakan Member Card.'
                    );
                }
                $mc_row = db_select_one(
                    $conn,
                    'SELECT id_kartu, limit_kartu, sisa_limit FROM MEMBER_CARD WHERE id_kartu = ? FOR UPDATE',
                    's',
                    [$id_kartu_so]
                );
                if ($mc_row === null) {
                    throw new RuntimeException('Member Card "' . $id_kartu_so . '" tidak ditemukan.');
                }
                $sisa_kartu = round((float) $mc_row['sisa_limit'], 2);
                if ($sisa_kartu <= 0.0) {
                    throw new RuntimeException(
                        'Saldo Member Card ' . $id_kartu_so . ' sudah habis (Rp 0). Gunakan metode pembayaran lain.'
                    );
                }
                if ($jumlah_val > $sisa_kartu) {
                    throw new RuntimeException(
                        'Saldo Member Card ' . $id_kartu_so . ' tidak mencukupi (Sisa saldo: '
                        . format_rupiah($sisa_kartu) . ', nominal bayar: ' . format_rupiah($jumlah_val)
                        . '). Bayar maksimal ' . format_rupiah($sisa_kartu)
                        . ' menggunakan Member Card, lalu lunasi sisanya dengan Tunai, Transfer, atau QRIS.'
                    );
                }
                $id_kartu_use = $id_kartu_so;
                $sisa_kartu_baru = round($sisa_kartu - $jumlah_val, 2);
                $mc_note = ' Sisa saldo Member Card ' . $id_kartu_so . ' menjadi ' . format_rupiah($sisa_kartu_baru) . '.';
            }

            $stmt_pay = $conn->prepare(
                'INSERT INTO PEMBAYARAN (id_invoice, no_bayar, tgl_bayar, jumlah, metode) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt_pay->bind_param('sisds', $id_invoice, $next_no_bayar, $tgl_bayar, $jumlah_val, $metode);
            $stmt_pay->execute();
            $stmt_pay->close();

            if ($id_kartu_use !== null) {
                $stmt_mc = $conn->prepare('UPDATE MEMBER_CARD SET sisa_limit = sisa_limit - ? WHERE id_kartu = ?');
                $stmt_mc->bind_param('ds', $jumlah_val, $id_kartu_use);
                $stmt_mc->execute();
                $stmt_mc->close();
            }

            $sisa_baru = round($sisa_tagihan - $jumlah_val, 2);
            $conn->commit();
            $in_tx = false;

            $status_akhir = $sisa_baru <= 0.0
                ? 'Invoice kini berstatus LUNAS.'
                : 'Sisa tagihan menjadi ' . format_rupiah($sisa_baru) . '.';

            set_flash(
                'success',
                'Pembayaran #' . $next_no_bayar . ' pada ' . $id_invoice . ' sebesar '
                . format_rupiah($jumlah_val) . ' (' . $metode . ') berhasil dicatat. ' . $status_akhir . $mc_note,
                'Pembayaran Tercatat'
            );
        } catch (mysqli_sql_exception $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', format_db_error($e), 'Gagal Mencatat Pembayaran');
        } catch (RuntimeException $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', $e->getMessage(), 'Pembayaran Ditolak');
        }
        redirect('invoice/index.php');
    }
}

$active_cabang = ($conn instanceof mysqli && $db_connection_error === null) ? get_active_cabang($conn) : null;
$active_cabang_id = $active_cabang !== null ? (string) $active_cabang['id_cabang'] : '';

$page_title = 'Invoice & Pembayaran';
$active_menu = 'invoice';
$page_subtitle = $active_cabang !== null
    ? 'Penerbitan invoice, pembayaran bertahap, dan cetak faktur cabang ' . $active_cabang['nama_cabang']
    : 'Penerbitan invoice, pembayaran bertahap, dan cetak faktur seluruh cabang';
$topbar_action = null;

$next_inv_id = 'INV-001';
$invoices_all = [];
$invoices_display = [];
$unpaid_invoices = [];
$eligible_so = [];
$payments_by_inv = [];
$summary = [
    'total_invoice' => 0,
    'total_nilai' => 0.0,
    'total_terbayar' => 0.0,
    'total_sisa' => 0.0,
    'jml_belum_lunas' => 0,
    'jml_lunas' => 0,
];
$query_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $next_inv_id = next_invoice_id($conn, false);

        $invoices_all = db_select(
            $conn,
            "SELECT iv.id_invoice,
                    iv.id_so,
                    iv.tgl_terbit,
                    iv.tgl_jatuh_tempo,
                    iv.total,
                    COALESCE(SUM(p.jumlah), 0) AS terbayar,
                    (iv.total - COALESCE(SUM(p.jumlah), 0)) AS sisa_tagihan,
                    so.status AS status_so,
                    so.id_kartu,
                    mc.sisa_limit AS kartu_sisa_limit,
                    c.nama_cabang,
                    kd.no_polisi,
                    pl.nama AS nama_pelanggan,
                    COUNT(p.no_bayar) AS jml_pembayaran
             FROM INVOICE iv
             JOIN SERVICE_ORDER so ON so.id_so = iv.id_so
             JOIN CABANG c ON c.id_cabang = so.id_cabang
             JOIN KENDARAAN kd ON kd.no_rangka = so.no_rangka
             JOIN PELANGGAN pl ON pl.id_pelanggan = kd.id_pelanggan
             LEFT JOIN MEMBER_CARD mc ON mc.id_kartu = so.id_kartu
             LEFT JOIN PEMBAYARAN p ON p.id_invoice = iv.id_invoice
             WHERE (? = '' OR so.id_cabang = ?)
             GROUP BY iv.id_invoice, iv.id_so, iv.tgl_terbit, iv.tgl_jatuh_tempo, iv.total, so.status, so.id_kartu, mc.sisa_limit, c.nama_cabang, kd.no_polisi, pl.nama
             ORDER BY (iv.total - COALESCE(SUM(p.jumlah), 0)) DESC, iv.tgl_terbit DESC, iv.id_invoice DESC",
            'ss',
            [$active_cabang_id, $active_cabang_id]
        );

        foreach ($invoices_all as $inv) {
            $sisa = round((float) $inv['sisa_tagihan'], 2);
            $summary['total_invoice']++;
            $summary['total_nilai'] += (float) $inv['total'];
            $summary['total_terbayar'] += (float) $inv['terbayar'];
            if ($sisa > 0.0) {
                $summary['total_sisa'] += $sisa;
                $summary['jml_belum_lunas']++;
                $unpaid_invoices[] = $inv;
            } else {
                $summary['jml_lunas']++;
            }

            if ($filter === 'semua'
                || ($filter === 'belum_lunas' && $sisa > 0.0)
                || ($filter === 'lunas' && $sisa <= 0.0)) {
                $invoices_display[] = $inv;
            }
        }

        $payment_rows = db_select(
            $conn,
            "SELECT p.id_invoice, p.no_bayar, p.tgl_bayar, p.jumlah, p.metode
             FROM PEMBAYARAN p
             JOIN INVOICE iv ON iv.id_invoice = p.id_invoice
             JOIN SERVICE_ORDER so ON so.id_so = iv.id_so
             WHERE (? = '' OR so.id_cabang = ?)
             ORDER BY p.id_invoice ASC, p.no_bayar ASC",
            'ss',
            [$active_cabang_id, $active_cabang_id]
        );
        foreach ($payment_rows as $pr) {
            $payments_by_inv[(string) $pr['id_invoice']][] = $pr;
        }

        $eligible_so = db_select(
            $conn,
            "SELECT so.id_so,
                    so.tgl_selesai,
                    kd.no_polisi,
                    pl.nama AS nama_pelanggan,
                    COALESCE(SUM(i.qty * i.harga_satuan), 0) AS estimasi_total,
                    COUNT(i.no_item) AS jml_item
             FROM SERVICE_ORDER so
             JOIN KENDARAAN kd ON kd.no_rangka = so.no_rangka
             JOIN PELANGGAN pl ON pl.id_pelanggan = kd.id_pelanggan
             LEFT JOIN ITEM_SERVIS i ON i.id_so = so.id_so
             LEFT JOIN INVOICE iv ON iv.id_so = so.id_so
             WHERE so.status = 'Selesai'
               AND iv.id_invoice IS NULL
               AND (? = '' OR so.id_cabang = ?)
             GROUP BY so.id_so, so.tgl_selesai, kd.no_polisi, pl.nama
             ORDER BY so.tgl_selesai ASC, so.id_so ASC",
            'ss',
            [$active_cabang_id, $active_cabang_id]
        );
    } catch (mysqli_sql_exception $e) {
        $query_error = format_db_error($e);
    }
}

$today = date('Y-m-d');
$default_due_date = date('Y-m-d', strtotime('+30 days'));

require_once dirname(__DIR__) . '/layout/header.php';
?>

<?php if ($query_error !== null): ?>
    <div class="flash-alert flash-error" role="alert">
        <div class="flash-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
        </div>
        <div class="flash-body">
            <strong class="flash-title">Gagal Memuat Data Invoice</strong>
            <p class="flash-text"><?= h($query_error) ?></p>
        </div>
    </div>
<?php endif; ?>

<section class="summary-strip" aria-label="Ringkasan penagihan dan pembayaran">
    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Total Nilai Invoice (<?= $summary['total_invoice'] ?>)</p>
            <p class="summary-tile-value"><?= h(format_rupiah($summary['total_nilai'])) ?></p>
        </div>
        <span class="metric-tag metric-tag--blue"><?= $summary['jml_lunas'] ?> Lunas</span>
    </article>

    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Total Pembayaran Diterima</p>
            <p class="summary-tile-value"><?= h(format_rupiah($summary['total_terbayar'])) ?></p>
        </div>
        <span class="metric-tag metric-tag--emerald">Tercatat</span>
    </article>

    <article class="summary-tile">
        <div>
            <p class="summary-tile-label">Sisa Tagihan Belum Lunas</p>
            <p class="summary-tile-value"><?= h(format_rupiah($summary['total_sisa'])) ?></p>
        </div>
        <span class="metric-tag <?= $summary['jml_belum_lunas'] > 0 ? 'metric-tag--crimson' : 'metric-tag--emerald' ?>">
            <?= $summary['jml_belum_lunas'] ?> Invoice
        </span>
    </article>
</section>

<section class="invoice-forms-grid" aria-label="Formulir penerbitan invoice dan pencatatan pembayaran">
    <article class="panel-card">
        <div class="panel-header">
            <div>
                <h2 class="card-heading">Terbitkan Invoice Baru</h2>
                <p class="card-sub">Hanya menampilkan <code>SERVICE_ORDER</code> berstatus <code>Selesai</code> yang belum memiliki invoice.</p>
            </div>
            <span class="code-chip"><?= h($next_inv_id) ?></span>
        </div>

        <?php if ($eligible_so === []): ?>
            <div class="empty-state">
                <p class="empty-state-title">Tidak ada Service Order siap ditagih</p>
                <p class="empty-state-desc">
                    Seluruh Service Order berstatus Selesai sudah memiliki invoice. Ubah status SO yang sedang berjalan menjadi Selesai terlebih dahulu untuk menerbitkan invoice baru.
                </p>
                <a href="<?= h(app_url('service_order/index.php')) ?>" class="btn-outline-sm">Kelola Service Order</a>
            </div>
        <?php else: ?>
            <form method="POST" action="<?= h(app_url('invoice/index.php')) ?>" data-loading-form>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_invoice">

                <div class="form-grid">
                    <div class="form-field form-field--full">
                        <label class="form-label" for="inv_id_so">
                            Service Order (Status Selesai) <span class="form-required" aria-hidden="true">*</span>
                        </label>
                        <select id="inv_id_so" name="id_so" class="form-select" required>
                            <option value="">Pilih Service Order siap ditagih...</option>
                            <?php foreach ($eligible_so as $eso): ?>
                                <option value="<?= h($eso['id_so']) ?>">
                                    <?= h($eso['id_so']) ?> - <?= h($eso['no_polisi']) ?> (<?= h($eso['nama_pelanggan']) ?>) | Total <?= h(format_rupiah($eso['estimasi_total'])) ?> (<?= (int) $eso['jml_item'] ?> item)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="form-hint">Total tagihan dihitung otomatis dari <code>SUM(ITEM_SERVIS.qty * harga_satuan)</code>.</p>
                    </div>

                    <div class="form-field">
                        <label class="form-label" for="tgl_terbit">
                            Tanggal Terbit <span class="form-required" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="date"
                            id="tgl_terbit"
                            name="tgl_terbit"
                            class="form-input"
                            value="<?= h($today) ?>"
                            required
                        >
                    </div>

                    <div class="form-field">
                        <label class="form-label" for="tgl_jatuh_tempo">Tanggal Jatuh Tempo</label>
                        <input
                            type="date"
                            id="tgl_jatuh_tempo"
                            name="tgl_jatuh_tempo"
                            class="form-input"
                            value="<?= h($default_due_date) ?>"
                        >
                        <p class="form-hint">Default 30 hari dari tanggal terbit dan harus sama atau setelah tanggal terbit (<code>ck_invoice_tempo</code>).</p>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary" data-loading-text="Menerbitkan...">Terbitkan Invoice</button>
                </div>
            </form>
        <?php endif; ?>
    </article>

    <article class="panel-card">
        <div class="panel-header">
            <div>
                <h2 class="card-heading">Catat Pembayaran</h2>
                <p class="card-sub">Mendukung pembayaran bertahap atau terpisah (Tunai, Transfer, QRIS, Member Card, dan Klaim Asuransi) hingga maksimal <code>sisa_tagihan</code>.</p>
            </div>
            <span class="metric-tag <?= count($unpaid_invoices) > 0 ? 'metric-tag--crimson' : 'metric-tag--emerald' ?>">
                <?= count($unpaid_invoices) ?> Belum Lunas
            </span>
        </div>

        <?php if ($unpaid_invoices === []): ?>
            <div class="empty-state">
                <p class="empty-state-title">Semua invoice sudah lunas</p>
                <p class="empty-state-desc">
                    Tidak ada invoice dengan sisa tagihan di atas Rp 0. Formulir pembayaran otomatis aktif kembali saat invoice baru diterbitkan.
                </p>
            </div>
        <?php else: ?>
            <form method="POST" action="<?= h(app_url('invoice/index.php')) ?>" data-loading-form>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_payment">

                <div class="form-grid">
                    <div class="form-field form-field--full">
                        <label class="form-label" for="pay_id_invoice">
                            Invoice Belum Lunas <span class="form-required" aria-hidden="true">*</span>
                        </label>
                        <select id="pay_id_invoice" name="id_invoice" class="form-select" required>
                            <option value="">Pilih invoice belum lunas...</option>
                            <?php foreach ($unpaid_invoices as $uinv):
                                $sisa_num = round((float) $uinv['sisa_tagihan'], 2);
                                $uinv_kartu = (string) ($uinv['id_kartu'] ?? '');
                                $uinv_kartu_sisa = $uinv_kartu !== '' ? round((float) ($uinv['kartu_sisa_limit'] ?? 0), 2) : null;
                            ?>
                                <option
                                    value="<?= h($uinv['id_invoice']) ?>"
                                    data-sisa-raw="<?= h((string) (int) $sisa_num) ?>"
                                    data-sisa-label="<?= h(format_rupiah($sisa_num)) ?>"
                                    data-kartu-id="<?= h($uinv_kartu) ?>"
                                    data-kartu-sisa-raw="<?= $uinv_kartu_sisa !== null ? h((string) (int) floor($uinv_kartu_sisa)) : '' ?>"
                                    data-kartu-sisa-label="<?= $uinv_kartu_sisa !== null ? h(format_rupiah($uinv_kartu_sisa)) : '' ?>"
                                >
                                    <?= h($uinv['id_invoice']) ?> (<?= h($uinv['id_so']) ?> - <?= h($uinv['nama_pelanggan']) ?>) | Sisa <?= h(format_rupiah($sisa_num)) ?><?= $uinv_kartu !== '' ? ' | ' . h($uinv_kartu) . ' Sisa ' . h(format_rupiah($uinv_kartu_sisa)) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label class="form-label" for="pay_jumlah">
                            Jumlah Bayar (Rp) <span class="form-required" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="number"
                            id="pay_jumlah"
                            name="jumlah"
                            class="form-input"
                            min="1"
                            step="1"
                            placeholder="Contoh: 250000"
                            required
                        >
                        <p class="form-hint" id="pay-sisa-hint">Nominal harus lebih dari 0 dan tidak melebihi sisa tagihan.</p>
                    </div>

                    <div class="form-field">
                        <label class="form-label" for="pay_metode">
                            Metode Pembayaran <span class="form-required" aria-hidden="true">*</span>
                        </label>
                        <select id="pay_metode" name="metode" class="form-select" required>
                            <?php foreach ($allowed_methods as $m): ?>
                                <option value="<?= h($m) ?>"><?= h($m) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field form-field--full">
                        <label class="form-label" for="pay_tgl_bayar">
                            Tanggal Bayar <span class="form-required" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="date"
                            id="pay_tgl_bayar"
                            name="tgl_bayar"
                            class="form-input"
                            value="<?= h($today) ?>"
                            required
                        >
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary" data-loading-text="Mencatat...">Simpan Pembayaran</button>
                </div>
            </form>
        <?php endif; ?>
    </article>
</section>

<section class="panel-card" aria-label="Daftar invoice dan status pembayaran">
    <div class="panel-header">
        <div>
            <h2 class="card-heading">Daftar Invoice &amp; Riwayat Pembayaran</h2>
            <p class="card-sub">Perhitungan langsung <code>terbayar = COALESCE(SUM(PEMBAYARAN.jumlah), 0)</code> dan <code>sisa_tagihan = total - terbayar</code>.</p>
        </div>
        <span class="metric-tag">
            Menampilkan <strong><?= count($invoices_display) ?></strong> dari <?= $summary['total_invoice'] ?> invoice
        </span>
    </div>

    <div class="panel-toolbar">
        <div class="filter-pills" role="navigation" aria-label="Filter status pelunasan invoice">
            <a
                href="<?= h(app_url('invoice/index.php')) ?>"
                class="filter-pill<?= $filter === 'semua' ? ' is-active' : '' ?>"
                <?= $filter === 'semua' ? 'aria-current="true"' : '' ?>
            >
                <span>Semua</span>
                <span class="filter-count"><?= $summary['total_invoice'] ?></span>
            </a>
            <a
                href="<?= h(app_url('invoice/index.php?status=belum_lunas')) ?>"
                class="filter-pill<?= $filter === 'belum_lunas' ? ' is-active' : '' ?>"
                <?= $filter === 'belum_lunas' ? 'aria-current="true"' : '' ?>
            >
                <span>Belum Lunas</span>
                <span class="filter-count"><?= $summary['jml_belum_lunas'] ?></span>
            </a>
            <a
                href="<?= h(app_url('invoice/index.php?status=lunas')) ?>"
                class="filter-pill<?= $filter === 'lunas' ? ' is-active' : '' ?>"
                <?= $filter === 'lunas' ? 'aria-current="true"' : '' ?>
            >
                <span>Lunas</span>
                <span class="filter-count"><?= $summary['jml_lunas'] ?></span>
            </a>
        </div>
    </div>

    <?php if ($invoices_display === []): ?>
        <div class="empty-state">
            <p class="empty-state-title">Tidak ada invoice pada kategori ini</p>
            <p class="empty-state-desc">
                <?= $filter === 'belum_lunas'
                    ? 'Seluruh invoice yang telah diterbitkan saat ini berstatus LUNAS.'
                    : 'Belum ada data invoice pada filter yang dipilih.' ?>
            </p>
            <?php if ($filter !== 'semua'): ?>
                <a href="<?= h(app_url('invoice/index.php')) ?>" class="btn-outline-sm">Tampilkan Semua Invoice</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Invoice &amp; SO</th>
                        <th scope="col">Pelanggan &amp; Kendaraan</th>
                        <th scope="col">Terbit / Tempo</th>
                        <th scope="col" class="num-cell">Total</th>
                        <th scope="col" class="num-cell">Terbayar</th>
                        <th scope="col" class="num-cell">Sisa Tagihan</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($invoices_display as $inv):
                        $inv_id = (string) $inv['id_invoice'];
                        $sisa = round((float) $inv['sisa_tagihan'], 2);
                        $is_lunas = ($sisa <= 0.0);
                        $riwayat = $payments_by_inv[$inv_id] ?? [];
                    ?>
                        <tr>
                            <td>
                                <span class="code-chip"><?= h($inv_id) ?></span>
                                <span class="cell-secondary">
                                    <a href="<?= h(app_url('service_order/detail.php?id=' . rawurlencode((string) $inv['id_so']))) ?>">
                                        <?= h($inv['id_so']) ?>
                                    </a>
                                    &middot; <?= h($inv['nama_cabang']) ?> &middot; <?= h($inv['status_so']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="cell-primary"><?= h($inv['nama_pelanggan']) ?></span>
                                <span class="cell-secondary"><?= h($inv['no_polisi']) ?></span>
                                <?php if ($riwayat !== []): ?>
                                    <details class="payment-details">
                                        <summary>Riwayat bayar (<?= count($riwayat) ?>x)</summary>
                                        <ul class="payment-mini-list">
                                            <?php foreach ($riwayat as $pb): ?>
                                                <li>
                                                    <span>#<?= (int) $pb['no_bayar'] ?> &middot; <?= h(format_tanggal_singkat($pb['tgl_bayar'])) ?> (<?= h($pb['metode'] ?: '-') ?>)</span>
                                                    <strong><?= h(format_rupiah($pb['jumlah'])) ?></strong>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </details>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="cell-primary"><?= h(format_tanggal_singkat($inv['tgl_terbit'])) ?></span>
                                <span class="cell-secondary">Tempo: <?= h(format_tanggal_singkat($inv['tgl_jatuh_tempo'])) ?></span>
                            </td>
                            <td class="num-cell"><?= h(format_rupiah($inv['total'])) ?></td>
                            <td class="num-cell"><?= h(format_rupiah($inv['terbayar'])) ?></td>
                            <td class="num-cell">
                                <strong><?= h(format_rupiah($sisa)) ?></strong>
                            </td>
                            <td>
                                <?php if ($is_lunas): ?>
                                    <span class="status-badge status-badge--selesai">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m20 6-11 11-5-5"/></svg>
                                        <span>LUNAS</span>
                                    </span>
                                <?php else: ?>
                                    <span class="status-badge status-badge--unpaid">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
                                        <span>BELUM LUNAS</span>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a
                                    href="<?= h(app_url('invoice/print.php?id=' . rawurlencode($inv_id))) ?>"
                                    class="btn-outline-sm"
                                    aria-label="Cetak invoice <?= h($inv_id) ?>"
                                >
                                    Cetak
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__) . '/layout/footer.php'; ?>
