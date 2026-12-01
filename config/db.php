<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Makassar');

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

if (!defined('APP_BASE_URL')) {
    $doc_root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $app_root = realpath(APP_ROOT) ?: APP_ROOT;

    $doc_norm = rtrim(str_replace('\\', '/', $doc_root), '/');
    $app_norm = rtrim(str_replace('\\', '/', $app_root), '/');

    $base_path = '';
    if ($doc_norm !== '' && stripos($app_norm, $doc_norm) === 0) {
        $relative = substr($app_norm, strlen($doc_norm));
        if ($relative !== '' && $relative !== false) {
            $segments = array_map('rawurlencode', explode('/', ltrim($relative, '/')));
            $base_path = '/' . implode('/', $segments);
        }
    }
    define('APP_BASE_URL', $base_path);
}

const DB_HOST = 'localhost';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'BengkelCGP';
const DB_CHARSET = 'utf8mb4';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$conn = null;
$db_connection_error = null;

try {
    $mysqli = new mysqli();
    $mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
    $mysqli->real_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $mysqli->set_charset(DB_CHARSET);
    $conn = $mysqli;
} catch (mysqli_sql_exception $e) {
    $conn = null;
    $db_connection_error = 'Koneksi ke database ' . DB_NAME . ' gagal (' . $e->getCode() . '): ' . $e->getMessage();
}

function app_url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    if ($clean === '') {
        return APP_BASE_URL === '' ? '/' : APP_BASE_URL . '/';
    }
    return APP_BASE_URL . '/' . $clean;
}

