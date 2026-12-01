<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Token keamanan tidak valid. Silakan muat ulang halaman.', 'Permintaan Ditolak');
    redirect('index.php');
}

$requested_cabang = trim((string) ($_POST['id_cabang'] ?? ''));
if ($requested_cabang === '') {
    unset($_SESSION['active_cabang']);
} elseif ($conn instanceof mysqli && $db_connection_error === null) {
    $valid = db_select_one(
        $conn,
        'SELECT id_cabang FROM CABANG WHERE id_cabang = ?',
        's',
        [$requested_cabang]
    );
    if ($valid !== null) {
        $_SESSION['active_cabang'] = (string) $valid['id_cabang'];
    } else {
        unset($_SESSION['active_cabang']);
    }
}

$return_to = trim((string) ($_POST['return_to'] ?? ''));
$target = app_url('index.php');

if ($return_to !== '' && str_starts_with($return_to, '/') && !str_starts_with($return_to, '//')) {
    $parsed = parse_url($return_to);
    $path = (string) ($parsed['path'] ?? '');
    if ($path !== '' && !str_contains($path, "\r") && !str_contains($path, "\n")) {
        $base_prefix = APP_BASE_URL === '' ? '/' : APP_BASE_URL . '/';
        if (str_starts_with($path, $base_prefix)) {
            $query_str = '';
            if (!empty($parsed['query'])) {
                parse_str((string) $parsed['query'], $params);
                unset($params['cabang']);
                if ($params !== []) {
                    $query_str = '?' . http_build_query($params);
                }
            }
            $target = $path . $query_str;
        }
    }
}

header('Location: ' . $target);
exit;
