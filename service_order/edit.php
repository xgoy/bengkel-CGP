<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$id_so = trim((string) ($_POST['id_so'] ?? $_GET['id'] ?? ''));
if ($id_so === '') {
    set_flash('error', 'Parameter nomor Service Order tidak ditemukan.', 'Data Tidak Valid');
    redirect('service_order/index.php');
}

$stages = ['Diterima', 'Dikerjakan', 'Selesai', 'Diambil'];
$stage_index = array_flip($stages);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn instanceof mysqli && $db_connection_error === null) {
    $action = trim((string) ($_POST['action'] ?? ''));

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.', 'Permintaan Ditolak');
        redirect('service_order/edit.php?id=' . rawurlencode($id_so));
    }

    $active_cabang_post = get_active_cabang($conn);
    if ($active_cabang_post !== null) {
        $so_branch_check = db_select_one(
            $conn,
            'SELECT id_cabang FROM SERVICE_ORDER WHERE id_so = ?',
            's',
            [$id_so]
        );
        if ($so_branch_check !== null && (string) $so_branch_check['id_cabang'] !== (string) $active_cabang_post['id_cabang']) {
            set_flash(
                'error',
                'Akses cabang ditolak: Service Order ' . $id_so . ' bukan milik cabang ' . $active_cabang_post['nama_cabang'] . '.',
                'Akses Cabang Ditolak'
            );
            redirect('service_order/index.php');
        }
    }

    if ($action === 'update_so') {
        $new_status = trim((string) ($_POST['status'] ?? ''));
        $odometer_raw = trim((string) ($_POST['odometer'] ?? ''));

        if (!isset($stage_index[$new_status])) {
            set_flash('error', 'Status Service Order tidak valid. Gunakan Diterima, Dikerjakan, Selesai, atau Diambil.', 'Validasi Status');
            redirect('service_order/edit.php?id=' . rawurlencode($id_so));
        }

        $odometer_param = null;
        if ($odometer_raw !== '') {
            if (!ctype_digit($odometer_raw)) {
                set_flash('error', 'Odometer harus berupa bilangan bulat 0 atau lebih (CHECK >= 0).', 'Validasi Odometer');
                redirect('service_order/edit.php?id=' . rawurlencode($id_so));
            }
            $odometer_param = (int) $odometer_raw;
        }

        $in_tx = false;
        try {
            $conn->begin_transaction();
            $in_tx = true;

            $current = db_select_one(
                $conn,
                'SELECT id_so, status, odometer, tgl_masuk, tgl_selesai FROM SERVICE_ORDER WHERE id_so = ? FOR UPDATE',
                's',
                [$id_so]
            );
            if ($current === null) {
                throw new RuntimeException('Service Order "' . $id_so . '" tidak ditemukan.');
            }

            $cur_status = (string) $current['status'];
            $cur_odometer = $current['odometer'] === null ? null : (int) $current['odometer'];
            $odometer_locked = in_array($cur_status, ['Selesai', 'Diambil'], true);
            $cur_idx = (int) ($stage_index[$cur_status] ?? 0);
            $new_idx = (int) $stage_index[$new_status];

            if ($odometer_locked && $odometer_param !== $cur_odometer) {
                throw new RuntimeException(
                    'Odometer tidak dapat diubah karena Service Order ' . $id_so . ' sudah berstatus ' . $cur_status . '.'
                );
            }
            if ($odometer_locked) {
                $odometer_param = $cur_odometer;
            }

            if ($new_idx !== $cur_idx && $new_idx !== ($cur_idx + 1)) {
                throw new RuntimeException(
                    'Perubahan status harus berurutan (Diterima -> Dikerjakan -> Selesai -> Diambil). '
                    . 'Status "' . $cur_status . '" tidak dapat langsung diubah ke "' . $new_status . '".'
                );
            }

            if ($new_status !== $cur_status && in_array($new_status, ['Dikerjakan', 'Selesai'], true)) {
                $pm_count = db_select_one(
                    $conn,
                    'SELECT COUNT(*) AS jml FROM PENUGASAN_MEKANIK WHERE id_so = ?',
                    's',
                    [$id_so]
                );
                if ((int) ($pm_count['jml'] ?? 0) <= 0) {
                    throw new RuntimeException(
                        'Penugasan mekanik wajib diisi terlebih dahulu sebelum mengubah status menjadi ' . $new_status . '.'
                    );
                }
            }

            if ($new_status !== $cur_status && $new_status === 'Diambil') {
                $inv_check = db_select_one(
                    $conn,
                    'SELECT id_invoice FROM INVOICE WHERE id_so = ?',
                    's',
                    [$id_so]
                );
                if ($inv_check === null) {
                    throw new RuntimeException(
                        'Invoice belum diterbitkan untuk Service Order ini. Terbitkan invoice terlebih dahulu di menu Invoice & Pembayaran sebelum mengubah status menjadi Diambil.'
                    );
                }
            }

            $closed_mechanics = 0;
            if ($new_status === 'Selesai' && $cur_status !== 'Selesai') {
                $stmt_up = $conn->prepare(
                    'UPDATE SERVICE_ORDER
                     SET status = ?, tgl_selesai = GREATEST(NOW(), tgl_masuk), odometer = ?
                     WHERE id_so = ?'
                );
                $stmt_up->bind_param('sis', $new_status, $odometer_param, $id_so);
                $stmt_up->execute();
                $stmt_up->close();

                $stmt_pm_done = $conn->prepare(
                    'UPDATE PENUGASAN_MEKANIK
                     SET jam_selesai = GREATEST(NOW(), DATE_ADD(jam_mulai, INTERVAL 1 MINUTE))
                     WHERE id_so = ? AND jam_selesai IS NULL'
                );
                $stmt_pm_done->bind_param('s', $id_so);
                $stmt_pm_done->execute();
                $closed_mechanics = $stmt_pm_done->affected_rows;
                $stmt_pm_done->close();
            } else {
                $stmt_up = $conn->prepare(
                    'UPDATE SERVICE_ORDER
                     SET status = ?, odometer = ?
                     WHERE id_so = ?'
                );
                $stmt_up->bind_param('sis', $new_status, $odometer_param, $id_so);
                $stmt_up->execute();
                $stmt_up->close();
            }

            if ($new_status !== $cur_status) {
                $row_time = db_select_one(
                    $conn,
                    'SELECT GREATEST(NOW(), COALESCE(DATE_ADD(MAX(waktu), INTERVAL 1 SECOND), NOW())) AS next_waktu
                     FROM LOG_STATUS_SO
                     WHERE id_so = ?
                     FOR UPDATE',
                    's',
                    [$id_so]
                );
                $next_waktu = (string) ($row_time['next_waktu'] ?? date('Y-m-d H:i:s'));

                $stmt_log = $conn->prepare(
                    'INSERT INTO LOG_STATUS_SO (id_so, waktu, status_baru) VALUES (?, ?, ?)'
                );
                $stmt_log->bind_param('sss', $id_so, $next_waktu, $new_status);
                $stmt_log->execute();
                $stmt_log->close();
            }

            $conn->commit();
            $in_tx = false;

            if ($new_status !== $cur_status) {
                $msg = 'Status ' . $id_so . ' diperbarui dari ' . $cur_status . ' menjadi ' . $new_status . ' dan dicatat ke LOG_STATUS_SO.';
                if ($new_status === 'Selesai') {
                    $msg .= ' Waktu selesai (tgl_selesai) diisi otomatis.';
                    if ($closed_mechanics > 0) {
                        $msg .= ' ' . $closed_mechanics . ' penugasan mekanik aktif otomatis ditandai selesai.';
                    }
                }
                set_flash('success', $msg, 'Status Diperbarui');
            } else {
                set_flash('success', 'Data odometer Service Order ' . $id_so . ' berhasil diperbarui.', 'Perubahan Disimpan');
            }
        } catch (mysqli_sql_exception $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', format_db_error($e), 'Gagal Memperbarui Status');
        } catch (RuntimeException $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', $e->getMessage(), 'Validasi Status Ditolak');
        }
        redirect('service_order/edit.php?id=' . rawurlencode($id_so));
    }

    if ($action === 'assign_mekanik') {
        $id_mekanik = trim((string) ($_POST['id_mekanik'] ?? ''));
        if ($id_mekanik === '') {
            set_flash('error', 'Pilih mekanik yang akan ditugaskan terlebih dahulu.', 'Validasi Mekanik');
            redirect('service_order/edit.php?id=' . rawurlencode($id_so));
        }

        try {
            $so_cab = db_select_one(
                $conn,
                "SELECT so.id_cabang, c.nama_cabang
                 FROM SERVICE_ORDER so
                 JOIN CABANG c ON c.id_cabang = so.id_cabang
                 WHERE so.id_so = ?",
                's',
                [$id_so]
            );
            if ($so_cab === null) {
                set_flash('error', 'Service Order "' . $id_so . '" tidak ditemukan.', 'Data Tidak Ditemukan');
                redirect('service_order/index.php');
            }

            $mk_cab = db_select_one(
                $conn,
                "SELECT m.id_karyawan, k.nama, k.id_cabang, c.nama_cabang
                 FROM MEKANIK m
                 JOIN KARYAWAN k ON k.id_karyawan = m.id_karyawan
                 JOIN CABANG c ON c.id_cabang = k.id_cabang
                 WHERE m.id_karyawan = ?",
                's',
                [$id_mekanik]
            );
            if ($mk_cab === null) {
                set_flash('error', 'Mekanik "' . $id_mekanik . '" tidak ditemukan.', 'Validasi Mekanik');
                redirect('service_order/edit.php?id=' . rawurlencode($id_so));
            }
            if ((string) $mk_cab['id_cabang'] !== (string) $so_cab['id_cabang']) {
                set_flash(
                    'error',
                    'Mekanik ' . $mk_cab['nama'] . ' (' . $mk_cab['id_karyawan'] . ') bertugas di cabang '
                    . $mk_cab['nama_cabang'] . ', tidak dapat ditugaskan pada Service Order cabang '
                    . $so_cab['nama_cabang'] . '.',
                    'Cabang Mekanik Tidak Cocok'
                );
                redirect('service_order/edit.php?id=' . rawurlencode($id_so));
            }

            $stmt = $conn->prepare(
                'INSERT INTO PENUGASAN_MEKANIK (id_so, id_mekanik, jam_mulai, jam_selesai) VALUES (?, ?, NOW(), NULL)'
            );
            $stmt->bind_param('ss', $id_so, $id_mekanik);
            $stmt->execute();
            $stmt->close();

            set_flash('success', 'Mekanik ' . $mk_cab['nama'] . ' (' . $id_mekanik . ') berhasil ditugaskan pada ' . $id_so . '.', 'Mekanik Ditugaskan');
        } catch (mysqli_sql_exception $e) {
            if ((int) $e->getCode() === 1062) {
                set_flash('error', 'Mekanik ' . $id_mekanik . ' sudah tercatat bertugas pada Service Order ini.', 'Penugasan Duplikat');
            } else {
                set_flash('error', format_db_error($e), 'Gagal Menugaskan Mekanik');
            }
        }
        redirect('service_order/edit.php?id=' . rawurlencode($id_so));
    }

    if ($action === 'finish_mekanik') {
        $id_mekanik = trim((string) ($_POST['id_mekanik'] ?? ''));
        if ($id_mekanik === '') {
            set_flash('error', 'Kode mekanik tidak ditemukan.', 'Data Tidak Valid');
            redirect('service_order/edit.php?id=' . rawurlencode($id_so));
        }

        try {
            $stmt = $conn->prepare(
                'UPDATE PENUGASAN_MEKANIK
                 SET jam_selesai = GREATEST(NOW(), DATE_ADD(jam_mulai, INTERVAL 1 MINUTE))
                 WHERE id_so = ? AND id_mekanik = ? AND jam_selesai IS NULL'
            );
            $stmt->bind_param('ss', $id_so, $id_mekanik);
            $stmt->execute();
            $affected = $stmt->affected_rows;
            $stmt->close();

            if ($affected > 0) {
                set_flash('success', 'Pekerjaan mekanik ' . $id_mekanik . ' pada ' . $id_so . ' ditandai selesai.', 'Penugasan Selesai');
            } else {
                set_flash('info', 'Penugasan mekanik ' . $id_mekanik . ' sudah berstatus selesai sebelumnya.');
            }
        } catch (mysqli_sql_exception $e) {
            set_flash('error', format_db_error($e), 'Gagal Menandai Selesai');
        }
        redirect('service_order/edit.php?id=' . rawurlencode($id_so));
    }

    if ($action === 'add_item') {
        $kode_item = trim((string) ($_POST['kode_item'] ?? ''));
        $qty_raw = trim((string) ($_POST['qty'] ?? ''));

        if ($kode_item === '') {
            set_flash('error', 'Pilih item katalog yang akan ditambahkan.', 'Validasi Item');
            redirect('service_order/edit.php?id=' . rawurlencode($id_so));
        }
        if ($qty_raw === '' || !ctype_digit($qty_raw) || (int) $qty_raw <= 0) {
            set_flash('error', 'Kuantitas item harus lebih dari 0 (CHECK qty > 0).', 'Validasi Qty');
            redirect('service_order/edit.php?id=' . rawurlencode($id_so));
        }
        $qty = (int) $qty_raw;

        $in_tx = false;
        try {
            $conn->begin_transaction();
            $in_tx = true;

            $item_info = db_select_one(
                $conn,
                "SELECT ik.kode_item, ik.nama_item, ik.harga_standar, sc.stok
                 FROM ITEM_KATALOG ik
                 LEFT JOIN SUKU_CADANG sc ON sc.kode_item = ik.kode_item
                 WHERE ik.kode_item = ?
                 FOR UPDATE",
                's',
                [$kode_item]
            );
            if ($item_info === null) {
                throw new RuntimeException('Item katalog "' . $kode_item . '" tidak ditemukan.');
            }

            $stok_msg = '';
            if ($item_info['stok'] !== null) {
                $stok_tersedia = (int) $item_info['stok'];
                if ($stok_tersedia < $qty) {
                    throw new RuntimeException(
                        'Stok suku cadang ' . $item_info['nama_item'] . ' tidak mencukupi! (Tersedia: '
                        . $stok_tersedia . ', diminta: ' . $qty . ')'
                    );
                }
                $stmt_stok = $conn->prepare('UPDATE SUKU_CADANG SET stok = stok - ? WHERE kode_item = ?');
                $stmt_stok->bind_param('is', $qty, $kode_item);
                $stmt_stok->execute();
                $stmt_stok->close();
                $stok_msg = ' Stok suku cadang berkurang ' . $qty . ' unit (sisa ' . ($stok_tersedia - $qty) . ').';
            }

            $row_no = db_select_one(
                $conn,
                'SELECT COALESCE(MAX(no_item), 0) + 1 AS next_no FROM ITEM_SERVIS WHERE id_so = ? FOR UPDATE',
                's',
                [$id_so]
            );
            $next_no = (int) ($row_no['next_no'] ?? 1);
            $harga_satuan = (float) $item_info['harga_standar'];

            $stmt_ins = $conn->prepare(
                'INSERT INTO ITEM_SERVIS (id_so, no_item, kode_item, qty, harga_satuan) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt_ins->bind_param('sisid', $id_so, $next_no, $kode_item, $qty, $harga_satuan);
            $stmt_ins->execute();
            $stmt_ins->close();

            $conn->commit();
            $in_tx = false;

            set_flash(
                'success',
                'Item #' . $next_no . ' (' . $item_info['nama_item'] . ' x ' . $qty . ') berhasil ditambahkan ke ' . $id_so . '.' . $stok_msg,
                'Item Servis Ditambahkan'
            );
        } catch (mysqli_sql_exception $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', format_db_error($e), 'Gagal Menambah Item Servis');
        } catch (RuntimeException $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', $e->getMessage(), 'Penambahan Item Ditolak');
        }
        redirect('service_order/edit.php?id=' . rawurlencode($id_so));
    }
}

