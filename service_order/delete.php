<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('info', 'Penghapusan Service Order harus dilakukan melalui tombol Hapus pada daftar Service Order.');
    redirect('service_order/index.php');
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.', 'Permintaan Ditolak');
    redirect('service_order/index.php');
}

$id_so = trim((string) ($_POST['id_so'] ?? ''));
if ($id_so === '') {
    set_flash('error', 'Nomor Service Order yang akan dihapus tidak ditemukan.', 'Data Tidak Valid');
    redirect('service_order/index.php');
}

if (!($conn instanceof mysqli) || $db_connection_error !== null) {
    set_flash('error', $db_connection_error ?? 'Koneksi database tidak tersedia.', 'Koneksi Gagal');
    redirect('service_order/index.php');
}

try {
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

    $stmt = $conn->prepare('DELETE FROM SERVICE_ORDER WHERE id_so = ?');
    $stmt->bind_param('s', $id_so);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected > 0) {
        record_id_counter('service_order', extract_id_number($id_so, '/^SO-(\d+)$/'));
        set_flash(
            'success',
            'Service Order ' . $id_so . ' beserta item servis, penugasan mekanik, dan log status terkait berhasil dihapus (ON DELETE CASCADE).',
            'Service Order Dihapus'
        );
    } else {
        set_flash('warning', 'Service Order ' . $id_so . ' tidak ditemukan atau sudah dihapus sebelumnya.');
    }
} catch (mysqli_sql_exception $e) {
    if ((int) $e->getCode() === 1451) {
        set_flash(
            'error',
            'Tidak dapat menghapus Service Order ini karena sudah memiliki Invoice terbit (Constraint ON DELETE RESTRICT).',
            'Ditolak Constraint RESTRICT (Error 1451)'
        );
    } else {
        set_flash('error', format_db_error($e), 'Gagal Menghapus Service Order');
    }
}

redirect('service_order/index.php');