function h(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function set_flash(string $type, string $message, ?string $title = null): void
{
    $allowed = ['success', 'error', 'warning', 'info'];
    $normalized = in_array($type, $allowed, true) ? $type : 'info';

    if (!isset($_SESSION['flash_messages']) || !is_array($_SESSION['flash_messages'])) {
        $_SESSION['flash_messages'] = [];
    }

    $_SESSION['flash_messages'][] = [
        'type' => $normalized,
        'title' => $title,
        'message' => $message,
    ];
}

function get_flash(): array
{
    if (empty($_SESSION['flash_messages']) || !is_array($_SESSION['flash_messages'])) {
        return [];
    }

    $messages = $_SESSION['flash_messages'];
    unset($_SESSION['flash_messages']);
    return $messages;
}

function format_rupiah(int|float|string|null $angka, bool $dengan_desimal = false): string
{
    if ($angka === null || $angka === '') {
        return 'Rp 0';
    }

    $nilai = (float) $angka;
    $negatif = $nilai < 0;
    $abs = abs($nilai);
    $desimal = $dengan_desimal ? 2 : 0;

    return ($negatif ? '-Rp ' : 'Rp ') . number_format($abs, $desimal, ',', '.');
}

function format_tanggal_indo(?string $tanggal, bool $dengan_waktu = false): string
{
    if ($tanggal === null || trim($tanggal) === '') {
        return '-';
    }

    try {
        $dt = new DateTimeImmutable($tanggal);
    } catch (Exception) {
        return $tanggal;
    }

    $bulan = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    $formatted = (int) $dt->format('j') . ' ' . $bulan[(int) $dt->format('n')] . ' ' . $dt->format('Y');

    if ($dengan_waktu) {
        $formatted .= ', ' . $dt->format('H:i') . ' WITA';
    }

    return $formatted;
}

function format_tanggal_singkat(?string $tanggal, bool $dengan_waktu = false): string
{
    if ($tanggal === null || trim($tanggal) === '') {
        return '-';
    }

    try {
        $dt = new DateTimeImmutable($tanggal);
    } catch (Exception) {
        return $tanggal;
    }

    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    $formatted = $dt->format('d') . ' ' . $bulan[(int) $dt->format('n')] . ' ' . $dt->format('Y');

    if ($dengan_waktu) {
        $formatted .= ' ' . $dt->format('H:i');
    }

    return $formatted;
}

function format_hari_tanggal_indo(?DateTimeInterface $dt = null): string
{
    $dt = $dt ?? new DateTimeImmutable('now');
    $hari = [
        0 => 'Minggu', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu',
        4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu',
    ];
    return $hari[(int) $dt->format('w')] . ', ' . format_tanggal_indo($dt->format('Y-m-d'));
}

function sapaan_waktu(?DateTimeInterface $dt = null): string
{
    $jam = (int) ($dt ?? new DateTimeImmutable('now'))->format('G');
    if ($jam < 11) {
        return 'Selamat pagi';
    }
    if ($jam < 15) {
        return 'Selamat siang';
    }
    if ($jam < 18) {
        return 'Selamat sore';
    }
    return 'Selamat malam';
}

function format_db_error(mysqli_sql_exception $e): string
{
    $code = (int) $e->getCode();
    $raw = $e->getMessage();

    return match ($code) {
        1451 => 'Operasi ditolak oleh constraint RESTRICT: data masih digunakan pada tabel transaksi atau relasi lain (Error 1451).',
        1452 => 'Referensi data induk tidak ditemukan pada tabel terkait (Error 1452).',
        1062 => 'Data duplikat terdeteksi: kode atau nilai unik tersebut sudah terdaftar (Error 1062).',
        3819 => 'Data melanggar aturan validasi CHECK pada database: ' . $raw . ' (Error 3819).',
        1644 => 'Validasi trigger database menolak perubahan: ' . $raw . ' (Error 1644).',
        default => 'Terjadi kesalahan database (Error ' . $code . '): ' . $raw,
    };
}

function db_select(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = $conn->prepare($sql);
    if ($types !== '' && $params !== []) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = [];
    if ($result instanceof mysqli_result) {
        $rows = $result->fetch_all(MYSQLI_ASSOC);
        $result->free();
    }
    $stmt->close();
    return $rows;
}

function db_select_one(mysqli $conn, string $sql, string $types = '', array $params = []): ?array
{
    $rows = db_select($conn, $sql, $types, $params);
    return $rows[0] ?? null;
}

function id_counter_file_path(): string
{
    return APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'id_counters.json';
}

function read_id_counters(): array
{
    $path = id_counter_file_path();
    if (!is_file($path)) {
        return [];
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }
    $counters = [];
    foreach ($decoded as $key => $val) {
        if (is_string($key) && is_numeric($val)) {
            $counters[$key] = max(0, (int) $val);
        }
    }
    return $counters;
}

function record_id_counter(string $entity, int $num): void
{
    if ($num <= 0) {
        return;
    }
    $path = id_counter_file_path();
    $fp = @fopen($path, 'c+');
    if ($fp === false) {
        return;
    }
    try {
        if (flock($fp, LOCK_EX)) {
            rewind($fp);
            $raw = stream_get_contents($fp);
            $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
            $counters = is_array($decoded) ? $decoded : [];
            $current = isset($counters[$entity]) && is_numeric($counters[$entity]) ? (int) $counters[$entity] : 0;
            if ($num > $current) {
                $counters[$entity] = $num;
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, json_encode($counters, JSON_PRETTY_PRINT) . PHP_EOL);
                fflush($fp);
            }
            flock($fp, LOCK_UN);
        }
    } finally {
        fclose($fp);
    }
}

function extract_id_number(string $code, string $pattern): int
{
    if (preg_match($pattern, $code, $matched) === 1) {
        return (int) $matched[1];
    }
    return 0;
}

function next_entity_number(
    mysqli $conn,
    string $entity,
    string $table,
    string $column,
    int $start_pos,
    string $regex,
    bool $for_update = false
): int {
    $sql = "SELECT COALESCE(MAX(CAST(SUBSTRING($column, $start_pos) AS UNSIGNED)), 0) AS max_num
            FROM $table
            WHERE $column REGEXP '$regex'" . ($for_update ? ' FOR UPDATE' : '');
    $row = db_select_one($conn, $sql);
    $db_max = (int) ($row['max_num'] ?? 0);
    $counters = read_id_counters();
    $saved_max = (int) ($counters[$entity] ?? 0);
    return max($db_max, $saved_max) + 1;
}

