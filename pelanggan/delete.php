<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('info', 'Penghapusan data harus dilakukan melalui tombol Hapus pada daftar pelanggan.');
    redirect('pelanggan/index.php');
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.', 'Permintaan Ditolak');
    redirect('pelanggan/index.php');
}

$id_pelanggan = trim((string) ($_POST['id_pelanggan'] ?? ''));
if ($id_pelanggan === '') {
    set_flash('error', 'ID pelanggan yang akan dihapus tidak ditemukan.', 'Data Tidak Valid');
    redirect('pelanggan/index.php');
}

if (!($conn instanceof mysqli) || $db_connection_error !== null) {
    set_flash('error', $db_connection_error ?? 'Koneksi database tidak tersedia.', 'Koneksi Gagal');
    redirect('pelanggan/index.php');
}

try {
    $stmt = $conn->prepare('DELETE FROM PELANGGAN WHERE id_pelanggan = ?');
    $stmt->bind_param('s', $id_pelanggan);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected > 0) {
        record_id_counter('pelanggan', extract_id_number($id_pelanggan, '/^P(\d+)$/'));
        set_flash('success', 'Data pelanggan ' . $id_pelanggan . ' berhasil dihapus.', 'Pelanggan Dihapus');
    } else {
        set_flash('warning', 'Data pelanggan ' . $id_pelanggan . ' tidak ditemukan atau sudah dihapus sebelumnya.');
    }
} catch (mysqli_sql_exception $e) {
    if ((int) $e->getCode() === 1451) {
        set_flash(
            'error',
            'Gagal menghapus: Pelanggan masih memiliki data kendaraan atau member card terdaftar.',
            'Ditolak Constraint RESTRICT (Error 1451)'
        );
    } else {
        set_flash('error', format_db_error($e), 'Gagal Menghapus Pelanggan');
    }
}

redirect('pelanggan/index.php');
