<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$page_title = 'Tambah Kendaraan';
$active_menu = 'kendaraan';
$page_subtitle = 'Daftarkan unit kendaraan baru dengan nomor rangka, nomor polisi, model, dan pemilik';
$topbar_action = [
    'label' => 'Kembali ke Daftar',
    'href' => app_url('kendaraan/index.php'),
];

$models = [];
$pelanggans = [];
$form = [
    'no_rangka' => '',
    'no_polisi' => '',
    'id_model' => '',
    'id_pelanggan' => '',
];
$errors = [];
$form_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $models = db_select($conn, 'SELECT id_model, nama_model FROM MODEL_KENDARAAN ORDER BY id_model ASC');
        $pelanggans = db_select($conn, 'SELECT id_pelanggan, nama, telepon FROM PELANGGAN ORDER BY id_pelanggan ASC');
    } catch (mysqli_sql_exception $e) {
        $form_error = format_db_error($e);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $form['no_rangka'] = strtoupper(trim((string) ($_POST['no_rangka'] ?? '')));
        $form['no_polisi'] = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($_POST['no_polisi'] ?? ''))) ?? '');
        $form['id_model'] = trim((string) ($_POST['id_model'] ?? ''));
        $form['id_pelanggan'] = trim((string) ($_POST['id_pelanggan'] ?? ''));

        if (!verify_csrf($_POST['csrf_token'] ?? null)) {
            $form_error = 'Token sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
        }

        if ($form['no_rangka'] === '') {
            $errors['no_rangka'] = 'Nomor rangka wajib diisi.';
        } elseif (mb_strlen($form['no_rangka']) > 17) {
            $errors['no_rangka'] = 'Nomor rangka maksimal 17 karakter.';
        }

        if ($form['no_polisi'] === '') {
            $errors['no_polisi'] = 'Nomor polisi wajib diisi.';
        } elseif (mb_strlen($form['no_polisi']) > 12) {
            $errors['no_polisi'] = 'Nomor polisi maksimal 12 karakter.';
        }

        if ($form['id_model'] === '') {
            $errors['id_model'] = 'Pilih model kendaraan terlebih dahulu.';
        }

        if ($form['id_pelanggan'] === '') {
            $errors['id_pelanggan'] = 'Pilih pemilik (pelanggan) terlebih dahulu.';
        }

        if ($form_error === null && $errors === []) {
            try {
                $stmt = $conn->prepare(
                    'INSERT INTO KENDARAAN (no_rangka, no_polisi, id_model, id_pelanggan) VALUES (?, ?, ?, ?)'
                );
                $stmt->bind_param(
                    'ssss',
                    $form['no_rangka'],
                    $form['no_polisi'],
                    $form['id_model'],
                    $form['id_pelanggan']
                );
                $stmt->execute();
                $stmt->close();

                set_flash(
                    'success',
                    'Kendaraan ' . $form['no_polisi'] . ' (' . $form['no_rangka'] . ') berhasil didaftarkan.',
                    'Kendaraan Tersimpan'
                );
                redirect('kendaraan/index.php');
            } catch (mysqli_sql_exception $e) {
                if ((int) $e->getCode() === 1062) {
                    $msg = $e->getMessage();
                    if (stripos($msg, 'uq_kendaraan_polisi') !== false || stripos($msg, 'no_polisi') !== false) {
                        $errors['no_polisi'] = 'Nomor polisi "' . $form['no_polisi'] . '" sudah terdaftar pada kendaraan lain.';
                        $form_error = 'Gagal menyimpan: Nomor polisi "' . $form['no_polisi'] . '" sudah terdaftar (Duplicate Entry 1062).';
                    } else {
                        $errors['no_rangka'] = 'Nomor rangka "' . $form['no_rangka'] . '" sudah terdaftar di database.';
                        $form_error = 'Gagal menyimpan: Nomor rangka "' . $form['no_rangka'] . '" sudah terdaftar (Duplicate Entry 1062).';
                    }
                } else {
                    $form_error = format_db_error($e);
                }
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
            <strong class="flash-title">Gagal Menyimpan Kendaraan</strong>
            <p class="flash-text"><?= h($form_error) ?></p>
        </div>
    </div>
<?php endif; ?>

<section class="form-layout" aria-label="Formulir tambah kendaraan">
    <article class="panel-card">
        <div class="panel-header">
            <div>
                <h2 class="card-heading">Formulir Kendaraan Baru</h2>
                <p class="card-sub">Pastikan nomor rangka dan nomor polisi bersifat unik sesuai constraint tabel <code>KENDARAAN</code>.</p>
            </div>
        </div>

        <form method="POST" action="<?= h(app_url('kendaraan/create.php')) ?>" data-loading-form novalidate>
            <?= csrf_field() ?>

            <div class="form-grid">
                <div class="form-field">
                    <label class="form-label" for="no_rangka">
                        Nomor Rangka (PK) <span class="form-required" aria-hidden="true">*</span>
                    </label>
                    <input
                        type="text"
                        id="no_rangka"
                        name="no_rangka"
                        class="form-input form-input--mono<?= isset($errors['no_rangka']) ? ' is-invalid' : '' ?>"
                        value="<?= h($form['no_rangka']) ?>"
                        maxlength="17"
                        required
                        placeholder="Contoh: MH-007"
                        autocomplete="off"
                    >
                    <?php if (isset($errors['no_rangka'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['no_rangka']) ?></p>
                    <?php else: ?>
                        <p class="form-hint">Wajib, unik, maksimal 17 karakter.</p>
                    <?php endif; ?>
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
                        placeholder="Contoh: DT 7890 MN"
                        autocomplete="off"
                    >
                    <?php if (isset($errors['no_polisi'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['no_polisi']) ?></p>
                    <?php else: ?>
                        <p class="form-hint">Wajib, unik (<code>uq_kendaraan_polisi</code>), maksimal 12 karakter.</p>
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
                <button type="submit" class="btn-primary" data-loading-text="Menyimpan...">Simpan Kendaraan</button>
            </div>
        </form>
    </article>

    <aside class="panel-card" aria-label="Aturan validasi tabel kendaraan">
        <h2 class="card-heading">Aturan Skema Database</h2>
        <p class="card-sub">Validasi integritas pada tabel <code>KENDARAAN</code>.</p>
        <ul class="guide-list">
            <li>
                <strong>Keunikan Identitas Unit</strong>
                <code>no_rangka</code> adalah Primary Key (<code>VARCHAR(17)</code>) dan <code>no_polisi</code> dilindungi constraint <code>UNIQUE uq_kendaraan_polisi</code> (<code>VARCHAR(12)</code>). Duplikasi ditolak dengan Error 1062.
            </li>
            <li>
                <strong>Relasi Wajib Induk</strong>
                Setiap kendaraan wajib terhubung ke <code>MODEL_KENDARAAN</code> dan <code>PELANGGAN</code> (<code>ON DELETE RESTRICT</code>).
            </li>
            <li>
                <strong>Perlindungan Riwayat Servis</strong>
                Kendaraan yang sudah memiliki data pada <code>SERVICE_ORDER</code> tidak dapat dihapus (Error 1451).
            </li>
        </ul>
    </aside>
</section>

<?php require_once dirname(__DIR__) . '/layout/footer.php'; ?>