$page_title = 'Proses Service Order ' . $id_so;
$active_menu = 'service_order';
$page_subtitle = 'Status berurutan, penugasan mekanik, dan item servis susulan';
$topbar_secondary = [
    'label' => 'Kembali ke Daftar',
    'href' => app_url('service_order/index.php'),
];
$topbar_action = [
    'label' => 'Lihat Detail & Log',
    'href' => app_url('service_order/detail.php?id=' . rawurlencode($id_so)),
];

$so = null;
$invoice_so = null;
$penugasan = [];
$available_mekanik = [];
$items = [];
$katalog_list = [];
$logs = [];
$grand_total = 0.0;
$query_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $so = db_select_one(
            $conn,
            "SELECT so.id_so,
                    so.id_cabang,
                    so.tgl_masuk,
                    so.tgl_selesai,
                    so.odometer,
                    so.status,
                    c.nama_cabang,
                    kd.no_rangka,
                    kd.no_polisi,
                    mk.nama_model,
                    p.nama AS nama_pelanggan,
                    sa_k.nama AS nama_sa
             FROM SERVICE_ORDER so
             JOIN CABANG c ON c.id_cabang = so.id_cabang
             JOIN KENDARAAN kd ON kd.no_rangka = so.no_rangka
             JOIN MODEL_KENDARAAN mk ON mk.id_model = kd.id_model
             JOIN PELANGGAN p ON p.id_pelanggan = kd.id_pelanggan
             JOIN KARYAWAN sa_k ON sa_k.id_karyawan = so.id_sa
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
                    c.nama_cabang,
                    pm.jam_mulai,
                    pm.jam_selesai,
                    TIMESTAMPDIFF(MINUTE, pm.jam_mulai, pm.jam_selesai) AS menit_kerja
             FROM PENUGASAN_MEKANIK pm
             JOIN MEKANIK m ON m.id_karyawan = pm.id_mekanik
             JOIN KARYAWAN k ON k.id_karyawan = m.id_karyawan
             JOIN CABANG c ON c.id_cabang = k.id_cabang
             WHERE pm.id_so = ?
             ORDER BY pm.jam_mulai ASC",
            's',
            [$id_so]
        );

        $available_mekanik = db_select(
            $conn,
            "SELECT m.id_karyawan, k.nama, m.spesialisasi, c.nama_cabang
             FROM MEKANIK m
             JOIN KARYAWAN k ON k.id_karyawan = m.id_karyawan
             JOIN CABANG c ON c.id_cabang = k.id_cabang
             WHERE k.id_cabang = ?
               AND m.id_karyawan NOT IN (SELECT id_mekanik FROM PENUGASAN_MEKANIK WHERE id_so = ?)
             ORDER BY m.id_karyawan ASC",
            'ss',
            [(string) $so['id_cabang'], $id_so]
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

        $katalog_list = db_select(
            $conn,
            "SELECT ik.kode_item, ik.nama_item, ik.harga_standar, l.durasi_menit, sc.stok
             FROM ITEM_KATALOG ik
             LEFT JOIN LAYANAN l ON l.kode_item = ik.kode_item
             LEFT JOIN SUKU_CADANG sc ON sc.kode_item = ik.kode_item
             ORDER BY ik.kode_item ASC"
        );

        $logs = db_select(
            $conn,
            'SELECT waktu, status_baru FROM LOG_STATUS_SO WHERE id_so = ? ORDER BY waktu ASC',
            's',
            [$id_so]
        );

        $invoice_so = db_select_one(
            $conn,
            'SELECT id_invoice, total FROM INVOICE WHERE id_so = ?',
            's',
            [$id_so]
        );
    } catch (mysqli_sql_exception $e) {
        $query_error = format_db_error($e);
    }
}

