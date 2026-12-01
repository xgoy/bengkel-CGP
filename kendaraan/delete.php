<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('info', 'Penghapusan data harus dilakukan melalui tombol Hapus pada daftar kendaraan.');
    redirect('kendaraan/index.php');
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.', 'Permintaan Ditolak');
    redirect('kendaraan/index.php');
}

$no_rangka = trim((string) ($_POST['no_rangka'] ?? ''));
if ($no_rangka === '') {
    set_flash('error', 'Nomor rangka kendaraan yang akan dihapus tidak ditemukan.', 'Data Tidak Valid');
    redirect('kendaraan/index.php');
}

if (!($conn instanceof mysqli) || $db_connection_error !== null) {
    set_flash('error', $db_connection_error ?? 'Koneksi database tidak tersedia.', 'Koneksi Gagal');
    redirect('kendaraan/index.php');
}

try {
    $stmt = $conn->prepare('DELETE FROM KENDARAAN WHERE no_rangka = ?');
    $stmt->bind_param('s', $no_rangka);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected > 0) {
        set_flash('success', 'Data kendaraan ' . $no_rangka . ' berhasil dihapus.', 'Kendaraan Dihapus');
    } else {
        set_flash('warning', 'Data kendaraan ' . $no_rangka . ' tidak ditemukan atau sudah dihapus sebelumnya.');
    }
} catch (mysqli_sql_exception $e) {
    if ((int) $e->getCode() === 1451) {
        set_flash(
            'error',
            'Gagal menghapus: Kendaraan masih memiliki riwayat Service Order terdaftar.',
            'Ditolak Constraint RESTRICT (Error 1451)'
        );
    } else {
        set_flash('error', format_db_error($e), 'Gagal Menghapus Kendaraan');
    }
}

redirect('kendaraan/index.php');
