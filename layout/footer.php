            </main>

            <footer class="app-footer">
                <p class="footer-copy">PT Cahaya Gratia Pratama &middot; Sistem Informasi Operasional Bengkel</p>
                <p class="footer-tech">PHP 8 Native &amp; MySQLi Prepared Statements &middot; Basis Data <code>BengkelCGP</code></p>
            </footer>
        </div>
    </div>

    <dialog
        class="glass-dialog glass-dialog--danger"
        id="confirm-delete-dialog"
        aria-labelledby="delete-dialog-title"
        aria-describedby="delete-dialog-desc"
    >
        <div class="dialog-header dialog-header--danger">
            <div class="dialog-header-lead">
                <div class="dialog-danger-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 6h18"/>
                        <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/>
                        <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>
                        <line x1="10" x2="10" y1="11" y2="17"/>
                        <line x1="14" x2="14" y1="11" y2="17"/>
                    </svg>
                </div>
                <div>
                    <p class="dialog-kicker dialog-kicker--danger">Konfirmasi Penghapusan</p>
                    <h2 class="dialog-title" id="delete-dialog-title">Hapus Data?</h2>
                </div>
            </div>
            <button type="button" class="dialog-close-btn" id="delete-dialog-close" aria-label="Batalkan penghapusan">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18"/><path d="m6 6 12 12"/>
                </svg>
            </button>
        </div>
        <div class="dialog-body">
            <p class="dialog-lead-text" id="delete-dialog-desc">Tindakan ini akan menghapus data secara permanen dari database BengkelCGP.</p>
            <dl class="dialog-dl" id="delete-dialog-meta"></dl>
            <p class="dialog-note" id="delete-dialog-note"></p>
        </div>
        <div class="dialog-footer dialog-footer--actions">
            <button type="button" class="btn-ghost" id="delete-dialog-cancel">Batal</button>
            <button type="button" class="btn-danger" id="delete-dialog-confirm">Ya, Hapus Data</button>
        </div>
    </dialog>

    <script src="<?= h(app_url('assets/js/app.js')) ?>?v=<?= (int) @filemtime(APP_ROOT . '/assets/js/app.js') ?>" defer></script>
    <script type="module" src="<?= h(app_url('assets/js/liquid-glass.js')) ?>?v=<?= (int) @filemtime(APP_ROOT . '/assets/js/liquid-glass.js') ?>"></script>
</body>
</html>