$cur_status = (string) ($so['status'] ?? 'Diterima');
$cur_idx = (int) ($stage_index[$cur_status] ?? 0);
$next_stage = $stages[$cur_idx + 1] ?? null;
$odometer_locked = in_array($cur_status, ['Selesai', 'Diambil'], true);
$needs_mechanic = ($next_stage === 'Dikerjakan' && $penugasan === []);
$needs_invoice = ($next_stage === 'Diambil' && $invoice_so === null);

$stage_times = [];
foreach ($logs as $lg) {
    $stage_times[(string) $lg['status_baru']] = (string) $lg['waktu'];
}

require_once dirname(__DIR__) . '/layout/header.php';
?>

<?php if ($query_error !== null): ?>
    <div class="flash-alert flash-error" role="alert">
        <div class="flash-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
        </div>
        <div class="flash-body">
            <strong class="flash-title">Gagal Memuat Service Order</strong>
            <p class="flash-text"><?= h($query_error) ?></p>
        </div>
    </div>
<?php elseif ($so !== null): ?>

<section class="panel-card" aria-label="Status pengerjaan berurutan">
    <div class="panel-header">
        <div>
            <h2 class="card-heading">
                <?= h($so['id_so']) ?> &middot; <?= h($so['no_polisi']) ?> (<?= h($so['nama_pelanggan']) ?>)
            </h2>
            <p class="card-sub">
                Cabang <?= h($so['nama_cabang']) ?> &middot; Masuk <?= h(format_tanggal_indo($so['tgl_masuk'], true)) ?> &middot; Service Advisor: <?= h($so['nama_sa']) ?>
            </p>
        </div>
        <div class="table-actions">
            <?= so_status_badge($cur_status) ?>
        </div>
    </div>

    <ol class="status-stepper" aria-label="Alur status berurutan">
        <?php foreach ($stages as $idx => $stage):
            $step_class = '';
            if ($idx < $cur_idx || ($idx === $cur_idx && $stage === 'Diambil')) {
                $step_class = ' is-done';
            } elseif ($idx === $cur_idx) {
                $step_class = ' is-current';
            }
        ?>
            <li class="stepper-step<?= $step_class ?>">
                <span class="stepper-num">Tahap <?= $idx + 1 ?></span>
                <span class="stepper-name"><?= h($stage) ?></span>
                <span class="stepper-time">
                    <?= isset($stage_times[$stage]) ? h(format_tanggal_singkat($stage_times[$stage], true)) : 'Menunggu' ?>
                </span>
            </li>
        <?php endforeach; ?>
    </ol>
