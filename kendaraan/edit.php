<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$no_rangka = trim((string) ($_POST['no_rangka'] ?? $_GET['id'] ?? ''));
if ($no_rangka === '') {
    set_flash('error', 'Parameter nomor rangka kendaraan tidak ditemukan.', 'Data Tidak Valid');
    redirect('kendaraan/index.php');
}

$page_title = 'Edit Kendaraan ' . $no_rangka;
$active_menu = 'kendaraan';
$page_subtitle = 'Perbarui nomor polisi, model kendaraan, atau pemilik terdaftar';
$topbar_action = [
    'label' => 'Kembali ke Daftar',
    'href' => app_url('kendaraan/index.php'),
];

$kendaraan = null;
$models = [];
$pelanggans = [];
$riwayat_so = [];
$errors = [];
$form_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $kendaraan = db_select_one(
            $conn,
            'SELECT no_rangka, no_polisi, id_model, id_pelanggan FROM KENDARAAN WHERE no_rangka = ?',
            's',
            [$no_rangka]
        );

        if ($kendaraan === null) {
            set_flash('error', 'Data kendaraan dengan nomor rangka "' . $no_rangka . '" tidak ditemukan.', 'Data Tidak Ditemukan');
            redirect('kendaraan/index.php');
        }

        $models = db_select($conn, 'SELECT id_model, nama_model FROM MODEL_KENDARAAN ORDER BY id_model ASC');
        $pelanggans = db_select($conn, 'SELECT id_pelanggan, nama FROM PELANGGAN ORDER BY id_pelanggan ASC');
        $riwayat_so = db_select(
            $conn,
            "SELECT so.id_so, so.tgl_masuk, so.status, c.nama_cabang
             FROM SERVICE_ORDER so
             JOIN CABANG c ON c.id_cabang = so.id_cabang
             WHERE so.no_rangka = ?
             ORDER BY so.tgl_masuk DESC",
            's',
            [$no_rangka]
        );
    } catch (mysqli_sql_exception $e) {
        $form_error = format_db_error($e);
    }
}