function next_pelanggan_id(mysqli $conn, bool $for_update = false): string
{
    $next = next_entity_number($conn, 'pelanggan', 'PELANGGAN', 'id_pelanggan', 2, '^P[0-9]{3}$', $for_update);
    if ($next > 999) {
        throw new RuntimeException('Batas kode pelanggan CHAR(4) (P999) telah tercapai.');
    }
    return 'P' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
}

function next_member_card_id(mysqli $conn, bool $for_update = false): string
{
    $next = next_entity_number($conn, 'member_card', 'MEMBER_CARD', 'id_kartu', 3, '^MC[0-9]{2}$', $for_update);
    if ($next > 99) {
        throw new RuntimeException('Batas kode member card CHAR(4) (MC99) telah tercapai.');
    }
    return 'MC' . str_pad((string) $next, 2, '0', STR_PAD_LEFT);
}

function next_so_id(mysqli $conn, bool $for_update = false): string
{
    $next = next_entity_number($conn, 'service_order', 'SERVICE_ORDER', 'id_so', 4, '^SO-[0-9]+$', $for_update);
    return 'SO-' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
}

function next_invoice_id(mysqli $conn, bool $for_update = false): string
{
    $next = next_entity_number($conn, 'invoice', 'INVOICE', 'id_invoice', 5, '^INV-[0-9]+$', $for_update);
    return 'INV-' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool
{
    if ($token === null || $token === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['csrf_token'], $token);
}

function redirect(string $relative_path): never
{
    header('Location: ' . app_url($relative_path));
    exit;
}

function so_status_badge(string $status): string
{
    $class = match ($status) {
        'Diterima' => 'status-badge--diterima',
        'Dikerjakan' => 'status-badge--dikerjakan',
        'Selesai' => 'status-badge--selesai',
        'Diambil' => 'status-badge--diambil',
        default => '',
    };

    $icon = match ($status) {
        'Diterima' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
        'Dikerjakan' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76Z"/></svg>',
        default => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m20 6-11 11-5-5"/></svg>',
    };

    return '<span class="status-badge ' . $class . '">' . $icon . '<span>' . h($status) . '</span></span>';
}

function format_durasi_menit(int|string|null $menit): string
{
    if ($menit === null || $menit === '') {
        return 'Berjalan';
    }
    $m = (int) $menit;
    if ($m < 60) {
        return $m . ' menit';
    }
    $jam = intdiv($m, 60);
    $sisa = $m % 60;
    return $m . ' menit (' . $jam . ' jam' . ($sisa > 0 ? ' ' . $sisa . ' mnt' : '') . ')';
}

function get_cabang_options(?mysqli $conn): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    if (!($conn instanceof mysqli)) {
        return [];
    }
    try {
        $cache = db_select($conn, 'SELECT id_cabang, nama_cabang FROM CABANG ORDER BY id_cabang ASC');
    } catch (mysqli_sql_exception) {
        $cache = [];
    }
    return $cache;
}

function get_active_cabang(?mysqli $conn): ?array
{
    $selected = trim((string) ($_SESSION['active_cabang'] ?? ''));
    if ($selected === '') {
        return null;
    }
    foreach (get_cabang_options($conn) as $cb) {
        if ((string) $cb['id_cabang'] === $selected) {
            return $cb;
        }
    }
    unset($_SESSION['active_cabang']);
    return null;
}

function get_active_cabang_id(?mysqli $conn): string
{
    $cab = get_active_cabang($conn);
    return $cab !== null ? (string) $cab['id_cabang'] : '';
}

function get_active_cabang_label(?mysqli $conn): string
{
    $cab = get_active_cabang($conn);
    if ($cab === null) {
        return 'Semua Cabang';
    }
    return (string) $cab['nama_cabang'] . ' (' . (string) $cab['id_cabang'] . ')';
}