</section>

<section class="detail-grid" aria-label="Pengelolaan Service Order">
    <div class="detail-stack">
        <article class="panel-card">
            <div class="panel-header">
                <div>
                    <h2 class="card-heading">1. Perbarui Status &amp; Odometer</h2>
                    <p class="card-sub">
                        Status hanya dapat maju satu tahap secara berurutan (<code>Diterima &rarr; Dikerjakan &rarr; Selesai &rarr; Diambil</code>) dan otomatis tercatat di <code>LOG_STATUS_SO</code>.
                    </p>
                </div>
            </div>

            <form method="POST" action="<?= h(app_url('service_order/edit.php?id=' . rawurlencode($id_so))) ?>" data-loading-form>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_so">
                <input type="hidden" name="id_so" value="<?= h($id_so) ?>">

                <div class="form-grid">
                    <div class="form-field">
                        <label class="form-label" for="status">Status Pengerjaan</label>
                        <select id="status" name="status" class="form-select" required>
                            <option value="<?= h($cur_status) ?>" selected>
                                <?= h($cur_status) ?> (Status saat ini)
                            </option>
                            <?php if ($next_stage !== null): ?>
                                <option value="<?= h($next_stage) ?>"<?= ($needs_mechanic || $needs_invoice) ? ' disabled' : '' ?>>
                                    <?php if ($needs_mechanic): ?>
                                        Lanjutkan ke: Dikerjakan (tugaskan mekanik terlebih dahulu)
                                    <?php elseif ($needs_invoice): ?>
                                        Lanjutkan ke: Diambil (terbitkan invoice terlebih dahulu)
                                    <?php else: ?>
                                        Lanjutkan ke: <?= h($next_stage) ?>
                                    <?php endif; ?>
                                </option>
                            <?php endif; ?>
                        </select>
                        <p class="form-hint">
                            <?php if ($needs_mechanic): ?>
                                Tugaskan minimal 1 mekanik pada panel 2 di bawah sebelum melanjutkan ke <strong>Dikerjakan</strong>.
                            <?php elseif ($needs_invoice): ?>
                                Terbitkan invoice pada menu <strong>Invoice &amp; Pembayaran</strong> sebelum melanjutkan ke <strong>Diambil</strong>.
                            <?php elseif ($next_stage === 'Selesai'): ?>
                                Memilih <strong>Selesai</strong> akan mengisi <code>tgl_selesai</code> otomatis dan menandai mekanik aktif selesai.
                            <?php elseif ($next_stage !== null): ?>
                                Tahap berikutnya yang diizinkan adalah <strong><?= h($next_stage) ?></strong>.
                            <?php else: ?>
                                Service Order sudah berada pada tahap akhir (<strong>Diambil</strong>).
                            <?php endif; ?>
                        </p>
                    </div>

                    <div class="form-field">
                        <label class="form-label" for="odometer">Odometer (km)</label>
                        <input
                            type="number"
                            id="odometer"
                            name="odometer"
                            class="form-input"
                            min="0"
                            step="1"
                            value="<?= $so['odometer'] !== null ? h((string) $so['odometer']) : '' ?>"
                            placeholder="Contoh: 15000"
                            <?= $odometer_locked ? 'readonly' : '' ?>
                        >
                        <p class="form-hint">
                            <?php if ($odometer_locked): ?>
                                Terkunci karena Service Order sudah berstatus <?= h($cur_status) ?>.
                            <?php endif; ?>
                            <?= $so['tgl_selesai']
                                ? 'Selesai tercatat: ' . h(format_tanggal_singkat($so['tgl_selesai'], true))
                                : 'Dapat dilengkapi selama pengerjaan; terkunci saat status Selesai. Waktu selesai diisi otomatis saat Selesai.' ?>
                        </p>
                    </div>
                </div>

                <div class="form-actions">
                    <?php if ($next_stage !== null || !$odometer_locked): ?>
                        <button type="submit" class="btn-primary" data-loading-text="Memperbarui...">Simpan Status &amp; Perubahan</button>
                    <?php endif; ?>
                    <?php if ($needs_invoice): ?>
                        <a href="<?= h(app_url('invoice/index.php')) ?>" class="btn-outline-sm">Terbitkan Invoice</a>
                    <?php elseif ($invoice_so !== null): ?>
                        <a href="<?= h(app_url('invoice/print.php?id=' . rawurlencode((string) $invoice_so['id_invoice']))) ?>" class="btn-outline-sm">
                            Cetak <?= h($invoice_so['id_invoice']) ?>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </article>

        <article class="panel-card">
            <div class="panel-header">
                <div>
                    <h2 class="card-heading">2. Kelola Penugasan Mekanik</h2>
                    <p class="card-sub">Tugaskan mekanik baru atau tandai selesai (<code>jam_selesai &gt; jam_mulai</code> sesuai <code>ck_penugasan_jam</code>).</p>
                </div>
                <span class="metric-tag"><?= count($penugasan) ?> Ditugaskan</span>
            </div>

            <?php if ($penugasan === []): ?>
                <div class="empty-state">
                    <p class="empty-state-title">Belum ada mekanik bertugas</p>
                    <p class="empty-state-desc">Pilih mekanik pada formulir di bawah untuk mulai mencatat penugasan.</p>
                </div>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th scope="col">Mekanik</th>
                                <th scope="col">Mulai</th>
                                <th scope="col">Selesai / Durasi</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($penugasan as $pm): ?>
                                <tr>
                                    <td>
                                        <span class="cell-primary"><?= h($pm['nama_mekanik']) ?></span>
                                        <span class="cell-secondary"><?= h($pm['id_mekanik']) ?> &middot; <?= h($pm['spesialisasi']) ?> (<?= h($pm['nama_cabang']) ?>)</span>
                                    </td>
                                    <td><?= h(format_tanggal_singkat($pm['jam_mulai'], true)) ?></td>
                                    <td>
                                        <?php if ($pm['jam_selesai']): ?>
                                            <span class="cell-primary"><?= h(format_tanggal_singkat($pm['jam_selesai'], true)) ?></span>
                                            <span class="cell-secondary"><?= h(format_durasi_menit($pm['menit_kerja'])) ?></span>
                                        <?php else: ?>
                                            <span class="status-badge status-badge--dikerjakan">Sedang bekerja</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($pm['jam_selesai'] === null): ?>
                                            <form method="POST" action="<?= h(app_url('service_order/edit.php?id=' . rawurlencode($id_so))) ?>" class="inline-delete-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="finish_mekanik">
                                                <input type="hidden" name="id_so" value="<?= h($id_so) ?>">
                                                <input type="hidden" name="id_mekanik" value="<?= h($pm['id_mekanik']) ?>">
                                                <button type="submit" class="btn-success-sm">Tandai Selesai</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="muted-none">Tuntas</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($available_mekanik !== []): ?>
                <form method="POST" action="<?= h(app_url('service_order/edit.php?id=' . rawurlencode($id_so))) ?>" class="inline-add-form inline-add-form--2col" data-loading-form>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="assign_mekanik">
                    <input type="hidden" name="id_so" value="<?= h($id_so) ?>">

                    <div class="form-field">
                        <label class="form-label" for="id_mekanik_add">Tugaskan Mekanik Cabang <?= h($so['nama_cabang']) ?></label>
                        <select id="id_mekanik_add" name="id_mekanik" class="form-select" required>
                            <option value="">Pilih mekanik cabang <?= h($so['nama_cabang']) ?>...</option>
                            <?php foreach ($available_mekanik as $mk): ?>
                                <option value="<?= h($mk['id_karyawan']) ?>">
                                    <?= h($mk['id_karyawan']) ?> - <?= h($mk['nama']) ?> (<?= h($mk['spesialisasi']) ?>, <?= h($mk['nama_cabang']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn-primary" data-loading-text="Menugaskan...">Tugaskan</button>
                </form>
            <?php else: ?>
                <p class="form-hint" style="margin-top: 12px;">Seluruh mekanik cabang <?= h($so['nama_cabang']) ?> sudah ditugaskan pada Service Order ini.</p>
            <?php endif; ?>
        </article>
    </div>

    <div class="detail-stack">
        <article class="panel-card">
            <div class="panel-header">
                <div>
                    <h2 class="card-heading">3. Item Servis &amp; Penambahan Susulan</h2>
                    <p class="card-sub">Menambah suku cadang susulan otomatis memvalidasi dan mengurangi stok pada <code>SUKU_CADANG</code>.</p>
                </div>
                <span class="metric-tag"><?= count($items) ?> Item</span>
            </div>

            <?php if ($items === []): ?>
                <div class="empty-state">
                    <p class="empty-state-title">Belum ada item servis</p>
                    <p class="empty-state-desc">Tambahkan jasa layanan atau suku cadang menggunakan formulir di bawah.</p>
                </div>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">Item</th>
                                <th scope="col" class="num-cell">Qty</th>
                                <th scope="col" class="num-cell">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $it): ?>
                                <tr>
                                    <td><?= (int) $it['no_item'] ?></td>
                                    <td>
                                        <span class="cell-primary"><?= h($it['nama_item']) ?></span>
                                        <span class="cell-secondary"><?= h($it['kode_item']) ?> &middot; <?= h($it['jenis_item']) ?> &middot; <?= h(format_rupiah($it['harga_satuan'])) ?></span>
                                    </td>
                                    <td class="num-cell"><?= (int) $it['qty'] ?></td>
                                    <td class="num-cell"><?= h(format_rupiah($it['subtotal'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="table-total-row">
                                <td colspan="3">Grand Total</td>
                                <td class="num-cell"><?= h(format_rupiah($grand_total)) ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= h(app_url('service_order/edit.php?id=' . rawurlencode($id_so))) ?>" class="inline-add-form" data-loading-form>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_item">
                <input type="hidden" name="id_so" value="<?= h($id_so) ?>">

                <div class="form-field">
                    <label class="form-label" for="kode_item_add">Tambah Item Katalog</label>
                    <select id="kode_item_add" name="kode_item" class="form-select" required>
                        <option value="">Pilih layanan / suku cadang...</option>
                        <?php foreach ($katalog_list as $kat):
                            $label_jenis = $kat['stok'] !== null
                                ? 'Stok ' . (int) $kat['stok']
                                : (int) $kat['durasi_menit'] . ' mnt';
                        ?>
                            <option value="<?= h($kat['kode_item']) ?>">
                                <?= h($kat['kode_item']) ?> - <?= h($kat['nama_item']) ?> (<?= h($label_jenis) ?> | <?= h(format_rupiah($kat['harga_standar'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-field">
                    <label class="form-label" for="qty_add">Qty</label>
                    <input type="number" id="qty_add" name="qty" class="form-input" min="1" step="1" value="1" required>
                </div>

                <button type="submit" class="btn-primary" data-loading-text="Menambah...">Tambah</button>
            </form>
        </article>

        <aside class="panel-card" aria-label="Ringkasan log status terbaru">
            <div class="panel-header">
                <div>
                    <h2 class="card-heading">Log Status Tercatat</h2>
                    <p class="card-sub">Urutan kronologis dari <code>LOG_STATUS_SO</code>.</p>
                </div>
            </div>
            <ol class="timeline-list">
                <?php foreach ($logs as $lg): ?>
                    <li class="timeline-item">
                        <div class="timeline-head">
                            <?= so_status_badge((string) $lg['status_baru']) ?>
                            <span class="timeline-time"><?= h(format_tanggal_singkat($lg['waktu'], true)) ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </aside>
    </div>
</section>

<?php endif; ?>

<?php require_once dirname(__DIR__) . '/layout/footer.php'; ?>