$form = [
    'no_polisi' => (string) ($kendaraan['no_polisi'] ?? ''),
    'id_model' => (string) ($kendaraan['id_model'] ?? ''),
    'id_pelanggan' => (string) ($kendaraan['id_pelanggan'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn instanceof mysqli && $kendaraan !== null) {
    $form['no_polisi'] = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($_POST['no_polisi'] ?? ''))) ?? '');
    $form['id_model'] = trim((string) ($_POST['id_model'] ?? ''));
    $form['id_pelanggan'] = trim((string) ($_POST['id_pelanggan'] ?? ''));

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $form_error = 'Token sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    }

    if ($form['no_polisi'] === '') {
        $errors['no_polisi'] = 'Nomor polisi wajib diisi.';
    } elseif (mb_strlen($form['no_polisi']) > 12) {
        $errors['no_polisi'] = 'Nomor polisi maksimal 12 karakter.';
    }

    if ($form['id_model'] === '') {
        $errors['id_model'] = 'Model kendaraan wajib dipilih.';
    }

    if ($form['id_pelanggan'] === '') {
        $errors['id_pelanggan'] = 'Pemilik kendaraan wajib dipilih.';
    }

    if ($form_error === null && $errors === []) {
        try {
            $stmt = $conn->prepare(
                'UPDATE KENDARAAN SET no_polisi = ?, id_model = ?, id_pelanggan = ? WHERE no_rangka = ?'
            );
            $stmt->bind_param(
                'ssss',
                $form['no_polisi'],
                $form['id_model'],
                $form['id_pelanggan'],
                $no_rangka
            );
            $stmt->execute();
            $stmt->close();

            set_flash(
                'success',
                'Data kendaraan ' . $no_rangka . ' (' . $form['no_polisi'] . ') berhasil diperbarui.',
                'Perubahan Disimpan'
            );
            redirect('kendaraan/index.php');
        } catch (mysqli_sql_exception $e) {
            if ((int) $e->getCode() === 1062) {
                $errors['no_polisi'] = 'Nomor polisi "' . $form['no_polisi'] . '" sudah dipakai kendaraan lain.';
                $form_error = 'Gagal memperbarui: Nomor polisi "' . $form['no_polisi'] . '" sudah terdaftar pada kendaraan lain (Duplicate Entry 1062).';
            } else {
                $form_error = format_db_error($e);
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
            <strong class="flash-title">Gagal Memperbarui Kendaraan</strong>
            <p class="flash-text"><?= h($form_error) ?></p>
        </div>
    </div>
<?php endif; ?>

<section class="form-layout" aria-label="Formulir edit kendaraan">
    <article class="panel-card">
        <div class="panel-header">
            <div>
                <h2 class="card-heading">Ubah Data Kendaraan</h2>
                <p class="card-sub">Nomor rangka bersifat tetap sebagai Primary Key; ubah nomor polisi, model, atau kepemilikan.</p>
            </div>
            <span class="code-chip"><?= h($no_rangka) ?></span>
        </div>

        <form method="POST" action="<?= h(app_url('kendaraan/edit.php?id=' . rawurlencode($no_rangka))) ?>" data-loading-form novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="no_rangka" value="<?= h($no_rangka) ?>">

            <div class="form-grid">
                <div class="form-field">
                    <label class="form-label" for="no_rangka_view">Nomor Rangka (Primary Key)</label>
                    <input
                        type="text"
                        id="no_rangka_view"
                        class="form-input form-input--mono"
                        value="<?= h($no_rangka) ?>"
                        readonly
                    >
                    <p class="form-hint">Primary key tidak dapat diubah agar riwayat servis tetap konsisten.</p>
                </div>

                <div class="form-field">
                    <label class="form-label" for="no_polisi">
                        Nomor Polisi <span class="form-required" aria-hidden="true">*</span>
                    </label>
                    <input
                        type="text"
                        id="no_polisi"
                        name="no_polisi"
                        class="form-input form-input--mono<?= isset($errors['no_polisi']) ? ' is-invalid' : '' ?>"
                        value="<?= h($form['no_polisi']) ?>"
                        maxlength="12"
                        required
                        autocomplete="off"
                    >
                    <?php if (isset($errors['no_polisi'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['no_polisi']) ?></p>
                    <?php else: ?>
                        <p class="form-hint">Wajib, unik, maksimal 12 karakter.</p>
                    <?php endif; ?>
                </div>

                <div class="form-field">
                    <label class="form-label" for="id_model">
                        Model Kendaraan <span class="form-required" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="id_model"
                        name="id_model"
                        class="form-select<?= isset($errors['id_model']) ? ' is-invalid' : '' ?>"
                        required
                    >
                        <option value="">Pilih model kendaraan...</option>
                        <?php foreach ($models as $m): ?>
                            <option
                                value="<?= h($m['id_model']) ?>"
                                <?= $form['id_model'] === (string) $m['id_model'] ? 'selected' : '' ?>
                            >
                                <?= h($m['id_model']) ?> - <?= h($m['nama_model']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['id_model'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['id_model']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-field">
                    <label class="form-label" for="id_pelanggan">
                        Pemilik (Pelanggan) <span class="form-required" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="id_pelanggan"
                        name="id_pelanggan"
                        class="form-select<?= isset($errors['id_pelanggan']) ? ' is-invalid' : '' ?>"
                        required
                    >
                        <option value="">Pilih pelanggan pemilik...</option>
                        <?php foreach ($pelanggans as $p): ?>
                            <option
                                value="<?= h($p['id_pelanggan']) ?>"
                                <?= $form['id_pelanggan'] === (string) $p['id_pelanggan'] ? 'selected' : '' ?>
                            >
                                <?= h($p['id_pelanggan']) ?> - <?= h($p['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['id_pelanggan'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['id_pelanggan']) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= h(app_url('kendaraan/index.php')) ?>" class="btn-ghost">Batal</a>
                <button type="submit" class="btn-primary" data-loading-text="Menyimpan...">Simpan Perubahan</button>
            </div>
        </form>
    </article>

    <aside class="panel-card" aria-label="Riwayat service order kendaraan">
        <h2 class="card-heading">Riwayat Service Order</h2>
        <p class="card-sub">Tercatat <?= count($riwayat_so) ?> transaksi servis untuk unit ini.</p>
        <ul class="guide-list">
            <?php if ($riwayat_so === []): ?>
                <li>
                    <strong>Belum Ada Riwayat Servis</strong>
                    Unit kendaraan ini belum pernah masuk dalam tabel <code>SERVICE_ORDER</code>.
                </li>
            <?php else: ?>
                <?php foreach ($riwayat_so as $so): ?>
                    <li>
                        <strong><code><?= h($so['id_so']) ?></code> &middot; <?= h($so['status']) ?></strong>
                        <?= h($so['nama_cabang']) ?> &middot; <?= h(format_tanggal_singkat($so['tgl_masuk'], true)) ?>
                    </li>
                <?php endforeach; ?>
            <?php endif; ?>
        </ul>
    </aside>
</section>

<?php require_once dirname(__DIR__) . '/layout/footer.php'; ?>
