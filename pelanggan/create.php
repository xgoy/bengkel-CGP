<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

$page_title = 'Tambah Pelanggan';
$active_menu = 'pelanggan';
$page_subtitle = 'Daftarkan pelanggan baru beserta opsi penerbitan Member Card dalam satu transaksi';
$topbar_action = [
    'label' => 'Kembali ke Daftar',
    'href' => app_url('pelanggan/index.php'),
];

$next_pid = 'P001';
$next_mcid = 'MC01';
$form = [
    'nama' => '',
    'telepon' => '',
    'daftar_member_card' => false,
    'limit_kartu' => '',
];
$errors = [];
$form_error = null;

if ($conn instanceof mysqli && $db_connection_error === null) {
    try {
        $next_pid = next_pelanggan_id($conn, false);
        $next_mcid = next_member_card_id($conn, false);
    } catch (Throwable $e) {
        $form_error = $e->getMessage();
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $form['nama'] = trim((string) ($_POST['nama'] ?? ''));
        $form['telepon'] = trim((string) ($_POST['telepon'] ?? ''));
        $form['daftar_member_card'] = isset($_POST['daftar_member_card']) && $_POST['daftar_member_card'] === '1';
        $form['limit_kartu'] = trim((string) ($_POST['limit_kartu'] ?? ''));

        if (!verify_csrf($_POST['csrf_token'] ?? null)) {
            $form_error = 'Token sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
        }

        if ($form['nama'] === '') {
            $errors['nama'] = 'Nama pelanggan wajib diisi.';
        } elseif (mb_strlen($form['nama']) > 50) {
            $errors['nama'] = 'Nama pelanggan maksimal 50 karakter.';
        }

        if ($form['telepon'] !== '' && mb_strlen($form['telepon']) > 15) {
            $errors['telepon'] = 'Nomor telepon maksimal 15 karakter.';
        }

        $limit_val = 0.0;
        if ($form['daftar_member_card']) {
            if ($form['limit_kartu'] === '' || !is_numeric($form['limit_kartu'])) {
                $errors['limit_kartu'] = 'Limit kartu wajib diisi berupa angka.';
            } else {
                $limit_val = (float) $form['limit_kartu'];
                if ($limit_val < 0) {
                    $errors['limit_kartu'] = 'Limit kartu tidak boleh bernilai negatif (CHECK >= 0).';
                } elseif ($limit_val > 9999999999.99) {
                    $errors['limit_kartu'] = 'Limit kartu melebihi kapasitas DECIMAL(12,2).';
                }
            }
        }

        if ($form_error === null && $errors === []) {
            $in_tx = false;
            try {
                $conn->begin_transaction();
                $in_tx = true;

                $created_pid = next_pelanggan_id($conn, true);
                $telepon_param = $form['telepon'] === '' ? null : $form['telepon'];

                $stmt_p = $conn->prepare(
                    'INSERT INTO PELANGGAN (id_pelanggan, nama, telepon) VALUES (?, ?, ?)'
                );
                $stmt_p->bind_param('sss', $created_pid, $form['nama'], $telepon_param);
                $stmt_p->execute();
                $stmt_p->close();

                $created_mcid = null;
                if ($form['daftar_member_card']) {
                    $created_mcid = next_member_card_id($conn, true);
                    $stmt_mc = $conn->prepare(
                        'INSERT INTO MEMBER_CARD (id_kartu, id_pelanggan, limit_kartu, sisa_limit) VALUES (?, ?, ?, ?)'
                    );
                    $stmt_mc->bind_param('ssdd', $created_mcid, $created_pid, $limit_val, $limit_val);
                    $stmt_mc->execute();
                    $stmt_mc->close();
                }

                $conn->commit();
                $in_tx = false;
                record_id_counter('pelanggan', extract_id_number($created_pid, '/^P(\d+)$/'));
                if ($created_mcid !== null) {
                    record_id_counter('member_card', extract_id_number($created_mcid, '/^MC(\d+)$/'));
                }

                $pesan = 'Pelanggan ' . $created_pid . ' (' . $form['nama'] . ') berhasil ditambahkan.';
                if ($created_mcid !== null) {
                    $pesan .= ' Member Card ' . $created_mcid . ' aktif dengan limit ' . format_rupiah($limit_val) . '.';
                }
                set_flash('success', $pesan, 'Pelanggan Tersimpan');
                redirect('pelanggan/index.php');
            } catch (mysqli_sql_exception $e) {
                if ($in_tx) {
                    $conn->rollback();
                }
                $form_error = format_db_error($e);
            } catch (Throwable $e) {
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
            <strong class="flash-title">Gagal Menyimpan Pelanggan</strong>
            <p class="flash-text"><?= h($form_error) ?></p>
        </div>
    </div>
<?php endif; ?>

<section class="form-layout" aria-label="Formulir tambah pelanggan">
    <article class="panel-card">
        <div class="panel-header">
            <div>
                <h2 class="card-heading">Formulir Pelanggan Baru</h2>
                <p class="card-sub">ID pelanggan dihasilkan otomatis mengikuti urutan kode <code>CHAR(4)</code>.</p>
            </div>
            <span class="code-chip"><?= h($next_pid) ?></span>
        </div>

        <form method="POST" action="<?= h(app_url('pelanggan/create.php')) ?>" data-loading-form novalidate>
            <?= csrf_field() ?>

            <div class="form-grid">
                <div class="form-field">
                    <label class="form-label" for="id_pelanggan">ID Pelanggan (Otomatis)</label>
                    <input
                        type="text"
                        id="id_pelanggan"
                        class="form-input form-input--mono"
                        value="<?= h($next_pid) ?>"
                        readonly
                    >
                    <p class="form-hint">Format tetap 4 karakter (contoh: P006, P007).</p>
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
                        placeholder="Masukkan nama lengkap pelanggan"
                        autocomplete="name"
                    >
                    <?php if (isset($errors['nama'])): ?>
                        <p class="form-error" role="alert"><?= h($errors['nama']) ?></p>
                    <?php else: ?>
                        <p class="form-hint">Wajib diisi, maksimal 50 karakter sesuai kolom <code>PELANGGAN.nama</code>.</p>
                    <?php endif; ?>
                </div>

                <div class="form-field form-field--full">
                    <label class="checkbox-card" for="daftar_member_card">
                        <input
                            type="checkbox"
                            id="daftar_member_card"
                            name="daftar_member_card"
                            value="1"
                            <?= $form['daftar_member_card'] ? 'checked' : '' ?>
                        >
                        <span>
                            <span class="checkbox-card-title">Sekaligus daftarkan Member Card baru</span>
                            <span class="checkbox-card-desc">
                                Membuat kartu baru (<code><?= h($next_mcid) ?></code>) dengan <code>sisa_limit = limit_kartu</code> dalam satu transaksi MySQLi.
                            </span>
                        </span>
                    </label>

                    <div class="subform-panel" id="member-card-fields" <?= $form['daftar_member_card'] ? '' : 'hidden' ?>>
                        <div class="form-grid">
                            <div class="form-field">
                                <label class="form-label" for="id_kartu_preview">ID Member Card (Otomatis)</label>
                                <input
                                    type="text"
                                    id="id_kartu_preview"
                                    class="form-input form-input--mono"
                                    value="<?= h($next_mcid) ?>"
                                    readonly
                                >
                            </div>

                            <div class="form-field">
                                <label class="form-label" for="limit_kartu">
                                    Limit Kartu (Rp) <span class="form-required" aria-hidden="true">*</span>
                                </label>
                                <input
                                    type="number"
                                    id="limit_kartu"
                                    name="limit_kartu"
                                    class="form-input<?= isset($errors['limit_kartu']) ? ' is-invalid' : '' ?>"
                                    value="<?= h($form['limit_kartu']) ?>"
                                    min="0"
                                    step="1"
                                    placeholder="Contoh: 5000000"
                                >
                                <?php if (isset($errors['limit_kartu'])): ?>
                                    <p class="form-error" role="alert"><?= h($errors['limit_kartu']) ?></p>
                                <?php else: ?>
                                    <p class="form-hint">Nilai <code>DECIMAL(12,2)</code> minimal 0; sisa limit awal otomatis sama dengan limit.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= h(app_url('pelanggan/index.php')) ?>" class="btn-ghost">Batal</a>
                <button type="submit" class="btn-primary" data-loading-text="Menyimpan...">Simpan Pelanggan</button>
            </div>
        </form>
    </article>

    <aside class="panel-card" aria-label="Aturan validasi tabel pelanggan">
        <h2 class="card-heading">Aturan Skema Database</h2>
        <p class="card-sub">Mengacu pada <code>Database_BengkelCGP.sql</code>.</p>
        <ul class="guide-list">
            <li>
                <strong>Primary Key Otomatis</strong>
                Kode pelanggan menggunakan tipe <code>CHAR(4)</code> berurutan (<code>P006</code>, <code>P007</code>, dan seterusnya).
            </li>
            <li>
                <strong>Transaksi Atomik Member Card</strong>
                Jika opsi Member Card dicentang, penyimpanan ke tabel <code>PELANGGAN</code> dan <code>MEMBER_CARD</code> dijalankan dalam satu transaksi <code>mysqli</code>. Jika salah satu gagal, keduanya dibatalkan.
            </li>
            <li>
                <strong>Constraint Limit Kartu</strong>
                <code>ck_kartu_limit</code> memastikan <code>limit_kartu &gt;= 0</code> dan <code>ck_kartu_sisa</code> menjaga <code>sisa_limit</code> di antara 0 dan <code>limit_kartu</code>.
            </li>
        </ul>
    </aside>
</section>

<?php require_once dirname(__DIR__) . '/layout/footer.php'; ?>
