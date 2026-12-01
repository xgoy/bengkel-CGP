<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$id_pelanggan = trim((string) ($_POST['id_pelanggan'] ?? $_GET['id'] ?? ''));
if ($id_pelanggan === '') {
    set_flash('error', 'Parameter ID pelanggan tidak ditemukan.', 'Data Tidak Valid');
    redirect('pelanggan/index.php');
}

$page_title = 'Edit Pelanggan ' . $id_pelanggan;
$active_menu = 'pelanggan';
$page_subtitle = 'Perbarui profil pelanggan serta kelola Member Card terkait';
$topbar_action = [
    'label' => 'Kembali ke Daftar',
    'href' => app_url('pelanggan/index.php'),
];

$pelanggan = null;
$kendaraan_milik = [];
$member_cards = [];
$next_mcid = 'MC01';
$errors = [];
$form_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $pelanggan = db_select_one(
            $conn,
            'SELECT id_pelanggan, nama, telepon FROM PELANGGAN WHERE id_pelanggan = ?',
            's',
            [$id_pelanggan]
        );

        if ($pelanggan === null) {
            set_flash('error', 'Data pelanggan dengan ID "' . $id_pelanggan . '" tidak ditemukan.', 'Data Tidak Ditemukan');
            redirect('pelanggan/index.php');
        }
    } catch (mysqli_sql_exception $e) {
        $form_error = format_db_error($e);
    }
}

