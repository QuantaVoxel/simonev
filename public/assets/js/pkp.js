(function () {
    'use strict';

    /**
     * Parser angka tagihan Excel yang mendukung format Indonesia (1.500.000 / 1.500.000,75)
     * maupun format internasional (1,500,000.75 / 150000.50).
     */
    function parseExcelNominal(raw) {
        if (typeof raw === 'number') {
            return Number.isFinite(raw) && raw > 0 ? Math.round(raw * 100) / 100 : 0;
        }

        const str = String(raw == null ? '' : raw).trim();
        if (str === '') {
            return 0;
        }

        let cleaned = str.replace(/[^0-9.,-]/g, '');
        if (cleaned === '' || cleaned.startsWith('-')) {
            return 0;
        }

        if (/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/.test(cleaned)) {
            cleaned = cleaned.replace(/\.(?=\d{3}(?:\D|$))/g, '').replace(',', '.');
        } else if (/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/.test(cleaned)) {
            cleaned = cleaned.replace(/,/g, '');
        } else if (/^\d+,\d{1,2}$/.test(cleaned)) {
            cleaned = cleaned.replace(',', '.');
        } else {
            cleaned = cleaned.replace(/\.(?=\d{3}(?:\D|$))/g, '').replace(/,/g, '.');
        }

        const num = Number(cleaned);
        return Number.isFinite(num) && num > 0 ? Math.round(num * 100) / 100 : 0;
    }

    function formatRupiah(value) {
        const num = Number(value) || 0;
        const hasCents = Math.round(Math.abs(num) * 100) % 100 !== 0;
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            minimumFractionDigits: hasCents ? 2 : 0,
            maximumFractionDigits: hasCents ? 2 : 0,
        }).format(num);
    }

    function formatPhoneToWa(nohp) {
        let digits = String(nohp || '').replace(/[^0-9]/g, '');
        if (digits.startsWith('0')) {
            digits = '62' + digits.slice(1);
        }
        return digits;
    }

    function generateMessageText(template, item) {
        const tpl = String(template || '');
        const formattedTagihan = formatRupiah(item && item.nilaiTagihan ? item.nilaiTagihan : 0);
        return tpl
            .replace(/\[nama peserta\]/gi, String((item && item.namaPeserta) || ''))
            .replace(/\[nomor kartu\]/gi, String((item && item.noka) || ''))
            .replace(/\[jumlah tagihan\]/gi, formattedTagihan)
            .replace(/\[tagihan\]/gi, formattedTagihan);
    }

    // Ekspor utilitas murni agar mudah diuji dan digunakan ulang
    window.PKP = {
        parseExcelNominal: parseExcelNominal,
        formatRupiah: formatRupiah,
        formatPhoneToWa: formatPhoneToWa,
        generateMessageText: generateMessageText,
    };

    var DEFAULT_BULAN_NAMES = {
        1: 'Januari',
        2: 'Februari',
        3: 'Maret',
        4: 'April',
        5: 'Mei',
        6: 'Juni',
        7: 'Juli',
        8: 'Agustus',
        9: 'September',
        10: 'Oktober',
        11: 'November',
        12: 'Desember',
    };

    function parseJsonConfig(configId) {
        var el = document.getElementById(configId);
        if (!el) {
            return {};
        }
        try {
            return JSON.parse(el.textContent || '{}');
        } catch (_err) {
            return {};
        }
    }

    function parseNonNegativeInt(raw) {
        var str = String(raw == null ? '' : raw).replace(/[^0-9-]/g, '');
        if (str === '' || str.startsWith('-')) {
            return 0;
        }
        var num = parseInt(str, 10);
        return Number.isFinite(num) && num > 0 ? num : 0;
    }

    function parseNonNegativeDecimal(raw) {
        if (typeof raw === 'number') {
            return Number.isFinite(raw) && raw > 0 ? Math.round(raw * 100) / 100 : 0;
        }
        var str = String(raw == null ? '' : raw).trim();
        if (str === '' || str.startsWith('-')) {
            return 0;
        }
        if (/^\d+(?:\.\d{1,2})?$/.test(str)) {
            var direct = Number(str);
            return Number.isFinite(direct) && direct > 0 ? Math.round(direct * 100) / 100 : 0;
        }
        return parseExcelNominal(str);
    }

    function formatEditableDecimal(raw) {
        var num = parseNonNegativeDecimal(raw);
        if (num === 0) {
            return '0';
        }
        if (Math.round(num * 100) % 100 === 0) {
            return String(Math.round(num));
        }
        return num.toFixed(2);
    }

    function createBadge(variantClass, labelText) {
        var span = document.createElement('span');
        span.className = 'smv-badge ' + variantClass;
        span.textContent = String(labelText || '');
        return span;
    }

    function buildSkeletonRows(rowCount, colCount) {
        var fragment = document.createDocumentFragment();
        for (var i = 0; i < rowCount; i++) {
            var tr = document.createElement('tr');
            for (var c = 0; c < colCount; c++) {
                var td = document.createElement('td');
                var sk = document.createElement('span');
                sk.className = 'smv-skeleton';
                td.appendChild(sk);
                tr.appendChild(td);
            }
            fragment.appendChild(tr);
        }
        return fragment;
    }

    function buildErrorRow(colCount, message, onRetry) {
        var tr = document.createElement('tr');
        var td = document.createElement('td');
        td.colSpan = colCount;

        var box = document.createElement('div');
        box.className = 'smv-table-error';

        var icon = document.createElement('i');
        icon.className = 'fa-solid fa-triangle-exclamation mb-2 d-block fs-4';
        icon.setAttribute('aria-hidden', 'true');

        var text = document.createElement('p');
        text.className = 'mb-3 fw-semibold';
        text.textContent = message || 'Gagal memuat data dari server.';

        var retryBtn = document.createElement('button');
        retryBtn.type = 'button';
        retryBtn.className = 'smv-btn smv-btn-danger smv-btn-sm';
        var retryIcon = document.createElement('i');
        retryIcon.className = 'fa-solid fa-rotate-right';
        retryIcon.setAttribute('aria-hidden', 'true');
        var retryLabel = document.createElement('span');
        retryLabel.textContent = 'Coba Muat Ulang';
        retryBtn.append(retryIcon, retryLabel);
        retryBtn.addEventListener('click', onRetry);

        box.append(icon, text, retryBtn);
        td.appendChild(box);
        tr.appendChild(td);
        return tr;
    }

    function buildPaginationControls(paginationEl, totalItems, pageSize, currentPage, nounLabel, onPageChange) {
        if (!paginationEl) {
            return;
        }
        if (totalItems === 0) {
            paginationEl.classList.add('d-none');
            paginationEl.replaceChildren();
            return;
        }

        var totalPages = Math.max(1, Math.ceil(totalItems / pageSize));
        paginationEl.classList.remove('d-none');

        var startIdx = (currentPage - 1) * pageSize + 1;
        var endIdx = Math.min(totalItems, currentPage * pageSize);

        var summary = document.createElement('div');
        var prefixText = document.createTextNode('Menampilkan ');
        var strongRange = document.createElement('strong');
        strongRange.className = 'smv-num';
        strongRange.textContent = startIdx + '–' + endIdx;
        var middleText = document.createTextNode(' dari ');
        var strongTotal = document.createElement('strong');
        strongTotal.className = 'smv-num';
        strongTotal.textContent = String(totalItems);
        var suffixText = document.createTextNode(' ' + nounLabel);
        summary.append(prefixText, strongRange, middleText, strongTotal, suffixText);

        if (totalPages <= 1) {
            paginationEl.replaceChildren(summary);
            return;
        }

        var nav = document.createElement('nav');
        nav.setAttribute('aria-label', 'Navigasi halaman ' + nounLabel);

        var ul = document.createElement('ul');
        ul.className = 'smv-page-list';

        function makePageButton(label, targetPage, disabled, active, ariaLabel) {
            var li = document.createElement('li');
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'smv-page-link'
                + (active ? ' is-active' : '')
                + (disabled ? ' is-disabled' : '');
            btn.disabled = disabled;
            if (ariaLabel) {
                btn.setAttribute('aria-label', ariaLabel);
            }
            if (active) {
                btn.setAttribute('aria-current', 'page');
            }
            if (label === 'prev' || label === 'next') {
                var icon = document.createElement('i');
                icon.className = label === 'prev' ? 'fa-solid fa-chevron-left' : 'fa-solid fa-chevron-right';
                icon.setAttribute('aria-hidden', 'true');
                btn.appendChild(icon);
            } else {
                btn.textContent = String(label);
            }
            if (!disabled && !active) {
                btn.addEventListener('click', function () {
                    onPageChange(targetPage);
                });
            }
            li.appendChild(btn);
            return li;
        }

        ul.appendChild(makePageButton('prev', currentPage - 1, currentPage <= 1, false, 'Halaman sebelumnya'));

        var windowStart = Math.max(1, currentPage - 2);
        var windowEnd = Math.min(totalPages, currentPage + 2);

        if (windowStart > 1) {
            ul.appendChild(makePageButton(1, 1, false, false, 'Halaman 1'));
            if (windowStart > 2) {
                var ellipsisStartLi = document.createElement('li');
                var spanStart = document.createElement('span');
                spanStart.className = 'px-1 text-muted';
                spanStart.setAttribute('aria-hidden', 'true');
                spanStart.textContent = '…';
                ellipsisStartLi.appendChild(spanStart);
                ul.appendChild(ellipsisStartLi);
            }
        }

        for (var p = windowStart; p <= windowEnd; p++) {
            ul.appendChild(makePageButton(p, p, false, p === currentPage, 'Halaman ' + p));
        }

        if (windowEnd < totalPages) {
            if (windowEnd < totalPages - 1) {
                var ellipsisEndLi = document.createElement('li');
                var spanEnd = document.createElement('span');
                spanEnd.className = 'px-1 text-muted';
                spanEnd.setAttribute('aria-hidden', 'true');
                spanEnd.textContent = '…';
                ellipsisEndLi.appendChild(spanEnd);
                ul.appendChild(ellipsisEndLi);
            }
            ul.appendChild(makePageButton(totalPages, totalPages, false, false, 'Halaman ' + totalPages));
        }

        ul.appendChild(makePageButton('next', currentPage + 1, currentPage >= totalPages, false, 'Halaman berikutnya'));

        nav.appendChild(ul);
        paginationEl.replaceChildren(summary, nav);
    }

    function setSaveStatus(statusEl, state, message) {
        if (!statusEl) {
            return;
        }
        statusEl.classList.remove('is-saving', 'is-saved', 'is-error');
        var icon = document.createElement('i');
        icon.setAttribute('aria-hidden', 'true');

        if (state === 'saving') {
            statusEl.classList.add('is-saving');
            icon.className = 'fa-solid fa-spinner fa-spin';
        } else if (state === 'saved') {
            statusEl.classList.add('is-saved');
            icon.className = 'fa-solid fa-circle-check';
        } else if (state === 'error') {
            statusEl.classList.add('is-error');
            icon.className = 'fa-solid fa-circle-exclamation';
        } else {
            icon.className = 'fa-solid fa-circle-check';
        }

        var text = document.createElement('span');
        text.textContent = String(message || '');
        statusEl.replaceChildren(icon, text);
    }

    function getBulanLabel(bulanMap, bulanNum) {
        var map = bulanMap && typeof bulanMap === 'object' ? bulanMap : DEFAULT_BULAN_NAMES;
        return String(map[bulanNum] || map[String(bulanNum)] || DEFAULT_BULAN_NAMES[bulanNum] || 'Januari');
    }

    document.addEventListener('DOMContentLoaded', function () {
        const appEl = document.getElementById('pkpWorkspaceApp');
        const configEl = document.getElementById('pkpWorkspaceConfig');
        if (!appEl || !configEl) {
            return;
        }

        let config = {};
        try {
            config = JSON.parse(configEl.textContent || '{}');
        } catch (_err) {
            config = {};
        }

        const currentModule = String(config.module || appEl.dataset.module || 'siblast');
        const moduleLabel = String(config.moduleLabel || currentModule.toUpperCase());
        const apiBase = String(config.apiBase || '/pkp/api').replace(/\/+$/, '');
        const periode = config.periode || {
            tahun: new Date().getFullYear(),
            bulan: new Date().getMonth() + 1,
        };
        const defaultTemplates = config.defaultTemplates || {};
        const emailSubjectPrefix = String(config.emailSubjectPrefix || 'Informasi BPJS Kesehatan - ');
        let mailEnabled = Boolean(config.mailEnabled);
        const pageSize = Math.max(1, Number(config.pageSize) || 25);

        let dataStore = [];
        let filteredStore = [];
        let officersStore = [];
        let activeTemplates = Object.assign({}, defaultTemplates);
        let currentPage = 1;

        // Referensi Elemen DOM
        const officerSelect = document.getElementById('teleOfficerSelect');
        const excelInput = document.getElementById('excelFileInput');
        const btnDownloadSample = document.getElementById('btnDownloadSample');
        const btnToggleEditor = document.getElementById('btnToggleEditor');
        const editorToggleLabel = document.getElementById('editorToggleLabel');
        const editorToggleChevron = document.getElementById('editorToggleChevron');
        const editorContainer = document.getElementById('editorContainer');
        const templateTextarea = document.getElementById('templateTextarea');
        const btnResetTemplate = document.getElementById('btnResetTemplate');
        const btnSaveTemplate = document.getElementById('btnSaveTemplate');
        const btnExport = document.getElementById('btnExport');
        const btnReset = document.getElementById('btnReset');

        const statTotalPiutang = document.getElementById('statTotalPiutang');
        const statTotalPeserta = document.getElementById('statTotalPeserta');
        const statSisaTagihan = document.getElementById('statSisaTagihan');
        const statPesertaBelumLunas = document.getElementById('statPesertaBelumLunas');
        const statTotalLunas = document.getElementById('statTotalLunas');
        const statPesertaLunas = document.getElementById('statPesertaLunas');

        const searchInput = document.getElementById('searchInput');
        const filterPesan = document.getElementById('filterPesan');
        const filterBayar = document.getElementById('filterBayar');
        const resultCountEl = document.getElementById('pkpResultCount');
        const tableBody = document.getElementById('pkpTableBody');
        const paginationEl = document.getElementById('pkpPagination');

        const addModalEl = document.getElementById('addParticipantModal');
        const addForm = document.getElementById('addParticipantForm');
        const btnSaveParticipant = document.getElementById('btnSaveParticipant');

        function apiUrl(action) {
            return apiBase + '/' + encodeURIComponent(action);
        }

        function showToast(type, message) {
            if (window.SMV && typeof window.SMV.toast === 'function') {
                window.SMV.toast(type, message);
            }
        }

        function setLoadingState() {
            if (!tableBody) {
                return;
            }
            const rows = [];
            for (let i = 0; i < 5; i++) {
                const tr = document.createElement('tr');
                for (let c = 0; c < 8; c++) {
                    const td = document.createElement('td');
                    const sk = document.createElement('span');
                    sk.className = 'smv-skeleton';
                    td.appendChild(sk);
                    tr.appendChild(td);
                }
                rows.push(tr);
            }
            tableBody.replaceChildren.apply(tableBody, rows);
            if (paginationEl) {
                paginationEl.classList.add('d-none');
            }
            if (resultCountEl) {
                resultCountEl.textContent = 'Memuat data...';
            }
        }

        function showLoadError(message) {
            if (!tableBody) {
                return;
            }
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 8;

            const box = document.createElement('div');
            box.className = 'smv-table-error';

            const icon = document.createElement('i');
            icon.className = 'fa-solid fa-triangle-exclamation mb-2 d-block fs-4';
            icon.setAttribute('aria-hidden', 'true');

            const text = document.createElement('p');
            text.className = 'mb-3 fw-semibold';
            text.textContent = message || 'Gagal memuat data peserta dari server.';

            const retryBtn = document.createElement('button');
            retryBtn.type = 'button';
            retryBtn.className = 'smv-btn smv-btn-danger smv-btn-sm';
            const retryIcon = document.createElement('i');
            retryIcon.className = 'fa-solid fa-rotate-right';
            retryIcon.setAttribute('aria-hidden', 'true');
            const retryLabel = document.createElement('span');
            retryLabel.textContent = 'Coba Muat Ulang';
            retryBtn.append(retryIcon, retryLabel);
            retryBtn.addEventListener('click', function () {
                loadWorkspace();
            });

            box.append(icon, text, retryBtn);
            td.appendChild(box);
            tr.appendChild(td);
            tableBody.replaceChildren(tr);

            if (resultCountEl) {
                resultCountEl.textContent = 'Gagal memuat data';
            }
        }

        /**
         * Mengisi dropdown petugas pengirim secara aman dengan DOM API (SEC-01).
         */
        function populateOfficerDropdown() {
            if (!officerSelect) {
                return;
            }

            const prevSelected = officerSelect.value;
            const fragment = document.createDocumentFragment();

            if (!officersStore.length) {
                const emptyOpt = document.createElement('option');
                emptyOpt.value = '0';
                emptyOpt.textContent = 'Belum ada petugas telekolekting terdaftar';
                fragment.appendChild(emptyOpt);
                officerSelect.replaceChildren(fragment);
                return;
            }

            officersStore.forEach(function (officer) {
                const opt = document.createElement('option');
                opt.value = String(officer.id);
                const label = officer.jabatan
                    ? String(officer.nama || '') + ' — ' + String(officer.jabatan)
                    : String(officer.nama || '');
                opt.textContent = label;
                fragment.appendChild(opt);
            });

            officerSelect.replaceChildren(fragment);

            if (prevSelected && officersStore.some(function (o) { return String(o.id) === prevSelected; })) {
                officerSelect.value = prevSelected;
            }
        }

        function updateActionButtons() {
            const hasData = dataStore.length > 0;
            if (btnExport) {
                btnExport.disabled = !hasData;
            }
            if (btnReset) {
                btnReset.disabled = !hasData;
            }
        }

        function updateMetrics() {
            let totalPiutang = 0;
            let totalSisa = 0;
            let totalLunas = 0;
            let countBelumLunas = 0;
            let countLunas = 0;

            dataStore.forEach(function (item) {
                const nominal = Number(item.nilaiTagihan) || 0;
                totalPiutang += nominal;
                if (item.statusPembayaran === 'Lunas') {
                    totalLunas += nominal;
                    countLunas++;
                } else {
                    totalSisa += nominal;
                    countBelumLunas++;
                }
            });

            if (statTotalPiutang) {
                statTotalPiutang.textContent = formatRupiah(totalPiutang);
            }
            if (statTotalPeserta) {
                statTotalPeserta.textContent = dataStore.length + ' Peserta Terdata';
            }
            if (statSisaTagihan) {
                statSisaTagihan.textContent = formatRupiah(totalSisa);
            }
            if (statPesertaBelumLunas) {
                statPesertaBelumLunas.textContent = countBelumLunas + ' Peserta Belum Bayar';
            }
            if (statTotalLunas) {
                statTotalLunas.textContent = formatRupiah(totalLunas);
            }
            if (statPesertaLunas) {
                statPesertaLunas.textContent = countLunas + ' Peserta Sudah Lunas';
            }
        }

        function createBadge(variantClass, labelText) {
            const span = document.createElement('span');
            span.className = 'smv-badge ' + variantClass;
            span.textContent = labelText;
            return span;
        }

        function buildEmptyRow() {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 8;

            const emptyWrap = document.createElement('div');
            emptyWrap.className = 'smv-empty';

            const icon = document.createElement('i');
            icon.className = dataStore.length === 0 ? 'fa-solid fa-folder-open' : 'fa-solid fa-filter-circle-xmark';
            icon.setAttribute('aria-hidden', 'true');

            const title = document.createElement('h3');
            title.className = 'h6 fw-bold mb-1';
            title.textContent = dataStore.length === 0
                ? 'Belum ada data peserta pada modul ini'
                : 'Tidak ada data yang cocok dengan filter';

            const desc = document.createElement('p');
            desc.className = 'small text-muted mb-3';
            desc.textContent = dataStore.length === 0
                ? 'Silakan unggah berkas Excel (.xlsx/.xls) atau tambahkan peserta secara manual.'
                : 'Ubah kata kunci pencarian atau setel ulang filter status pesan dan pembayaran.';

            emptyWrap.append(icon, title, desc);

            if (dataStore.length > 0) {
                const resetFilterBtn = document.createElement('button');
                resetFilterBtn.type = 'button';
                resetFilterBtn.className = 'smv-btn smv-btn-outline smv-btn-sm';
                resetFilterBtn.textContent = 'Reset Filter';
                resetFilterBtn.addEventListener('click', function () {
                    if (searchInput) {
                        searchInput.value = '';
                    }
                    if (filterPesan) {
                        filterPesan.value = 'ALL';
                    }
                    if (filterBayar) {
                        filterBayar.value = 'ALL';
                    }
                    applyFilters(true);
                });
                emptyWrap.appendChild(resetFilterBtn);
            }

            td.appendChild(emptyWrap);
            tr.appendChild(td);
            return tr;
        }

        function buildParticipantRow(item, rowNumber) {
            const tr = document.createElement('tr');
            const isSent = item.statusPesan === 'Terkirim';
            const isPaid = item.statusPembayaran === 'Lunas';

            // 1. No
            const tdNo = document.createElement('td');
            tdNo.className = 'smv-col-num text-muted fw-semibold';
            tdNo.textContent = String(rowNumber);

            // 2. Badan Usaha / Peserta
            const tdPeserta = document.createElement('td');
            const namaEl = document.createElement('div');
            namaEl.className = 'fw-bold text-dark';
            namaEl.textContent = String(item.namaPeserta || '-');
            const buEl = document.createElement('div');
            buEl.className = 'small text-muted';
            buEl.textContent = String(item.namaBU || 'Badan Usaha Mandiri');
            tdPeserta.append(namaEl, buEl);

            // 3. Identitas (Noka / VA)
            const tdId = document.createElement('td');
            const nokaEl = document.createElement('div');
            nokaEl.className = 'smv-mono small fw-semibold';
            nokaEl.textContent = 'Noka: ' + String(item.noka || '-');
            const vaEl = document.createElement('div');
            vaEl.className = 'smv-mono small text-muted';
            vaEl.textContent = 'VA: ' + String(item.kodeVA || '-');
            tdId.append(nokaEl, vaEl);

            // 4. Kontak (WA / Email)
            const tdKontak = document.createElement('td');
            const hpEl = document.createElement('div');
            hpEl.className = 'smv-mono small';
            hpEl.textContent = String(item.nohp || '-');
            const emailEl = document.createElement('div');
            emailEl.className = 'small text-muted';
            emailEl.textContent = String(item.email || '-');
            tdKontak.append(hpEl, emailEl);

            // 5. Nilai Tagihan
            const tdTagihan = document.createElement('td');
            tdTagihan.className = 'text-end fw-bold smv-num text-nowrap';
            tdTagihan.textContent = formatRupiah(item.nilaiTagihan);

            // 6. Status Pesan
            const tdStatusPesan = document.createElement('td');
            tdStatusPesan.className = 'text-center';
            tdStatusPesan.appendChild(
                createBadge(
                    isSent ? 'smv-badge-success' : 'smv-badge-neutral',
                    isSent ? 'Terkirim' : 'Belum Dikirim'
                )
            );

            // 7. Aksi Kirim Blast (WA & Email)
            const tdAksi = document.createElement('td');
            tdAksi.className = 'text-center';
            const aksiWrap = document.createElement('div');
            aksiWrap.className = 'd-inline-flex align-items-center justify-content-center gap-1';

            const waPhone = formatPhoneToWa(item.nohp);
            const btnWa = document.createElement('button');
            btnWa.type = 'button';
            btnWa.className = 'smv-btn smv-btn-primary smv-btn-sm';
            btnWa.disabled = waPhone === '';
            btnWa.setAttribute('aria-label', 'Kirim WhatsApp ke ' + String(item.namaPeserta || 'peserta'));
            const waIcon = document.createElement('i');
            waIcon.className = 'fa-brands fa-whatsapp';
            waIcon.setAttribute('aria-hidden', 'true');
            const waText = document.createElement('span');
            waText.textContent = 'WA';
            btnWa.append(waIcon, waText);
            btnWa.addEventListener('click', function () {
                sendWA(item, btnWa);
            });

            const emailClean = String(item.email || '').trim();
            const btnEmail = document.createElement('button');
            btnEmail.type = 'button';
            btnEmail.className = 'smv-btn smv-btn-secondary smv-btn-sm';
            btnEmail.disabled = emailClean === '';
            btnEmail.setAttribute('aria-label', 'Kirim Email ke ' + String(item.namaPeserta || 'peserta'));
            const mailIcon = document.createElement('i');
            mailIcon.className = 'fa-solid fa-envelope';
            mailIcon.setAttribute('aria-hidden', 'true');
            const mailText = document.createElement('span');
            mailText.textContent = 'Email';
            btnEmail.append(mailIcon, mailText);
            btnEmail.addEventListener('click', function () {
                sendEmail(item, btnEmail);
            });

            aksiWrap.append(btnWa, btnEmail);
            tdAksi.appendChild(aksiWrap);

            // 8. Status Pembayaran
            const tdBayar = document.createElement('td');
            tdBayar.className = 'text-center';
            const btnPay = document.createElement('button');
            btnPay.type = 'button';
            btnPay.className = isPaid
                ? 'smv-btn smv-btn-outline smv-btn-sm'
                : 'smv-btn smv-btn-warning smv-btn-sm';
            btnPay.setAttribute(
                'aria-label',
                (isPaid ? 'Batalkan status lunas ' : 'Tandai lunas ') + String(item.namaPeserta || 'peserta')
            );
            const payIcon = document.createElement('i');
            payIcon.className = isPaid ? 'fa-solid fa-circle-check' : 'fa-regular fa-clock';
            payIcon.setAttribute('aria-hidden', 'true');
            const payText = document.createElement('span');
            payText.textContent = isPaid ? 'LUNAS (Ubah)' : 'Belum Lunas (Klik Lunas)';
            btnPay.append(payIcon, payText);
            btnPay.addEventListener('click', function () {
                togglePaymentStatus(item, btnPay);
            });
            tdBayar.appendChild(btnPay);

            tr.append(tdNo, tdPeserta, tdId, tdKontak, tdTagihan, tdStatusPesan, tdAksi, tdBayar);
            return tr;
        }

        function renderPagination(totalItems, totalPages) {
            if (!paginationEl) {
                return;
            }

            if (totalItems === 0) {
                paginationEl.classList.add('d-none');
                paginationEl.replaceChildren();
                return;
            }

            paginationEl.classList.remove('d-none');

            const startIdx = (currentPage - 1) * pageSize + 1;
            const endIdx = Math.min(totalItems, currentPage * pageSize);

            const summary = document.createElement('div');
            const prefixText = document.createTextNode('Menampilkan ');
            const strongRange = document.createElement('strong');
            strongRange.className = 'smv-num';
            strongRange.textContent = startIdx + '–' + endIdx;
            const middleText = document.createTextNode(' dari ');
            const strongTotal = document.createElement('strong');
            strongTotal.className = 'smv-num';
            strongTotal.textContent = String(totalItems);
            const suffixText = document.createTextNode(' peserta');
            summary.append(prefixText, strongRange, middleText, strongTotal, suffixText);

            if (totalPages <= 1) {
                paginationEl.replaceChildren(summary);
                return;
            }

            const nav = document.createElement('nav');
            nav.setAttribute('aria-label', 'Navigasi halaman peserta');

            const ul = document.createElement('ul');
            ul.className = 'smv-page-list';

            function makePageButton(label, targetPage, disabled, active, ariaLabel) {
                const li = document.createElement('li');
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'smv-page-link'
                    + (active ? ' is-active' : '')
                    + (disabled ? ' is-disabled' : '');
                btn.disabled = disabled;
                if (ariaLabel) {
                    btn.setAttribute('aria-label', ariaLabel);
                }
                if (active) {
                    btn.setAttribute('aria-current', 'page');
                }
                if (label === 'prev' || label === 'next') {
                    const icon = document.createElement('i');
                    icon.className = label === 'prev' ? 'fa-solid fa-chevron-left' : 'fa-solid fa-chevron-right';
                    icon.setAttribute('aria-hidden', 'true');
                    btn.appendChild(icon);
                } else {
                    btn.textContent = String(label);
                }
                if (!disabled && !active) {
                    btn.addEventListener('click', function () {
                        currentPage = targetPage;
                        renderTable();
                    });
                }
                li.appendChild(btn);
                return li;
            }

            ul.appendChild(makePageButton('prev', currentPage - 1, currentPage <= 1, false, 'Halaman sebelumnya'));

            const windowStart = Math.max(1, currentPage - 2);
            const windowEnd = Math.min(totalPages, currentPage + 2);

            if (windowStart > 1) {
                ul.appendChild(makePageButton(1, 1, false, false, 'Halaman 1'));
                if (windowStart > 2) {
                    const ellipsisLi = document.createElement('li');
                    const span = document.createElement('span');
                    span.className = 'px-1 text-muted';
                    span.setAttribute('aria-hidden', 'true');
                    span.textContent = '…';
                    ellipsisLi.appendChild(span);
                    ul.appendChild(ellipsisLi);
                }
            }

            for (let p = windowStart; p <= windowEnd; p++) {
                ul.appendChild(makePageButton(p, p, false, p === currentPage, 'Halaman ' + p));
            }

            if (windowEnd < totalPages) {
                if (windowEnd < totalPages - 1) {
                    const ellipsisLi = document.createElement('li');
                    const span = document.createElement('span');
                    span.className = 'px-1 text-muted';
                    span.setAttribute('aria-hidden', 'true');
                    span.textContent = '…';
                    ellipsisLi.appendChild(span);
                    ul.appendChild(ellipsisLi);
                }
                ul.appendChild(makePageButton(totalPages, totalPages, false, false, 'Halaman ' + totalPages));
            }

            ul.appendChild(makePageButton('next', currentPage + 1, currentPage >= totalPages, false, 'Halaman berikutnya'));

            nav.appendChild(ul);
            paginationEl.replaceChildren(summary, nav);
        }

        function renderTable() {
            if (!tableBody) {
                return;
            }

            if (filteredStore.length === 0) {
                tableBody.replaceChildren(buildEmptyRow());
                renderPagination(0, 1);
                if (resultCountEl) {
                    resultCountEl.textContent = '0 dari ' + dataStore.length + ' peserta';
                }
                return;
            }

            const totalPages = Math.max(1, Math.ceil(filteredStore.length / pageSize));
            if (currentPage > totalPages) {
                currentPage = totalPages;
            }
            if (currentPage < 1) {
                currentPage = 1;
            }

            const startIndex = (currentPage - 1) * pageSize;
            const pageItems = filteredStore.slice(startIndex, startIndex + pageSize);

            const fragment = document.createDocumentFragment();
            pageItems.forEach(function (item, idx) {
                fragment.appendChild(buildParticipantRow(item, startIndex + idx + 1));
            });

            tableBody.replaceChildren(fragment);
            renderPagination(filteredStore.length, totalPages);

            if (resultCountEl) {
                resultCountEl.textContent = filteredStore.length === dataStore.length
                    ? dataStore.length + ' peserta'
                    : filteredStore.length + ' dari ' + dataStore.length + ' peserta';
            }
        }

        function applyFilters(resetPage) {
            if (resetPage) {
                currentPage = 1;
            }

            const searchVal = (searchInput ? searchInput.value : '').trim().toLowerCase();
            const pesanVal = filterPesan ? filterPesan.value : 'ALL';
            const bayarVal = filterBayar ? filterBayar.value : 'ALL';

            filteredStore = dataStore.filter(function (item) {
                const namaPeserta = String(item.namaPeserta || '').toLowerCase();
                const namaBu = String(item.namaBU || '').toLowerCase();
                const noka = String(item.noka || '').toLowerCase();
                const kodeVa = String(item.kodeVA || '').toLowerCase();
                const nohp = String(item.nohp || '').toLowerCase();

                const matchSearch = searchVal === ''
                    || namaPeserta.includes(searchVal)
                    || namaBu.includes(searchVal)
                    || noka.includes(searchVal)
                    || kodeVa.includes(searchVal)
                    || nohp.includes(searchVal);

                const matchPesan = pesanVal === 'ALL' || item.statusPesan === pesanVal;
                const matchBayar = bayarVal === 'ALL' || item.statusPembayaran === bayarVal;

                return matchSearch && matchPesan && matchBayar;
            });

            renderTable();
            updateMetrics();
            updateActionButtons();
        }

        async function loadWorkspace() {
            setLoadingState();
            try {
                const result = await window.SMV.fetchJson(apiUrl('load'), {
                    module: currentModule,
                    tahun: periode.tahun,
                    bulan: periode.bulan,
                    defaults: defaultTemplates,
                }, 'POST');

                if (typeof result.mailEnabled === 'boolean') {
                    mailEnabled = result.mailEnabled;
                }

                dataStore = Array.isArray(result.participants)
                    ? result.participants.map(function (x) {
                        return Object.assign({}, x, {
                            id: Number(x.id),
                            nilaiTagihan: Number(x.nilaiTagihan) || 0,
                        });
                    })
                    : [];

                officersStore = Array.isArray(result.officers)
                    ? result.officers.map(function (x) {
                        return Object.assign({}, x, {
                            id: Number(x.id),
                        });
                    })
                    : [];

                activeTemplates = Object.assign({}, defaultTemplates, result.templates || {});
                if (templateTextarea) {
                    templateTextarea.value = activeTemplates[currentModule] || '';
                }

                populateOfficerDropdown();
                applyFilters(false);
            } catch (err) {
                const msg = err && err.message ? err.message : 'Gagal menghubungi server.';
                showLoadError(msg);
                showToast('danger', msg);
            }
        }

        function pickRowValue(row, candidateNames) {
            const keys = Object.keys(row);
            for (let i = 0; i < candidateNames.length; i++) {
                const target = candidateNames[i];
                if (Object.prototype.hasOwnProperty.call(row, target)) {
                    const directVal = String(row[target] == null ? '' : row[target]).trim();
                    if (directVal !== '') {
                        return directVal;
                    }
                }
                const targetLower = target.toLowerCase();
                for (let k = 0; k < keys.length; k++) {
                    if (keys[k].trim().toLowerCase() === targetLower) {
                        const matchedVal = String(row[keys[k]] == null ? '' : row[keys[k]]).trim();
                        if (matchedVal !== '') {
                            return matchedVal;
                        }
                    }
                }
            }
            return '';
        }

        function handleFileUpload(event) {
            const file = event.target && event.target.files ? event.target.files[0] : null;
            if (!file) {
                return;
            }

            if (typeof window.XLSX === 'undefined') {
                showToast('danger', 'Pustaka Excel (SheetJS) lokal tidak ditemukan.');
                event.target.value = '';
                return;
            }

            const ext = file.name.split('.').pop().toLowerCase();
            if (ext !== 'xlsx' && ext !== 'xls') {
                showToast('danger', 'Format berkas harus .xlsx atau .xls.');
                event.target.value = '';
                return;
            }

            const maxBytes = 15 * 1024 * 1024;
            if (file.size > maxBytes) {
                showToast('danger', 'Ukuran berkas melebihi batas maksimal 15 MB.');
                event.target.value = '';
                return;
            }

            const reader = new FileReader();
            reader.onload = async function (loadEvent) {
                try {
                    const data = new Uint8Array(loadEvent.target.result);
                    const wb = window.XLSX.read(data, { type: 'array' });
                    if (!wb.SheetNames || wb.SheetNames.length === 0) {
                        throw new Error('Berkas Excel tidak memiliki sheet yang dapat dibaca.');
                    }

                    const sheet = wb.Sheets[wb.SheetNames[0]];
                    const source = window.XLSX.utils.sheet_to_json(sheet, { defval: '', raw: false });

                    const rows = source
                        .map(function (r) {
                            const namaPeserta = pickRowValue(r, ['Nama Peserta', 'NAMA PESERTA', 'Nama']);
                            return {
                                namaBU: pickRowValue(r, ['Nama BU', 'NAMA BU', 'Perusahaan', 'Nama Badan Usaha']) || 'Badan Usaha Mandiri',
                                noka: pickRowValue(r, ['Nokapst P', 'NOKA', 'NoKartu', 'Noka', 'No Kartu']),
                                namaPeserta: namaPeserta,
                                kodeVA: pickRowValue(r, ['Kode VA', 'KODE VA', 'VA']),
                                nohp: pickRowValue(r, ['Nohp Clean', 'NO HP', 'NoWA', 'No WhatsApp', 'No HP']).replace(/[^0-9]/g, ''),
                                email: pickRowValue(r, ['Email', 'EMAIL', 'E-mail']),
                                nilaiTagihan: parseExcelNominal(pickRowValue(r, ['Nilai tagihan', 'NILAI TAGIHAN', 'Nilai Tagihan', 'Nilai Tagihan (Rp)', 'Tunggakan'])),
                            };
                        })
                        .filter(function (x) {
                            return x.namaPeserta !== '';
                        });

                    if (rows.length === 0) {
                        showToast('warning', 'Tidak ditemukan baris valid dengan kolom Nama Peserta pada berkas Excel.');
                        return;
                    }

                    if (rows.length > 10000) {
                        showToast('danger', 'Maksimal 10.000 baris peserta per unggahan.');
                        return;
                    }

                    const result = await window.SMV.fetchJson(apiUrl('import'), {
                        module: currentModule,
                        rows: rows,
                    }, 'POST');

                    await loadWorkspace();
                    showToast('success', (result.count || rows.length) + ' baris peserta berhasil disimpan ke database.');
                } catch (err) {
                    showToast('danger', err && err.message ? err.message : 'Gagal membaca berkas Excel.');
                } finally {
                    if (excelInput) {
                        excelInput.value = '';
                    }
                }
            };
            reader.onerror = function () {
                showToast('danger', 'Gagal membaca berkas dari perangkat.');
                if (excelInput) {
                    excelInput.value = '';
                }
            };
            reader.readAsArrayBuffer(file);
        }

        function downloadSampleTemplate() {
            if (typeof window.XLSX === 'undefined') {
                showToast('danger', 'Pustaka Excel (SheetJS) lokal tidak ditemukan.');
                return;
            }

            const sample = [
                {
                    'Nama BU': 'PT Sejahtera Abadi',
                    'Nokapst P': '0001234567891',
                    'Nama Peserta': 'Budi Santoso',
                    'Kode VA': '8888800012345678',
                    'Nohp Clean': '081234567890',
                    'Email': 'budi.santoso@contoh.test',
                    'Nilai tagihan': 150000,
                },
                {
                    'Nama BU': 'CV Maju Bersama',
                    'Nokapst P': '0001234567892',
                    'Nama Peserta': 'Siti Rahma',
                    'Kode VA': '8888800012345679',
                    'Nohp Clean': '085299887766',
                    'Email': 'siti.rahma@contoh.test',
                    'Nilai tagihan': 300000,
                },
            ];

            const ws = window.XLSX.utils.json_to_sheet(sample);
            const wb = window.XLSX.utils.book_new();
            window.XLSX.utils.book_append_sheet(wb, ws, 'Template Sample');
            window.XLSX.writeFile(wb, 'Template_Data_' + currentModule.toUpperCase() + '.xlsx');
            showToast('info', 'Template contoh Excel sedang diunduh.');
        }

        function exportReport() {
            if (dataStore.length === 0) {
                showToast('warning', 'Belum ada data peserta untuk diekspor.');
                return;
            }
            if (typeof window.XLSX === 'undefined') {
                showToast('danger', 'Pustaka Excel (SheetJS) lokal tidak ditemukan.');
                return;
            }

            const exportRows = dataStore.map(function (item, idx) {
                return {
                    'No': idx + 1,
                    'Modul': currentModule.toUpperCase(),
                    'Nama Badan Usaha': item.namaBU,
                    'Nama Peserta': item.namaPeserta,
                    'Noka': item.noka,
                    'Kode VA': item.kodeVA,
                    'No WhatsApp': item.nohp,
                    'Email': item.email,
                    'Nilai Tagihan (Rp)': Number(item.nilaiTagihan) || 0,
                    'Status Pesan': item.statusPesan,
                    'Status Pembayaran': item.statusPembayaran,
                };
            });

            const ws = window.XLSX.utils.json_to_sheet(exportRows);
            const wb = window.XLSX.utils.book_new();
            window.XLSX.utils.book_append_sheet(wb, ws, 'Rekap_' + currentModule.toUpperCase());
            const dateStr = new Date().toISOString().slice(0, 10);
            window.XLSX.writeFile(wb, 'Rekap_Blast_' + currentModule.toUpperCase() + '_' + dateStr + '.xlsx');
            showToast('success', 'Rekap Excel berhasil diekspor.');
        }

        function toggleEditor() {
            if (!editorContainer || !btnToggleEditor) {
                return;
            }
            const isHidden = editorContainer.classList.contains('d-none');
            if (isHidden) {
                editorContainer.classList.remove('d-none');
                btnToggleEditor.setAttribute('aria-expanded', 'true');
                if (editorToggleLabel) {
                    editorToggleLabel.textContent = 'Tutup Editor';
                }
                if (editorToggleChevron) {
                    editorToggleChevron.className = 'fa-solid fa-chevron-up';
                }
                if (templateTextarea) {
                    templateTextarea.focus();
                }
            } else {
                editorContainer.classList.add('d-none');
                btnToggleEditor.setAttribute('aria-expanded', 'false');
                if (editorToggleLabel) {
                    editorToggleLabel.textContent = 'Template Pesan';
                }
                if (editorToggleChevron) {
                    editorToggleChevron.className = 'fa-solid fa-chevron-down';
                }
            }
        }

        async function saveTemplateChanges() {
            if (!templateTextarea) {
                return;
            }
            const body = templateTextarea.value;
            window.SMV.setLoading(btnSaveTemplate, true, 'Menyimpan...');
            try {
                await window.SMV.fetchJson(apiUrl('template_save'), {
                    module: currentModule,
                    body: body,
                }, 'POST');
                activeTemplates[currentModule] = body;
                showToast('success', 'Template pesan berhasil disimpan ke basis data.');
            } catch (err) {
                showToast('danger', err && err.message ? err.message : 'Gagal menyimpan template.');
            } finally {
                window.SMV.setLoading(btnSaveTemplate, false);
            }
        }

        function resetTemplateToDefault() {
            window.SMV.confirm({
                title: 'Kembalikan Template Bawaan',
                message: 'Kembalikan isi template pesan modul ' + moduleLabel + ' ke teks bawaan?',
                confirmLabel: 'Ya, Kembalikan',
                variant: 'warning',
                onConfirm: async function (modal, okBtn) {
                    window.SMV.setLoading(okBtn, true, 'Mengembalikan...');
                    try {
                        const body = String(defaultTemplates[currentModule] || '');
                        await window.SMV.fetchJson(apiUrl('template_save'), {
                            module: currentModule,
                            body: body,
                        }, 'POST');
                        activeTemplates[currentModule] = body;
                        if (templateTextarea) {
                            templateTextarea.value = body;
                        }
                        modal.hide();
                        showToast('success', 'Template pesan dikembalikan ke format awal.');
                    } catch (err) {
                        showToast('danger', err && err.message ? err.message : 'Gagal mereset template.');
                    } finally {
                        window.SMV.setLoading(okBtn, false);
                    }
                },
            });
        }

        function resetModuleData() {
            if (dataStore.length === 0) {
                return;
            }
            window.SMV.confirm({
                title: 'Reset Data Peserta Modul',
                message: 'Hapus seluruh data peserta (' + dataStore.length + ' data) pada modul ' + moduleLabel + ' dari basis data? Tindakan ini tidak dapat dibatalkan.',
                confirmLabel: 'Ya, Hapus Semua',
                variant: 'danger',
                onConfirm: async function (modal, okBtn) {
                    window.SMV.setLoading(okBtn, true, 'Menghapus...');
                    try {
                        await window.SMV.fetchJson(apiUrl('reset'), {
                            module: currentModule,
                        }, 'POST');
                        dataStore = [];
                        filteredStore = [];
                        currentPage = 1;
                        if (excelInput) {
                            excelInput.value = '';
                        }
                        applyFilters(true);
                        modal.hide();
                        showToast('success', 'Seluruh data peserta pada modul ' + moduleLabel + ' berhasil dihapus.');
                    } catch (err) {
                        showToast('danger', err && err.message ? err.message : 'Gagal menghapus data modul.');
                    } finally {
                        window.SMV.setLoading(okBtn, false);
                    }
                },
            });
        }

        async function markMessage(participantId, channel) {
            const officerId = officerSelect ? (Number(officerSelect.value) || 0) : 0;
            const res = await window.SMV.fetchJson(apiUrl('mark_sent'), {
                module: currentModule,
                id: participantId,
                channel: channel,
                officerId: officerId,
                tahun: periode.tahun,
                bulan: periode.bulan,
            }, 'POST');

            const item = dataStore.find(function (d) {
                return d.id === Number(participantId);
            });
            if (item) {
                item.statusPesan = (res && res.statusPesan) || 'Terkirim';
            }
        }

        async function sendWA(item, btn) {
            const phone = formatPhoneToWa(item.nohp);
            if (!phone) {
                showToast('warning', 'Nomor WhatsApp peserta belum tersedia atau tidak valid.');
                return;
            }

            const tpl = (templateTextarea && editorContainer && !editorContainer.classList.contains('d-none'))
                ? templateTextarea.value
                : (activeTemplates[currentModule] || '');
            const messageText = generateMessageText(tpl, item);
            const url = 'https://wa.me/' + phone + '?text=' + encodeURIComponent(messageText);

            window.open(url, '_blank', 'noopener,noreferrer');

            window.SMV.setLoading(btn, true, 'Mencatat...');
            try {
                await markMessage(item.id, 'whatsapp');
                applyFilters(false);
                showToast('success', 'Status pesan WhatsApp untuk ' + String(item.namaPeserta) + ' ditandai Terkirim.');
            } catch (err) {
                showToast('danger', err && err.message ? err.message : 'Gagal mencatat log pengiriman WhatsApp.');
            } finally {
                window.SMV.setLoading(btn, false);
            }
        }

        async function sendEmail(item, btn) {
            const emailAddr = String(item.email || '').trim();
            if (!emailAddr) {
                showToast('warning', 'Alamat email peserta belum tersedia.');
                return;
            }

            const tpl = (templateTextarea && editorContainer && !editorContainer.classList.contains('d-none'))
                ? templateTextarea.value
                : (activeTemplates[currentModule] || '');

            if (mailEnabled) {
                window.SMV.setLoading(btn, true, 'Mengirim...');
                try {
                    const officerId = officerSelect ? (Number(officerSelect.value) || 0) : 0;
                    const res = await window.SMV.fetchJson(apiUrl('send_email'), {
                        module: currentModule,
                        id: item.id,
                        officerId: officerId,
                        tahun: periode.tahun,
                        bulan: periode.bulan,
                        template: tpl,
                    }, 'POST');
                    item.statusPesan = (res && res.statusPesan) || 'Terkirim';
                    applyFilters(false);
                    showToast('success', 'Email pengingat berhasil dikirim ke ' + emailAddr + '.');
                } catch (err) {
                    showToast('danger', err && err.message ? err.message : 'Gagal mengirim Email via SMTP.');
                } finally {
                    window.SMV.setLoading(btn, false);
                }
                return;
            }

            const subject = emailSubjectPrefix + String(item.namaPeserta || '');
            const body = generateMessageText(tpl, item).replace(/\*/g, '');
            const mailtoUrl = 'mailto:' + encodeURI(emailAddr)
                + '?subject=' + encodeURIComponent(subject)
                + '&body=' + encodeURIComponent(body);

            const link = document.createElement('a');
            link.href = mailtoUrl;
            link.style.display = 'none';
            document.body.appendChild(link);
            link.click();
            link.remove();

            window.SMV.setLoading(btn, true, 'Mencatat...');
            try {
                await markMessage(item.id, 'email');
                applyFilters(false);
                showToast('success', 'Status pesan Email untuk ' + String(item.namaPeserta) + ' ditandai Terkirim.');
            } catch (err) {
                showToast('danger', err && err.message ? err.message : 'Gagal mencatat log pengiriman Email.');
            } finally {
                window.SMV.setLoading(btn, false);
            }
        }

        async function togglePaymentStatus(item, btn) {
            window.SMV.setLoading(btn, true, 'Menyimpan...');
            try {
                const res = await window.SMV.fetchJson(apiUrl('payment'), {
                    module: currentModule,
                    id: item.id,
                }, 'POST');
                item.statusPembayaran = (res && res.statusPembayaran)
                    || (item.statusPembayaran === 'Lunas' ? 'Belum Lunas' : 'Lunas');
                applyFilters(false);
                showToast(
                    'success',
                    'Status pembayaran ' + String(item.namaPeserta) + ' diperbarui menjadi ' + item.statusPembayaran + '.'
                );
            } catch (err) {
                showToast('danger', err && err.message ? err.message : 'Gagal mengubah status pembayaran.');
            } finally {
                window.SMV.setLoading(btn, false);
            }
        }

        async function handleAddParticipant(event) {
            event.preventDefault();
            if (!addForm || !window.SMV.validateForm(addForm)) {
                return;
            }

            const namaPesertaInput = document.getElementById('addNamaPeserta');
            const namaBuInput = document.getElementById('addNamaBU');
            const nokaInput = document.getElementById('addNoka');
            const kodeVaInput = document.getElementById('addKodeVA');
            const nohpInput = document.getElementById('addNohp');
            const emailInput = document.getElementById('addEmail');
            const nilaiTagihanInput = document.getElementById('addNilaiTagihan');

            const row = {
                namaBU: (namaBuInput ? namaBuInput.value.trim() : '') || 'Badan Usaha Mandiri',
                noka: nokaInput ? nokaInput.value.trim() : '',
                namaPeserta: namaPesertaInput ? namaPesertaInput.value.trim() : '',
                kodeVA: kodeVaInput ? kodeVaInput.value.trim() : '',
                nohp: (nohpInput ? nohpInput.value : '').replace(/[^0-9]/g, ''),
                email: emailInput ? emailInput.value.trim() : '',
                nilaiTagihan: Math.max(0, parseExcelNominal(nilaiTagihanInput ? nilaiTagihanInput.value : 0)),
            };

            window.SMV.setLoading(btnSaveParticipant, true, 'Menyimpan...');
            try {
                await window.SMV.fetchJson(apiUrl('import'), {
                    module: currentModule,
                    rows: [row],
                }, 'POST');

                if (addModalEl && typeof window.bootstrap !== 'undefined') {
                    window.bootstrap.Modal.getOrCreateInstance(addModalEl).hide();
                }
                addForm.reset();
                await loadWorkspace();
                showToast('success', 'Data badan usaha / peserta berhasil ditambahkan.');
            } catch (err) {
                showToast('danger', err && err.message ? err.message : 'Gagal menyimpan data peserta.');
            } finally {
                window.SMV.setLoading(btnSaveParticipant, false);
            }
        }

        // Pengikatan Event
        if (excelInput) {
            excelInput.addEventListener('change', handleFileUpload);
        }
        if (btnDownloadSample) {
            btnDownloadSample.addEventListener('click', downloadSampleTemplate);
        }
        if (btnToggleEditor) {
            btnToggleEditor.addEventListener('click', toggleEditor);
        }
        if (btnSaveTemplate) {
            btnSaveTemplate.addEventListener('click', saveTemplateChanges);
        }
        if (btnResetTemplate) {
            btnResetTemplate.addEventListener('click', resetTemplateToDefault);
        }
        if (btnExport) {
            btnExport.addEventListener('click', exportReport);
        }
        if (btnReset) {
            btnReset.addEventListener('click', resetModuleData);
        }
        if (searchInput) {
            searchInput.addEventListener('input', function () {
                applyFilters(true);
            });
        }
        if (filterPesan) {
            filterPesan.addEventListener('change', function () {
                applyFilters(true);
            });
        }
        if (filterBayar) {
            filterBayar.addEventListener('change', function () {
                applyFilters(true);
            });
        }
        if (addForm) {
            addForm.addEventListener('submit', handleAddParticipant);
        }
        if (addModalEl) {
            addModalEl.addEventListener('shown.bs.modal', function () {
                const firstInput = document.getElementById('addNamaBU');
                if (firstInput) {
                    firstInput.focus();
                }
            });
            addModalEl.addEventListener('hidden.bs.modal', function () {
                if (addForm) {
                    addForm.reset();
                    addForm.querySelectorAll('.is-invalid').forEach(function (el) {
                        el.classList.remove('is-invalid');
                        el.removeAttribute('aria-invalid');
                    });
                    addForm.querySelectorAll('.smv-field-error').forEach(function (el) {
                        el.remove();
                    });
                }
            });
        }

        // Muat data awal workspace
        loadWorkspace();
    });

    // =========================================================================
    // 2. REKAP ALIHSEGMEN PPU BU (/pkp/rekap-bu)
    // =========================================================================
    document.addEventListener('DOMContentLoaded', function initRekapBuApp() {
        var appEl = document.getElementById('pkpRekapBuApp');
        if (!appEl) {
            return;
        }

        var config = parseJsonConfig('pkpRekapBuConfig');
        var apiBase = String(config.apiBase || '/pkp/api').replace(/\/+$/, '');
        var bulanList = config.bulanList || DEFAULT_BULAN_NAMES;

        var titleEl = document.getElementById('rekapBuTitle');
        var periodBadgeEl = document.getElementById('rekapBuPeriodBadge');
        var thBuHeaderEl = document.getElementById('thBuHeader');
        var bulanSelect = document.getElementById('rekapBuBulan');
        var tahunSelect = document.getElementById('rekapBuTahun');
        var saveStatusEl = document.getElementById('rekapBuSaveStatus');
        var inlineErrorEl = document.getElementById('rekapBuInlineError');
        var inlineErrorTextEl = document.getElementById('rekapBuInlineErrorText');
        var btnCloseError = document.getElementById('btnCloseRekapBuError');
        var btnReset = document.getElementById('btnResetRekapBu');
        var officerCountEl = document.getElementById('rekapBuOfficerCount');
        var tableBody = document.getElementById('rekapBuBody');
        var tableFoot = document.getElementById('rekapBuFoot');

        var activeTahun = Number((config.periode && config.periode.tahun) || (tahunSelect ? tahunSelect.value : new Date().getFullYear()));
        var activeBulan = Number((config.periode && config.periode.bulan) || (bulanSelect ? bulanSelect.value : (new Date().getMonth() + 1)));
        var officersStore = [];
        var loadSeq = 0;

        function apiUrl(action) {
            return apiBase + '/' + encodeURIComponent(action);
        }

        function showInlineError(msg) {
            if (!inlineErrorEl || !inlineErrorTextEl) {
                return;
            }
            inlineErrorTextEl.textContent = String(msg || 'Terjadi kesalahan saat memproses data.');
            inlineErrorEl.classList.remove('d-none');
        }

        function hideInlineError() {
            if (inlineErrorEl) {
                inlineErrorEl.classList.add('d-none');
            }
        }

        function syncBuPeriodHeaders(tahun, bulan) {
            var bulanNama = getBulanLabel(bulanList, bulan);
            if (titleEl) {
                titleEl.textContent = 'Rekap Alihsegmen PPU BU ' + String(tahun);
            }
            if (periodBadgeEl) {
                periodBadgeEl.textContent = bulanNama + ' ' + String(tahun);
            }
            if (thBuHeaderEl) {
                thBuHeaderEl.textContent = 'PENGIRIMAN WA BLAST EDUKASI PBPU MENUNGGAK ALIH SEGMEN PPU BU ('
                    + bulanNama.toUpperCase() + ' ' + String(tahun) + ')';
            }
        }

        function computeOfficerTotals(officer) {
            var m1 = parseNonNegativeInt(officer.m1);
            var m2 = parseNonNegativeInt(officer.m2);
            var m3 = parseNonNegativeInt(officer.m3);
            var m4 = parseNonNegativeInt(officer.m4);
            var m5 = parseNonNegativeInt(officer.m5);
            var totalSent = m1 + m2 + m3 + m4 + m5;
            var iuranVal = parseNonNegativeDecimal(officer.iuranBu);
            return {
                m1: m1,
                m2: m2,
                m3: m3,
                m4: m4,
                m5: m5,
                totalSent: totalSent,
                iuranVal: iuranVal,
            };
        }

        function updateOfficerRowCalculatedCells(tr, officer) {
            if (!tr || !tr._calcRefs) {
                return;
            }
            var calc = computeOfficerTotals(officer);
            var refs = tr._calcRefs;

            refs.tdTotal.textContent = String(calc.totalSent);

            refs.tdPersen.textContent = calc.totalSent > 0 ? '100%' : '0%';
            refs.tdPersen.className = 'text-center fw-bold smv-num '
                + (calc.totalSent > 0 ? 'text-success' : 'text-danger');

            refs.tdKet.replaceChildren(
                createBadge(
                    calc.totalSent > 0 ? 'smv-badge-success' : 'smv-badge-danger',
                    calc.totalSent > 0 ? 'Tercapai' : 'Tidak Tercapai'
                )
            );

            refs.iuranPreview.textContent = formatRupiah(calc.iuranVal);
        }

        function renderRekapBuFooter() {
            if (!tableFoot) {
                return;
            }
            if (officersStore.length === 0) {
                tableFoot.replaceChildren();
                return;
            }

            var grandTotalPesan = 0;
            var grandTotalIuran = 0;

            officersStore.forEach(function (officer) {
                var calc = computeOfficerTotals(officer);
                grandTotalPesan += calc.totalSent;
                grandTotalIuran += calc.iuranVal;
            });
            grandTotalIuran = Math.round(grandTotalIuran * 100) / 100;

            var tr = document.createElement('tr');

            var tdLabel = document.createElement('td');
            tdLabel.colSpan = 3;
            tdLabel.className = 'text-center';
            tdLabel.textContent = 'TOTAL HASIL CAPAIAN';

            var tdBlast = document.createElement('td');
            tdBlast.colSpan = 5;
            tdBlast.className = 'text-center';
            tdBlast.textContent = String(grandTotalPesan) + ' Peserta Terblast';

            var tdTotal = document.createElement('td');
            tdTotal.className = 'text-center smv-num';
            tdTotal.textContent = String(grandTotalPesan);

            var tdPersen = document.createElement('td');
            tdPersen.className = 'text-center smv-num';
            tdPersen.textContent = grandTotalPesan > 0 ? '100%' : '0%';

            var tdKet = document.createElement('td');
            tdKet.className = 'text-center';
            tdKet.textContent = '-';

            var tdIuran = document.createElement('td');
            tdIuran.className = 'text-end smv-num';
            tdIuran.textContent = formatRupiah(grandTotalIuran);

            tr.append(tdLabel, tdBlast, tdTotal, tdPersen, tdKet, tdIuran);
            tableFoot.replaceChildren(tr);
        }

        async function updateOfficerField(officer, field, inputEl, tr) {
            var prevVal = officer[field];
            var sanitizedDisplay;
            var payloadValue;

            if (field === 'target') {
                sanitizedDisplay = String(inputEl.value || '').trim().slice(0, 60);
                payloadValue = sanitizedDisplay;
                inputEl.value = sanitizedDisplay;
                officer.target = sanitizedDisplay;
            } else if (field === 'iuranBu') {
                var decVal = parseNonNegativeDecimal(inputEl.value);
                sanitizedDisplay = formatEditableDecimal(decVal);
                payloadValue = decVal.toFixed(2);
                inputEl.value = sanitizedDisplay;
                officer.iuranBu = payloadValue;
            } else {
                var intVal = parseNonNegativeInt(inputEl.value);
                sanitizedDisplay = String(intVal);
                payloadValue = intVal;
                inputEl.value = sanitizedDisplay;
                officer[field] = intVal;
            }

            updateOfficerRowCalculatedCells(tr, officer);
            renderRekapBuFooter();
            hideInlineError();
            setSaveStatus(saveStatusEl, 'saving', 'Menyimpan...');

            try {
                var res = await window.SMV.fetchJson(apiUrl('officer_update'), {
                    id: officer.id,
                    tahun: activeTahun,
                    bulan: activeBulan,
                    field: field,
                    value: payloadValue,
                }, 'POST');

                if (res && Object.prototype.hasOwnProperty.call(res, 'value')) {
                    officer[field] = res.value;
                    if (field === 'iuranBu') {
                        inputEl.value = formatEditableDecimal(res.value);
                    } else if (field === 'target') {
                        inputEl.value = String(res.value || '');
                    } else {
                        inputEl.value = String(parseNonNegativeInt(res.value));
                    }
                    updateOfficerRowCalculatedCells(tr, officer);
                    renderRekapBuFooter();
                }

                if (tr) {
                    tr.classList.add('is-saved');
                    window.setTimeout(function () {
                        tr.classList.remove('is-saved');
                    }, 1200);
                }
                setSaveStatus(saveStatusEl, 'saved', 'Tersimpan');
            } catch (err) {
                officer[field] = prevVal;
                if (field === 'iuranBu') {
                    inputEl.value = formatEditableDecimal(prevVal);
                } else if (field === 'target') {
                    inputEl.value = String(prevVal || '');
                } else {
                    inputEl.value = String(parseNonNegativeInt(prevVal));
                }
                updateOfficerRowCalculatedCells(tr, officer);
                renderRekapBuFooter();

                var msg = err && err.message ? err.message : 'Gagal menyimpan perubahan.';
                setSaveStatus(saveStatusEl, 'error', 'Gagal menyimpan');
                showInlineError(msg);
            }
        }

        function renderRekapBuTable() {
            if (!tableBody) {
                return;
            }

            syncBuPeriodHeaders(activeTahun, activeBulan);

            if (officersStore.length === 0) {
                var emptyTr = document.createElement('tr');
                var emptyTd = document.createElement('td');
                emptyTd.colSpan = 12;

                var emptyWrap = document.createElement('div');
                emptyWrap.className = 'smv-empty';
                var icon = document.createElement('i');
                icon.className = 'fa-solid fa-users-slash';
                icon.setAttribute('aria-hidden', 'true');
                var title = document.createElement('h3');
                title.className = 'h6 fw-bold mb-1';
                title.textContent = 'Belum ada petugas telekolekting aktif';
                var desc = document.createElement('p');
                desc.className = 'small text-muted mb-0';
                desc.textContent = 'Tambahkan data petugas pada tabel officers atau jalankan seeder demo untuk menampilkan rekap.';
                emptyWrap.append(icon, title, desc);
                emptyTd.appendChild(emptyWrap);
                emptyTr.appendChild(emptyTd);
                tableBody.replaceChildren(emptyTr);
                renderRekapBuFooter();
                return;
            }

            var fragment = document.createDocumentFragment();
            var weekFields = ['m1', 'm2', 'm3', 'm4', 'm5'];

            officersStore.forEach(function (officer, idx) {
                var tr = document.createElement('tr');

                // 1. No
                var tdNo = document.createElement('td');
                tdNo.className = 'smv-col-num text-muted fw-semibold';
                tdNo.textContent = String(idx + 1);
                tr.appendChild(tdNo);

                // 2. Nama & Jabatan
                var tdNama = document.createElement('td');
                var namaDiv = document.createElement('div');
                namaDiv.className = 'fw-bold text-dark';
                namaDiv.textContent = String(officer.nama || '-');
                var jabDiv = document.createElement('div');
                jabDiv.className = 'small text-muted';
                jabDiv.textContent = String(officer.jabatan || '-');
                tdNama.append(namaDiv, jabDiv);
                tr.appendChild(tdNama);

                // 3. Target WA / Hari
                var tdTarget = document.createElement('td');
                tdTarget.className = 'text-center';
                var targetInput = document.createElement('input');
                targetInput.type = 'text';
                targetInput.maxLength = 60;
                targetInput.className = 'form-control form-control-sm smv-rekap-input-text';
                targetInput.value = String(officer.target || 'Target: 15/Hr');
                targetInput.setAttribute('aria-label', 'Target WA per hari untuk ' + String(officer.nama || 'petugas'));
                targetInput.addEventListener('change', function () {
                    updateOfficerField(officer, 'target', targetInput, tr);
                });
                tdTarget.appendChild(targetInput);
                tr.appendChild(tdTarget);

                // 4-8. M1-M5
                weekFields.forEach(function (fieldKey) {
                    var tdWeek = document.createElement('td');
                    tdWeek.className = 'text-center';
                    var weekInput = document.createElement('input');
                    weekInput.type = 'number';
                    weekInput.min = '0';
                    weekInput.step = '1';
                    weekInput.className = 'form-control form-control-sm text-center smv-num smv-rekap-input-num';
                    weekInput.value = String(parseNonNegativeInt(officer[fieldKey]));
                    weekInput.setAttribute(
                        'aria-label',
                        fieldKey.toUpperCase() + ' untuk ' + String(officer.nama || 'petugas')
                    );
                    weekInput.addEventListener('change', function () {
                        updateOfficerField(officer, fieldKey, weekInput, tr);
                    });
                    tdWeek.appendChild(weekInput);
                    tr.appendChild(tdWeek);
                });

                // 9. Total
                var tdTotal = document.createElement('td');
                tdTotal.className = 'text-center fw-bold bg-light smv-num';

                // 10. Persentase Capaian
                var tdPersen = document.createElement('td');
                tdPersen.className = 'text-center fw-bold smv-num';

                // 11. Keterangan
                var tdKet = document.createElement('td');
                tdKet.className = 'text-center';

                // 12. Iuran Terkumpul
                var tdIuran = document.createElement('td');
                tdIuran.className = 'text-end';
                var iuranInput = document.createElement('input');
                iuranInput.type = 'number';
                iuranInput.min = '0';
                iuranInput.step = '0.01';
                iuranInput.className = 'form-control form-control-sm text-end fw-bold smv-num smv-rekap-input-money';
                iuranInput.value = formatEditableDecimal(officer.iuranBu);
                iuranInput.setAttribute(
                    'aria-label',
                    'Iuran terkumpul untuk ' + String(officer.nama || 'petugas')
                );
                iuranInput.addEventListener('change', function () {
                    updateOfficerField(officer, 'iuranBu', iuranInput, tr);
                });
                var iuranPreview = document.createElement('div');
                iuranPreview.className = 'small text-muted smv-num mt-1';
                tdIuran.append(iuranInput, iuranPreview);

                tr.append(tdTotal, tdPersen, tdKet, tdIuran);
                tr._calcRefs = {
                    tdTotal: tdTotal,
                    tdPersen: tdPersen,
                    tdKet: tdKet,
                    iuranPreview: iuranPreview,
                };

                updateOfficerRowCalculatedCells(tr, officer);
                fragment.appendChild(tr);
            });

            tableBody.replaceChildren(fragment);
            renderRekapBuFooter();
        }

        async function loadRekapBu() {
            var currentSeq = ++loadSeq;
            activeTahun = tahunSelect ? Number(tahunSelect.value) : activeTahun;
            activeBulan = bulanSelect ? Number(bulanSelect.value) : activeBulan;

            syncBuPeriodHeaders(activeTahun, activeBulan);
            hideInlineError();

            if (tableBody) {
                tableBody.replaceChildren(buildSkeletonRows(5, 12));
            }
            if (tableFoot) {
                tableFoot.replaceChildren();
            }
            if (officerCountEl) {
                officerCountEl.textContent = 'Memuat data periode...';
            }
            setSaveStatus(saveStatusEl, 'saving', 'Memuat...');

            try {
                var query = '?module=siblast&tahun=' + encodeURIComponent(activeTahun)
                    + '&bulan=' + encodeURIComponent(activeBulan);
                var result = await window.SMV.fetchJson(apiUrl('load') + query, null, 'GET');
                if (currentSeq !== loadSeq) {
                    return;
                }

                officersStore = Array.isArray(result.officers)
                    ? result.officers.map(function (item) {
                        return Object.assign({}, item, {
                            id: Number(item.id),
                        });
                    })
                    : [];

                if (officerCountEl) {
                    officerCountEl.textContent = String(officersStore.length) + ' Petugas Aktif';
                }
                if (btnReset) {
                    btnReset.disabled = officersStore.length === 0;
                }

                renderRekapBuTable();
                setSaveStatus(saveStatusEl, 'saved', 'Periode dimuat');
            } catch (err) {
                if (currentSeq !== loadSeq) {
                    return;
                }
                var msg = err && err.message ? err.message : 'Gagal memuat data Rekap PPU BU.';
                if (tableBody) {
                    tableBody.replaceChildren(buildErrorRow(12, msg, loadRekapBu));
                }
                if (officerCountEl) {
                    officerCountEl.textContent = 'Gagal memuat data';
                }
                setSaveStatus(saveStatusEl, 'error', 'Gagal memuat');
                showInlineError(msg);
            }
        }

        function resetRekapBuData() {
            if (officersStore.length === 0 || !window.SMV || typeof window.SMV.confirm !== 'function') {
                return;
            }
            var bulanNama = getBulanLabel(bulanList, activeBulan);
            window.SMV.confirm({
                title: 'Reset Isian M1–M5 Rekap PPU BU',
                message: 'Reset seluruh isian mingguan M1–M5 pada periode ' + bulanNama + ' ' + String(activeTahun) + ' menjadi 0?',
                confirmLabel: 'Ya, Reset ke 0',
                variant: 'warning',
                onConfirm: async function (modal, okBtn) {
                    window.SMV.setLoading(okBtn, true, 'Mereset...');
                    setSaveStatus(saveStatusEl, 'saving', 'Mereset M1–M5...');
                    hideInlineError();

                    try {
                        var fields = ['m1', 'm2', 'm3', 'm4', 'm5'];
                        for (var i = 0; i < officersStore.length; i++) {
                            var officer = officersStore[i];
                            for (var j = 0; j < fields.length; j++) {
                                var f = fields[j];
                                await window.SMV.fetchJson(apiUrl('officer_update'), {
                                    id: officer.id,
                                    tahun: activeTahun,
                                    bulan: activeBulan,
                                    field: f,
                                    value: 0,
                                }, 'POST');
                                officer[f] = 0;
                            }
                        }

                        renderRekapBuTable();
                        modal.hide();
                        setSaveStatus(saveStatusEl, 'saved', 'Tersimpan');
                        window.SMV.toast('success', 'Seluruh isian M1–M5 periode ' + bulanNama + ' ' + String(activeTahun) + ' berhasil direset ke 0.');
                    } catch (err) {
                        var msg = err && err.message ? err.message : 'Gagal mereset data Rekap PPU BU.';
                        setSaveStatus(saveStatusEl, 'error', 'Gagal reset');
                        showInlineError(msg);
                        window.SMV.toast('danger', msg);
                    } finally {
                        window.SMV.setLoading(okBtn, false);
                    }
                },
            });
        }

        if (bulanSelect) {
            bulanSelect.addEventListener('change', loadRekapBu);
        }
        if (tahunSelect) {
            tahunSelect.addEventListener('change', loadRekapBu);
        }
        if (btnReset) {
            btnReset.addEventListener('click', resetRekapBuData);
        }
        if (btnCloseError) {
            btnCloseError.addEventListener('click', hideInlineError);
        }

        loadRekapBu();
    });

    // =========================================================================
    // 3. REKAP ALIHSEGMEN PPU PN (/pkp/rekap-pn)
    // =========================================================================
    document.addEventListener('DOMContentLoaded', function initRekapPnApp() {
        var appEl = document.getElementById('pkpRekapPnApp');
        if (!appEl) {
            return;
        }

        var config = parseJsonConfig('pkpRekapPnConfig');
        var apiBase = String(config.apiBase || '/pkp/api').replace(/\/+$/, '');
        var bulanList = config.bulanList || DEFAULT_BULAN_NAMES;

        var titleEl = document.getElementById('rekapPnTitle');
        var periodBadgeEl = document.getElementById('rekapPnPeriodBadge');
        var thPnHeaderEl = document.getElementById('thPnHeader');
        var bulanSelect = document.getElementById('rekapPnBulan');
        var tahunSelect = document.getElementById('rekapPnTahun');
        var saveStatusEl = document.getElementById('rekapPnSaveStatus');
        var inlineErrorEl = document.getElementById('rekapPnInlineError');
        var inlineErrorTextEl = document.getElementById('rekapPnInlineErrorText');
        var btnCloseError = document.getElementById('btnCloseRekapPnError');
        var btnReset = document.getElementById('btnResetRekapPn');
        var metaStatusEl = document.getElementById('rekapPnMetaStatus');
        var tableBody = document.getElementById('rekapPnBody');
        var tableFoot = document.getElementById('rekapPnFoot');

        var activeTahun = Number((config.periode && config.periode.tahun) || (tahunSelect ? tahunSelect.value : new Date().getFullYear()));
        var activeBulan = Number((config.periode && config.periode.bulan) || (bulanSelect ? bulanSelect.value : (new Date().getMonth() + 1)));
        var pnStore = {
            tahun: activeTahun,
            bulan: activeBulan,
            penerimaanLalu: '0.00',
            dataPeserta: 0,
            m1: 0,
            m2: 0,
            m3: 0,
            m4: 0,
            m5: 0,
            penerimaanIni: '0.00',
        };
        var primaryOfficerName = 'Petugas PKP';
        var loadSeq = 0;

        function apiUrl(action) {
            return apiBase + '/' + encodeURIComponent(action);
        }

        function showInlineError(msg) {
            if (!inlineErrorEl || !inlineErrorTextEl) {
                return;
            }
            inlineErrorTextEl.textContent = String(msg || 'Terjadi kesalahan saat menyimpan data.');
            inlineErrorEl.classList.remove('d-none');
        }

        function hideInlineError() {
            if (inlineErrorEl) {
                inlineErrorEl.classList.add('d-none');
            }
        }

        function syncPnPeriodHeaders(tahun, bulan) {
            var bulanNama = getBulanLabel(bulanList, bulan);
            if (titleEl) {
                titleEl.textContent = 'Rekap Alihsegmen PPU PN ' + String(tahun);
            }
            if (periodBadgeEl) {
                periodBadgeEl.textContent = bulanNama + ' ' + String(tahun);
            }
            if (thPnHeaderEl) {
                thPnHeaderEl.textContent = 'PENGIRIMAN WA ALIHSEGMEN PPU PN (BULAN '
                    + bulanNama.toUpperCase() + ' ' + String(tahun) + ')';
            }
        }

        function computePnTotals() {
            var m1 = parseNonNegativeInt(pnStore.m1);
            var m2 = parseNonNegativeInt(pnStore.m2);
            var m3 = parseNonNegativeInt(pnStore.m3);
            var m4 = parseNonNegativeInt(pnStore.m4);
            var m5 = parseNonNegativeInt(pnStore.m5);
            var totalSent = m1 + m2 + m3 + m4 + m5;
            var dataPeserta = parseNonNegativeInt(pnStore.dataPeserta);
            var sisaData = dataPeserta - totalSent;
            var penerimaanLalu = parseNonNegativeDecimal(pnStore.penerimaanLalu);
            var penerimaanIni = parseNonNegativeDecimal(pnStore.penerimaanIni);
            var totalAkumulasi = Math.round((penerimaanLalu + penerimaanIni) * 100) / 100;

            return {
                m1: m1,
                m2: m2,
                m3: m3,
                m4: m4,
                m5: m5,
                totalSent: totalSent,
                dataPeserta: dataPeserta,
                sisaData: sisaData,
                penerimaanLalu: penerimaanLalu,
                penerimaanIni: penerimaanIni,
                totalAkumulasi: totalAkumulasi,
            };
        }

        function renderRekapPnFooter() {
            if (!tableFoot) {
                return;
            }
            var calc = computePnTotals();
            var tr = document.createElement('tr');

            var tdLabel = document.createElement('td');
            tdLabel.colSpan = 2;
            tdLabel.className = 'text-center';
            tdLabel.textContent = 'TOTAL HASIL CAPAIAN PPU PN';

            var tdLalu = document.createElement('td');
            tdLalu.className = 'text-end smv-num';
            tdLalu.textContent = formatRupiah(calc.penerimaanLalu);

            var tdPeserta = document.createElement('td');
            tdPeserta.className = 'text-center smv-num';
            tdPeserta.textContent = String(calc.dataPeserta);

            var tdBlast = document.createElement('td');
            tdBlast.colSpan = 5;
            tdBlast.className = 'text-center';
            tdBlast.textContent = String(calc.totalSent) + ' Peserta Terblast';

            var tdTotal = document.createElement('td');
            tdTotal.className = 'text-center smv-num';
            tdTotal.textContent = String(calc.totalSent);

            var tdSisa = document.createElement('td');
            tdSisa.className = 'text-center smv-num';
            tdSisa.textContent = calc.sisaData <= 0 ? '-' : String(calc.sisaData);

            var tdIni = document.createElement('td');
            tdIni.className = 'text-end smv-num';
            tdIni.textContent = formatRupiah(calc.penerimaanIni);

            var tdAkum = document.createElement('td');
            tdAkum.className = 'text-end smv-num';
            tdAkum.textContent = formatRupiah(calc.totalAkumulasi);

            tr.append(tdLabel, tdLalu, tdPeserta, tdBlast, tdTotal, tdSisa, tdIni, tdAkum);
            tableFoot.replaceChildren(tr);
        }

        function updatePnCalculatedCells(tr) {
            if (!tr || !tr._calcRefs) {
                return;
            }
            var calc = computePnTotals();
            var refs = tr._calcRefs;

            refs.laluPreview.textContent = formatRupiah(calc.penerimaanLalu);
            refs.iniPreview.textContent = formatRupiah(calc.penerimaanIni);
            refs.tdTotal.textContent = String(calc.totalSent);

            if (calc.sisaData <= 0) {
                refs.tdSisa.replaceChildren(createBadge('smv-badge-neutral', 'Data habis'));
            } else {
                refs.tdSisa.replaceChildren(createBadge('smv-badge-warning', String(calc.sisaData)));
            }

            refs.tdAkum.textContent = formatRupiah(calc.totalAkumulasi);
        }

        async function updatePnField(field, inputEl, tr) {
            var isMoney = field === 'penerimaanLalu' || field === 'penerimaanIni';
            var prevVal = pnStore[field];
            var payloadValue;

            if (isMoney) {
                var decVal = parseNonNegativeDecimal(inputEl.value);
                payloadValue = decVal.toFixed(2);
                inputEl.value = formatEditableDecimal(decVal);
                pnStore[field] = payloadValue;
            } else {
                var intVal = parseNonNegativeInt(inputEl.value);
                payloadValue = intVal;
                inputEl.value = String(intVal);
                pnStore[field] = intVal;
            }

            updatePnCalculatedCells(tr);
            renderRekapPnFooter();
            hideInlineError();
            setSaveStatus(saveStatusEl, 'saving', 'Menyimpan...');

            try {
                var res = await window.SMV.fetchJson(apiUrl('pn_update'), {
                    tahun: activeTahun,
                    bulan: activeBulan,
                    field: field,
                    value: payloadValue,
                }, 'POST');

                if (res && Object.prototype.hasOwnProperty.call(res, 'value')) {
                    pnStore[field] = res.value;
                    inputEl.value = isMoney
                        ? formatEditableDecimal(res.value)
                        : String(parseNonNegativeInt(res.value));
                    updatePnCalculatedCells(tr);
                    renderRekapPnFooter();
                }

                if (tr) {
                    tr.classList.add('is-saved');
                    window.setTimeout(function () {
                        tr.classList.remove('is-saved');
                    }, 1200);
                }
                setSaveStatus(saveStatusEl, 'saved', 'Tersimpan');
            } catch (err) {
                pnStore[field] = prevVal;
                inputEl.value = isMoney
                    ? formatEditableDecimal(prevVal)
                    : String(parseNonNegativeInt(prevVal));
                updatePnCalculatedCells(tr);
                renderRekapPnFooter();

                var msg = err && err.message ? err.message : 'Gagal menyimpan perubahan Rekap PPU PN.';
                setSaveStatus(saveStatusEl, 'error', 'Gagal menyimpan');
                showInlineError(msg);
            }
        }

        function renderRekapPnTable() {
            if (!tableBody) {
                return;
            }

            syncPnPeriodHeaders(activeTahun, activeBulan);

            var tr = document.createElement('tr');

            // 1. No
            var tdNo = document.createElement('td');
            tdNo.className = 'smv-col-num text-muted fw-semibold';
            tdNo.textContent = '1';
            tr.appendChild(tdNo);

            // 2. Nama Telekolekting
            var tdNama = document.createElement('td');
            tdNama.className = 'fw-bold text-dark';
            tdNama.textContent = 'KC Makassar (' + primaryOfficerName + ')';
            tr.appendChild(tdNama);

            // 3. Penerimaan s/d Bulan Lalu
            var tdLalu = document.createElement('td');
            tdLalu.className = 'text-end';
            var laluInput = document.createElement('input');
            laluInput.type = 'number';
            laluInput.min = '0';
            laluInput.step = '0.01';
            laluInput.className = 'form-control form-control-sm text-end fw-bold smv-num smv-rekap-input-money';
            laluInput.value = formatEditableDecimal(pnStore.penerimaanLalu);
            laluInput.setAttribute('aria-label', 'Penerimaan sampai dengan bulan lalu');
            laluInput.addEventListener('change', function () {
                updatePnField('penerimaanLalu', laluInput, tr);
            });
            var laluPreview = document.createElement('div');
            laluPreview.className = 'small text-muted smv-num mt-1';
            tdLalu.append(laluInput, laluPreview);
            tr.appendChild(tdLalu);

            // 4. Data Peserta
            var tdPeserta = document.createElement('td');
            tdPeserta.className = 'text-center';
            var pesertaInput = document.createElement('input');
            pesertaInput.type = 'number';
            pesertaInput.min = '0';
            pesertaInput.step = '1';
            pesertaInput.className = 'form-control form-control-sm text-center fw-bold smv-num smv-rekap-input-num';
            pesertaInput.value = String(parseNonNegativeInt(pnStore.dataPeserta));
            pesertaInput.setAttribute('aria-label', 'Jumlah data peserta PPU PN');
            pesertaInput.addEventListener('change', function () {
                updatePnField('dataPeserta', pesertaInput, tr);
            });
            tdPeserta.appendChild(pesertaInput);
            tr.appendChild(tdPeserta);

            // 5-9. M1-M5
            ['m1', 'm2', 'm3', 'm4', 'm5'].forEach(function (fieldKey) {
                var tdWeek = document.createElement('td');
                tdWeek.className = 'text-center';
                var weekInput = document.createElement('input');
                weekInput.type = 'number';
                weekInput.min = '0';
                weekInput.step = '1';
                weekInput.className = 'form-control form-control-sm text-center smv-num smv-rekap-input-num';
                weekInput.value = String(parseNonNegativeInt(pnStore[fieldKey]));
                weekInput.setAttribute('aria-label', 'Jumlah kirim ' + fieldKey.toUpperCase() + ' PPU PN');
                weekInput.addEventListener('change', function () {
                    updatePnField(fieldKey, weekInput, tr);
                });
                tdWeek.appendChild(weekInput);
                tr.appendChild(tdWeek);
            });

            // 10. Total
            var tdTotal = document.createElement('td');
            tdTotal.className = 'text-center fw-bold bg-light smv-num';

            // 11. Sisa Data Peserta
            var tdSisa = document.createElement('td');
            tdSisa.className = 'text-center smv-num';

            // 12. Penerimaan Bulan Ini
            var tdIni = document.createElement('td');
            tdIni.className = 'text-end';
            var iniInput = document.createElement('input');
            iniInput.type = 'number';
            iniInput.min = '0';
            iniInput.step = '0.01';
            iniInput.className = 'form-control form-control-sm text-end fw-bold smv-num smv-rekap-input-money';
            iniInput.value = formatEditableDecimal(pnStore.penerimaanIni);
            iniInput.setAttribute('aria-label', 'Penerimaan bulan ini');
            iniInput.addEventListener('change', function () {
                updatePnField('penerimaanIni', iniInput, tr);
            });
            var iniPreview = document.createElement('div');
            iniPreview.className = 'small text-muted smv-num mt-1';
            tdIni.append(iniInput, iniPreview);

            // 13. Penerimaan Akumulasi Total
            var tdAkum = document.createElement('td');
            tdAkum.className = 'text-end fw-bold text-success smv-num text-nowrap';

            tr.append(tdTotal, tdSisa, tdIni, tdAkum);
            tr._calcRefs = {
                laluPreview: laluPreview,
                iniPreview: iniPreview,
                tdTotal: tdTotal,
                tdSisa: tdSisa,
                tdAkum: tdAkum,
            };

            updatePnCalculatedCells(tr);
            tableBody.replaceChildren(tr);
            renderRekapPnFooter();
        }

        async function loadRekapPn() {
            var currentSeq = ++loadSeq;
            activeTahun = tahunSelect ? Number(tahunSelect.value) : activeTahun;
            activeBulan = bulanSelect ? Number(bulanSelect.value) : activeBulan;

            syncPnPeriodHeaders(activeTahun, activeBulan);
            hideInlineError();

            if (tableBody) {
                tableBody.replaceChildren(buildSkeletonRows(2, 13));
            }
            if (tableFoot) {
                tableFoot.replaceChildren();
            }
            if (metaStatusEl) {
                metaStatusEl.textContent = 'Memuat data periode...';
            }
            setSaveStatus(saveStatusEl, 'saving', 'Memuat...');

            try {
                var query = '?module=siblast&tahun=' + encodeURIComponent(activeTahun)
                    + '&bulan=' + encodeURIComponent(activeBulan);
                var result = await window.SMV.fetchJson(apiUrl('load') + query, null, 'GET');
                if (currentSeq !== loadSeq) {
                    return;
                }

                var officers = Array.isArray(result.officers) ? result.officers : [];
                primaryOfficerName = officers.length > 0 && officers[0].nama
                    ? String(officers[0].nama)
                    : 'Petugas PKP';

                pnStore = Object.assign({
                    tahun: activeTahun,
                    bulan: activeBulan,
                    penerimaanLalu: '0.00',
                    dataPeserta: 0,
                    m1: 0,
                    m2: 0,
                    m3: 0,
                    m4: 0,
                    m5: 0,
                    penerimaanIni: '0.00',
                }, result.pn || {});

                var bulanNama = getBulanLabel(bulanList, activeBulan);
                if (metaStatusEl) {
                    metaStatusEl.textContent = 'Periode ' + bulanNama + ' ' + String(activeTahun);
                }

                renderRekapPnTable();
                setSaveStatus(saveStatusEl, 'saved', 'Periode dimuat');
            } catch (err) {
                if (currentSeq !== loadSeq) {
                    return;
                }
                var msg = err && err.message ? err.message : 'Gagal memuat data Rekap PPU PN.';
                if (tableBody) {
                    tableBody.replaceChildren(buildErrorRow(13, msg, loadRekapPn));
                }
                if (metaStatusEl) {
                    metaStatusEl.textContent = 'Gagal memuat data';
                }
                setSaveStatus(saveStatusEl, 'error', 'Gagal memuat');
                showInlineError(msg);
            }
        }

        function resetRekapPnData() {
            if (!window.SMV || typeof window.SMV.confirm !== 'function') {
                return;
            }
            var bulanNama = getBulanLabel(bulanList, activeBulan);
            window.SMV.confirm({
                title: 'Reset Isian Rekap PPU PN',
                message: 'Reset seluruh data isian Rekap PPU PN periode ' + bulanNama + ' ' + String(activeTahun) + ' menjadi 0?',
                confirmLabel: 'Ya, Reset ke 0',
                variant: 'warning',
                onConfirm: async function (modal, okBtn) {
                    window.SMV.setLoading(okBtn, true, 'Mereset...');
                    setSaveStatus(saveStatusEl, 'saving', 'Mereset isian PN...');
                    hideInlineError();

                    try {
                        var resetFields = [
                            { field: 'penerimaanLalu', value: '0.00' },
                            { field: 'dataPeserta', value: 0 },
                            { field: 'm1', value: 0 },
                            { field: 'm2', value: 0 },
                            { field: 'm3', value: 0 },
                            { field: 'm4', value: 0 },
                            { field: 'm5', value: 0 },
                            { field: 'penerimaanIni', value: '0.00' },
                        ];

                        for (var i = 0; i < resetFields.length; i++) {
                            var entry = resetFields[i];
                            await window.SMV.fetchJson(apiUrl('pn_update'), {
                                tahun: activeTahun,
                                bulan: activeBulan,
                                field: entry.field,
                                value: entry.value,
                            }, 'POST');
                            pnStore[entry.field] = entry.value;
                        }

                        renderRekapPnTable();
                        modal.hide();
                        setSaveStatus(saveStatusEl, 'saved', 'Tersimpan');
                        window.SMV.toast('success', 'Isian Rekap PPU PN periode ' + bulanNama + ' ' + String(activeTahun) + ' berhasil direset ke 0.');
                    } catch (err) {
                        var msg = err && err.message ? err.message : 'Gagal mereset data Rekap PPU PN.';
                        setSaveStatus(saveStatusEl, 'error', 'Gagal reset');
                        showInlineError(msg);
                        window.SMV.toast('danger', msg);
                    } finally {
                        window.SMV.setLoading(okBtn, false);
                    }
                },
            });
        }

        if (bulanSelect) {
            bulanSelect.addEventListener('change', loadRekapPn);
        }
        if (tahunSelect) {
            tahunSelect.addEventListener('change', loadRekapPn);
        }
        if (btnReset) {
            btnReset.addEventListener('click', resetRekapPnData);
        }
        if (btnCloseError) {
            btnCloseError.addEventListener('click', hideInlineError);
        }

        loadRekapPn();
    });

    // =========================================================================
    // 4. MENU LUNAS LINTAS 3 SUB-MODUL (/pkp/lunas)
    // =========================================================================
    document.addEventListener('DOMContentLoaded', function initLunasApp() {
        var appEl = document.getElementById('pkpLunasApp');
        if (!appEl) {
            return;
        }

        var config = parseJsonConfig('pkpLunasConfig');
        var apiBase = String(config.apiBase || '/pkp/api').replace(/\/+$/, '');
        var pageSize = Math.max(1, Number(config.pageSize) || 25);

        var totalRupiahEl = document.getElementById('lunasTotalRupiah');
        var totalCountEl = document.getElementById('lunasTotalCount');
        var sumSiblastNomEl = document.getElementById('lunasSumSiblastNominal');
        var sumSiblastCntEl = document.getElementById('lunasSumSiblastCount');
        var sumAutodebitNomEl = document.getElementById('lunasSumAutodebitNominal');
        var sumAutodebitCntEl = document.getElementById('lunasSumAutodebitCount');
        var sumRehabNomEl = document.getElementById('lunasSumRehabNominal');
        var sumRehabCntEl = document.getElementById('lunasSumRehabCount');
        var resultCountEl = document.getElementById('lunasResultCount');

        var searchInput = document.getElementById('lunasSearchInput');
        var moduleFilter = document.getElementById('lunasModuleFilter');
        var btnRefresh = document.getElementById('btnRefreshLunas');
        var tableBody = document.getElementById('lunasTableBody');
        var paginationEl = document.getElementById('lunasPagination');

        var lunasItems = [];
        var currentPage = 1;
        var loadSeq = 0;
        var searchTimer = null;

        function apiUrl(action) {
            return apiBase + '/' + encodeURIComponent(action);
        }

        function getModuleBadgeMeta(moduleKey, moduleLabel) {
            var key = String(moduleKey || '').toLowerCase();
            if (key === 'siblast') {
                return { badgeClass: 'smv-badge-success', label: moduleLabel || 'SiBlast-WE' };
            }
            if (key === 'autodebit') {
                return { badgeClass: 'smv-badge-info', label: moduleLabel || 'AutoDebit' };
            }
            if (key === 'rehab') {
                return { badgeClass: 'smv-badge-neutral', label: moduleLabel || 'REHAB' };
            }
            return { badgeClass: 'smv-badge-neutral', label: moduleLabel || key.toUpperCase() || '-' };
        }

        function updateSummaryCards(data) {
            var totalNominal = parseNonNegativeDecimal(data && data.totalNominal ? data.totalNominal : 0);
            var totalCount = Number(data && data.count ? data.count : 0);

            if (totalRupiahEl) {
                totalRupiahEl.textContent = formatRupiah(totalNominal);
            }
            if (totalCountEl) {
                totalCountEl.textContent = String(totalCount) + ' Peserta Lunas';
            }

            var byModule = (data && data.summaryByModule) || {};
            var sib = byModule.siblast || { count: 0, totalNominal: '0.00' };
            var aut = byModule.autodebit || { count: 0, totalNominal: '0.00' };
            var reh = byModule.rehab || { count: 0, totalNominal: '0.00' };

            if (sumSiblastNomEl) {
                sumSiblastNomEl.textContent = formatRupiah(parseNonNegativeDecimal(sib.totalNominal));
            }
            if (sumSiblastCntEl) {
                sumSiblastCntEl.textContent = String(Number(sib.count) || 0) + ' Peserta';
            }
            if (sumAutodebitNomEl) {
                sumAutodebitNomEl.textContent = formatRupiah(parseNonNegativeDecimal(aut.totalNominal));
            }
            if (sumAutodebitCntEl) {
                sumAutodebitCntEl.textContent = String(Number(aut.count) || 0) + ' Peserta';
            }
            if (sumRehabNomEl) {
                sumRehabNomEl.textContent = formatRupiah(parseNonNegativeDecimal(reh.totalNominal));
            }
            if (sumRehabCntEl) {
                sumRehabCntEl.textContent = String(Number(reh.count) || 0) + ' Peserta';
            }
        }

        function confirmCancelLunas(item) {
            if (!window.SMV || typeof window.SMV.confirm !== 'function') {
                return;
            }
            var modMeta = getModuleBadgeMeta(item.moduleKey, item.moduleLabel);
            window.SMV.confirm({
                title: 'Batalkan Status Lunas',
                message: 'Batalkan status lunas untuk "' + String(item.namaPeserta || 'peserta')
                    + '" pada sub-modul ' + modMeta.label + '?',
                confirmLabel: 'Ya, Batalkan Lunas',
                variant: 'danger',
                onConfirm: async function (modal, okBtn) {
                    window.SMV.setLoading(okBtn, true, 'Memproses...');
                    try {
                        await window.SMV.fetchJson(apiUrl('payment'), {
                            module: item.moduleKey,
                            id: item.id,
                        }, 'POST');
                        modal.hide();
                        window.SMV.toast(
                            'success',
                            'Status lunas untuk ' + String(item.namaPeserta || 'peserta') + ' berhasil dibatalkan.'
                        );
                        await loadLunas(false);
                    } catch (err) {
                        var msg = err && err.message ? err.message : 'Gagal membatalkan status lunas.';
                        window.SMV.toast('danger', msg);
                    } finally {
                        window.SMV.setLoading(okBtn, false);
                    }
                },
            });
        }

        function buildEmptyLunasRow() {
            var tr = document.createElement('tr');
            var td = document.createElement('td');
            td.colSpan = 8;

            var wrap = document.createElement('div');
            wrap.className = 'smv-empty';

            var hasFilter = (moduleFilter && moduleFilter.value !== 'all')
                || (searchInput && searchInput.value.trim() !== '');

            var icon = document.createElement('i');
            icon.className = hasFilter ? 'fa-solid fa-filter-circle-xmark' : 'fa-solid fa-circle-check';
            icon.setAttribute('aria-hidden', 'true');

            var title = document.createElement('h3');
            title.className = 'h6 fw-bold mb-1';
            title.textContent = hasFilter
                ? 'Tidak ada peserta lunas yang cocok dengan filter'
                : 'Belum ada peserta berstatus Lunas';

            var desc = document.createElement('p');
            desc.className = 'small text-muted mb-3';
            desc.textContent = hasFilter
                ? 'Coba ubah sub-modul atau kata kunci pencarian untuk melihat data pelunasan lain.'
                : 'Tandai peserta sebagai Lunas pada modul SiBlast-WE, AutoDebit, atau REHAB agar tampil di daftar ini.';

            wrap.append(icon, title, desc);

            if (hasFilter) {
                var resetBtn = document.createElement('button');
                resetBtn.type = 'button';
                resetBtn.className = 'smv-btn smv-btn-outline smv-btn-sm';
                resetBtn.textContent = 'Tampilkan Semua Modul';
                resetBtn.addEventListener('click', function () {
                    if (moduleFilter) {
                        moduleFilter.value = 'all';
                    }
                    if (searchInput) {
                        searchInput.value = '';
                    }
                    loadLunas(true);
                });
                wrap.appendChild(resetBtn);
            }

            td.appendChild(wrap);
            tr.appendChild(td);
            return tr;
        }

        function renderLunasTable() {
            if (!tableBody) {
                return;
            }

            if (resultCountEl) {
                resultCountEl.textContent = String(lunasItems.length) + ' peserta lunas';
            }

            if (lunasItems.length === 0) {
                tableBody.replaceChildren(buildEmptyLunasRow());
                buildPaginationControls(paginationEl, 0, pageSize, 1, 'peserta lunas', function () {});
                return;
            }

            var totalPages = Math.max(1, Math.ceil(lunasItems.length / pageSize));
            if (currentPage > totalPages) {
                currentPage = totalPages;
            }
            if (currentPage < 1) {
                currentPage = 1;
            }

            var startIndex = (currentPage - 1) * pageSize;
            var pageItems = lunasItems.slice(startIndex, startIndex + pageSize);
            var fragment = document.createDocumentFragment();

            pageItems.forEach(function (item, idx) {
                var tr = document.createElement('tr');

                // 1. No
                var tdNo = document.createElement('td');
                tdNo.className = 'smv-col-num text-muted fw-semibold';
                tdNo.textContent = String(startIndex + idx + 1);

                // 2. Identitas Sub-Modul
                var tdMod = document.createElement('td');
                var modMeta = getModuleBadgeMeta(item.moduleKey, item.moduleLabel);
                tdMod.appendChild(createBadge(modMeta.badgeClass, modMeta.label));

                // 3. Nama Peserta / Badan Usaha (SEC-01: textContent)
                var tdPeserta = document.createElement('td');
                var namaEl = document.createElement('div');
                namaEl.className = 'fw-bold text-dark';
                namaEl.textContent = String(item.namaPeserta || '-');
                var buEl = document.createElement('div');
                buEl.className = 'small text-muted';
                buEl.textContent = String(item.namaBU || 'Badan Usaha Mandiri');
                tdPeserta.append(namaEl, buEl);

                // 4. NOKA
                var tdNoka = document.createElement('td');
                tdNoka.className = 'smv-mono small fw-semibold';
                tdNoka.textContent = String(item.noka || '-');

                // 5. Kode VA
                var tdVa = document.createElement('td');
                tdVa.className = 'smv-mono small text-muted';
                tdVa.textContent = String(item.kodeVA || '-');

                // 6. Nomor WhatsApp
                var tdHp = document.createElement('td');
                tdHp.className = 'smv-mono small';
                tdHp.textContent = String(item.nohp || '-');

                // 7. Nominal Tagihan Lunas
                var tdNominal = document.createElement('td');
                tdNominal.className = 'text-end fw-bold text-success smv-num text-nowrap';
                tdNominal.textContent = formatRupiah(parseNonNegativeDecimal(item.nilaiTagihan));

                // 8. Status & Aksi Batalkan Lunas
                var tdAksi = document.createElement('td');
                tdAksi.className = 'text-center';
                var aksiWrap = document.createElement('div');
                aksiWrap.className = 'd-inline-flex align-items-center justify-content-center gap-2 flex-wrap';

                var btnCancel = document.createElement('button');
                btnCancel.type = 'button';
                btnCancel.className = 'smv-btn smv-btn-danger-soft smv-btn-sm';
                btnCancel.setAttribute(
                    'aria-label',
                    'Batalkan status lunas untuk ' + String(item.namaPeserta || 'peserta')
                );
                var cancelIcon = document.createElement('i');
                cancelIcon.className = 'fa-solid fa-rotate-left';
                cancelIcon.setAttribute('aria-hidden', 'true');
                var cancelText = document.createElement('span');
                cancelText.textContent = 'Batalkan Lunas';
                btnCancel.append(cancelIcon, cancelText);
                btnCancel.addEventListener('click', function () {
                    confirmCancelLunas(item);
                });

                aksiWrap.append(createBadge('smv-badge-success', 'Lunas'), btnCancel);
                tdAksi.appendChild(aksiWrap);

                tr.append(tdNo, tdMod, tdPeserta, tdNoka, tdVa, tdHp, tdNominal, tdAksi);
                fragment.appendChild(tr);
            });

            tableBody.replaceChildren(fragment);
            buildPaginationControls(
                paginationEl,
                lunasItems.length,
                pageSize,
                currentPage,
                'peserta lunas',
                function (nextPage) {
                    currentPage = nextPage;
                    renderLunasTable();
                }
            );
        }

        async function loadLunas(resetPage) {
            var currentSeq = ++loadSeq;
            if (resetPage) {
                currentPage = 1;
            }

            var selectedModule = moduleFilter ? String(moduleFilter.value || 'all') : 'all';
            var q = searchInput ? searchInput.value.trim() : '';

            if (tableBody) {
                tableBody.replaceChildren(buildSkeletonRows(5, 8));
            }
            if (paginationEl) {
                paginationEl.classList.add('d-none');
            }
            if (resultCountEl) {
                resultCountEl.textContent = 'Memuat data lunas...';
            }

            try {
                var query = '?module=' + encodeURIComponent(selectedModule)
                    + '&q=' + encodeURIComponent(q);
                var result = await window.SMV.fetchJson(apiUrl('lunas') + query, null, 'GET');
                if (currentSeq !== loadSeq) {
                    return;
                }

                lunasItems = Array.isArray(result.participants)
                    ? result.participants.map(function (item) {
                        return Object.assign({}, item, {
                            id: Number(item.id),
                        });
                    })
                    : [];

                updateSummaryCards(result);
                renderLunasTable();
            } catch (err) {
                if (currentSeq !== loadSeq) {
                    return;
                }
                var msg = err && err.message ? err.message : 'Gagal memuat daftar peserta lunas.';
                if (tableBody) {
                    tableBody.replaceChildren(buildErrorRow(8, msg, function () {
                        loadLunas(false);
                    }));
                }
                if (resultCountEl) {
                    resultCountEl.textContent = 'Gagal memuat data';
                }
                if (window.SMV && typeof window.SMV.toast === 'function') {
                    window.SMV.toast('danger', msg);
                }
            }
        }

        if (moduleFilter) {
            moduleFilter.addEventListener('change', function () {
                loadLunas(true);
            });
        }
        if (searchInput) {
            searchInput.addEventListener('input', function () {
                if (searchTimer) {
                    window.clearTimeout(searchTimer);
                }
                searchTimer = window.setTimeout(function () {
                    loadLunas(true);
                }, 250);
            });
        }
        if (btnRefresh) {
            btnRefresh.addEventListener('click', function () {
                loadLunas(false);
            });
        }

        loadLunas(false);
    });
})();
