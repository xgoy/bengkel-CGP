<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$page_title = 'Buat Service Order';
$active_menu = 'service_order';
$page_subtitle = 'Penerimaan kendaraan, paket servis, item katalog, potongan stok otomatis, dan penugasan mekanik';
$topbar_action = [
    'label' => 'Kembali ke Daftar',
    'href' => app_url('service_order/index.php'),
];

$next_id_so = 'SO-001';
$kendaraan_list = [];
$cabang_list = [];
$sa_list = [];
$asuransi_list = [];
$paket_list = [];
$paket_items_map = [];
$paket_totals = [];
$kartu_list = [];
$mekanik_list = [];
$katalog_list = [];

$active_cabang = ($conn instanceof mysqli && $db_connection_error === null) ? get_active_cabang($conn) : null;
$active_cabang_id = $active_cabang !== null ? (string) $active_cabang['id_cabang'] : '';

$form = [
    'no_rangka' => '',
    'id_cabang' => $active_cabang_id,
    'id_sa' => '',
    'odometer' => '',
    'tgl_masuk' => date('Y-m-d\TH:i'),
    'id_asuransi' => '',
    'id_paket' => '',
    'id_kartu' => '',
    'id_mekanik' => '',
    'manual_items' => [],
];
$errors = [];
$form_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $next_id_so = next_so_id($conn, false);

        $kendaraan_list = db_select(
            $conn,
            "SELECT kd.no_rangka, kd.no_polisi, mk.nama_model, p.id_pelanggan, p.nama AS nama_pelanggan
             FROM KENDARAAN kd
             JOIN MODEL_KENDARAAN mk ON mk.id_model = kd.id_model
             JOIN PELANGGAN p ON p.id_pelanggan = kd.id_pelanggan
             ORDER BY kd.no_rangka ASC"
        );

        $cabang_list = db_select($conn, 'SELECT id_cabang, nama_cabang FROM CABANG ORDER BY id_cabang ASC');

        $sa_list = db_select(
            $conn,
            "SELECT sa.id_karyawan,
                    k.nama,
                    k.id_cabang,
                    sa.sertifikasi,
                    c.nama_cabang,
                    (SELECT COUNT(*) FROM SERVICE_ORDER so WHERE so.id_sa = sa.id_karyawan AND so.status IN ('Diterima', 'Dikerjakan')) AS so_aktif
             FROM SERVICE_ADVISOR sa
             JOIN KARYAWAN k ON k.id_karyawan = sa.id_karyawan
             JOIN CABANG c ON c.id_cabang = k.id_cabang
             ORDER BY sa.id_karyawan ASC"
        );

        $asuransi_list = db_select($conn, 'SELECT id_asuransi, nama_asuransi FROM ASURANSI ORDER BY id_asuransi ASC');

        $paket_list = db_select($conn, 'SELECT id_paket, nama_paket, interval_km FROM PAKET_SERVIS ORDER BY id_paket ASC');

        $detail_paket_rows = db_select(
            $conn,
            "SELECT dp.id_paket, dp.kode_item, dp.qty, ik.nama_item, ik.harga_standar
             FROM DETAIL_PAKET dp
             JOIN ITEM_KATALOG ik ON ik.kode_item = dp.kode_item
             ORDER BY dp.id_paket ASC, dp.kode_item ASC"
        );
        foreach ($detail_paket_rows as $dp) {
            $pk_id = (string) $dp['id_paket'];
            $qty = (int) $dp['qty'];
            $harga = (float) $dp['harga_standar'];
            $subtotal = $qty * $harga;
            $paket_totals[$pk_id] = ($paket_totals[$pk_id] ?? 0.0) + $subtotal;
            $paket_items_map[$pk_id][] = [
                'kode_item' => (string) $dp['kode_item'],
                'nama_item' => (string) $dp['nama_item'],
                'qty' => $qty,
                'harga_standar' => $harga,
                'subtotal' => $subtotal,
            ];
        }

        $kartu_list = db_select(
            $conn,
            "SELECT mc.id_kartu, mc.id_pelanggan, mc.limit_kartu, mc.sisa_limit, p.nama AS nama_pelanggan
             FROM MEMBER_CARD mc
             JOIN PELANGGAN p ON p.id_pelanggan = mc.id_pelanggan
             ORDER BY mc.id_kartu ASC"
        );

        $mekanik_list = db_select(
            $conn,
            "SELECT m.id_karyawan,
                    k.nama,
                    k.id_cabang,
                    m.spesialisasi,
                    c.nama_cabang,
                    (SELECT COUNT(*) FROM PENUGASAN_MEKANIK pm WHERE pm.id_mekanik = m.id_karyawan AND pm.jam_selesai IS NULL) AS tugas_aktif,
                    (SELECT COUNT(*) FROM PENUGASAN_MEKANIK pm WHERE pm.id_mekanik = m.id_karyawan) AS total_tugas
             FROM MEKANIK m
             JOIN KARYAWAN k ON k.id_karyawan = m.id_karyawan
             JOIN CABANG c ON c.id_cabang = k.id_cabang
             ORDER BY m.id_karyawan ASC"
        );

        $katalog_list = db_select(
            $conn,
            "SELECT ik.kode_item,
                    ik.nama_item,
                    ik.harga_standar,
                    l.durasi_menit,
                    sc.stok
             FROM ITEM_KATALOG ik
             LEFT JOIN LAYANAN l ON l.kode_item = ik.kode_item
             LEFT JOIN SUKU_CADANG sc ON sc.kode_item = ik.kode_item
             ORDER BY ik.kode_item ASC"
        );
    } catch (mysqli_sql_exception $e) {
        $form_error = format_db_error($e);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $form['no_rangka'] = trim((string) ($_POST['no_rangka'] ?? ''));
        $form['id_cabang'] = trim((string) ($_POST['id_cabang'] ?? ''));
        $form['id_sa'] = trim((string) ($_POST['id_sa'] ?? ''));
        $form['odometer'] = trim((string) ($_POST['odometer'] ?? ''));
        $form['tgl_masuk'] = trim((string) ($_POST['tgl_masuk'] ?? ''));
        $form['id_asuransi'] = trim((string) ($_POST['id_asuransi'] ?? ''));
        $form['id_paket'] = trim((string) ($_POST['id_paket'] ?? ''));
        $form['id_kartu'] = trim((string) ($_POST['id_kartu'] ?? ''));
        $form['id_mekanik'] = trim((string) ($_POST['id_mekanik'] ?? ''));

        $raw_kodes = isset($_POST['item_kode']) && is_array($_POST['item_kode']) ? $_POST['item_kode'] : [];
        $raw_qtys = isset($_POST['item_qty']) && is_array($_POST['item_qty']) ? $_POST['item_qty'] : [];
        $manual_items = [];
        $max_len = max(count($raw_kodes), count($raw_qtys));
        for ($i = 0; $i < $max_len; $i++) {
            $kode = trim((string) ($raw_kodes[$i] ?? ''));
            $qty_str = trim((string) ($raw_qtys[$i] ?? ''));
            if ($kode === '' && $qty_str === '') {
                continue;
            }
            $manual_items[] = [
                'kode_item' => $kode,
                'qty' => $qty_str,
            ];
        }
        $form['manual_items'] = $manual_items;

        if (!verify_csrf($_POST['csrf_token'] ?? null)) {
            $form_error = 'Token sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
        }

        if ($form['no_rangka'] === '') {
            $errors['no_rangka'] = 'Pilih kendaraan terlebih dahulu.';
        }
        if ($form['id_cabang'] === '') {
            $errors['id_cabang'] = 'Pilih cabang bengkel terlebih dahulu.';
        } elseif ($active_cabang !== null && $form['id_cabang'] !== $active_cabang_id) {
            $errors['id_cabang'] = 'Cabang Bengkel terkunci pada Cabang Aktif (' . $active_cabang['nama_cabang'] . ').';
        }
        if ($form['id_sa'] === '') {
            $errors['id_sa'] = 'Pilih Service Advisor penanggung jawab.';
        }

        $odometer_param = null;
        if ($form['odometer'] !== '') {
            if (!ctype_digit($form['odometer'])) {
                $errors['odometer'] = 'Odometer harus berupa bilangan bulat 0 atau lebih (CHECK >= 0).';
            } else {
                $odometer_param = (int) $form['odometer'];
            }
        }

        $tgl_masuk_sql = null;
        if ($form['tgl_masuk'] === '') {
            $errors['tgl_masuk'] = 'Tanggal dan jam masuk wajib diisi.';
        } else {
            try {
                $dt_masuk = new DateTimeImmutable($form['tgl_masuk']);
                $tgl_masuk_sql = $dt_masuk->format('Y-m-d H:i:s');
            } catch (Exception) {
                $errors['tgl_masuk'] = 'Format tanggal dan jam masuk tidak valid.';
            }
        }

        if ($form['id_paket'] === '' && $manual_items === []) {
            $errors['manual_items'] = 'Pilih minimal 1 Paket Servis Berkala atau tambahkan minimal 1 Item Servis Tambahan.';
        }

        foreach ($manual_items as $idx => $mi) {
            if ($mi['kode_item'] === '') {
                $errors['manual_items'] = 'Pilih item katalog pada baris item tambahan ke-' . ($idx + 1) . '.';
                break;
            }
            if ($mi['qty'] === '' || !ctype_digit($mi['qty']) || (int) $mi['qty'] <= 0) {
                $errors['manual_items'] = 'Qty pada baris item tambahan ke-' . ($idx + 1) . ' harus lebih dari 0 (CHECK qty > 0).';
                break;
            }
        }

        if ($form_error === null && $errors === []) {
            $in_tx = false;
            try {
                $conn->begin_transaction();
                $in_tx = true;

                $kendaraan_owner = db_select_one(
                    $conn,
                    "SELECT kd.no_rangka, kd.no_polisi, kd.id_pelanggan, p.nama AS nama_pelanggan
                     FROM KENDARAAN kd
                     JOIN PELANGGAN p ON p.id_pelanggan = kd.id_pelanggan
                     WHERE kd.no_rangka = ?",
                    's',
                    [$form['no_rangka']]
                );
                if ($kendaraan_owner === null) {
                    throw new RuntimeException('Kendaraan yang dipilih tidak ditemukan pada database.');
                }

                $id_kartu_param = $form['id_kartu'] === '' ? null : $form['id_kartu'];
                if ($id_kartu_param !== null) {
                    $card_owner = db_select_one(
                        $conn,
                        "SELECT mc.id_kartu, mc.id_pelanggan, p.nama AS nama_pelanggan
                         FROM MEMBER_CARD mc
                         JOIN PELANGGAN p ON p.id_pelanggan = mc.id_pelanggan
                         WHERE mc.id_kartu = ?",
                        's',
                        [$id_kartu_param]
                    );
                    if ($card_owner === null) {
                        throw new RuntimeException('Member Card yang dipilih tidak ditemukan.');
                    }
                    if ((string) $card_owner['id_pelanggan'] !== (string) $kendaraan_owner['id_pelanggan']) {
                        $errors['id_kartu'] = 'Member Card ' . $id_kartu_param . ' dimiliki oleh '
                            . $card_owner['nama_pelanggan'] . ' (' . $card_owner['id_pelanggan'] . '), bukan pemilik kendaraan '
                            . $kendaraan_owner['no_polisi'] . ' (' . $kendaraan_owner['nama_pelanggan'] . ').';
                        throw new RuntimeException($errors['id_kartu']);
                    }
                }

                $sa_info = db_select_one(
                    $conn,
                    "SELECT sa.id_karyawan, k.nama, k.id_cabang, c.nama_cabang
                     FROM SERVICE_ADVISOR sa
                     JOIN KARYAWAN k ON k.id_karyawan = sa.id_karyawan
                     JOIN CABANG c ON c.id_cabang = k.id_cabang
                     WHERE sa.id_karyawan = ?",
                    's',
                    [$form['id_sa']]
                );
                if ($sa_info === null) {
                    $errors['id_sa'] = 'Service Advisor yang dipilih tidak ditemukan.';
                    throw new RuntimeException($errors['id_sa']);
                }
                if ((string) $sa_info['id_cabang'] !== $form['id_cabang']) {
                    $errors['id_sa'] = 'Service Advisor ' . $sa_info['nama'] . ' (' . $sa_info['id_karyawan']
                        . ') bertugas di cabang ' . $sa_info['nama_cabang'] . ', bukan pada cabang bengkel yang dipilih.';
                    throw new RuntimeException($errors['id_sa']);
                }

                if ($form['id_mekanik'] !== '') {
                    $mk_info = db_select_one(
                        $conn,
                        "SELECT m.id_karyawan, k.nama, k.id_cabang, c.nama_cabang
                         FROM MEKANIK m
                         JOIN KARYAWAN k ON k.id_karyawan = m.id_karyawan
                         JOIN CABANG c ON c.id_cabang = k.id_cabang
                         WHERE m.id_karyawan = ?",
                        's',
                        [$form['id_mekanik']]
                    );
                    if ($mk_info === null) {
                        $errors['id_mekanik'] = 'Mekanik yang dipilih tidak ditemukan.';
                        throw new RuntimeException($errors['id_mekanik']);
                    }
                    if ((string) $mk_info['id_cabang'] !== $form['id_cabang']) {
                        $errors['id_mekanik'] = 'Mekanik ' . $mk_info['nama'] . ' (' . $mk_info['id_karyawan']
                            . ') bertugas di cabang ' . $mk_info['nama_cabang'] . ', bukan pada cabang bengkel yang dipilih.';
                        throw new RuntimeException($errors['id_mekanik']);
                    }
                }

                $created_id_so = next_so_id($conn, true);
                $status_awal = 'Diterima';
                $id_asuransi_param = $form['id_asuransi'] === '' ? null : $form['id_asuransi'];
                $id_paket_param = $form['id_paket'] === '' ? null : $form['id_paket'];

                $stmt_so = $conn->prepare(
                    'INSERT INTO SERVICE_ORDER
                        (id_so, tgl_masuk, tgl_selesai, odometer, status, no_rangka, id_cabang, id_sa, id_asuransi, id_paket, id_kartu)
                     VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt_so->bind_param(
                    'ssisssssss',
                    $created_id_so,
                    $tgl_masuk_sql,
                    $odometer_param,
                    $status_awal,
                    $form['no_rangka'],
                    $form['id_cabang'],
                    $form['id_sa'],
                    $id_asuransi_param,
                    $id_paket_param,
                    $id_kartu_param
                );
                $stmt_so->execute();
                $stmt_so->close();

                $stmt_log = $conn->prepare(
                    'INSERT INTO LOG_STATUS_SO (id_so, waktu, status_baru) VALUES (?, ?, ?)'
                );
                $stmt_log->bind_param('sss', $created_id_so, $tgl_masuk_sql, $status_awal);
                $stmt_log->execute();
                $stmt_log->close();

                $merged_items = [];
                if ($id_paket_param !== null) {
                    $paket_rows = db_select(
                        $conn,
                        'SELECT kode_item, qty FROM DETAIL_PAKET WHERE id_paket = ? ORDER BY kode_item ASC',
                        's',
                        [$id_paket_param]
                    );
                    foreach ($paket_rows as $pr) {
                        $k = (string) $pr['kode_item'];
                        $merged_items[$k] = ($merged_items[$k] ?? 0) + (int) $pr['qty'];
                    }
                }
                foreach ($manual_items as $mi) {
                    $k = $mi['kode_item'];
                    $q_val = (int) $mi['qty'];
                    $merged_items[$k] = ($merged_items[$k] ?? 0) + $q_val;
                }

                if ($merged_items === []) {
                    $errors['manual_items'] = 'Service Order wajib memiliki minimal 1 item layanan atau suku cadang.';
                    throw new RuntimeException($errors['manual_items']);
                }

                $no_item = 1;
                $deducted_parts = 0;
                foreach ($merged_items as $kode_item => $qty) {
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
                        $deducted_parts++;
                    }

                    $harga_satuan = (float) $item_info['harga_standar'];
                    $stmt_item = $conn->prepare(
                        'INSERT INTO ITEM_SERVIS (id_so, no_item, kode_item, qty, harga_satuan) VALUES (?, ?, ?, ?, ?)'
                    );
                    $stmt_item->bind_param('sisid', $created_id_so, $no_item, $kode_item, $qty, $harga_satuan);
                    $stmt_item->execute();
                    $stmt_item->close();
                    $no_item++;
                }

                if ($form['id_mekanik'] !== '') {
                    $stmt_pm = $conn->prepare(
                        'INSERT INTO PENUGASAN_MEKANIK (id_so, id_mekanik, jam_mulai, jam_selesai) VALUES (?, ?, ?, NULL)'
                    );
                    $stmt_pm->bind_param('sss', $created_id_so, $form['id_mekanik'], $tgl_masuk_sql);
                    $stmt_pm->execute();
                    $stmt_pm->close();
                }

                $conn->commit();
                $in_tx = false;
                record_id_counter('service_order', extract_id_number($created_id_so, '/^SO-(\d+)$/'));

                $ringkasan = 'Service Order ' . $created_id_so . ' berhasil dibuat dengan status Diterima.';
                if (count($merged_items) > 0) {
                    $ringkasan .= ' Tercatat ' . count($merged_items) . ' item servis';
                    if ($deducted_parts > 0) {
                        $ringkasan .= ' dan stok ' . $deducted_parts . ' suku cadang otomatis dikurangi';
                    }
                    $ringkasan .= '.';
                }
                set_flash('success', $ringkasan, 'Service Order Tersimpan');
                redirect('service_order/detail.php?id=' . rawurlencode($created_id_so));
            } catch (mysqli_sql_exception $e) {
                if ($in_tx) {
                    $conn->rollback();
                }
                $form_error = format_db_error($e);
            } catch (RuntimeException $e) {
                if ($in_tx) {
                    $conn->rollback();
                }
                $form_error = $e->getMessage();
            }
        }
    }
}

