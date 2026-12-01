(function () {
    'use strict';

    const shell = document.getElementById('app-shell');
    const sidebar = document.getElementById('app-sidebar');
    const scrim = document.getElementById('sidebar-scrim');
    const collapseBtn = document.getElementById('sidebar-toggle');
    const sidebarCloseBtn = document.getElementById('sidebar-close');
    const globalCabangSelect = document.getElementById('global-cabang-select');
    const globalCabangForm = document.getElementById('global-cabang-form');

    const deleteDialog = document.getElementById('confirm-delete-dialog');
    const deleteTitle = document.getElementById('delete-dialog-title');
    const deleteDesc = document.getElementById('delete-dialog-desc');
    const deleteMeta = document.getElementById('delete-dialog-meta');
    const deleteNote = document.getElementById('delete-dialog-note');
    const deleteCancelBtn = document.getElementById('delete-dialog-cancel');
    const deleteCloseBtn = document.getElementById('delete-dialog-close');
    const deleteConfirmBtn = document.getElementById('delete-dialog-confirm');

    let pendingDeleteForm = null;
    let pendingDeleteTrigger = null;
    let navSeq = 0;
    let activeAbort = null;

    function getMobileMenuBtn() {
        return document.getElementById('mobile-menu-trigger');
    }

    function openDrawer() {
        const btn = getMobileMenuBtn();
        if (!sidebar || !scrim || !btn) return;
        sidebar.classList.add('is-open');
        scrim.hidden = false;
        btn.setAttribute('aria-expanded', 'true');
        if (sidebarCloseBtn) {
            sidebarCloseBtn.focus();
        }
    }

    function closeDrawer(restoreFocus) {
        const btn = getMobileMenuBtn();
        if (!sidebar || !scrim) return;
        sidebar.classList.remove('is-open');
        scrim.hidden = true;
        if (btn) {
            btn.setAttribute('aria-expanded', 'false');
            if (restoreFocus) {
                btn.focus();
            }
        }
    }

    function closeDeleteDialog(restoreFocus) {
        if (!deleteDialog || !deleteDialog.open) return;
        deleteDialog.close();
        if (deleteConfirmBtn) {
            deleteConfirmBtn.disabled = false;
            deleteConfirmBtn.textContent = 'Ya, Hapus Data';
        }
        if (restoreFocus && pendingDeleteTrigger && typeof pendingDeleteTrigger.focus === 'function') {
            pendingDeleteTrigger.focus();
        }
        pendingDeleteForm = null;
        pendingDeleteTrigger = null;
    }

    if (globalCabangSelect && globalCabangForm) {
        globalCabangSelect.addEventListener('change', function () {
            document.documentElement.classList.add('is-page-leaving');
            window.setTimeout(function () {
                globalCabangForm.submit();
            }, 85);
        });
    }

    if (shell && collapseBtn) {
        const saved = localStorage.getItem('cgp_sidebar_collapsed');
        if (saved === '1' && window.innerWidth >= 1120) {
            shell.classList.add('is-collapsed');
            collapseBtn.setAttribute('aria-expanded', 'false');
            collapseBtn.setAttribute('aria-label', 'Bentangkan menu samping');
        }

        collapseBtn.addEventListener('click', function () {
            const collapsed = shell.classList.toggle('is-collapsed');
            collapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            collapseBtn.setAttribute('aria-label', collapsed ? 'Bentangkan menu samping' : 'Ciutkan menu samping');
            try {
                localStorage.setItem('cgp_sidebar_collapsed', collapsed ? '1' : '0');
            } catch (_) {
            }
        });
    }

    if (sidebarCloseBtn) {
        sidebarCloseBtn.addEventListener('click', function () {
            closeDrawer(true);
        });
    }

    if (scrim) {
        scrim.addEventListener('click', function () {
            closeDrawer(true);
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && sidebar && sidebar.classList.contains('is-open')) {
            closeDrawer(true);
        }
    });

    document.addEventListener('click', function (event) {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        const menuBtn = target.closest('#mobile-menu-trigger');
        if (menuBtn) {
            const isOpen = sidebar && sidebar.classList.contains('is-open');
            if (isOpen) {
                closeDrawer(true);
            } else {
                openDrawer();
            }
            return;
        }

        const dismissBtn = target.closest('[data-dismiss-flash]');
        if (dismissBtn) {
            const alertEl = dismissBtn.closest('.flash-alert');
            if (alertEl) {
                alertEl.remove();
            }
        }
    });

    if (deleteDialog && deleteTitle && deleteDesc && deleteMeta && deleteNote && deleteConfirmBtn) {
        deleteConfirmBtn.addEventListener('click', function () {
            if (!pendingDeleteForm) return;
            const formToSubmit = pendingDeleteForm;
            deleteConfirmBtn.disabled = true;
            deleteConfirmBtn.textContent = 'Menghapus...';
            formToSubmit.dataset.deleteConfirmed = '1';
            formToSubmit.submit();
        });

        if (deleteCancelBtn) {
            deleteCancelBtn.addEventListener('click', function () {
                closeDeleteDialog(true);
            });
        }
        if (deleteCloseBtn) {
            deleteCloseBtn.addEventListener('click', function () {
                closeDeleteDialog(true);
            });
        }

        deleteDialog.addEventListener('click', function (event) {
            const rect = deleteDialog.getBoundingClientRect();
            const clickedOutside = event.clientX < rect.left
                || event.clientX > rect.right
                || event.clientY < rect.top
                || event.clientY > rect.bottom;
            if (clickedOutside) {
                closeDeleteDialog(true);
            }
        });

        deleteDialog.addEventListener('cancel', function (event) {
            event.preventDefault();
            closeDeleteDialog(true);
        });
    }

    function syncSidebarFromDoc(doc, finalUrl) {
        const nextActive = doc.querySelector('.app-sidebar .nav-item.is-active');
        const nextHref = nextActive ? nextActive.getAttribute('href') : null;
        if (nextHref) {
            document.querySelectorAll('.app-sidebar .nav-item').forEach(function (el) {
                const match = el.getAttribute('href') === nextHref;
                el.classList.toggle('is-active', match);
                if (match) {
                    el.setAttribute('aria-current', 'page');
                } else {
                    el.removeAttribute('aria-current');
                }
            });
        }

        if (globalCabangForm) {
            const returnInput = globalCabangForm.querySelector('input[name="return_to"]');
            if (returnInput) {
                try {
                    const parsed = new URL(finalUrl, window.location.href);
                    returnInput.value = parsed.pathname + parsed.search;
                } catch (_) {
                }
            }
        }
    }

    function initWorkspace() {
        const tabButtons = Array.from(document.querySelectorAll('[data-attention-tab]'));
        if (tabButtons.length > 0) {
            tabButtons.forEach(function (tab) {
                tab.addEventListener('click', function () {
                    const targetId = tab.getAttribute('data-attention-tab');
                    tabButtons.forEach(function (btn) {
                        const active = btn === tab;
                        btn.classList.toggle('is-active', active);
                        btn.setAttribute('aria-selected', active ? 'true' : 'false');
                        const panelId = btn.getAttribute('data-attention-tab');
                        const panel = panelId ? document.getElementById(panelId) : null;
                        if (panel) {
                            panel.hidden = !active;
                        }
                    });
                    const targetPanel = targetId ? document.getElementById(targetId) : null;
                    if (targetPanel) {
                        targetPanel.hidden = false;
                    }
                });
            });
        }

        const soSearchInput = document.getElementById('so-search');
        const soTableBody = document.getElementById('so-table-body');
        const soNoMatch = document.getElementById('so-search-empty');
        const soResultCount = document.getElementById('so-visible-count');

        if (soSearchInput && soTableBody) {
            const rows = Array.from(soTableBody.querySelectorAll('tr[data-search-text]'));

            soSearchInput.addEventListener('input', function () {
                const keyword = soSearchInput.value.trim().toLowerCase();
                let visible = 0;

                rows.forEach(function (row) {
                    const haystack = (row.getAttribute('data-search-text') || '').toLowerCase();
                    const match = keyword === '' || haystack.includes(keyword);
                    row.hidden = !match;
                    if (match) visible += 1;
                });

                if (soNoMatch) {
                    soNoMatch.hidden = visible > 0 || rows.length === 0;
                }
                if (soResultCount) {
                    soResultCount.textContent = String(visible);
                }
            });
        }

        const memberToggle = document.getElementById('daftar_member_card');
        const memberFields = document.getElementById('member-card-fields');
        const limitInput = document.getElementById('limit_kartu');

        if (memberToggle && memberFields) {
            function syncMemberCardFields() {
                const checked = memberToggle.checked;
                memberFields.hidden = !checked;
                if (limitInput) {
                    limitInput.required = checked;
                }
            }
            syncMemberCardFields();
            memberToggle.addEventListener('change', syncMemberCardFields);
        }

        const soCreateForm = document.getElementById('so-create-form');
        const soItemsClientError = document.getElementById('so-items-client-error');
        const addItemBtn = document.getElementById('btn-add-so-item');
        const itemRowsContainer = document.getElementById('so-item-rows');
        const itemRowTemplate = document.getElementById('so-item-row-template');
        const itemEmptyHint = document.getElementById('so-items-empty-hint');
        const paketSelect = document.getElementById('id_paket');

        function syncItemRowHints() {
            if (!itemRowsContainer || !itemEmptyHint) return;
            const count = itemRowsContainer.querySelectorAll('.item-row').length;
            const hasPaket = Boolean(paketSelect && paketSelect.value !== '');
            itemEmptyHint.hidden = count > 0;
            if (count === 0) {
                itemEmptyHint.textContent = hasPaket
                    ? 'Item dari paket servis terpilih akan dimasukkan otomatis. Klik "Tambah Baris Item" jika ada pekerjaan atau suku cadang tambahan.'
                    : 'Wajib pilih Paket Servis Berkala di atas atau klik "Tambah Baris Item" (minimal 1 harus terisi).';
            }
            if (soItemsClientError && (count > 0 || hasPaket)) {
                soItemsClientError.hidden = true;
                soItemsClientError.textContent = '';
            }
        }

        if (soCreateForm && itemRowsContainer) {
            soCreateForm.addEventListener('submit', function (event) {
                const noRangka = document.getElementById('no_rangka')?.value || '';
                const idCabang = document.getElementById('id_cabang')?.value || '';
                const idSa = document.getElementById('id_sa')?.value || '';
                const hasPaket = Boolean(paketSelect && paketSelect.value !== '');
                const rowCount = itemRowsContainer.querySelectorAll('.item-row').length;

                if (noRangka !== '' && idCabang !== '' && idSa !== '' && !hasPaket && rowCount === 0) {
                    event.preventDefault();
                    if (soItemsClientError) {
                        soItemsClientError.textContent = 'Pilih minimal 1 Paket Servis Berkala atau tambahkan minimal 1 Item Servis Tambahan.';
                        soItemsClientError.hidden = false;
                    }
                    if (addItemBtn) {
                        addItemBtn.focus();
                    }
                }
            });
        }

        document.querySelectorAll('.app-workspace form[data-loading-form]').forEach(function (form) {
            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn && !submitBtn.dataset.originalText) {
                submitBtn.dataset.originalText = submitBtn.textContent;
            }
            form.addEventListener('submit', function (event) {
                if (event.defaultPrevented) {
                    return;
                }
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = submitBtn.getAttribute('data-loading-text') || 'Menyimpan...';
                }
            });
        });

        if (addItemBtn && itemRowsContainer && itemRowTemplate) {
            addItemBtn.addEventListener('click', function () {
                const fragment = itemRowTemplate.content.cloneNode(true);
                itemRowsContainer.appendChild(fragment);
                syncItemRowHints();
                const rows = itemRowsContainer.querySelectorAll('.item-row');
                const lastSelect = rows[rows.length - 1]?.querySelector('select');
                if (lastSelect) {
                    lastSelect.focus();
                }
            });

            itemRowsContainer.addEventListener('click', function (event) {
                const removeBtn = event.target.closest('[data-remove-item-row]');
                if (!removeBtn) return;
                const row = removeBtn.closest('.item-row');
                if (row) {
                    row.remove();
                    syncItemRowHints();
                }
            });

            syncItemRowHints();
        }

        const paketPreviewBox = document.getElementById('paket-preview-box');
        const paketPreviewList = document.getElementById('paket-preview-list');
        const paketDataEl = document.getElementById('paket-items-data');

        if (paketSelect && paketPreviewBox && paketPreviewList && paketDataEl) {
            let paketMap = {};
            try {
                paketMap = JSON.parse(paketDataEl.textContent || '{}');
            } catch (_) {
                paketMap = {};
            }

            function formatRupiahJs(val) {
                return 'Rp ' + Math.round(Number(val) || 0).toLocaleString('id-ID');
            }

            function updatePaketPreview() {
                const selected = paketSelect.value;
                const items = selected && paketMap[selected] ? paketMap[selected] : [];
                if (items.length === 0) {
                    paketPreviewBox.hidden = true;
                    paketPreviewList.replaceChildren();
                    return;
                }
                let total = 0;
                const nodes = items.map(function (it) {
                    const sub = Number(it.subtotal) || ((Number(it.qty) || 0) * (Number(it.harga_standar) || 0));
                    total += sub;
                    const li = document.createElement('li');
                    li.textContent = it.kode_item + ' - ' + it.nama_item + ' (qty ' + it.qty + ') - ' + formatRupiahJs(sub);
                    return li;
                });
                const totalLi = document.createElement('li');
                totalLi.style.fontWeight = '700';
                totalLi.style.marginTop = '4px';
                totalLi.textContent = 'Estimasi total paket: ' + formatRupiahJs(total);
                nodes.push(totalLi);
                paketPreviewList.replaceChildren(...nodes);
                paketPreviewBox.hidden = false;
            }

            updatePaketPreview();
            paketSelect.addEventListener('change', function () {
                updatePaketPreview();
                syncItemRowHints();
            });
        }

        const vehicleSelect = document.getElementById('no_rangka');
        const cardOwnerHint = document.getElementById('member-card-owner-hint');
        if (vehicleSelect && cardOwnerHint) {
            function updateOwnerHint() {
                const opt = vehicleSelect.options[vehicleSelect.selectedIndex];
                const ownerName = opt ? opt.getAttribute('data-owner-name') : '';
                const ownerId = opt ? opt.getAttribute('data-owner-id') : '';
                if (ownerId && ownerName) {
                    cardOwnerHint.textContent = 'Pemilik kendaraan terpilih: ' + ownerId + ' (' + ownerName + '). Kartu yang dipilih harus milik pelanggan ini.';
                } else {
                    cardOwnerHint.textContent = 'Opsional. Pemilik Member Card harus sama dengan pemilik kendaraan yang dipilih.';
                }
            }
            updateOwnerHint();
            vehicleSelect.addEventListener('change', updateOwnerHint);
        }

        const cabangSelect = document.getElementById('id_cabang');
        const saSelect = document.getElementById('id_sa');
        const mekanikSelect = document.getElementById('id_mekanik');
        const saCabangHint = document.getElementById('sa-cabang-hint');
        const mekanikCabangHint = document.getElementById('mekanik-cabang-hint');

        if (cabangSelect && saSelect) {
            const saPlaceholder = saSelect.querySelector('option[value=""]') || document.createElement('option');
            const allSaOptions = Array.from(saSelect.querySelectorAll('option[data-cabang-id]'));
            const mekanikPlaceholder = mekanikSelect
                ? (mekanikSelect.querySelector('option[value=""]') || document.createElement('option'))
                : null;
            const allMekanikOptions = mekanikSelect
                ? Array.from(mekanikSelect.querySelectorAll('option[data-cabang-id]'))
                : [];

            function syncCabangStaff() {
                const cabangId = cabangSelect.value;
                const selectedCabangOpt = cabangSelect.options[cabangSelect.selectedIndex];
                const cabangLabel = selectedCabangOpt && cabangId ? selectedCabangOpt.textContent.trim() : '';

                const prevSa = saSelect.value;
                const matchingSa = cabangId
                    ? allSaOptions.filter(function (opt) { return opt.getAttribute('data-cabang-id') === cabangId; })
                    : [];
                saPlaceholder.value = '';
                saPlaceholder.textContent = cabangId ? 'Pilih Service Advisor...' : 'Pilih cabang terlebih dahulu...';
                saSelect.replaceChildren(saPlaceholder, ...matchingSa);

                if (matchingSa.some(function (opt) { return opt.value === prevSa; })) {
                    saSelect.value = prevSa;
                } else if (matchingSa.length === 1) {
                    saSelect.value = matchingSa[0].value;
                } else {
                    saSelect.value = '';
                }

                if (saCabangHint) {
                    saCabangHint.textContent = cabangId
                        ? 'Menampilkan Service Advisor khusus cabang ' + cabangLabel + '.'
                        : 'Otomatis menyesuaikan Service Advisor pada cabang bengkel yang dipilih.';
                }

                if (mekanikSelect && mekanikPlaceholder) {
                    const prevMk = mekanikSelect.value;
                    const matchingMk = cabangId
                        ? allMekanikOptions.filter(function (opt) { return opt.getAttribute('data-cabang-id') === cabangId; })
                        : [];
                    mekanikPlaceholder.value = '';
                    mekanikPlaceholder.textContent = cabangId
                        ? 'Belum ditugaskan (dapat diatur di halaman Edit / Proses)'
                        : 'Pilih cabang terlebih dahulu (opsional)...';
                    mekanikSelect.replaceChildren(mekanikPlaceholder, ...matchingMk);

                    if (matchingMk.some(function (opt) { return opt.value === prevMk; })) {
                        mekanikSelect.value = prevMk;
                    } else {
                        mekanikSelect.value = '';
                    }

                    if (mekanikCabangHint) {
                        mekanikCabangHint.textContent = cabangId
                            ? 'Menampilkan mekanik khusus cabang ' + cabangLabel + '. Jika dipilih, penugasan dicatat dengan jam_mulai = tgl_masuk.'
                            : 'Hanya menampilkan mekanik pada cabang bengkel yang dipilih.';
                    }
                }
            }

            syncCabangStaff();
            cabangSelect.addEventListener('change', syncCabangStaff);
        }

        const odometerInput = document.getElementById('odometer');
        const recommendWrap = document.getElementById('so-recommend-wrap');
        const recommendSubtitle = document.getElementById('so-recommend-subtitle');
        const recommendList = document.getElementById('so-recommend-list');
        const recommendDataEl = document.getElementById('so-recommend-data');
        const applyRecommendBtn = document.getElementById('btn-apply-recommendation');

        if (odometerInput && recommendWrap && recommendList && recommendDataEl) {
            let recData = { pakets: [], sas: [], mekaniks: [] };
            try {
                recData = JSON.parse(recommendDataEl.textContent || '{}');
            } catch (_) {
                recData = { pakets: [], sas: [], mekaniks: [] };
            }
            let currentRec = null;

            function formatRupiahRec(val) {
                return 'Rp ' + Math.round(Number(val) || 0).toLocaleString('id-ID');
            }

            function pickPaketByKm(km) {
                const pakets = Array.isArray(recData.pakets) ? recData.pakets : [];
                if (pakets.length === 0) return null;
                let targetId = 'PK05';
                if (km <= 5000) targetId = 'PK01';
                else if (km <= 15000) targetId = 'PK02';
                else if (km <= 30000) targetId = 'PK03';
                else if (km <= 45000) targetId = 'PK04';
                return pakets.find(function (p) { return p.id_paket === targetId; }) || pakets[0];
            }

            function pickBestSa(cabangId) {
                const list = (Array.isArray(recData.sas) ? recData.sas : []).filter(function (s) {
                    return s.id_cabang === cabangId;
                });
                if (list.length === 0) return null;
                return list.slice().sort(function (a, b) {
                    const aBody = a.sertifikasi.toLowerCase().includes('bodi') ? 1 : 0;
                    const bBody = b.sertifikasi.toLowerCase().includes('bodi') ? 1 : 0;
                    if (aBody !== bBody) return aBody - bBody;
                    if (a.so_aktif !== b.so_aktif) return a.so_aktif - b.so_aktif;
                    return a.id_karyawan.localeCompare(b.id_karyawan);
                })[0];
            }

            function pickBestMekanik(cabangId, paketId) {
                const list = (Array.isArray(recData.mekaniks) ? recData.mekaniks : []).filter(function (m) {
                    return m.id_cabang === cabangId;
                });
                if (list.length === 0) return null;
                function specScore(sp) {
                    const lower = (sp || '').toLowerCase();
                    if (paketId === 'PK03') {
                        if (lower.includes('rem')) return 0;
                        if (lower.includes('mesin')) return 1;
                        return 2;
                    }
                    if (paketId === 'PK04') {
                        if (lower.includes('ac') || lower.includes('kelistrikan')) return 0;
                        if (lower.includes('mesin')) return 1;
                        return 2;
                    }
                    if (lower.includes('mesin')) return 0;
                    if (lower.includes('rem') || lower.includes('transmisi')) return 1;
                    return 2;
                }
                return list.slice().sort(function (a, b) {
                    const sa = specScore(a.spesialisasi);
                    const sb = specScore(b.spesialisasi);
                    if (sa !== sb) return sa - sb;
                    if (a.tugas_aktif !== b.tugas_aktif) return a.tugas_aktif - b.tugas_aktif;
                    if (a.total_tugas !== b.total_tugas) return a.total_tugas - b.total_tugas;
                    return a.id_karyawan.localeCompare(b.id_karyawan);
                })[0];
            }

            function updateRecommendation() {
                const raw = odometerInput.value.trim();
                if (raw === '' || !/^\d+$/.test(raw)) {
                    currentRec = null;
                    recommendWrap.hidden = true;
                    recommendList.replaceChildren();
                    return;
                }
                const km = Number(raw);
                const paket = pickPaketByKm(km);
                if (!paket) {
                    currentRec = null;
                    recommendWrap.hidden = true;
                    return;
                }
                const cabangId = cabangSelect ? cabangSelect.value : '';
                const sa = cabangId ? pickBestSa(cabangId) : null;
                const mekanik = cabangId ? pickBestMekanik(cabangId, paket.id_paket) : null;
                currentRec = { paket: paket, sa: sa, mekanik: mekanik };

                if (recommendSubtitle) {
                    recommendSubtitle.textContent = 'Berdasarkan odometer ' + km.toLocaleString('id-ID') + ' km'
                        + (cabangId ? ' serta cabang dan beban kerja aktif saat ini.' : ' (pilih cabang untuk rekomendasi Service Advisor & Mekanik).');
                }

                const items = [];
                const liPaket = document.createElement('li');
                liPaket.textContent = 'Paket Servis: ' + paket.id_paket + ' - ' + paket.nama_paket + ' (' + formatRupiahRec(paket.total) + ')';
                items.push(liPaket);

                const liSa = document.createElement('li');
                liSa.textContent = sa
                    ? 'Service Advisor: ' + sa.id_karyawan + ' - ' + sa.nama + ' (' + sa.sertifikasi + ', ' + sa.so_aktif + ' antrean aktif)'
                    : 'Service Advisor: pilih cabang terlebih dahulu.';
                items.push(liSa);

                const liMk = document.createElement('li');
                liMk.textContent = mekanik
                    ? 'Mekanik: ' + mekanik.id_karyawan + ' - ' + mekanik.nama + ' (' + mekanik.spesialisasi + ', ' + mekanik.tugas_aktif + ' tugas aktif)'
                    : 'Mekanik: pilih cabang terlebih dahulu.';
                items.push(liMk);

                recommendList.replaceChildren(...items);
                recommendWrap.hidden = false;
            }

            if (applyRecommendBtn) {
                applyRecommendBtn.addEventListener('click', function () {
                    if (!currentRec) return;
                    if (paketSelect && currentRec.paket) {
                        paketSelect.value = currentRec.paket.id_paket;
                        paketSelect.dispatchEvent(new Event('change'));
                    }
                    if (saSelect && currentRec.sa) {
                        saSelect.value = currentRec.sa.id_karyawan;
                    }
                    if (mekanikSelect && currentRec.mekanik) {
                        mekanikSelect.value = currentRec.mekanik.id_karyawan;
                    }
                    applyRecommendBtn.textContent = 'Rekomendasi Diterapkan';
                    setTimeout(function () {
                        applyRecommendBtn.textContent = 'Terapkan Rekomendasi';
                    }, 1500);
                });
            }

            odometerInput.addEventListener('input', updateRecommendation);
            odometerInput.addEventListener('change', updateRecommendation);
            if (cabangSelect) {
                cabangSelect.addEventListener('change', updateRecommendation);
            }
            updateRecommendation();
        }

        const payInvoiceSelect = document.getElementById('pay_id_invoice');
        const payMetodeSelect = document.getElementById('pay_metode');
        const payAmountHint = document.getElementById('pay-sisa-hint');
        const payAmountInput = document.getElementById('pay_jumlah');

        if (payInvoiceSelect && payAmountHint) {
            function updatePayHint() {
                const opt = payInvoiceSelect.options[payInvoiceSelect.selectedIndex];
                const sisa = opt ? opt.getAttribute('data-sisa-label') : '';
                const sisaRaw = opt ? opt.getAttribute('data-sisa-raw') : '';
                const kartuId = opt ? opt.getAttribute('data-kartu-id') : '';
                const kartuSisaLabel = opt ? opt.getAttribute('data-kartu-sisa-label') : '';
                const kartuSisaRaw = opt ? opt.getAttribute('data-kartu-sisa-raw') : '';
                const metode = payMetodeSelect ? payMetodeSelect.value : '';

                if (!sisa) {
                    payAmountHint.textContent = 'Nominal harus lebih dari 0 dan tidak melebihi sisa tagihan.';
                    return;
                }

                if (metode === 'Member Card') {
                    if (!kartuId) {
                        payAmountHint.textContent = 'Invoice ini tidak terhubung dengan Member Card. Pilih metode pembayaran lain.';
                    } else if ((Number(kartuSisaRaw) || 0) <= 0) {
                        payAmountHint.textContent = 'Saldo Member Card ' + kartuId + ' sudah habis (Rp 0). Gunakan metode pembayaran lain.';
                    } else if ((Number(kartuSisaRaw) || 0) < (Number(sisaRaw) || 0)) {
                        payAmountHint.textContent = 'Sisa tagihan: ' + sisa + ' | Saldo ' + kartuId + ': ' + kartuSisaLabel
                            + '. Bayar maksimal ' + kartuSisaLabel + ' pakai Member Card, lalu lunasi sisanya dengan Tunai/Transfer/QRIS.';
                        if (payAmountInput && payAmountInput.value === '') {
                            payAmountInput.placeholder = kartuSisaRaw;
                        }
                    } else {
                        payAmountHint.textContent = 'Sisa tagihan: ' + sisa + ' | Saldo ' + kartuId + ': ' + kartuSisaLabel
                            + '. Saldo Member Card mencukupi dan akan otomatis terpotong saat disimpan.';
                        if (payAmountInput && payAmountInput.value === '') {
                            payAmountInput.placeholder = sisaRaw;
                        }
                    }
                    return;
                }

                payAmountHint.textContent = 'Sisa tagihan saat ini: ' + sisa + '. Nominal bayar tidak boleh melebihi sisa tagihan.';
                if (payAmountInput && sisaRaw && payAmountInput.value === '') {
                    payAmountInput.placeholder = sisaRaw;
                }
            }
            updatePayHint();
            payInvoiceSelect.addEventListener('change', updatePayHint);
            if (payMetodeSelect) {
                payMetodeSelect.addEventListener('change', updatePayHint);
            }
        }

        if (deleteDialog && deleteTitle && deleteDesc && deleteMeta && deleteNote && deleteConfirmBtn) {
            document.querySelectorAll('.app-workspace form[data-confirm-delete="true"]').forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    if (form.dataset.deleteConfirmed === '1') {
                        return;
                    }
                    event.preventDefault();

                    pendingDeleteForm = form;
                    pendingDeleteTrigger = document.activeElement && form.contains(document.activeElement)
                        ? document.activeElement
                        : form.querySelector('button[type="submit"]');

                    const entity = form.getAttribute('data-delete-entity') || 'Data';
                    const code = form.getAttribute('data-delete-code') || '-';
                    const label = form.getAttribute('data-delete-label') || '-';
                    const note = form.getAttribute('data-delete-note') || '';

                    deleteTitle.textContent = 'Hapus ' + entity + ' ' + code + '?';
                    deleteDesc.textContent = 'Pastikan Anda benar-benar ingin menghapus data ' + entity.toLowerCase() + ' berikut dari database BengkelCGP:';

                    const pairs = [
                        ['Kode / ID', code],
                        ['Detail', label],
                    ];
                    const metaNodes = [];
                    pairs.forEach(function (pair) {
                        const dt = document.createElement('dt');
                        dt.textContent = pair[0];
                        const dd = document.createElement('dd');
                        dd.textContent = pair[1];
                        metaNodes.push(dt, dd);
                    });
                    deleteMeta.replaceChildren(...metaNodes);
                    deleteNote.textContent = note;

                    deleteConfirmBtn.disabled = false;
                    deleteConfirmBtn.textContent = 'Ya, Hapus Data';

                    deleteDialog.showModal();
                    if (deleteCancelBtn) {
                        deleteCancelBtn.focus();
                    }
                });
            });
        }
    }

    async function softNavigate(destHref, pushHistory, clickedNavLink) {
        const workspace = document.querySelector('.app-workspace');
        if (!workspace || typeof window.fetch !== 'function' || typeof window.DOMParser !== 'function') {
            window.location.assign(destHref);
            return;
        }

        const seq = ++navSeq;
        if (activeAbort) {
            activeAbort.abort();
        }
        activeAbort = new AbortController();

        if (clickedNavLink) {
            document.querySelectorAll('.app-sidebar .nav-item.is-active').forEach(function (el) {
                el.classList.remove('is-active');
                el.removeAttribute('aria-current');
            });
            clickedNavLink.classList.add('is-active');
            clickedNavLink.setAttribute('aria-current', 'page');
        }
        if (sidebar && sidebar.classList.contains('is-open')) {
            closeDrawer(false);
        }

        document.documentElement.classList.add('is-page-leaving', 'is-workspace-swapping');

        const fadeDelay = new Promise(function (resolve) {
            window.setTimeout(resolve, 90);
        });

        try {
            const fetchPromise = window.fetch(destHref, {
                credentials: 'same-origin',
                signal: activeAbort.signal,
                headers: { 'X-Requested-With': 'soft-nav' },
            });

            const [response] = await Promise.all([fetchPromise, fadeDelay]);
            if (seq !== navSeq) return;

            if (!response.ok) {
                window.location.assign(destHref);
                return;
            }

            const html = await response.text();
            if (seq !== navSeq) return;

            const doc = new DOMParser().parseFromString(html, 'text/html');
            const nextWorkspace = doc.querySelector('.app-workspace');
            if (!nextWorkspace) {
                window.location.assign(response.url || destHref);
                return;
            }

            const finalUrl = response.url || destHref;
            document.title = doc.title || document.title;
            syncSidebarFromDoc(doc, finalUrl);

            workspace.innerHTML = nextWorkspace.innerHTML;

            if (pushHistory) {
                window.history.pushState({ softNav: true }, '', finalUrl);
            }

            const targetHash = (new URL(finalUrl, window.location.href)).hash;
            if (targetHash && targetHash.length > 1) {
                const anchorEl = document.getElementById(targetHash.slice(1));
                if (anchorEl) {
                    anchorEl.scrollIntoView({ behavior: 'auto' });
                } else {
                    window.scrollTo(0, 0);
                }
            } else {
                window.scrollTo(0, 0);
            }

            document.documentElement.classList.remove('is-page-leaving');
            initWorkspace();

            if (typeof window.__refreshLiquidGlassWorkspace === 'function') {
                window.__refreshLiquidGlassWorkspace();
            } else {
                document.documentElement.classList.remove('is-workspace-swapping');
            }
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            window.location.assign(destHref);
        }
    }

    document.addEventListener('click', function (event) {
        if (
            event.defaultPrevented
            || event.button !== 0
            || event.metaKey
            || event.ctrlKey
            || event.shiftKey
            || event.altKey
        ) {
            return;
        }
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        const link = target.closest(
            '.nav-item, .brand-link, .topbar-actions a[href], .filter-pill[href], .app-workspace a.btn-primary[href], .app-workspace a.btn-ghost[href], .app-workspace a.btn-outline-sm[href]'
        );
        if (!link) return;

        const targetAttr = link.getAttribute('target');
        if ((targetAttr && targetAttr !== '_self') || link.hasAttribute('download')) {
            return;
        }
        const href = link.getAttribute('href');
        if (!href || href.startsWith('#') || href.startsWith('javascript:')) {
            return;
        }

        let destUrl;
        try {
            destUrl = new URL(href, window.location.href);
        } catch (_) {
            return;
        }
        if (destUrl.origin !== window.location.origin) {
            return;
        }
        if (/\/invoice\/print\.php$/i.test(destUrl.pathname)) {
            return;
        }
        if (
            destUrl.pathname === window.location.pathname
            && destUrl.search === window.location.search
            && destUrl.hash === window.location.hash
        ) {
            event.preventDefault();
            return;
        }

        event.preventDefault();
        softNavigate(destUrl.href, true, link.classList.contains('nav-item') ? link : null);
    });

    window.addEventListener('popstate', function () {
        softNavigate(window.location.href, false, null);
    });

    window.addEventListener('pageshow', function (event) {
        document.documentElement.classList.remove('is-page-leaving', 'is-workspace-swapping');
        if (!event.persisted) return;
        document.querySelectorAll('form[data-loading-form] button[type="submit"]').forEach(function (btn) {
            btn.disabled = false;
            if (btn.dataset.originalText) {
                btn.textContent = btn.dataset.originalText;
            }
        });
        document.querySelectorAll('form[data-confirm-delete="true"]').forEach(function (form) {
            delete form.dataset.deleteConfirmed;
        });
    });

    initWorkspace();
})();