$form = [
    'nama' => (string) ($pelanggan['nama'] ?? ''),
    'telepon' => (string) ($pelanggan['telepon'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn instanceof mysqli && $pelanggan !== null) {
    $action = trim((string) ($_POST['action'] ?? 'update_pelanggan'));

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.', 'Permintaan Ditolak');
        redirect('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan));
    }

    if ($action === 'add_member_card') {
        $limit_raw = trim((string) ($_POST['limit_kartu'] ?? ''));
        if ($limit_raw === '' || !is_numeric($limit_raw) || (float) $limit_raw < 0) {
            set_flash('error', 'Limit kartu wajib diisi berupa angka minimal 0 (CHECK >= 0).', 'Validasi Member Card');
            redirect('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan));
        }
        $limit_val = round((float) $limit_raw, 2);
        if ($limit_val > 9999999999.99) {
            set_flash('error', 'Limit kartu melebihi kapasitas DECIMAL(12,2).', 'Validasi Member Card');
            redirect('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan));
        }

        $in_tx = false;
        try {
            $conn->begin_transaction();
            $in_tx = true;

            $new_mcid = next_member_card_id($conn, true);
            $stmt_mc = $conn->prepare(
                'INSERT INTO MEMBER_CARD (id_kartu, id_pelanggan, limit_kartu, sisa_limit) VALUES (?, ?, ?, ?)'
            );
            $stmt_mc->bind_param('ssdd', $new_mcid, $id_pelanggan, $limit_val, $limit_val);
            $stmt_mc->execute();
            $stmt_mc->close();

            $conn->commit();
            $in_tx = false;
            record_id_counter('member_card', extract_id_number($new_mcid, '/^MC(\d+)$/'));

            set_flash(
                'success',
                'Member Card ' . $new_mcid . ' berhasil didaftarkan untuk ' . $pelanggan['nama']
                . ' dengan limit ' . format_rupiah($limit_val) . '.',
                'Member Card Ditambahkan'
            );
        } catch (mysqli_sql_exception $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', format_db_error($e), 'Gagal Menambah Member Card');
        } catch (RuntimeException $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', $e->getMessage(), 'Gagal Menambah Member Card');
        }
        redirect('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan));
    }

    if ($action === 'topup_member_card') {
        $id_kartu = trim((string) ($_POST['id_kartu'] ?? ''));
        $nominal_raw = trim((string) ($_POST['nominal_topup'] ?? ''));

        if ($id_kartu === '') {
            set_flash('error', 'Kode Member Card tidak ditemukan.', 'Data Tidak Valid');
            redirect('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan));
        }
        if ($nominal_raw === '' || !is_numeric($nominal_raw) || (float) $nominal_raw <= 0) {
            set_flash('error', 'Nominal isi saldo harus berupa angka lebih dari 0.', 'Validasi Isi Saldo');
            redirect('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan));
        }
        $nominal_val = round((float) $nominal_raw, 2);

        $in_tx = false;
        try {
            $conn->begin_transaction();
            $in_tx = true;

            $mc_row = db_select_one(
                $conn,
                'SELECT id_kartu, limit_kartu, sisa_limit FROM MEMBER_CARD WHERE id_kartu = ? AND id_pelanggan = ? FOR UPDATE',
                'ss',
                [$id_kartu, $id_pelanggan]
            );
            if ($mc_row === null) {
                throw new RuntimeException('Member Card "' . $id_kartu . '" tidak ditemukan untuk pelanggan ini.');
            }

            $limit_now = round((float) $mc_row['limit_kartu'], 2);
            $sisa_now = round((float) $mc_row['sisa_limit'], 2);
            $ruang_tersedia = round($limit_now - $sisa_now, 2);

            if ($ruang_tersedia <= 0.0) {
                throw new RuntimeException('Saldo Member Card ' . $id_kartu . ' sudah penuh sesuai batas limit ' . format_rupiah($limit_now) . '.');
            }
            if ($nominal_val > $ruang_tersedia) {
                throw new RuntimeException(
                    'Nominal isi saldo (' . format_rupiah($nominal_val)
                    . ') melebihi sisa ruang limit (' . format_rupiah($ruang_tersedia)
                    . '). Maksimal sisa saldo tidak boleh melebihi limit kartu (ck_kartu_sisa).'
                );
            }

            $stmt_up = $conn->prepare('UPDATE MEMBER_CARD SET sisa_limit = sisa_limit + ? WHERE id_kartu = ? AND id_pelanggan = ?');
            $stmt_up->bind_param('dss', $nominal_val, $id_kartu, $id_pelanggan);
            $stmt_up->execute();
            $stmt_up->close();

            $conn->commit();
            $in_tx = false;

            $sisa_baru = round($sisa_now + $nominal_val, 2);
            set_flash(
                'success',
                'Saldo Member Card ' . $id_kartu . ' berhasil diisi ' . format_rupiah($nominal_val)
                . '. Sisa saldo sekarang ' . format_rupiah($sisa_baru) . ' dari limit ' . format_rupiah($limit_now) . '.',
                'Saldo Member Card Diisi'
            );
        } catch (mysqli_sql_exception $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', format_db_error($e), 'Gagal Mengisi Saldo');
        } catch (RuntimeException $e) {
            if ($in_tx) {
                $conn->rollback();
            }
            set_flash('error', $e->getMessage(), 'Isi Saldo Ditolak');
        }
        redirect('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan));
    }

    if ($action === 'delete_member_card') {
        $id_kartu = trim((string) ($_POST['id_kartu'] ?? ''));
        if ($id_kartu === '') {
            set_flash('error', 'Kode Member Card yang akan dihapus tidak ditemukan.', 'Data Tidak Valid');
            redirect('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan));
        }

        try {
            $stmt_del = $conn->prepare('DELETE FROM MEMBER_CARD WHERE id_kartu = ? AND id_pelanggan = ?');
            $stmt_del->bind_param('ss', $id_kartu, $id_pelanggan);
            $stmt_del->execute();
            $affected = $stmt_del->affected_rows;
            $stmt_del->close();

            if ($affected > 0) {
                record_id_counter('member_card', extract_id_number($id_kartu, '/^MC(\d+)$/'));
                set_flash('success', 'Member Card ' . $id_kartu . ' berhasil dihapus.', 'Member Card Dihapus');
            } else {
                set_flash('warning', 'Member Card ' . $id_kartu . ' tidak ditemukan atau sudah dihapus.');
            }
        } catch (mysqli_sql_exception $e) {
            if ((int) $e->getCode() === 1451) {
                set_flash(
                    'error',
                    'Gagal menghapus: Member Card ' . $id_kartu . ' masih digunakan pada riwayat Service Order (Constraint ON DELETE RESTRICT).',
                    'Ditolak Constraint RESTRICT (Error 1451)'
                );
            } else {
                set_flash('error', format_db_error($e), 'Gagal Menghapus Member Card');
            }
        }
        redirect('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan));
    }

    $form['nama'] = trim((string) ($_POST['nama'] ?? ''));
    $form['telepon'] = trim((string) ($_POST['telepon'] ?? ''));

    if ($form['nama'] === '') {
        $errors['nama'] = 'Nama pelanggan wajib diisi.';
    } elseif (mb_strlen($form['nama']) > 50) {
        $errors['nama'] = 'Nama pelanggan maksimal 50 karakter.';
    }

    if ($form['telepon'] !== '' && mb_strlen($form['telepon']) > 15) {
        $errors['telepon'] = 'Nomor telepon maksimal 15 karakter.';
    }

    if ($form_error === null && $errors === []) {
        try {
            $telepon_param = $form['telepon'] === '' ? null : $form['telepon'];
            $stmt = $conn->prepare(
                'UPDATE PELANGGAN SET nama = ?, telepon = ? WHERE id_pelanggan = ?'
            );
            $stmt->bind_param('sss', $form['nama'], $telepon_param, $id_pelanggan);
            $stmt->execute();
            $stmt->close();

            set_flash('success', 'Data pelanggan ' . $id_pelanggan . ' (' . $form['nama'] . ') berhasil diperbarui.', 'Perubahan Disimpan');
            redirect('pelanggan/index.php');
        } catch (mysqli_sql_exception $e) {
            $form_error = format_db_error($e);
        }
    }
}

if ($conn instanceof mysqli && $pelanggan !== null) {
    try {
        $next_mcid = next_member_card_id($conn, false);

        $kendaraan_milik = db_select(
            $conn,
            "SELECT k.no_rangka, k.no_polisi, m.nama_model
             FROM KENDARAAN k
             JOIN MODEL_KENDARAAN m ON m.id_model = k.id_model
             WHERE k.id_pelanggan = ?
             ORDER BY k.no_rangka ASC",
            's',
            [$id_pelanggan]
        );

        $member_cards = db_select(
            $conn,
            "SELECT mc.id_kartu,
                    mc.limit_kartu,
                    mc.sisa_limit,
                    COUNT(so.id_so) AS jumlah_so
             FROM MEMBER_CARD mc
             LEFT JOIN SERVICE_ORDER so ON so.id_kartu = mc.id_kartu
             WHERE mc.id_pelanggan = ?
             GROUP BY mc.id_kartu, mc.limit_kartu, mc.sisa_limit
             ORDER BY mc.id_kartu ASC",
            's',
            [$id_pelanggan]
        );
    } catch (Throwable $e) {
        $form_error = $e->getMessage();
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
            <strong class="flash-title">Gagal Memperbarui Pelanggan</strong>
            <p class="flash-text"><?= h($form_error) ?></p>
        </div>
    </div>
<?php endif; ?>

<section class="form-layout" aria-label="Formulir edit pelanggan dan Member Card">
    <article class="panel-card">
        <div class="panel-header">
            <div>
                <h2 class="card-heading">Ubah Data Pelanggan</h2>
                <p class="card-sub">Perubahan pada data induk otomatis tercermin pada seluruh kendaraan dan Service Order terkait.</p>
            </div>
            <span class="code-chip"><?= h($id_pelanggan) ?></span>
        </div>

        <form method="POST" action="<?= h(app_url('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan))) ?>" data-loading-form novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_pelanggan">
            <input type="hidden" name="id_pelanggan" value="<?= h($id_pelanggan) ?>">

            <div class="form-grid">
                <div class="form-field">
                    <label class="form-label" for="id_pelanggan_view">ID Pelanggan (Primary Key)</label>
                    <input
                        type="text"
                        id="id_pelanggan_view"
                        class="form-input form-input--mono"
                        value="<?= h($id_pelanggan) ?>"
                        readonly
                    >
                    <p class="form-hint">Primary key tidak dapat diubah untuk menjaga integritas relasi.</p>
                </div>

                <div class="form-field">
                    <label class="form-label" for="telepon">Nomor Telepon</label>
                    <input
                        type="tel"
                        id="telepon"
                        name="telepon"
                        class="form-input<?= isset($errors['telepon']) ? ' is-invalid' : '' ?>"
                        value="<?= h($form['telepon']) ?>"
                        maxlength="15"
                        placeholder="Contoh: 081234567890"
                        autocomplete="tel"
                    >
                    <?php if (isset($errors['telepon'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['telepon']) ?></p>
                    <?php else: ?>
                        <p class="form-hint">Opsional, maksimal 15 karakter.</p>
                    <?php endif; ?>
                </div>

                <div class="form-field form-field--full">
                    <label class="form-label" for="nama">
                        Nama Pelanggan <span class="form-required" aria-hidden="true">*</span>
                    </label>
                    <input
                        type="text"
                        id="nama"
                        name="nama"
                        class="form-input<?= isset($errors['nama']) ? ' is-invalid' : '' ?>"
                        value="<?= h($form['nama']) ?>"
                        maxlength="50"
                        required
                        autocomplete="name"
                    >
                    <?php if (isset($errors['nama'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['nama']) ?></p>
                    <?php else: ?>
                        <p class="form-hint">Wajib diisi, maksimal 50 karakter.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= h(app_url('pelanggan/index.php')) ?>" class="btn-ghost">Batal</a>
                <button type="submit" class="btn-primary" data-loading-text="Menyimpan...">Simpan Perubahan</button>
            </div>
        </form>
    </article>

    <div class="detail-stack">
        <aside class="panel-card" aria-label="Kelola Member Card pelanggan">
            <div class="panel-header">
                <div>
                    <h2 class="card-heading">Member Card (<?= count($member_cards) ?>)</h2>
                    <p class="card-sub">Tambah, isi ulang saldo, atau hapus Member Card milik pelanggan ini.</p>
                </div>
            </div>

            <?php if ($member_cards === []): ?>
                <div class="empty-state">
                    <p class="empty-state-title">Belum memiliki Member Card</p>
                    <p class="empty-state-desc">Tambahkan kartu baru di bawah jika pelanggan ingin mendaftar Member Card.</p>
                </div>
            <?php else: ?>
                <ul class="attention-list">
                    <?php foreach ($member_cards as $mc):
                        $mc_id = (string) $mc['id_kartu'];
                        $jml_so = (int) $mc['jumlah_so'];
                        $limit_val = round((float) $mc['limit_kartu'], 2);
                        $sisa_val = round((float) $mc['sisa_limit'], 2);
                        $ruang_topup = round($limit_val - $sisa_val, 2);
                    ?>
                        <li class="attention-item">
                            <div class="attention-item-main">
                                <span class="attention-item-title">
                                    <span class="code-chip"><?= h($mc_id) ?></span>
                                    &nbsp;Sisa <?= h(format_rupiah($sisa_val)) ?>
                                </span>
                                <span class="attention-item-meta">
                                    Limit <?= h(format_rupiah($limit_val)) ?> &middot; Dipakai pada <?= $jml_so ?> SO
                                </span>
                                <?php if ($ruang_topup > 0.0): ?>
                                    <form
                                        method="POST"
                                        action="<?= h(app_url('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan))) ?>"
                                        class="restock-form restock-form--wrap"
                                        data-loading-form
                                    >
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="topup_member_card">
                                        <input type="hidden" name="id_pelanggan" value="<?= h($id_pelanggan) ?>">
                                        <input type="hidden" name="id_kartu" value="<?= h($mc_id) ?>">
                                        <label class="sr-only" for="topup-<?= h($mc_id) ?>">Nominal isi saldo <?= h($mc_id) ?></label>
                                        <input
                                            type="number"
                                            id="topup-<?= h($mc_id) ?>"
                                            name="nominal_topup"
                                            class="restock-input restock-input--wide"
                                            min="1"
                                            max="<?= h((string) (int) floor($ruang_topup)) ?>"
                                            step="1"
                                            value="<?= h((string) (int) floor($ruang_topup)) ?>"
                                            required
                                        >
                                        <button type="submit" class="btn-outline-sm" data-loading-text="Mengisi...">Isi Saldo</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                            <div class="attention-item-value">
                                <form
                                    method="POST"
                                    action="<?= h(app_url('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan))) ?>"
                                    class="inline-delete-form"
                                    data-confirm-delete="true"
                                    data-delete-entity="Member Card"
                                    data-delete-code="<?= h($mc_id) ?>"
                                    data-delete-label="<?= h('Milik ' . $pelanggan['nama'] . ' (Sisa ' . format_rupiah($mc['sisa_limit']) . ' / ' . format_rupiah($mc['limit_kartu']) . ')') ?>"
                                    data-delete-note="Jika Member Card sudah pernah dipakai pada Service Order, penghapusan akan ditolak otomatis oleh constraint ON DELETE RESTRICT."
                                >
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_member_card">
                                    <input type="hidden" name="id_pelanggan" value="<?= h($id_pelanggan) ?>">
                                    <input type="hidden" name="id_kartu" value="<?= h($mc_id) ?>">
                                    <button
                                        type="submit"
                                        class="btn-danger-sm"
                                        aria-label="Hapus Member Card <?= h($mc_id) ?>"
                                    >
                                        Hapus Kartu
                                    </button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <form
                method="POST"
                action="<?= h(app_url('pelanggan/edit.php?id=' . rawurlencode($id_pelanggan))) ?>"
                class="inline-add-form inline-add-form--2col"
                data-loading-form
            >
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_member_card">
                <input type="hidden" name="id_pelanggan" value="<?= h($id_pelanggan) ?>">

                <div class="form-field">
                    <label class="form-label" for="add_limit_kartu">
                        Tambah Kartu Baru (<code><?= h($next_mcid) ?></code>)
                    </label>
                    <input
                        type="number"
                        id="add_limit_kartu"
                        name="limit_kartu"
                        class="form-input"
                        min="0"
                        step="1"
                        placeholder="Limit Rp (mis. 3000000)"
                        required
                    >
                </div>
                <button type="submit" class="btn-primary" data-loading-text="Mendaftar...">Tambah Kartu</button>
            </form>
        </aside>

        <aside class="panel-card" aria-label="Kendaraan milik pelanggan">
            <div class="panel-header">
                <div>
                    <h2 class="card-heading">Kendaraan Terdaftar (<?= count($kendaraan_milik) ?>)</h2>
                </div>
            </div>
            <?php if ($kendaraan_milik === []): ?>
                <p class="form-hint">Belum memiliki kendaraan terdaftar.</p>
            <?php else: ?>
                <ul class="guide-list" style="margin-top: 0;">
                    <?php foreach ($kendaraan_milik as $kd): ?>
                        <li>
                            <strong><code><?= h($kd['no_polisi']) ?></code> &middot; <?= h($kd['nama_model']) ?></strong>
                            No. Rangka: <code><?= h($kd['no_rangka']) ?></code>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </aside>
    </div>
</section>

<?php require_once dirname(__DIR__) . '/layout/footer.php'; ?>
