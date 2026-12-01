<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    require_once dirname(__DIR__) . '/config/db.php';
}

$page_title = $page_title ?? 'Dashboard Operasional';
$active_menu = $active_menu ?? 'dashboard';
$page_subtitle = $page_subtitle ?? '';
$topbar_action = $topbar_action ?? null;
$topbar_secondary = $topbar_secondary ?? null;

$nav_groups = [
    [
        'label' => 'Operasional',
        'items' => [
            [
                'key' => 'dashboard',
                'label' => 'Dashboard',
                'file' => 'index.php',
                'icon' => 'dashboard',
            ],
            [
                'key' => 'service_order',
                'label' => 'Service Order',
                'file' => 'service_order/index.php',
                'icon' => 'wrench',
            ],
        ],
    ],
    [
        'label' => 'Data Master',
        'items' => [
            [
                'key' => 'pelanggan',
                'label' => 'Pelanggan',
                'file' => 'pelanggan/index.php',
                'icon' => 'users',
            ],
            [
                'key' => 'kendaraan',
                'label' => 'Kendaraan',
                'file' => 'kendaraan/index.php',
                'icon' => 'car',
            ],
            [
                'key' => 'katalog',
                'label' => 'Katalog & Stok',
                'file' => 'katalog/index.php',
                'icon' => 'box',
            ],
        ],
    ],
    [
        'label' => 'Keuangan',
        'items' => [
            [
                'key' => 'invoice',
                'label' => 'Invoice & Pembayaran',
                'file' => 'invoice/index.php',
                'icon' => 'receipt',
            ],
        ],
    ],
];

function render_nav_icon(string $name): string
{
    return match ($name) {
        'dashboard' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="8" height="9" rx="2"/><rect x="13" y="3" width="8" height="5" rx="2"/><rect x="13" y="10" width="8" height="11" rx="2"/><rect x="3" y="14" width="8" height="7" rx="2"/></svg>',
        'wrench' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76Z"/></svg>',
        'users' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'car' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9L18 10l-2-4H8L6 10l-2.5 1.1C2.7 11.3 2 12.1 2 13v3c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>',
        'box' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>',
        'receipt' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8"/><path d="M8 11h8"/><path d="M8 15h5"/></svg>',
        default => '',
    };
}

