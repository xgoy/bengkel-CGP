<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$id_invoice = trim((string) ($_GET['id'] ?? ''));
if ($id_invoice === '') {
    set_flash('error', 'Parameter nomor invoice untuk dicetak tidak ditemukan.', 'Data Tidak Valid');
    redirect('invoice/index.php');
}

$inv = null;
$items = [];
$mekaniks = [];
$payments = [];
$total_item = 0.0;
$terbayar = 0.0;
$sisa_tagihan = 0.0;
$query_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $inv = db_select_one(
            $conn,
            "SELECT iv.id_invoice,
                    iv.id_so,
                    iv.tgl_terbit,
                    iv.tgl_jatuh_tempo,
                    iv.total,
                    so.tgl_masuk,
                    so.tgl_selesai,
                    so.odometer,
                    so.status AS status_so,
                    c.id_cabang,
                    c.nama_cabang,
                    kd.no_rangka,
                    kd.no_polisi,
                    mk.nama_model,
                    p.id_pelanggan,
                    p.nama AS nama_pelanggan,
                    p.telepon AS telepon_pelanggan,
                    sa_k.nama AS nama_sa,
                    sa.sertifikasi AS sertifikasi_sa,
                    pk.id_paket,
                    pk.nama_paket,
                    asr.nama_asuransi,
                    mc.id_kartu
             FROM INVOICE iv
             JOIN SERVICE_ORDER so ON so.id_so = iv.id_so
             JOIN CABANG c ON c.id_cabang = so.id_cabang
             JOIN KENDARAAN kd ON kd.no_rangka = so.no_rangka
             JOIN MODEL_KENDARAAN mk ON mk.id_model = kd.id_model
             JOIN PELANGGAN p ON p.id_pelanggan = kd.id_pelanggan
             JOIN SERVICE_ADVISOR sa ON sa.id_karyawan = so.id_sa
             JOIN KARYAWAN sa_k ON sa_k.id_karyawan = sa.id_karyawan
             LEFT JOIN PAKET_SERVIS pk ON pk.id_paket = so.id_paket
             LEFT JOIN ASURANSI asr ON asr.id_asuransi = so.id_asuransi
             LEFT JOIN MEMBER_CARD mc ON mc.id_kartu = so.id_kartu
             WHERE iv.id_invoice = ?",
            's',
            [$id_invoice]
        );

        if ($inv === null) {
            set_flash('error', 'Invoice "' . $id_invoice . '" tidak ditemukan pada database.', 'Data Tidak Ditemukan');
            redirect('invoice/index.php');
        }

        $active_cabang = get_active_cabang($conn);
        if ($active_cabang !== null && (string) $inv['id_cabang'] !== (string) $active_cabang['id_cabang']) {
            set_flash(
                'warning',
                'Invoice ' . $id_invoice . ' milik cabang ' . $inv['nama_cabang']
                . '. Ubah Cabang Aktif di sidebar ke ' . $inv['nama_cabang'] . ' atau Semua Cabang untuk mencetaknya.',
                'Beda Cabang Aktif'
            );
            redirect('invoice/index.php');
        }

        $id_so = (string) $inv['id_so'];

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
            $total_item += (float) $it['subtotal'];
        }

        $mekaniks = db_select(
            $conn,
            "SELECT k.nama AS nama_mekanik, m.spesialisasi
             FROM PENUGASAN_MEKANIK pm
             JOIN MEKANIK m ON m.id_karyawan = pm.id_mekanik
             JOIN KARYAWAN k ON k.id_karyawan = m.id_karyawan
             WHERE pm.id_so = ?
             ORDER BY pm.jam_mulai ASC",
            's',
            [$id_so]
        );

        $payments = db_select(
            $conn,
            'SELECT no_bayar, tgl_bayar, jumlah, metode FROM PEMBAYARAN WHERE id_invoice = ? ORDER BY no_bayar ASC',
            's',
            [$id_invoice]
        );
        foreach ($payments as $pb) {
            $terbayar += (float) $pb['jumlah'];
        }

        $sisa_tagihan = round((float) $inv['total'] - $terbayar, 2);
    } catch (mysqli_sql_exception $e) {
        $query_error = format_db_error($e);
    }
} else {
    $query_error = $db_connection_error ?? 'Koneksi database tidak tersedia.';
}

