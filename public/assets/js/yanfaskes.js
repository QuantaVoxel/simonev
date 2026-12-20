(function () {
    'use strict';

    function renderFallback(canvas, message) {
        const container = canvas ? canvas.parentElement : null;
        if (!container) {
            return;
        }
        container.textContent = '';

        const box = document.createElement('div');
        box.className = 'smv-chart-fallback';

        const icon = document.createElement('i');
        icon.className = 'fa-solid fa-chart-column';
        icon.setAttribute('aria-hidden', 'true');

        const text = document.createElement('div');
        text.textContent = message;

        box.append(icon, text);
        container.appendChild(box);
    }

    function initDashboardCharts() {
        const dataEl = document.getElementById('yanfaskesChartsData');
        if (!dataEl) {
            return;
        }

        let payload = null;
        try {
            payload = JSON.parse(dataEl.textContent || '{}');
        } catch (_err) {
            return;
        }

        const canvases = document.querySelectorAll('canvas[data-smv-chart]');
        if (canvases.length === 0) {
            return;
        }

        if (!payload || !payload.hasData) {
            canvases.forEach(function (canvas) {
                renderFallback(canvas, 'Belum ada data pada filter saat ini untuk ditampilkan sebagai grafik.');
            });
            return;
        }

        if (typeof window.Chart === 'undefined') {
            canvases.forEach(function (canvas) {
                renderFallback(canvas, 'Grafik tidak dapat dimuat karena pustaka Chart.js lokal tidak tersedia. Angka lengkap tetap tersedia di tabel Rekapitulasi.');
            });
            return;
        }

        const defs = Array.isArray(payload.statusDefs) ? payload.statusDefs : [];

        // 1. Donut Chart Komposisi Status
        if (payload.donut && payload.donut.id) {
            const donutCanvas = document.getElementById(payload.donut.id);
            if (donutCanvas) {
                const values = Array.isArray(payload.donut.data) ? payload.donut.data : [];
                const total = values.reduce(function (acc, val) {
                    return acc + Number(val || 0);
                }, 0);

                if (total <= 0) {
                    renderFallback(donutCanvas, 'Belum ada data status kelengkapan untuk grafik komposisi.');
                } else {
                    new window.Chart(donutCanvas, {
                        type: 'doughnut',
                        data: {
                            labels: Array.isArray(payload.donut.labels) ? payload.donut.labels : [],
                            datasets: [{
                                data: values,
                                backgroundColor: Array.isArray(payload.donut.colors) ? payload.donut.colors : [],
                                borderWidth: 1,
                                borderColor: '#FFFFFF',
                            }],
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    position: 'bottom',
                                    labels: {
                                        boxWidth: 12,
                                        padding: 12,
                                    },
                                },
                            },
                        },
                    });
                }
            }
        }

        // 2. Stacked Bar Charts (Kab/Kota, Tipe Faskes, atau Jenis Penunjang)
        const stackedConfigs = [payload.kab, payload.tipe, payload.jenis].filter(Boolean);
        stackedConfigs.forEach(function (cfg) {
            const canvas = cfg.id ? document.getElementById(cfg.id) : null;
            if (!canvas) {
                return;
            }

            const labels = Array.isArray(cfg.labels) ? cfg.labels : [];
            if (labels.length === 0) {
                renderFallback(canvas, 'Belum ada kategori data yang dapat ditampilkan.');
                return;
            }

            const series = cfg.series && typeof cfg.series === 'object' ? cfg.series : {};
            const datasets = defs.map(function (def) {
                return {
                    label: def.label,
                    data: Array.isArray(series[def.key]) ? series[def.key] : [],
                    backgroundColor: def.hex,
                };
            });

            new window.Chart(canvas, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: datasets,
                },
                options: {
                    indexAxis: cfg.horizontal ? 'y' : 'x',
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        x: {
                            stacked: true,
                            ticks: { precision: 0 },
                        },
                        y: {
                            stacked: true,
                            ticks: { precision: 0 },
                        },
                    },
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                boxWidth: 12,
                                padding: 10,
                            },
                        },
                    },
                },
            });
        });
    }

    function initChecklistSelects() {
        document.querySelectorAll('.smv-cl-select').forEach(function (selectEl) {
            const card = selectEl.closest('.smv-fktp-item-card') || selectEl.parentElement;
            const lainInput = selectEl.classList.contains('smv-cl-pil') && card
                ? card.querySelector('.smv-cl-lain')
                : null;

            function syncState() {
                const v = selectEl.value;
                selectEl.classList.toggle('is-ok', v === 'ADA' || v === '1');
                selectEl.classList.toggle('is-no', v === 'TIDAK' || v === '0');
                if (lainInput) {
                    const showLain = v === '__lain';
                    lainInput.classList.toggle('d-none', !showLain);
                }
            }

            syncState();
            selectEl.addEventListener('change', function () {
                syncState();
                if (lainInput && selectEl.value === '__lain') {
                    lainInput.focus();
                }
            });
        });
    }

    function formatSize(bytes) {
        const b = Number(bytes) || 0;
        if (b >= 1048576) {
            return (b / 1048576).toFixed(1).replace('.', ',') + ' MB';
        }
        if (b >= 1024) {
            return Math.max(1, Math.round(b / 1024)) + ' KB';
        }
        return b + ' B';
    }

    function initBerkasUploader() {
        const cfgEl = document.getElementById('smvBerkasConfig');
        const picker = document.getElementById('smvBerkasPicker');
        if (!cfgEl || !picker) {
            return;
        }

        let cfg = null;
        try {
            cfg = JSON.parse(cfgEl.textContent || '{}');
        } catch (_err) {
            return;
        }

        const inlineExts = Array.isArray(cfg.inlineExtensions)
            ? cfg.inlineExtensions.map(function (e) { return String(e).toLowerCase(); })
            : ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
        const maxBytes = Number(cfg.maxBytes) || (15 * 1024 * 1024);

        let activeBox = null;
        let activeBtn = null;

        function setBoxError(box, msg) {
            if (!box) {
                return;
            }
            const errEl = box.querySelector('[data-smv-berkas-error]');
            if (!errEl) {
                return;
            }
            if (!msg) {
                errEl.textContent = '';
                errEl.classList.add('d-none');
            } else {
                errEl.textContent = msg;
                errEl.classList.remove('d-none');
            }
        }

        function syncEmptyHint(box) {
            if (!box) {
                return;
            }
            const list = box.querySelector('.smv-berkas-list');
            const hint = box.querySelector('[data-smv-berkas-empty]');
            if (!list || !hint) {
                return;
            }
            hint.classList.toggle('d-none', list.children.length > 0);
        }

        function createFileChip(file) {
            const fid = Number(file.id || 0);
            const namaAsli = String(file.nama_asli || 'berkas');
            const uk = formatSize(file.ukuran || 0);
            const dotPos = namaAsli.lastIndexOf('.');
            const ext = dotPos >= 0 ? namaAsli.slice(dotPos + 1).toLowerCase() : '';
            const canInline = inlineExts.includes(ext);
            const showUrl = String(cfg.showUrlBase || '/yanfaskes/berkas/') + encodeURIComponent(String(fid));
            const dlUrl = showUrl + '?dl=1';

            const chip = document.createElement('div');
            chip.className = 'smv-file-chip smv-berkas-chip';
            chip.setAttribute('data-file-id', String(fid));

            const icon = document.createElement('i');
            icon.className = 'fa-solid ' + (canInline ? 'fa-file-lines' : 'fa-file-arrow-down');
            icon.setAttribute('aria-hidden', 'true');

            const nameSpan = document.createElement('span');
            nameSpan.className = 'smv-berkas-name';
            nameSpan.title = namaAsli + ' (' + uk + ')';
            nameSpan.textContent = namaAsli;

            const sizeSpan = document.createElement('span');
            sizeSpan.className = 'smv-berkas-size smv-num';
            sizeSpan.textContent = '(' + uk + ')';

            const actions = document.createElement('span');
            actions.className = 'smv-berkas-actions';

            if (canInline) {
                const lihatLink = document.createElement('a');
                lihatLink.href = showUrl;
                lihatLink.target = '_blank';
                lihatLink.rel = 'noopener';
                lihatLink.className = 'smv-berkas-act';
                lihatLink.title = 'Pratinjau ' + namaAsli;
                lihatLink.textContent = 'Lihat';
                actions.appendChild(lihatLink);
            }

            const dlLink = document.createElement('a');
            dlLink.href = dlUrl;
            dlLink.className = 'smv-berkas-act';
            dlLink.title = 'Unduh ' + namaAsli;
            dlLink.textContent = 'Unduh';
            actions.appendChild(dlLink);

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'smv-berkas-del';
            delBtn.setAttribute('data-smv-berkas-del', '1');
            delBtn.setAttribute('data-file-id', String(fid));
            delBtn.setAttribute('data-file-name', namaAsli);
            delBtn.setAttribute('aria-label', 'Hapus ' + namaAsli);
            delBtn.title = 'Hapus berkas';
            delBtn.textContent = '×';
            actions.appendChild(delBtn);

            chip.append(icon, nameSpan, sizeSpan, actions);
            return chip;
        }

        document.addEventListener('click', function (ev) {
            const uploadBtn = ev.target.closest('[data-smv-berkas-upload]');
            if (uploadBtn) {
                activeBox = uploadBtn.closest('[data-smv-berkas-box]');
                activeBtn = uploadBtn;
                setBoxError(activeBox, '');
                picker.value = '';
                picker.click();
                return;
            }

            const delBtn = ev.target.closest('[data-smv-berkas-del]');
            if (delBtn) {
                const box = delBtn.closest('[data-smv-berkas-box]');
                const chip = delBtn.closest('.smv-berkas-chip');
                const fid = delBtn.getAttribute('data-file-id') || '';
                const fileName = delBtn.getAttribute('data-file-name') || 'berkas ini';
                const deleteUrl = String(cfg.deleteUrlBase || '/yanfaskes/berkas/') + encodeURIComponent(fid);

                if (window.SMV && typeof window.SMV.confirm === 'function') {
                    window.SMV.confirm({
                        title: 'Hapus berkas lampiran?',
                        message: 'Anda akan menghapus berkas "' + fileName + '". Tindakan ini tidak dapat dibatalkan.',
                        confirmLabel: 'Ya, Hapus',
                        variant: 'danger',
                        onConfirm: async function (modal, okBtn) {
                            window.SMV.setLoading(okBtn, true, 'Menghapus...');
                            setBoxError(box, '');
                            try {
                                await window.SMV.fetchJson(deleteUrl, {}, 'DELETE');
                                if (chip) {
                                    chip.remove();
                                }
                                syncEmptyHint(box);
                                modal.hide();
                                window.SMV.toast('success', 'Berkas "' + fileName + '" berhasil dihapus.');
                            } catch (err) {
                                modal.hide();
                                const msg = err && err.message ? err.message : 'Gagal menghapus berkas.';
                                setBoxError(box, msg);
                                window.SMV.toast('danger', msg);
                            }
                        },
                    });
                }
            }
        });

        picker.addEventListener('change', async function () {
            const file = picker.files && picker.files[0];
            if (!file || !activeBox || !activeBtn) {
                return;
            }

            const box = activeBox;
            const btn = activeBtn;
            activeBox = null;
            activeBtn = null;

            if (file.size > maxBytes) {
                const msg = 'Ukuran berkas melebihi batas maksimal 15 MB.';
                setBoxError(box, msg);
                if (window.SMV) {
                    window.SMV.toast('danger', msg);
                }
                return;
            }

            const itemId = box.getAttribute('data-item-id') || '';
            const fd = new FormData();
            fd.append('faskes_id', String(cfg.faskesId || 0));
            fd.append('jenis', String(cfg.jenis || 'FKTP'));
            fd.append('item_id', itemId);
            fd.append('berkas', file);

            setBoxError(box, '');
            if (window.SMV) {
                window.SMV.setLoading(btn, true, 'Mengunggah...');
            }

            try {
                const data = window.SMV
                    ? await window.SMV.fetchJson(String(cfg.uploadUrl || '/yanfaskes/berkas/upload'), fd, 'POST')
                    : null;

                if (!data || !data.ok || !data.file) {
                    throw new Error((data && (data.error || data.message)) || 'Gagal mengunggah berkas.');
                }

                const list = box.querySelector('.smv-berkas-list');
                if (list) {
                    list.appendChild(createFileChip(data.file));
                }
                syncEmptyHint(box);
                if (window.SMV) {
                    window.SMV.toast('success', 'Berkas "' + String(data.file.nama_asli || file.name) + '" berhasil diunggah.');
                }
            } catch (err) {
                const msg = err && err.message ? err.message : 'Gagal mengunggah berkas.';
                setBoxError(box, msg);
                if (window.SMV) {
                    window.SMV.toast('danger', msg);
                }
            } finally {
                if (window.SMV) {
                    window.SMV.setLoading(btn, false);
                }
            }
        });
    }

    function initPenunjangDetail() {
        document.querySelectorAll('[data-pj-status-select="1"]').forEach(function (selectEl) {
            function syncPjState() {
                const v = selectEl.value;
                selectEl.classList.toggle('is-ada', v === 'ADA');
                selectEl.classList.toggle('is-tidak-ada', v === 'TIDAK_ADA');
            }

            syncPjState();
            selectEl.addEventListener('change', syncPjState);
        });

        const uploadModalEl = document.getElementById('modalUploadBerkasPenunjang');
        const uploadKeyInput = document.getElementById('uploadPenunjangItemKey');
        const uploadLabelEl = document.getElementById('uploadPenunjangItemLabel');
        const uploadForm = document.getElementById('formUploadBerkasPenunjang');
        const uploadFileInput = document.getElementById('uploadPenunjangFile');

        document.addEventListener('click', function (ev) {
            const uploadBtn = ev.target.closest('[data-pj-upload-btn="1"]');
            if (uploadBtn && uploadModalEl && uploadKeyInput) {
                const itemKey = uploadBtn.getAttribute('data-item-key') || '';
                const itemLabel = uploadBtn.getAttribute('data-item-label') || itemKey;
                uploadKeyInput.value = itemKey;
                if (uploadLabelEl) {
                    uploadLabelEl.textContent = itemLabel;
                }
                if (uploadFileInput) {
                    uploadFileInput.value = '';
                }
                if (window.bootstrap && typeof window.bootstrap.Modal === 'function') {
                    window.bootstrap.Modal.getOrCreateInstance(uploadModalEl).show();
                }
                return;
            }

            const delBtn = ev.target.closest('[data-pj-delete-berkas="1"]');
            if (delBtn) {
                const berkasId = delBtn.getAttribute('data-berkas-id') || '';
                const berkasName = delBtn.getAttribute('data-berkas-name') || 'berkas ini';
                const delForm = document.getElementById('formHapusBerkasPenunjang');
                const delIdInput = document.getElementById('hapusPenunjangBerkasId');

                if (!delForm || !delIdInput || !berkasId) {
                    return;
                }

                if (window.SMV && typeof window.SMV.confirm === 'function') {
                    window.SMV.confirm({
                        title: 'Hapus berkas lampiran?',
                        message: 'Anda akan menghapus lampiran "' + berkasName + '". Tindakan ini tidak dapat dibatalkan.',
                        confirmLabel: 'Ya, Hapus',
                        variant: 'danger',
                        onConfirm: function (_modal, okBtn) {
                            window.SMV.setLoading(okBtn, true, 'Menghapus...');
                            delIdInput.value = berkasId;
                            delForm.submit();
                        },
                    });
                }
            }
        });

        if (uploadForm && uploadFileInput) {
            uploadForm.addEventListener('submit', function (ev) {
                const file = uploadFileInput.files && uploadFileInput.files[0];
                const maxBytes = Number(uploadForm.getAttribute('data-max-bytes')) || (15 * 1024 * 1024);

                if (!file) {
                    ev.preventDefault();
                    if (window.SMV) {
                        window.SMV.toast('danger', 'Pilih berkas terlebih dahulu.');
                    }
                    return;
                }

                if (file.size > maxBytes) {
                    ev.preventDefault();
                    if (window.SMV) {
                        window.SMV.toast('danger', 'Ukuran berkas melebihi batas maksimal 15 MB.');
                    }
                    return;
                }

                const submitBtn = uploadForm.querySelector('button[type="submit"]');
                if (submitBtn && window.SMV) {
                    window.SMV.setLoading(submitBtn, true, 'Mengunggah...');
                }
            });
        }
    }

    function initMasterItemManager() {
        const configEl = document.getElementById('smvMasterItemConfig');
        if (!configEl) {
            return;
        }

        let config = {};
        try {
            config = JSON.parse(configEl.textContent || '{}');
        } catch (_err) {
            return;
        }

        const toggleUrlBase = String(config.toggleUrlBase || '/yanfaskes/master-item/');
        const labelUrlBase = String(config.labelUrlBase || '/yanfaskes/master-item/');

        function updateSummaryCards(data) {
            if (!data) {
                return;
            }
            const summary = data.summary || {};
            const elWajib = document.getElementById('smvMasterTotalWajib');
            const elOpsional = document.getElementById('smvMasterTotalOpsional');
            const elRequired = document.getElementById('smvMasterRequiredCount');

            if (elWajib && typeof summary.wajib !== 'undefined') {
                elWajib.textContent = String(summary.wajib);
            }
            if (elOpsional && typeof summary.opsional !== 'undefined') {
                elOpsional.textContent = String(summary.opsional);
            }
            if (elRequired && typeof data.required_count !== 'undefined') {
                elRequired.textContent = String(data.required_count);
            }
        }

        // 1. Toggle Wajib (1/0) dengan konfirmasi dampak perhitungan kelengkapan
        document.addEventListener('change', function (ev) {
            const toggle = ev.target && ev.target.closest ? ev.target.closest('[data-master-toggle-wajib]') : null;
            if (!toggle) {
                return;
            }

            const itemId = toggle.getAttribute('data-item-id') || '';
            const kolomNo = toggle.getAttribute('data-kolom-no') || '';
            const itemName = toggle.getAttribute('data-item-name') || '';
            const eligible = toggle.getAttribute('data-eligible') === '1';
            const targetWajib = Boolean(toggle.checked);

            // Kembalikan visual switch sementara menunggu konfirmasi user
            toggle.checked = !targetWajib;

            if (!window.SMV) {
                return;
            }

            let message = targetWajib
                ? 'Mengaktifkan status WAJIB pada butir #' + kolomNo + ' ("' + itemName + '") akan memasukkannya ke dalam perhitungan skor kelengkapan FKTP di Dashboard, Rekapitulasi, dan Daftar FKTP.'
                : 'Menonaktifkan status wajib (menjadi OPSIONAL) pada butir #' + kolomNo + ' ("' + itemName + '") akan mengecualikannya dari perhitungan skor kelengkapan FKTP di Dashboard, Rekapitulasi, dan Daftar FKTP.';

            if (!eligible) {
                message += ' Catatan: butir ini termasuk kelompok USG / kolom ringkasan non-syarat sehingga tidak dihitung pada skor kelengkapan otomatis.';
            }

            window.SMV.confirm({
                title: targetWajib ? 'Aktifkan Status Wajib?' : 'Ubah ke Status Opsional?',
                message: message,
                confirmLabel: targetWajib ? 'Ya, Jadikan Wajib' : 'Ya, Jadikan Opsional',
                variant: 'warning',
                onConfirm: function (modal, okBtn) {
                    window.SMV.setLoading(okBtn, true, 'Menyimpan...');
                    window.SMV.fetchJson(
                        toggleUrlBase + encodeURIComponent(itemId) + '/toggle-wajib',
                        { wajib: targetWajib ? 1 : 0 },
                        'POST'
                    ).then(function (res) {
                        window.SMV.setLoading(okBtn, false);
                        if (!res.ok || !res.data || res.data.ok !== true) {
                            const errMsg = (res.data && res.data.error) ? res.data.error : 'Gagal memperbarui status wajib.';
                            window.SMV.toast('danger', errMsg);
                            return;
                        }

                        toggle.checked = targetWajib;
                        const row = toggle.closest('tr');
                        const badge = row ? row.querySelector('[data-master-wajib-badge]') : null;
                        if (badge) {
                            badge.className = 'smv-badge ' + (targetWajib ? 'smv-badge-success' : 'smv-badge-neutral');
                            badge.textContent = targetWajib ? 'Wajib (1)' : 'Opsional (0)';
                        }

                        updateSummaryCards(res.data);
                        modal.hide();
                        window.SMV.toast('success', res.data.message || 'Status wajib berhasil diperbarui.');
                    }).catch(function () {
                        window.SMV.setLoading(okBtn, false);
                        window.SMV.toast('danger', 'Terjadi kesalahan jaringan saat menyimpan perubahan.');
                    });
                },
            });
        });

        // 2. Modal Ubah Label Tampilan (nama) tanpa mengubah kolom_no & header_asli
        const labelModalEl = document.getElementById('smvMasterLabelModal');
        const labelForm = document.getElementById('smvMasterLabelForm');
        const labelItemIdInput = document.getElementById('smvMasterLabelItemId');
        const labelKolomEl = document.getElementById('smvMasterLabelKolom');
        const labelHeaderWrap = document.getElementById('smvMasterLabelHeaderWrap');
        const labelHeaderEl = document.getElementById('smvMasterLabelHeader');
        const labelInput = document.getElementById('smvMasterLabelInput');
        const labelSubmit = document.getElementById('smvMasterLabelSubmit');

        let activeEditBtn = null;

        document.addEventListener('click', function (ev) {
            const btn = ev.target && ev.target.closest ? ev.target.closest('[data-master-edit-label]') : null;
            if (!btn || !labelModalEl || typeof window.bootstrap === 'undefined') {
                return;
            }

            activeEditBtn = btn;
            const itemId = btn.getAttribute('data-item-id') || '';
            const kolomNo = btn.getAttribute('data-kolom-no') || '';
            const nama = btn.getAttribute('data-item-nama') || '';
            const headerAsli = btn.getAttribute('data-header-asli') || '';

            if (labelItemIdInput) {
                labelItemIdInput.value = itemId;
            }
            if (labelKolomEl) {
                labelKolomEl.textContent = '#' + kolomNo;
            }
            if (labelHeaderWrap && labelHeaderEl) {
                if (headerAsli !== '') {
                    labelHeaderWrap.classList.remove('d-none');
                    labelHeaderEl.textContent = headerAsli;
                } else {
                    labelHeaderWrap.classList.add('d-none');
                }
            }
            if (labelInput) {
                labelInput.value = nama;
            }
            if (labelForm) {
                labelForm.setAttribute('action', labelUrlBase + encodeURIComponent(itemId) + '/label');
            }

            const modal = window.bootstrap.Modal.getOrCreateInstance(labelModalEl);
            modal.show();
            window.setTimeout(function () {
                if (labelInput) {
                    labelInput.focus();
                    labelInput.select();
                }
            }, 150);
        });

        if (labelForm) {
            labelForm.addEventListener('submit', function (ev) {
                if (!window.SMV) {
                    return;
                }
                ev.preventDefault();

                const itemId = labelItemIdInput ? labelItemIdInput.value : '';
                const nama = labelInput ? labelInput.value.trim() : '';
                if (!nama) {
                    window.SMV.toast('danger', 'Label tampilan butir tidak boleh kosong.');
                    return;
                }

                window.SMV.setLoading(labelSubmit, true, 'Menyimpan...');
                window.SMV.fetchJson(
                    labelUrlBase + encodeURIComponent(itemId) + '/label',
                    { nama: nama },
                    'POST'
                ).then(function (res) {
                    window.SMV.setLoading(labelSubmit, false);
                    if (!res.ok || !res.data || res.data.ok !== true) {
                        const errMsg = (res.data && res.data.error) ? res.data.error : 'Gagal memperbarui label tampilan.';
                        window.SMV.toast('danger', errMsg);
                        return;
                    }

                    const updated = res.data.item || {};
                    const row = document.querySelector('tr[data-master-row="' + CSS.escape(String(itemId)) + '"]');
                    if (row) {
                        const textEl = row.querySelector('[data-master-label-text]');
                        if (textEl) {
                            textEl.textContent = String(updated.nama_bersih || updated.nama || nama);
                        }
                        const toggleEl = row.querySelector('[data-master-toggle-wajib]');
                        if (toggleEl) {
                            toggleEl.setAttribute('data-item-name', String(updated.nama_bersih || updated.nama || nama));
                        }
                    }
                    if (activeEditBtn) {
                        activeEditBtn.setAttribute('data-item-nama', String(updated.nama || nama));
                    }

                    if (typeof res.data.required_count !== 'undefined') {
                        const elRequired = document.getElementById('smvMasterRequiredCount');
                        if (elRequired) {
                            elRequired.textContent = String(res.data.required_count);
                        }
                    }

                    if (labelModalEl && typeof window.bootstrap !== 'undefined') {
                        window.bootstrap.Modal.getOrCreateInstance(labelModalEl).hide();
                    }
                    window.SMV.toast('success', res.data.message || 'Label tampilan berhasil diperbarui.');
                }).catch(function () {
                    window.SMV.setLoading(labelSubmit, false);
                    window.SMV.toast('danger', 'Terjadi kesalahan jaringan saat menyimpan label.');
                });
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-smv-print]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                window.print();
            });
        });

        initDashboardCharts();
        initChecklistSelects();
        initBerkasUploader();
        initPenunjangDetail();
        initMasterItemManager();
    });
})();