require_once dirname(__DIR__) . '/layout/header.php';
?>

<?php if ($form_error !== null): ?>
    <div class="flash-alert flash-error" role="alert">
        <div class="flash-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" x2="9" y1="9" y2="15"/><line x1="9" x2="15" y1="9" y2="15"/></svg>
        </div>
        <div class="flash-body">
            <strong class="flash-title">Transaksi Service Order Dibatalkan</strong>
            <p class="flash-text"><?= h($form_error) ?></p>
        </div>
    </div>
<?php endif; ?>

<section class="form-layout" aria-label="Formulir buat Service Order">
    <article class="panel-card">
        <div class="panel-header">
            <div>
                <h2 class="card-heading">Penerimaan Service Order Baru</h2>
                <p class="card-sub">Seluruh pencatatan SO, log status, item paket, potongan stok, dan penugasan mekanik disimpan dalam satu transaksi atomik.</p>
            </div>
            <span class="code-chip"><?= h($next_id_so) ?></span>
        </div>

        <form method="POST" action="<?= h(app_url('service_order/create.php')) ?>" id="so-create-form" data-loading-form novalidate>
            <?= csrf_field() ?>

            <div class="form-grid">
                <div class="form-field">
                    <label class="form-label" for="id_so_preview">Nomor SO (Otomatis)</label>
                    <input
                        type="text"
                        id="id_so_preview"
                        class="form-input form-input--mono"
                        value="<?= h($next_id_so) ?>"
                        readonly
                    >
                </div>

                <div class="form-field">
                    <label class="form-label" for="tgl_masuk">
                        Tanggal &amp; Jam Masuk <span class="form-required" aria-hidden="true">*</span>
                    </label>
                    <input
                        type="datetime-local"
                        id="tgl_masuk"
                        name="tgl_masuk"
                        class="form-input<?= isset($errors['tgl_masuk']) ? ' is-invalid' : '' ?>"
                        value="<?= h($form['tgl_masuk']) ?>"
                        required
                    >
                    <?php if (isset($errors['tgl_masuk'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['tgl_masuk']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-field form-field--full">
                    <label class="form-label" for="no_rangka">
                        Kendaraan <span class="form-required" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="no_rangka"
                        name="no_rangka"
                        class="form-select<?= isset($errors['no_rangka']) ? ' is-invalid' : '' ?>"
                        required
                    >
                        <option value="">Pilih kendaraan terdaftar...</option>
                        <?php foreach ($kendaraan_list as $kd): ?>
                            <option
                                value="<?= h($kd['no_rangka']) ?>"
                                data-owner-id="<?= h($kd['id_pelanggan']) ?>"
                                data-owner-name="<?= h($kd['nama_pelanggan']) ?>"
                                <?= $form['no_rangka'] === (string) $kd['no_rangka'] ? 'selected' : '' ?>
                            >
                                <?= h($kd['no_polisi']) ?> - <?= h($kd['nama_model']) ?> - <?= h($kd['nama_pelanggan']) ?> (<?= h($kd['no_rangka']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['no_rangka'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['no_rangka']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-field">
                    <label class="form-label" for="id_cabang">
                        Cabang Bengkel <span class="form-required" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="id_cabang"
                        name="id_cabang"
                        class="form-select<?= isset($errors['id_cabang']) ? ' is-invalid' : '' ?>"
                        required
                    >
                        <?php if ($active_cabang !== null): ?>
                            <option value="<?= h($active_cabang['id_cabang']) ?>" selected>
                                <?= h($active_cabang['id_cabang']) ?> - <?= h($active_cabang['nama_cabang']) ?>
                            </option>
                        <?php else: ?>
                            <option value="">Pilih cabang...</option>
                            <?php foreach ($cabang_list as $cb): ?>
                                <option
                                    value="<?= h($cb['id_cabang']) ?>"
                                    <?= $form['id_cabang'] === (string) $cb['id_cabang'] ? 'selected' : '' ?>
                                >
                                    <?= h($cb['id_cabang']) ?> - <?= h($cb['nama_cabang']) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                    <?php if (isset($errors['id_cabang'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['id_cabang']) ?></p>
                    <?php elseif ($active_cabang !== null): ?>
                        <p class="form-hint">Terkunci pada Cabang Aktif (<?= h($active_cabang['nama_cabang']) ?>). Ubah Cabang Aktif di sidebar untuk cabang lain.</p>
                    <?php endif; ?>
                </div>

                <div class="form-field">
                    <label class="form-label" for="id_sa">
                        Service Advisor <span class="form-required" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="id_sa"
                        name="id_sa"
                        class="form-select<?= isset($errors['id_sa']) ? ' is-invalid' : '' ?>"
                        required
                    >
                        <option value="">Pilih cabang terlebih dahulu...</option>
                        <?php foreach ($sa_list as $sa): ?>
                            <option
                                value="<?= h($sa['id_karyawan']) ?>"
                                data-cabang-id="<?= h($sa['id_cabang']) ?>"
                                <?= $form['id_sa'] === (string) $sa['id_karyawan'] ? 'selected' : '' ?>
                            >
                                <?= h($sa['id_karyawan']) ?> - <?= h($sa['nama']) ?> (<?= h($sa['nama_cabang']) ?>, <?= h($sa['sertifikasi']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['id_sa'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['id_sa']) ?></p>
                    <?php else: ?>
                        <p class="form-hint" id="sa-cabang-hint">Otomatis menyesuaikan Service Advisor pada cabang bengkel yang dipilih.</p>
                    <?php endif; ?>
                </div>

                <div class="form-field">
                    <label class="form-label" for="odometer">Odometer (km)</label>
                    <input
                        type="number"
                        id="odometer"
                        name="odometer"
                        class="form-input<?= isset($errors['odometer']) ? ' is-invalid' : '' ?>"
                        value="<?= h($form['odometer']) ?>"
                        min="0"
                        step="1"
                        placeholder="Contoh: 15000"
                    >
                    <?php if (isset($errors['odometer'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['odometer']) ?></p>
                    <?php else: ?>
                        <p class="form-hint">Opsional. Mengisi odometer akan memunculkan rekomendasi paket servis berkala.</p>
                    <?php endif; ?>
                </div>

                <div class="form-field">
                    <label class="form-label" for="id_asuransi">Asuransi Penjamin</label>
                    <select id="id_asuransi" name="id_asuransi" class="form-select">
                        <option value="">Tanpa asuransi (Umum)</option>
                        <?php foreach ($asuransi_list as $asr): ?>
                            <option
                                value="<?= h($asr['id_asuransi']) ?>"
                                <?= $form['id_asuransi'] === (string) $asr['id_asuransi'] ? 'selected' : '' ?>
                            >
                                <?= h($asr['id_asuransi']) ?> - <?= h($asr['nama_asuransi']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-field form-field--full" id="so-recommend-wrap" hidden>
                    <div class="recommend-box" role="status" aria-live="polite">
                        <div class="recommend-head">
                            <div>
                                <span class="paket-preview-title">Rekomendasi Servis Otomatis</span>
                                <p class="form-hint" id="so-recommend-subtitle"></p>
                            </div>
                            <button type="button" class="btn-outline-sm" id="btn-apply-recommendation">Terapkan Rekomendasi</button>
                        </div>
                        <ul class="paket-preview-list" id="so-recommend-list"></ul>
                    </div>
                </div>

                <div class="form-field">
                    <label class="form-label" for="id_paket">Paket Servis Berkala</label>
                    <select id="id_paket" name="id_paket" class="form-select">
                        <option value="">Tanpa paket servis</option>
                        <?php foreach ($paket_list as $pk):
                            $pk_id = (string) $pk['id_paket'];
                            $pk_count = count($paket_items_map[$pk_id] ?? []);
                            $pk_total = (float) ($paket_totals[$pk_id] ?? 0.0);
                        ?>
                            <option
                                value="<?= h($pk_id) ?>"
                                <?= $form['id_paket'] === $pk_id ? 'selected' : '' ?>
                            >
                                <?= h($pk_id) ?> - <?= h($pk['nama_paket']) ?> (<?= number_format((int) $pk['interval_km'], 0, ',', '.') ?> km | <?= $pk_count ?> item | <?= h(format_rupiah($pk_total)) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="paket-preview-box" id="paket-preview-box" hidden>
                        <span class="paket-preview-title">Item otomatis dari DETAIL_PAKET:</span>
                        <ul class="paket-preview-list" id="paket-preview-list"></ul>
                    </div>
                </div>

                <div class="form-field">
                    <label class="form-label" for="id_kartu">Member Card</label>
                    <select
                        id="id_kartu"
                        name="id_kartu"
                        class="form-select<?= isset($errors['id_kartu']) ? ' is-invalid' : '' ?>"
                    >
                        <option value="">Tidak memakai Member Card</option>
                        <?php foreach ($kartu_list as $mc): ?>
                            <option
                                value="<?= h($mc['id_kartu']) ?>"
                                <?= $form['id_kartu'] === (string) $mc['id_kartu'] ? 'selected' : '' ?>
                            >
                                <?= h($mc['id_kartu']) ?> - <?= h($mc['nama_pelanggan']) ?> (Sisa <?= h(format_rupiah($mc['sisa_limit'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['id_kartu'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['id_kartu']) ?></p>
                    <?php else: ?>
                        <p class="form-hint" id="member-card-owner-hint">Opsional. Saldo Member Card otomatis terpotong saat pembayaran dengan metode Member Card di menu Invoice.</p>
                    <?php endif; ?>
                </div>

                <div class="form-field form-field--full">
                    <label class="form-label" for="id_mekanik">Penugasan Awal Mekanik (Opsional)</label>
                    <select
                        id="id_mekanik"
                        name="id_mekanik"
                        class="form-select<?= isset($errors['id_mekanik']) ? ' is-invalid' : '' ?>"
                    >
                        <option value="">Pilih cabang terlebih dahulu (opsional)...</option>
                        <?php foreach ($mekanik_list as $mk): ?>
                            <option
                                value="<?= h($mk['id_karyawan']) ?>"
                                data-cabang-id="<?= h($mk['id_cabang']) ?>"
                                <?= $form['id_mekanik'] === (string) $mk['id_karyawan'] ? 'selected' : '' ?>
                            >
                                <?= h($mk['id_karyawan']) ?> - <?= h($mk['nama']) ?> (<?= h($mk['spesialisasi']) ?>, <?= h($mk['nama_cabang']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['id_mekanik'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['id_mekanik']) ?></p>
                    <?php else: ?>
                        <p class="form-hint" id="mekanik-cabang-hint">Hanya menampilkan mekanik pada cabang bengkel yang dipilih. Jika dipilih, baris baru pada <code>PENUGASAN_MEKANIK</code> dicatat dengan <code>jam_mulai = tgl_masuk</code>.</p>
                    <?php endif; ?>
                </div>

                <div class="form-field form-field--full">
                    <div class="dynamic-items-box">
                        <div class="dynamic-items-head">
                            <div>
                                <span class="form-label">Item Servis Tambahan (<code>ITEM_KATALOG</code>)</span>
                                <p class="form-hint">Jika kode item sama dengan isi paket servis yang dipilih, kuantitasnya otomatis dijumlahkan.</p>
                            </div>
                            <button type="button" class="btn-outline-sm" id="btn-add-so-item">
                                Tambah Baris Item
                            </button>
                        </div>

                        <?php if (isset($errors['manual_items'])): ?>
                            <p class="form-error" role="alert"><?= h($errors['manual_items']) ?></p>
                        <?php endif; ?>
                        <p class="form-error" id="so-items-client-error" role="alert" hidden></p>

                        <div class="item-rows-stack" id="so-item-rows">
                            <?php foreach ($form['manual_items'] as $mi): ?>
                                <div class="item-row">
                                    <div class="form-field">
                                        <label class="filter-field-label">Item Katalog</label>
                                        <select name="item_kode[]" class="form-select" required>
                                            <option value="">Pilih layanan atau suku cadang...</option>
                                            <?php foreach ($katalog_list as $kat):
                                                $label_jenis = $kat['stok'] !== null
                                                    ? 'Suku Cadang, Stok ' . (int) $kat['stok']
                                                    : 'Layanan, ' . (int) $kat['durasi_menit'] . ' mnt';
                                            ?>
                                                <option
                                                    value="<?= h($kat['kode_item']) ?>"
                                                    <?= $mi['kode_item'] === (string) $kat['kode_item'] ? 'selected' : '' ?>
                                                >
                                                    <?= h($kat['kode_item']) ?> - <?= h($kat['nama_item']) ?> (<?= h($label_jenis) ?> | <?= h(format_rupiah($kat['harga_standar'])) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-field">
                                        <label class="filter-field-label">Qty</label>
                                        <input type="number" name="item_qty[]" class="form-input" min="1" step="1" value="<?= h($mi['qty']) ?>" required>
                                    </div>
                                    <button type="button" class="btn-danger-sm" data-remove-item-row>Hapus</button>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <p class="form-hint" id="so-items-empty-hint" <?= $form['manual_items'] !== [] ? 'hidden' : '' ?>>
                            Wajib pilih Paket Servis Berkala di atas atau klik "Tambah Baris Item" (minimal 1 harus terisi).
                        </p>
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= h(app_url('service_order/index.php')) ?>" class="btn-ghost">Batal</a>
                <button type="submit" class="btn-primary" data-loading-text="Memproses Transaksi...">Simpan Service Order</button>
            </div>
        </form>
    </article>

    <aside class="panel-card" aria-label="Aturan bisnis transaksi Service Order">
        <h2 class="card-heading">Aturan Transaksi Service Order</h2>
        <p class="card-sub">Seluruh pengecekan berjalan atomik dengan <code>rollback()</code> otomatis bila gagal.</p>
        <ul class="guide-list">
            <li>
                <strong>1. Kepemilikan Member Card</strong>
                <code>MEMBER_CARD.id_pelanggan</code> harus sama dengan <code>KENDARAAN.id_pelanggan</code>.
            </li>
            <li>
                <strong>2. Status Awal &amp; Log Otomatis</strong>
                SO baru selalu berstatus <code>Diterima</code> dan otomatis dicatat ke <code>LOG_STATUS_SO</code>.
            </li>
            <li>
                <strong>3. Penggabungan Paket &amp; Manual</strong>
                Item dari <code>DETAIL_PAKET</code> otomatis dimasukkan ke <code>ITEM_SERVIS</code>; item manual berkode sama digabungkan kuantitasnya.
            </li>
            <li>
                <strong>4. Validasi &amp; Pengurangan Stok</strong>
                Setiap item <code>SUKU_CADANG</code> dikunci <code>FOR UPDATE</code>; jika stok &lt; qty maka seluruh transaksi dibatalkan.
            </li>
        </ul>
    </aside>
</section>

<template id="so-item-row-template">
    <div class="item-row">
        <div class="form-field">
            <label class="filter-field-label">Item Katalog</label>
            <select name="item_kode[]" class="form-select" required>
                <option value="">Pilih layanan atau suku cadang...</option>
                <?php foreach ($katalog_list as $kat):
                    $label_jenis = $kat['stok'] !== null
                        ? 'Suku Cadang, Stok ' . (int) $kat['stok']
                        : 'Layanan, ' . (int) $kat['durasi_menit'] . ' mnt';
                ?>
                    <option value="<?= h($kat['kode_item']) ?>">
                        <?= h($kat['kode_item']) ?> - <?= h($kat['nama_item']) ?> (<?= h($label_jenis) ?> | <?= h(format_rupiah($kat['harga_standar'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-field">
            <label class="filter-field-label">Qty</label>
            <input type="number" name="item_qty[]" class="form-input" min="1" step="1" value="1" required>
        </div>
        <button type="button" class="btn-danger-sm" data-remove-item-row>Hapus</button>
    </div>
</template>

<?php
$recommend_payload = [
    'pakets' => array_map(static function (array $pk) use ($paket_totals): array {
        $id = (string) $pk['id_paket'];
        return [
            'id_paket' => $id,
            'nama_paket' => (string) $pk['nama_paket'],
            'interval_km' => (int) $pk['interval_km'],
            'total' => (float) ($paket_totals[$id] ?? 0.0),
        ];
    }, $paket_list),
    'sas' => array_map(static function (array $sa): array {
        return [
            'id_karyawan' => (string) $sa['id_karyawan'],
            'nama' => (string) $sa['nama'],
            'id_cabang' => (string) $sa['id_cabang'],
            'sertifikasi' => (string) $sa['sertifikasi'],
            'so_aktif' => (int) ($sa['so_aktif'] ?? 0),
        ];
    }, $sa_list),
    'mekaniks' => array_map(static function (array $mk): array {
        return [
            'id_karyawan' => (string) $mk['id_karyawan'],
            'nama' => (string) $mk['nama'],
            'id_cabang' => (string) $mk['id_cabang'],
            'spesialisasi' => (string) $mk['spesialisasi'],
            'tugas_aktif' => (int) ($mk['tugas_aktif'] ?? 0),
            'total_tugas' => (int) ($mk['total_tugas'] ?? 0),
        ];
    }, $mekanik_list),
];
?>
<script id="paket-items-data" type="application/json"><?= json_encode($paket_items_map, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script id="so-recommend-data" type="application/json"><?= json_encode($recommend_payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<?php require_once dirname(__DIR__) . '/layout/footer.php'; ?>