$flash_messages = get_flash();
$db_ready = ($conn instanceof mysqli) && ($db_connection_error === null);
$global_cabang_list = $db_ready ? get_cabang_options($conn) : [];
$global_active_cabang = $db_ready ? get_active_cabang($conn) : null;
$global_active_cabang_id = $global_active_cabang !== null ? (string) $global_active_cabang['id_cabang'] : '';
$current_request_uri = (string) ($_SERVER['REQUEST_URI'] ?? app_url('index.php'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($page_title) ?> | Bengkel PT Cahaya Gratia Pratama</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="modulepreload" href="https://cdn.jsdelivr.net/npm/@ybouane/liquidglass/dist/index.js" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= h(app_url('assets/css/style.css')) ?>?v=<?= (int) @filemtime(APP_ROOT . '/assets/css/style.css') ?>">
</head>
<body>
    <a class="skip-link" href="#main-content">Lewati ke konten utama</a>

    <div class="lg-viewport" aria-hidden="true">
        <div class="lg-stage" id="lg-stage">
            <canvas class="lg-wallpaper" id="lg-wallpaper"></canvas>
        </div>
    </div>
    <script>
        window.__drawCrystalWallpaper = function (canvas) {
            if (!canvas) return;
            var w = Math.max(320, window.innerWidth);
            var h = Math.max(320, window.innerHeight);
            var dpr = Math.min(window.devicePixelRatio || 1, 1.5);
            canvas.width = Math.round(w * dpr);
            canvas.height = Math.round(h * dpr);
            canvas.style.width = w + 'px';
            canvas.style.height = h + 'px';
            var ctx = canvas.getContext('2d');
            if (!ctx) return;
            ctx.save();
            ctx.scale(dpr, dpr);
            var base = ctx.createLinearGradient(0, 0, w, h);
            base.addColorStop(0, '#D4E7FF');
            base.addColorStop(0.42, '#EAF3FF');
            base.addColorStop(0.75, '#D8EAFF');
            base.addColorStop(1, '#C3DDFC');
            ctx.fillStyle = base;
            ctx.fillRect(0, 0, w, h);
            var m = Math.max(w, h);
            var orbs = [
                [w * 0.10, h * 0.14, m * 0.36, 'rgba(29, 78, 216, 0.46)', 'rgba(56, 189, 248, 0.16)'],
                [w * 0.85, h * 0.12, m * 0.34, 'rgba(14, 165, 233, 0.42)', 'rgba(96, 165, 250, 0.14)'],
                [w * 0.54, h * 0.48, m * 0.32, 'rgba(37, 99, 235, 0.32)', 'rgba(147, 197, 253, 0.08)'],
                [w * 0.16, h * 0.86, m * 0.34, 'rgba(56, 189, 248, 0.38)', 'rgba(37, 99, 235, 0.12)'],
                [w * 0.88, h * 0.82, m * 0.36, 'rgba(30, 64, 175, 0.40)', 'rgba(96, 165, 250, 0.12)']
            ];
            for (var i = 0; i < orbs.length; i++) {
                var o = orbs[i];
                var g = ctx.createRadialGradient(o[0], o[1], o[2] * 0.04, o[0], o[1], o[2]);
                g.addColorStop(0, o[3]);
                g.addColorStop(0.55, o[4]);
                g.addColorStop(1, 'rgba(255, 255, 255, 0)');
                ctx.fillStyle = g;
                ctx.beginPath();
                ctx.arc(o[0], o[1], o[2], 0, Math.PI * 2);
                ctx.fill();
            }
            ctx.save();
            var r1 = ctx.createLinearGradient(0, h * 0.08, w, h * 0.72);
            r1.addColorStop(0, 'rgba(30, 64, 175, 0.28)');
            r1.addColorStop(0.48, 'rgba(56, 189, 248, 0.26)');
            r1.addColorStop(1, 'rgba(29, 78, 216, 0.22)');
            ctx.fillStyle = r1;
            ctx.beginPath();
            ctx.moveTo(-w * 0.06, h * 0.26);
            ctx.bezierCurveTo(w * 0.24, h * 0.04, w * 0.56, h * 0.44, w * 1.06, h * 0.18);
            ctx.lineTo(w * 1.06, h * 0.36);
            ctx.bezierCurveTo(w * 0.58, h * 0.60, w * 0.26, h * 0.22, -w * 0.06, h * 0.46);
            ctx.closePath();
            ctx.fill();
            var r2 = ctx.createLinearGradient(0, h * 0.55, w, h);
            r2.addColorStop(0, 'rgba(14, 165, 233, 0.22)');
            r2.addColorStop(0.5, 'rgba(37, 99, 235, 0.28)');
            r2.addColorStop(1, 'rgba(96, 165, 250, 0.20)');
            ctx.fillStyle = r2;
            ctx.beginPath();
            ctx.moveTo(-w * 0.05, h * 0.74);
            ctx.bezierCurveTo(w * 0.30, h * 0.52, w * 0.66, h * 0.92, w * 1.06, h * 0.62);
            ctx.lineTo(w * 1.06, h * 0.84);
            ctx.bezierCurveTo(w * 0.66, h * 1.08, w * 0.30, h * 0.72, -w * 0.05, h * 0.92);
            ctx.closePath();
            ctx.fill();
            ctx.restore();
            ctx.save();
            var mn = Math.min(w, h);
            ctx.lineWidth = 2;
            ctx.strokeStyle = 'rgba(255, 255, 255, 0.62)';
            ctx.beginPath();
            ctx.arc(w * 0.20, h * 0.24, mn * 0.28, 0.2, Math.PI * 1.45);
            ctx.stroke();
            ctx.lineWidth = 1.6;
            ctx.strokeStyle = 'rgba(37, 99, 235, 0.26)';
            ctx.beginPath();
            ctx.arc(w * 0.78, h * 0.32, mn * 0.34, Math.PI * 0.65, Math.PI * 1.85);
            ctx.stroke();
            ctx.lineWidth = 2;
            ctx.strokeStyle = 'rgba(255, 255, 255, 0.56)';
            ctx.beginPath();
            ctx.arc(w * 0.52, h * 0.84, mn * 0.36, Math.PI * 1.05, Math.PI * 1.95);
            ctx.stroke();
            ctx.restore();
            var fl = [[w * 0.28, h * 0.10, 160], [w * 0.70, h * 0.44, 190], [w * 0.38, h * 0.78, 170]];
            for (var j = 0; j < fl.length; j++) {
                var fg = ctx.createRadialGradient(fl[j][0], fl[j][1], 4, fl[j][0], fl[j][1], fl[j][2]);
                fg.addColorStop(0, 'rgba(255, 255, 255, 0.78)');
                fg.addColorStop(1, 'rgba(255, 255, 255, 0)');
                ctx.fillStyle = fg;
                ctx.beginPath();
                ctx.arc(fl[j][0], fl[j][1], fl[j][2], 0, Math.PI * 2);
                ctx.fill();
            }
            ctx.restore();
        };
        window.__drawCrystalWallpaper(document.getElementById('lg-wallpaper'));
    </script>

    <div class="app-shell" id="app-shell">
        <div class="sidebar-scrim" id="sidebar-scrim" hidden></div>

        <aside class="app-sidebar" id="app-sidebar" aria-label="Navigasi aplikasi">
            <div class="sidebar-brand">
                <a class="brand-link" href="<?= h(app_url('index.php')) ?>">
                    <span class="brand-mark" aria-hidden="true">CGP</span>
                    <span class="brand-text">
                        <strong class="brand-name">Cahaya Gratia</strong>
                        <span class="brand-sub">Operasional Bengkel</span>
                    </span>
                </a>

                <button
                    type="button"
                    class="sidebar-collapse-btn"
                    id="sidebar-toggle"
                    aria-expanded="true"
                    aria-controls="sidebar-nav"
                    aria-label="Ciutkan menu samping"
                    title="Ciutkan atau bentangkan menu"
                >
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m15 18-6-6 6-6"/>
                    </svg>
                </button>

                <button
                    type="button"
                    class="sidebar-close-btn"
                    id="sidebar-close"
                    aria-label="Tutup menu navigasi"
                >
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 6 6 18"/><path d="m6 6 12 12"/>
                    </svg>
                </button>
            </div>

            <?php if ($global_cabang_list !== []): ?>
                <form method="POST" action="<?= h(app_url('config/set_cabang.php')) ?>" class="branch-switcher-card" id="global-cabang-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return_to" value="<?= h($current_request_uri) ?>">
                    <label class="branch-switcher-label" for="global-cabang-select">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>
                        </svg>
                        <span>Cabang Aktif</span>
                    </label>
                    <select id="global-cabang-select" name="id_cabang" class="branch-switcher-select" aria-label="Pilih cabang aktif">
                        <option value=""<?= $global_active_cabang_id === '' ? ' selected' : '' ?>>Semua Cabang (Pusat)</option>
                        <?php foreach ($global_cabang_list as $gcb): ?>
                            <option
                                value="<?= h($gcb['id_cabang']) ?>"
                                <?= $global_active_cabang_id === (string) $gcb['id_cabang'] ? ' selected' : '' ?>
                            >
                                <?= h($gcb['nama_cabang']) ?> (<?= h($gcb['id_cabang']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            <?php endif; ?>

            <nav class="sidebar-nav" id="sidebar-nav" aria-label="Menu utama">
                <?php foreach ($nav_groups as $group): ?>
                    <div class="nav-group">
                        <p class="nav-group-label"><?= h($group['label']) ?></p>
                        <ul class="nav-list">
                            <?php foreach ($group['items'] as $item):
                                $is_active = ($active_menu === $item['key']);
                                $href = app_url($item['file']);
                            ?>
                                <li>
                                    <a
                                        href="<?= h($href) ?>"
                                        class="nav-item<?= $is_active ? ' is-active' : '' ?>"
                                        <?= $is_active ? 'aria-current="page"' : '' ?>
                                        title="<?= h($item['label']) ?>"
                                    >
                                        <span class="nav-icon"><?= render_nav_icon($item['icon']) ?></span>
                                        <span class="nav-label"><?= h($item['label']) ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            </nav>

            <div class="sidebar-footer">
                <div class="db-status-card <?= $db_ready ? 'is-online' : 'is-offline' ?>">
                    <span class="db-status-indicator" aria-hidden="true"></span>
                    <div class="db-status-meta">
                        <span class="db-status-title">Database <?= h(DB_NAME) ?></span>
                        <span class="db-status-sub"><?= $db_ready ? 'Terhubung (MySQLi)' : 'Koneksi terputus' ?></span>
                    </div>
                </div>
            </div>
        </aside>

        <div class="app-workspace">
            <header class="app-topbar">
                <div class="topbar-left">
                    <button
                        type="button"
                        class="mobile-menu-btn"
                        id="mobile-menu-trigger"
                        aria-expanded="false"
                        aria-controls="app-sidebar"
                    >
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="4" x2="20" y1="6" y2="6"/>
                            <line x1="4" x2="20" y1="12" y2="12"/>
                            <line x1="4" x2="20" y1="18" y2="18"/>
                        </svg>
                        <span>Menu</span>
                    </button>

                    <div class="topbar-heading">
                        <h1 class="page-title"><?= h($page_title) ?></h1>
                        <p class="page-meta">
                            <?= h(format_hari_tanggal_indo()) ?>
                            <?php if ($global_active_cabang !== null): ?>
                                &middot; <span class="branch-pill">Cabang <?= h($global_active_cabang['nama_cabang']) ?></span>
                            <?php endif; ?>
                            <?= $page_subtitle !== '' ? ' &middot; ' . h($page_subtitle) : '' ?>
                        </p>
                    </div>
                </div>

                <?php
                $has_secondary = is_array($topbar_secondary) && !empty($topbar_secondary['href']) && !empty($topbar_secondary['label']);
                $has_primary = is_array($topbar_action) && !empty($topbar_action['href']) && !empty($topbar_action['label']);
                ?>
                <?php if ($has_secondary || $has_primary): ?>
                    <div class="topbar-actions">
                        <?php if ($has_secondary): ?>
                            <a href="<?= h((string) $topbar_secondary['href']) ?>" class="btn-ghost">
                                <span><?= h((string) $topbar_secondary['label']) ?></span>
                            </a>
                        <?php endif; ?>
                        <?php if ($has_primary): ?>
                            <a href="<?= h((string) $topbar_action['href']) ?>" class="btn-primary">
                                <span><?= h((string) $topbar_action['label']) ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </header>

            <div class="flash-region" aria-live="polite">
                <?php if ($db_connection_error !== null): ?>
                    <div class="flash-alert flash-error" role="alert">
                        <div class="flash-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
                        </div>
                        <div class="flash-body">
                            <strong class="flash-title">Koneksi Database Gagal</strong>
                            <p class="flash-text"><?= h($db_connection_error) ?> Pastikan layanan MySQL XAMPP aktif dan database <code>BengkelCGP</code> sudah diimpor dari <code>Database_BengkelCGP.sql</code>.</p>
                        </div>
                    </div>
                <?php endif; ?>

                <?php foreach ($flash_messages as $flash):
                    $f_type = $flash['type'] ?? 'info';
                    $f_role = in_array($f_type, ['error', 'warning'], true) ? 'alert' : 'status';
                    $f_default_title = match ($f_type) {
                        'success' => 'Operasi Berhasil',
                        'error' => 'Operasi Ditolak',
                        'warning' => 'Perhatian',
                        default => 'Informasi',
                    };
                    $f_title = $flash['title'] ?: $f_default_title;
                ?>
                    <div class="flash-alert flash-<?= h($f_type) ?>" role="<?= h($f_role) ?>">
                        <div class="flash-icon" aria-hidden="true">
                            <?php if ($f_type === 'success'): ?>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                            <?php elseif ($f_type === 'error'): ?>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" x2="9" y1="9" y2="15"/><line x1="9" x2="15" y1="9" y2="15"/></svg>
                            <?php elseif ($f_type === 'warning'): ?>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                            <?php else: ?>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                            <?php endif; ?>
                        </div>
                        <div class="flash-body">
                            <strong class="flash-title"><?= h($f_title) ?></strong>
                            <p class="flash-text"><?= h($flash['message'] ?? '') ?></p>
                        </div>
                        <button type="button" class="flash-dismiss" aria-label="Tutup pesan" data-dismiss-flash>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                        </button>
                    </div>
                <?php endforeach; ?>
            </div>

            <main id="main-content" class="app-main" tabindex="-1">