$is_lunas = ($sisa_tagihan <= 0.0);
$dicetak_pada = format_tanggal_indo(date('Y-m-d H:i:s'), true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Invoice <?= h($id_invoice) ?> | PT Cahaya Gratia Pratama</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --font-sans: 'Plus Jakarta Sans', 'Segoe UI', system-ui, -apple-system, sans-serif;
            --font-mono: 'IBM Plex Mono', ui-monospace, SFMono-Regular, Consolas, monospace;
            --blue-900: #16368F;
            --blue-800: #1E40AF;
            --blue-700: #1D4ED8;
            --blue-600: #2563EB;
            --blue-100: #DBEAFE;
            --blue-50: #EFF6FF;
            --ink-primary: #0F172A;
            --ink-secondary: #334155;
            --ink-muted: #475569;
            --border-subtle: #DCE6F4;
            --border-strong: #B9CDE8;
            --emerald-fg: #065F46;
            --emerald-bg: #D1FAE5;
            --emerald-border: #10B981;
            --crimson-fg: #991B1B;
            --crimson-bg: #FEE2E2;
            --crimson-border: #EF4444;
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100dvh;
            font-family: var(--font-sans);
            font-size: 0.9rem;
            line-height: 1.5;
            color: var(--ink-primary);
            background: linear-gradient(155deg, #E6F0FC 0%, #F2F7FE 52%, #DCE9FB 100%);
            padding: 20px 16px 40px;
        }

        a[href], button:not(:disabled) {
            cursor: pointer;
        }

        :focus-visible {
            outline: 2px solid var(--blue-700);
            outline-offset: 2px;
        }

        .print-toolbar {
            max-width: 820px;
            margin: 0 auto 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            padding: 12px 16px;
            border-radius: 16px;
            background: rgba(255, 255, 255, 0.82);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border: 1px solid rgba(255, 255, 255, 0.95);
            box-shadow: 0 12px 30px -18px rgba(15, 23, 42, 0.2);
        }

        .toolbar-group {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-primary,
        .btn-ghost {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 0 16px;
            border-radius: 10px;
            font-family: inherit;
            font-size: 0.875rem;
            font-weight: 700;
            text-decoration: none;
            border: 1px solid transparent;
            transition: background 150ms ease, border-color 150ms ease, transform 150ms ease;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--blue-800), var(--blue-600));
            color: #FFFFFF;
            box-shadow: 0 10px 22px -8px rgba(37, 99, 235, 0.45);
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, var(--blue-900), var(--blue-700));
            transform: translateY(-1px);
        }

        .btn-ghost {
            background: #FFFFFF;
            color: var(--ink-primary);
            border-color: var(--border-strong);
        }

        .btn-ghost:hover {
            background: var(--blue-50);
            border-color: var(--blue-600);
            color: var(--blue-700);
        }

        .invoice-sheet {
            max-width: 820px;
            margin: 0 auto;
            background: #FFFFFF;
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            box-shadow: 0 24px 50px -24px rgba(15, 23, 42, 0.18);
            padding: 34px 36px;
        }

        .sheet-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
            padding-bottom: 20px;
            border-bottom: 2px solid var(--blue-800);
            margin-bottom: 22px;
        }

        .company-block {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .company-mark {
            flex: 0 0 48px;
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: grid;
            place-items: center;
            font-weight: 800;
            font-size: 0.9rem;
            color: #FFFFFF;
            background: linear-gradient(145deg, var(--blue-800), var(--blue-600));
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .company-name {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--ink-primary);
        }

        .company-sub {
            margin: 2px 0 0;
            font-size: 0.84rem;
            color: var(--ink-secondary);
            font-weight: 600;
        }

        .company-contact {
            margin: 3px 0 0;
            font-size: 0.76rem;
            line-height: 1.45;
            color: var(--ink-muted);
        }

        .invoice-title-block {
            text-align: right;
        }

        .invoice-doc-label {
            margin: 0;
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--blue-700);
        }

        .invoice-number {
            margin: 2px 0 6px;
            font-family: var(--font-mono);
            font-size: 1.35rem;
            font-weight: 600;
            color: var(--ink-primary);
        }

        .status-stamp {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 8px;
            font-size: 0.78rem;
            font-weight: 800;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .status-stamp--lunas {
            background: var(--emerald-bg);
            color: var(--emerald-fg);
            border: 1px solid var(--emerald-border);
        }

        .status-stamp--unpaid {
            background: var(--crimson-bg);
            color: var(--crimson-fg);
            border: 1px solid var(--crimson-border);
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }

        .info-box {
            padding: 14px 16px;
            border-radius: 12px;
            background: #F8FAFC;
            border: 1px solid var(--border-subtle);
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .info-box-title {
            margin: 0 0 8px;
            font-size: 0.78rem;
            font-weight: 800;
            color: var(--blue-800);
        }

        .info-dl {
            margin: 0;
            display: grid;
            grid-template-columns: 112px minmax(0, 1fr);
            gap: 4px 10px;
            font-size: 0.84rem;
        }

        .info-dl dt {
            color: var(--ink-muted);
            font-weight: 600;
        }

        .info-dl dd {
            margin: 0;
            color: var(--ink-primary);
            font-weight: 700;
        }

        .mono {
            font-family: var(--font-mono);
            font-weight: 600;
        }

        .section-heading {
            margin: 0 0 10px;
            font-size: 0.92rem;
            font-weight: 800;
            color: var(--ink-primary);
        }

        .table-wrap {
            width: 100%;
            overflow-x: auto;
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            margin-bottom: 20px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.845rem;
            text-align: left;
        }

        thead th {
            background: #F1F5FB;
            color: var(--ink-secondary);
            font-size: 0.75rem;
            font-weight: 700;
            padding: 10px 12px;
            border-bottom: 1px solid var(--border-subtle);
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        tbody td {
            padding: 10px 12px;
            border-bottom: 1px solid var(--border-subtle);
            vertical-align: top;
        }

        tbody tr:last-child td {
            border-bottom: 0;
        }

        .num {
            text-align: right;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .bottom-split {
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(0, 0.85fr);
            gap: 18px;
            align-items: start;
            margin-bottom: 26px;
        }

        .totals-card {
            padding: 14px 16px;
            border-radius: 12px;
            background: var(--blue-50);
            border: 1px solid var(--blue-100);
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .totals-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 6px 0;
            font-size: 0.875rem;
            font-variant-numeric: tabular-nums;
        }

        .totals-row--grand {
            margin-top: 6px;
            padding-top: 10px;
            border-top: 1px solid var(--border-strong);
            font-size: 1rem;
            font-weight: 800;
            color: var(--blue-900);
        }

        .signatures {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 24px;
            padding-top: 18px;
            border-top: 1px dashed var(--border-strong);
            text-align: center;
            font-size: 0.84rem;
        }

        .sig-role {
            margin: 0;
            color: var(--ink-muted);
            font-weight: 600;
        }

        .sig-space {
            height: 54px;
        }

        .sig-name {
            margin: 0;
            font-weight: 800;
            color: var(--ink-primary);
            border-top: 1px solid var(--border-strong);
            display: inline-block;
            padding-top: 6px;
            min-width: 180px;
        }

        .sheet-footer {
            margin-top: 22px;
            padding-top: 12px;
            border-top: 1px solid var(--border-subtle);
            display: flex;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 0.76rem;
            color: var(--ink-muted);
        }

        .sheet-footer p {
            margin: 0;
        }

        .error-box {
            max-width: 820px;
            margin: 0 auto;
            padding: 18px 20px;
            border-radius: 14px;
            background: var(--crimson-bg);
            border: 1px solid var(--crimson-border);
            color: var(--crimson-fg);
        }

        @media (max-width: 679px) {
            body {
                padding: 12px 10px 24px;
            }
            .invoice-sheet {
                padding: 20px 16px;
            }
            .invoice-title-block {
                text-align: left;
            }
            .info-grid,
            .bottom-split,
            .signatures {
                grid-template-columns: minmax(0, 1fr);
            }
            .toolbar-group,
            .toolbar-group > * {
                width: 100%;
            }
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 14mm;
            }
            body {
                background: #FFFFFF;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            .invoice-sheet {
                max-width: 100%;
                border: 0;
                border-radius: 0;
                box-shadow: none;
                padding: 0;
            }
            .table-wrap {
                overflow: visible;
            }
        }
    </style>
</head>
<body>
    <header class="print-toolbar no-print">
        <div class="toolbar-group">
            <a href="<?= h(app_url('invoice/index.php')) ?>" class="btn-ghost">Kembali ke Daftar Invoice</a>
            <?php if ($inv !== null): ?>
                <a href="<?= h(app_url('service_order/detail.php?id=' . rawurlencode((string) $inv['id_so']))) ?>" class="btn-ghost">
                    Detail <?= h($inv['id_so']) ?>
                </a>
            <?php endif; ?>
        </div>
        <div class="toolbar-group">
            <button type="button" class="btn-primary" id="btn-print-invoice">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="6 9 6 2 18 2 18 9"/>
                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                    <rect width="12" height="8" x="6" y="14"/>
                </svg>
                <span>Cetak / Simpan PDF</span>
            </button>
        </div>
    </header>

    <main>
        <?php if ($query_error !== null || $inv === null): ?>
            <div class="error-box" role="alert">
                <strong>Gagal Memuat Invoice:</strong> <?= h($query_error ?? 'Data invoice tidak ditemukan.') ?>
            </div>
        <?php else: ?>
            <article class="invoice-sheet" aria-label="Dokumen Invoice <?= h($inv['id_invoice']) ?>">
                <div class="sheet-header">
                    <div class="company-block">
                        <div class="company-mark" aria-hidden="true">CGP</div>
                        <div>
                            <h1 class="company-name">PT Cahaya Gratia Pratama</h1>
                            <p class="company-sub">Dealer &amp; Bengkel Resmi Honda &middot; Cabang <?= h($inv['nama_cabang']) ?> (<?= h($inv['id_cabang']) ?>)</p>
                            <p class="company-contact">
                                Jl. Laode Hadi By Pass No. 8, Kendari, Sulawesi Tenggara 93116<br>
                                Telp: (0401) 3196666 / 3192555 &middot; 3190099 &middot; NPWP: 66.122.236.4-811.000
                            </p>
                        </div>
                    </div>

                    <div class="invoice-title-block">
                        <p class="invoice-doc-label">FAKTUR / INVOICE SERVIS</p>
                        <p class="invoice-number"><?= h($inv['id_invoice']) ?></p>
                        <span class="status-stamp <?= $is_lunas ? 'status-stamp--lunas' : 'status-stamp--unpaid' ?>">
                            <?= $is_lunas ? 'LUNAS' : 'BELUM LUNAS' ?>
                        </span>
                    </div>
                </div>

                <section class="info-grid" aria-label="Informasi pelanggan dan service order">
                    <div class="info-box">
                        <h2 class="info-box-title">Pelanggan &amp; Kendaraan</h2>
                        <dl class="info-dl">
                            <dt>Pelanggan</dt>
                            <dd><?= h($inv['nama_pelanggan']) ?> (<?= h($inv['id_pelanggan']) ?>)</dd>
                            <dt>Telepon</dt>
                            <dd><?= h($inv['telepon_pelanggan'] ?: '-') ?></dd>
                            <dt>No. Polisi</dt>
                            <dd class="mono"><?= h($inv['no_polisi']) ?></dd>
                            <dt>Model / Rangka</dt>
                            <dd><?= h($inv['nama_model']) ?> (<span class="mono"><?= h($inv['no_rangka']) ?></span>)</dd>
                            <dt>Odometer</dt>
                            <dd><?= $inv['odometer'] !== null ? number_format((int) $inv['odometer'], 0, ',', '.') . ' km' : '-' ?></dd>
                        </dl>
                    </div>

                    <div class="info-box">
                        <h2 class="info-box-title">Detail Penagihan &amp; Servis</h2>
                        <dl class="info-dl">
                            <dt>No. Service Order</dt>
                            <dd class="mono"><?= h($inv['id_so']) ?> (<?= h($inv['status_so']) ?>)</dd>
                            <dt>Tanggal Terbit</dt>
                            <dd><?= h(format_tanggal_indo($inv['tgl_terbit'])) ?></dd>
                            <dt>Jatuh Tempo</dt>
                            <dd><?= h(format_tanggal_indo($inv['tgl_jatuh_tempo'])) ?></dd>
                            <dt>Service Advisor</dt>
                            <dd><?= h($inv['nama_sa']) ?> (<?= h($inv['sertifikasi_sa']) ?>)</dd>
                            <dt>Penjamin / Kartu</dt>
                            <dd>
                                <?php
                                $penjamin = [];
                                if (!empty($inv['nama_asuransi'])) {
                                    $penjamin[] = $inv['nama_asuransi'];
                                }
                                if (!empty($inv['id_kartu'])) {
                                    $penjamin[] = 'Member ' . $inv['id_kartu'];
                                }
                                if (!empty($inv['nama_paket'])) {
                                    $penjamin[] = $inv['nama_paket'];
                                }
                                echo h($penjamin !== [] ? implode(' | ', $penjamin) : 'Pelanggan Umum');
                                ?>
                            </dd>
                        </dl>
                    </div>
                </section>

                <section aria-label="Rincian jasa dan suku cadang">
                    <h2 class="section-heading">Rincian Layanan &amp; Suku Cadang</h2>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col" style="width: 36px;">No</th>
                                    <th scope="col" style="width: 72px;">Kode</th>
                                    <th scope="col">Uraian Item</th>
                                    <th scope="col" style="width: 112px;">Kategori</th>
                                    <th scope="col" class="num" style="width: 54px;">Qty</th>
                                    <th scope="col" class="num" style="width: 120px;">Harga Satuan</th>
                                    <th scope="col" class="num" style="width: 126px;">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($items === []): ?>
                                    <tr>
                                        <td colspan="7">Tidak ada rincian item servis tercatat untuk Service Order ini.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($items as $it): ?>
                                        <tr>
                                            <td><?= (int) $it['no_item'] ?></td>
                                            <td class="mono"><?= h($it['kode_item']) ?></td>
                                            <td><strong><?= h($it['nama_item']) ?></strong></td>
                                            <td><?= h($it['jenis_item']) ?></td>
                                            <td class="num"><?= (int) $it['qty'] ?></td>
                                            <td class="num"><?= h(format_rupiah($it['harga_satuan'])) ?></td>
                                            <td class="num"><strong><?= h(format_rupiah($it['subtotal'])) ?></strong></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="bottom-split" aria-label="Riwayat pembayaran dan ringkasan total">
                    <div>
                        <h2 class="section-heading">Riwayat Pembayaran</h2>
                        <div class="table-wrap" style="margin-bottom: 10px;">
                            <table>
                                <thead>
                                    <tr>
                                        <th scope="col" style="width: 38px;">#</th>
                                        <th scope="col">Tanggal</th>
                                        <th scope="col">Metode</th>
                                        <th scope="col" class="num">Jumlah</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($payments === []): ?>
                                        <tr>
                                            <td colspan="4">Belum ada pembayaran tercatat.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($payments as $pb): ?>
                                            <tr>
                                                <td><?= (int) $pb['no_bayar'] ?></td>
                                                <td><?= h(format_tanggal_singkat($pb['tgl_bayar'])) ?></td>
                                                <td><?= h($pb['metode'] ?: '-') ?></td>
                                                <td class="num"><strong><?= h(format_rupiah($pb['jumlah'])) ?></strong></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($mekaniks !== []): ?>
                            <p style="margin: 0; font-size: 0.78rem; color: var(--ink-muted);">
                                Mekanik bertugas:
                                <?= h(implode(', ', array_map(
                                    static fn(array $m): string => $m['nama_mekanik'] . ' (' . $m['spesialisasi'] . ')',
                                    $mekaniks
                                ))) ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="totals-card">
                        <div class="totals-row">
                            <span>Subtotal Item Servis</span>
                            <strong><?= h(format_rupiah($total_item)) ?></strong>
                        </div>
                        <div class="totals-row">
                            <span>Total Tagihan Invoice</span>
                            <strong><?= h(format_rupiah($inv['total'])) ?></strong>
                        </div>
                        <div class="totals-row">
                            <span>Total Sudah Dibayar</span>
                            <strong><?= h(format_rupiah($terbayar)) ?></strong>
                        </div>
                        <div class="totals-row totals-row--grand">
                            <span>Sisa Tagihan</span>
                            <span><?= h(format_rupiah($sisa_tagihan)) ?></span>
                        </div>
                    </div>
                </section>

                <section class="signatures" aria-label="Kolom tanda tangan">
                    <div>
                        <p class="sig-role">Service Advisor</p>
                        <div class="sig-space"></div>
                        <p class="sig-name"><?= h($inv['nama_sa']) ?></p>
                    </div>
                    <div>
                        <p class="sig-role">Pelanggan</p>
                        <div class="sig-space"></div>
                        <p class="sig-name"><?= h($inv['nama_pelanggan']) ?></p>
                    </div>
                </section>

                <footer class="sheet-footer">
                    <p>PT Cahaya Gratia Pratama &middot; Sistem Informasi Operasional Bengkel (BengkelCGP)</p>
                    <p>Dicetak pada <?= h($dicetak_pada) ?></p>
                </footer>
            </article>
        <?php endif; ?>
    </main>

    <script>
        (function () {
            const printBtn = document.getElementById('btn-print-invoice');
            if (printBtn) {
                printBtn.addEventListener('click', function () {
                    window.print();
                });
            }
        })();
    </script>
</body>
</html>
