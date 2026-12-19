(function () {
    'use strict';

    function createIcon(classes) {
        const icon = document.createElement('i');
        icon.className = classes;
        icon.setAttribute('aria-hidden', 'true');
        return icon;
    }

    // =========================================================================
    // 1. Halaman Daftar Master Badan Usaha (master_bu.php)
    // =========================================================================
    function initMasterList() {
        const root = document.getElementById('buMasterRoot');
        const table = document.getElementById('buMasterTable');
        const tbody = document.getElementById('buTableBody');
        if (!root || !table || !tbody) {
            return;
        }

        const baseUrl = root.dataset.baseUrl || '/kepesertaan/badan-usaha';
        const csrfToken = root.dataset.csrf || (window.SMV ? window.SMV.getCsrfToken() : '');
        const searchForm = document.getElementById('buSearchForm');
        const searchInput = document.getElementById('buSearchInput');
        const resetBtn = document.getElementById('buResetSearchBtn');
        const totalBadge = document.getElementById('buTotalBadge');
        const paginationWrap = document.getElementById('buPaginationWrap');

        let debounceTimer = null;
        let activeFetchId = 0;

        // Toggle baris expandable Sub Unit via event delegation
        table.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-toggle-sub]');
            if (!btn) {
                return;
            }
            const idBu = btn.getAttribute('data-toggle-sub');
            const parentRow = btn.closest('tr');
            const subRow = document.getElementById('sub-row-' + idBu);
            if (!subRow) {
                return;
            }

            const willOpen = subRow.hasAttribute('hidden');
            if (willOpen) {
                subRow.removeAttribute('hidden');
            } else {
                subRow.setAttribute('hidden', '');
            }

            btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            if (parentRow) {
                parentRow.classList.toggle('is-saved', willOpen);
            }

            const chevron = btn.querySelector('.fa-chevron-down, .fa-chevron-up');
            if (chevron) {
                chevron.className = 'fa-solid ' + (willOpen ? 'fa-chevron-up' : 'fa-chevron-down');
            }
        });

        function buildEmptyRow(totalAll) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 7;

            const box = document.createElement('div');
            box.className = 'smv-empty';

            if (totalAll === 0) {
                box.appendChild(createIcon('fa-regular fa-folder-open'));
                const p1 = document.createElement('p');
                p1.className = 'fw-semibold mb-2';
                p1.textContent = 'Belum ada data perusahaan.';
                const p2 = document.createElement('p');
                p2.className = 'small mb-3';
                p2.textContent = 'Tambahkan perusahaan pertama untuk mulai mengelola Master Badan Usaha & Sub Unit.';
                const cta = document.createElement('a');
                cta.href = baseUrl + '/tambah';
                cta.className = 'smv-btn smv-btn-primary smv-btn-sm';
                cta.append(createIcon('fa-solid fa-plus'), document.createTextNode(' Tambah Perusahaan'));
                box.append(p1, p2, cta);
            } else {
                box.appendChild(createIcon('fa-solid fa-magnifying-glass'));
                const p1 = document.createElement('p');
                p1.className = 'fw-semibold mb-2';
                p1.textContent = 'Tidak ada data yang cocok dengan filter saat ini.';
                const resetLink = document.createElement('button');
                resetLink.type = 'button';
                resetLink.className = 'smv-btn smv-btn-outline smv-btn-sm';
                resetLink.textContent = 'Reset Filter';
                resetLink.addEventListener('click', function () {
                    if (searchInput) {
                        searchInput.value = '';
                    }
                    loadPage('', 1);
                });
                box.append(p1, resetLink);
            }

            td.appendChild(box);
            tr.appendChild(td);
            return tr;
        }

        function buildSubUnitTableRow(item) {
            const idBu = Number(item.id_bu || 0);
            const namaBu = String(item.nama_badan_usaha || '');
            const subs = Array.isArray(item.sub_units) ? item.sub_units : [];
            if (subs.length === 0) {
                return null;
            }

            const tr = document.createElement('tr');
            tr.id = 'sub-row-' + idBu;
            tr.className = 'smv-sub-row';
            tr.setAttribute('hidden', '');

            const tdEmpty = document.createElement('td');
            const tdBody = document.createElement('td');
            tdBody.colSpan = 6;
            tdBody.style.background = 'var(--color-surface-alt)';

            const header = document.createElement('div');
            header.className = 'fw-semibold mb-2 small';
            const headerSpan = document.createElement('span');
            headerSpan.textContent = 'Daftar Sub Unit dari ' + namaBu;
            header.append(createIcon('fa-solid fa-sitemap me-2 text-muted'), headerSpan);

            const wrap = document.createElement('div');
            wrap.className = 'table-responsive';

            const subTable = document.createElement('table');
            subTable.className = 'smv-table bg-white border rounded mb-0';

            const thead = document.createElement('thead');
            const hRow = document.createElement('tr');
            const headers = [
                { text: 'No', cls: 'smv-col-num' },
                { text: 'Nama Perusahaan / Sub Unit', cls: '' },
                { text: 'Kabupaten / Kota', cls: '' },
                { text: 'Alamat', cls: '' },
            ];
            headers.forEach(function (h) {
                const th = document.createElement('th');
                if (h.cls) {
                    th.className = h.cls;
                }
                th.textContent = h.text;
                hRow.appendChild(th);
            });
            thead.appendChild(hRow);

            const subTbody = document.createElement('tbody');
            subs.forEach(function (sb, idx) {
                const sTr = document.createElement('tr');

                const tdNo = document.createElement('td');
                tdNo.className = 'smv-col-num';
                tdNo.textContent = String(idx + 1);

                const tdNama = document.createElement('td');
                tdNama.className = 'fw-semibold';
                tdNama.textContent = String(sb.nama_sub_unit || '');

                const tdKab = document.createElement('td');
                const kab = String(sb.kabupaten_kota || '').trim();
                tdKab.textContent = kab !== '' ? kab : '-';

                const tdAlamat = document.createElement('td');
                tdAlamat.className = 'text-muted';
                const alm = String(sb.alamat || '').trim();
                tdAlamat.textContent = alm !== '' ? alm : '-';

                sTr.append(tdNo, tdNama, tdKab, tdAlamat);
                subTbody.appendChild(sTr);
            });

            subTable.append(thead, subTbody);
            wrap.appendChild(subTable);
            tdBody.append(header, wrap);
            tr.append(tdEmpty, tdBody);
            return tr;
        }

        function buildDataRows(items, pagination, totalAll) {
            const frag = document.createDocumentFragment();
            if (!Array.isArray(items) || items.length === 0) {
                frag.appendChild(buildEmptyRow(totalAll));
                return frag;
            }

            const page = Math.max(1, Number(pagination.page || 1));
            const perPage = Math.max(1, Number(pagination.perPage || 25));
            let rowNo = ((page - 1) * perPage) + 1;

            items.forEach(function (item) {
                const idBu = Number(item.id_bu || 0);
                const namaBu = String(item.nama_badan_usaha || '');
                const nib = String(item.nib || '');
                const npwpFmt = String(item.npwp_formatted || '');
                const subs = Array.isArray(item.sub_units) ? item.sub_units : [];
                const subCount = subs.length;

                const tr = document.createElement('tr');
                tr.setAttribute('data-bu-row', String(idBu));

                // 1. No
                const tdNo = document.createElement('td');
                tdNo.className = 'smv-col-num';
                tdNo.textContent = String(rowNo++);

                // 2. Nama Perusahaan + NIB + NPWP
                const tdPerusahaan = document.createElement('td');
                const divNama = document.createElement('div');
                divNama.className = 'fw-semibold text-dark';
                divNama.textContent = namaBu;
                tdPerusahaan.appendChild(divNama);

                if (nib !== '') {
                    const divNib = document.createElement('div');
                    divNib.className = 'small text-muted smv-mono';
                    divNib.textContent = 'NIB: ' + nib;
                    tdPerusahaan.appendChild(divNib);
                }
                if (npwpFmt !== '') {
                    const divNpwp = document.createElement('div');
                    divNpwp.className = 'small text-muted smv-mono';
                    divNpwp.textContent = 'NPWP: ' + npwpFmt;
                    tdPerusahaan.appendChild(divNpwp);
                }

                // 3. Nama Pimpinan
                const tdPimpinan = document.createElement('td');
                tdPimpinan.textContent = String(item.nama_pimpinan || '');

                // 4. Kontak
                const tdKontak = document.createElement('td');
                const divHp = document.createElement('div');
                const spanHp = document.createElement('span');
                spanHp.className = 'smv-num';
                spanHp.textContent = String(item.no_hp || '');
                divHp.append(createIcon('fa-solid fa-phone text-muted me-1'), spanHp);

                const divEmail = document.createElement('div');
                divEmail.className = 'small text-muted';
                const spanEmail = document.createElement('span');
                spanEmail.textContent = String(item.email || '');
                divEmail.append(createIcon('fa-regular fa-envelope me-1'), spanEmail);
                tdKontak.append(divHp, divEmail);

                // 5. Alamat
                const tdAlamat = document.createElement('td');
                tdAlamat.className = 'text-muted';
                tdAlamat.textContent = String(item.alamat || '');

                // 6. Sub Unit
                const tdSub = document.createElement('td');
                tdSub.className = 'text-center';
                if (subCount > 0) {
                    const btnSub = document.createElement('button');
                    btnSub.type = 'button';
                    btnSub.className = 'smv-btn smv-btn-ghost smv-btn-sm';
                    btnSub.setAttribute('data-toggle-sub', String(idBu));
                    btnSub.setAttribute('aria-expanded', 'false');
                    btnSub.setAttribute('aria-controls', 'sub-row-' + idBu);

                    const countSpan = document.createElement('span');
                    countSpan.className = 'smv-num';
                    countSpan.textContent = subCount + ' sub unit';

                    btnSub.append(
                        createIcon('fa-solid fa-sitemap'),
                        document.createTextNode(' '),
                        countSpan,
                        document.createTextNode(' '),
                        createIcon('fa-solid fa-chevron-down')
                    );
                    tdSub.appendChild(btnSub);
                } else {
                    const dash = document.createElement('span');
                    dash.className = 'text-muted';
                    dash.textContent = '-';
                    tdSub.appendChild(dash);
                }

                // 7. Aksi
                const tdAksi = document.createElement('td');
                tdAksi.className = 'text-end';
                const actWrap = document.createElement('div');
                actWrap.className = 'd-inline-flex gap-1 align-items-center';

                const editLink = document.createElement('a');
                editLink.href = baseUrl + '/' + idBu + '/edit';
                editLink.className = 'smv-btn-icon is-edit';
                editLink.title = 'Edit perusahaan';
                editLink.setAttribute('aria-label', 'Edit ' + namaBu);
                editLink.appendChild(createIcon('fa-solid fa-pen'));

                const delForm = document.createElement('form');
                delForm.method = 'post';
                delForm.action = baseUrl + '/' + idBu;
                delForm.className = 'd-inline';
                delForm.setAttribute('data-confirm-title', 'Hapus Data Perusahaan?');
                delForm.setAttribute(
                    'data-confirm-message',
                    'Anda akan menghapus ' + namaBu + ' beserta '
                    + (subCount > 0 ? subCount + ' sub unitnya' : 'seluruh datanya')
                    + ' dari Master Badan Usaha. Tindakan ini tidak dapat dibatalkan.'
                );
                delForm.setAttribute('data-confirm-label', 'Ya, Hapus');
                delForm.setAttribute('data-confirm-variant', 'danger');

                const inpCsrf = document.createElement('input');
                inpCsrf.type = 'hidden';
                inpCsrf.name = '_csrf';
                inpCsrf.value = csrfToken;

                const inpMethod = document.createElement('input');
                inpMethod.type = 'hidden';
                inpMethod.name = '_method';
                inpMethod.value = 'DELETE';

                const btnDel = document.createElement('button');
                btnDel.type = 'submit';
                btnDel.className = 'smv-btn-icon is-danger';
                btnDel.title = 'Hapus perusahaan';
                btnDel.setAttribute('aria-label', 'Hapus ' + namaBu);
                btnDel.appendChild(createIcon('fa-solid fa-trash'));

                delForm.append(inpCsrf, inpMethod, btnDel);
                actWrap.append(editLink, delForm);
                tdAksi.appendChild(actWrap);

                tr.append(tdNo, tdPerusahaan, tdPimpinan, tdKontak, tdAlamat, tdSub, tdAksi);
                frag.appendChild(tr);

                const subTr = buildSubUnitTableRow(item);
                if (subTr) {
                    frag.appendChild(subTr);
                }
            });

            return frag;
        }

        function buildPagination(pagination, query) {
            if (!paginationWrap) {
                return;
            }

            paginationWrap.textContent = '';

            const total = Math.max(0, Number(pagination.total || 0));
            const perPage = Math.max(1, Number(pagination.perPage || 25));
            const totalPages = Math.max(1, Number(pagination.totalPages || 1));
            const page = Math.min(totalPages, Math.max(1, Number(pagination.page || 1)));

            const start = total === 0 ? 0 : ((page - 1) * perPage) + 1;
            const end = Math.min(total, page * perPage);

            const outer = document.createElement('div');
            outer.className = 'smv-pagination no-print';

            const info = document.createElement('div');
            const sStrong = document.createElement('strong');
            sStrong.className = 'smv-num';
            sStrong.textContent = start + '–' + end;
            const tStrong = document.createElement('strong');
            tStrong.className = 'smv-num';
            tStrong.textContent = String(total);
            info.append(
                document.createTextNode('Menampilkan '),
                sStrong,
                document.createTextNode(' dari '),
                tStrong,
                document.createTextNode(' data')
            );
            outer.appendChild(info);

            if (totalPages > 1) {
                const nav = document.createElement('nav');
                nav.setAttribute('aria-label', 'Navigasi halaman');
                const ul = document.createElement('ul');
                ul.className = 'smv-page-list';

                function makePageLink(targetPage, labelNode, isActive, isDisabled, ariaLabel) {
                    const li = document.createElement('li');
                    const a = document.createElement('a');
                    a.className = 'smv-page-link' + (isActive ? ' is-active' : '') + (isDisabled ? ' is-disabled' : '');
                    if (ariaLabel) {
                        a.setAttribute('aria-label', ariaLabel);
                    }
                    if (isActive) {
                        a.setAttribute('aria-current', 'page');
                    }
                    if (isDisabled) {
                        a.href = '#';
                        a.setAttribute('aria-disabled', 'true');
                        a.setAttribute('tabindex', '-1');
                    } else {
                        const params = new URLSearchParams();
                        if (query !== '') {
                            params.set('q', query);
                        }
                        params.set('page', String(targetPage));
                        a.href = baseUrl + '?' + params.toString();
                        a.addEventListener('click', function (ev) {
                            ev.preventDefault();
                            loadPage(query, targetPage);
                        });
                    }
                    a.appendChild(labelNode);
                    li.appendChild(a);
                    return li;
                }

                ul.appendChild(makePageLink(page - 1, createIcon('fa-solid fa-chevron-left'), false, page <= 1, 'Halaman sebelumnya'));

                const windowStart = Math.max(1, page - 2);
                const windowEnd = Math.min(totalPages, page + 2);

                if (windowStart > 1) {
                    ul.appendChild(makePageLink(1, document.createTextNode('1'), false, false, null));
                    if (windowStart > 2) {
                        const dots = document.createElement('li');
                        const sp = document.createElement('span');
                        sp.className = 'px-1 text-muted';
                        sp.setAttribute('aria-hidden', 'true');
                        sp.textContent = '…';
                        dots.appendChild(sp);
                        ul.appendChild(dots);
                    }
                }

                for (let p = windowStart; p <= windowEnd; p++) {
                    ul.appendChild(makePageLink(p, document.createTextNode(String(p)), p === page, false, null));
                }

                if (windowEnd < totalPages) {
                    if (windowEnd < totalPages - 1) {
                        const dots = document.createElement('li');
                        const sp = document.createElement('span');
                        sp.className = 'px-1 text-muted';
                        sp.setAttribute('aria-hidden', 'true');
                        sp.textContent = '…';
                        dots.appendChild(sp);
                        ul.appendChild(dots);
                    }
                    ul.appendChild(makePageLink(totalPages, document.createTextNode(String(totalPages)), false, false, null));
                }

                ul.appendChild(makePageLink(page + 1, createIcon('fa-solid fa-chevron-right'), false, page >= totalPages, 'Halaman berikutnya'));

                nav.appendChild(ul);
                outer.appendChild(nav);
            }

            paginationWrap.appendChild(outer);
        }

        async function loadPage(query, page) {
            if (!window.SMV || typeof window.SMV.fetchJson !== 'function') {
                return;
            }

            const fetchId = ++activeFetchId;
            const params = new URLSearchParams();
            if (query !== '') {
                params.set('q', query);
            }
            if (page > 1) {
                params.set('page', String(page));
            }
            const qs = params.toString();
            const targetUrl = baseUrl + (qs !== '' ? '?' + qs : '');

            try {
                const res = await window.SMV.fetchJson(targetUrl, null, 'GET');
                if (fetchId !== activeFetchId || !res || !res.ok) {
                    return;
                }

                tbody.textContent = '';
                tbody.appendChild(buildDataRows(res.items || [], res.pagination || {}, Number(res.totalAll || 0)));

                if (totalBadge && res.pagination) {
                    totalBadge.textContent = Number(res.pagination.total || 0) + ' data';
                }

                if (resetBtn) {
                    resetBtn.classList.toggle('d-none', query === '');
                }

                buildPagination(res.pagination || {}, query);

                if (window.history && typeof window.history.replaceState === 'function') {
                    window.history.replaceState(null, '', targetUrl);
                }
            } catch (err) {
                if (fetchId === activeFetchId && window.SMV) {
                    window.SMV.toast('danger', err.message || 'Gagal memuat data Badan Usaha.');
                }
            }
        }

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                const q = searchInput.value.trim();
                window.clearTimeout(debounceTimer);
                debounceTimer = window.setTimeout(function () {
                    loadPage(q, 1);
                }, 250);
            });
        }

        if (searchForm) {
            searchForm.addEventListener('submit', function (ev) {
                ev.preventDefault();
                window.clearTimeout(debounceTimer);
                const q = searchInput ? searchInput.value.trim() : '';
                loadPage(q, 1);
            });
        }
    }

    // =========================================================================
    // 2. Halaman Form Tambah / Edit Badan Usaha & Sub Unit (form_bu.php)
    // =========================================================================
    function initSubUnitForm() {
        const section = document.getElementById('subUnitSection');
        const tbody = document.getElementById('bodySubUnit');
        const emptyBox = document.getElementById('kosongSubUnit');
        const countBadge = document.getElementById('subUnitCountBadge');
        const selectBu = document.getElementById('pilihSubBu');
        const btnPilih = document.getElementById('btnPilihSub');
        const btnTambah = document.getElementById('btnTambahSub');
        const initialScript = document.getElementById('initialSubUnitsData');

        if (!section || !tbody) {
            return;
        }

        const maxSubs = Math.max(1, Number(section.dataset.maxSubs || 50));

        function refreshSubRowsState() {
            const rows = tbody.querySelectorAll('tr');
            const total = rows.length;

            rows.forEach(function (tr, idx) {
                if (tr.cells[0]) {
                    tr.cells[0].textContent = String(idx + 1);
                }
            });

            if (emptyBox) {
                emptyBox.style.display = total > 0 ? 'none' : '';
            }

            if (countBadge) {
                countBadge.textContent = total + ' / ' + maxSubs + ' Sub Unit';
                countBadge.className = 'smv-badge smv-num ' + (total >= maxSubs ? 'smv-badge-warning' : 'smv-badge-info');
            }

            const atLimit = total >= maxSubs;
            if (btnTambah) {
                btnTambah.disabled = atLimit;
            }
            if (btnPilih) {
                btnPilih.disabled = atLimit;
            }
        }

        function appendSubRow(nama, kab, alamat) {
            if (tbody.querySelectorAll('tr').length >= maxSubs) {
                if (window.SMV) {
                    window.SMV.toast('warning', 'Sub unit maksimal ' + maxSubs + ' baris per Badan Usaha.');
                }
                return null;
            }

            const tr = document.createElement('tr');

            const tdNo = document.createElement('td');
            tdNo.className = 'smv-col-num';

            const tdNama = document.createElement('td');
            const inpNama = document.createElement('input');
            inpNama.type = 'text';
            inpNama.name = 'sub_nama[]';
            inpNama.className = 'form-control form-control-sm';
            inpNama.maxLength = 150;
            inpNama.placeholder = 'Nama sub unit / perusahaan';
            inpNama.setAttribute('aria-label', 'Nama sub unit atau perusahaan');
            inpNama.value = nama || '';
            tdNama.appendChild(inpNama);

            const tdKab = document.createElement('td');
            const inpKab = document.createElement('input');
            inpKab.type = 'text';
            inpKab.name = 'sub_kab[]';
            inpKab.className = 'form-control form-control-sm';
            inpKab.maxLength = 100;
            inpKab.placeholder = 'Kabupaten / Kota';
            inpKab.setAttribute('aria-label', 'Kabupaten atau Kota sub unit');
            inpKab.value = kab || '';
            tdKab.appendChild(inpKab);

            const tdAlamat = document.createElement('td');
            const inpAlamat = document.createElement('input');
            inpAlamat.type = 'text';
            inpAlamat.name = 'sub_alamat[]';
            inpAlamat.className = 'form-control form-control-sm';
            inpAlamat.maxLength = 500;
            inpAlamat.placeholder = 'Alamat sub unit';
            inpAlamat.setAttribute('aria-label', 'Alamat sub unit');
            inpAlamat.value = alamat || '';
            tdAlamat.appendChild(inpAlamat);

            const tdAksi = document.createElement('td');
            tdAksi.className = 'text-center';
            const btnDel = document.createElement('button');
            btnDel.type = 'button';
            btnDel.className = 'smv-btn-icon is-danger';
            btnDel.title = 'Hapus sub unit';
            btnDel.setAttribute('aria-label', 'Hapus baris sub unit');
            btnDel.appendChild(createIcon('fa-solid fa-trash'));
            btnDel.addEventListener('click', function () {
                tr.remove();
                refreshSubRowsState();
            });
            tdAksi.appendChild(btnDel);

            tr.append(tdNo, tdNama, tdKab, tdAlamat, tdAksi);
            tbody.appendChild(tr);
            refreshSubRowsState();

            return { nama: inpNama, kab: inpKab, alamat: inpAlamat };
        }

        let initialSubs = [];
        if (initialScript && initialScript.textContent) {
            try {
                const parsed = JSON.parse(initialScript.textContent);
                if (Array.isArray(parsed)) {
                    initialSubs = parsed;
                }
            } catch (_e) {
                initialSubs = [];
            }
        }

        initialSubs.forEach(function (row) {
            appendSubRow(
                String((row && row.nama) || ''),
                String((row && row.kab) || ''),
                String((row && row.alamat) || '')
            );
        });
        refreshSubRowsState();

        if (btnTambah) {
            btnTambah.addEventListener('click', function () {
                const inputs = appendSubRow('', '', '');
                if (inputs && inputs.nama) {
                    inputs.nama.focus();
                }
            });
        }

        if (btnPilih && selectBu) {
            btnPilih.addEventListener('click', function () {
                const selectedIdx = selectBu.selectedIndex;
                const opt = selectedIdx >= 0 ? selectBu.options[selectedIdx] : null;
                if (!selectBu.value || !opt) {
                    selectBu.focus();
                    return;
                }

                const chosenNama = (opt.getAttribute('data-nama') || '').trim();
                const chosenAlamat = (opt.getAttribute('data-alamat') || '').trim();
                if (chosenNama === '') {
                    return;
                }

                let duplicate = false;
                tbody.querySelectorAll('input[name="sub_nama[]"]').forEach(function (input) {
                    if (input.value.trim().toLowerCase() === chosenNama.toLowerCase()) {
                        duplicate = true;
                    }
                });

                if (duplicate) {
                    if (window.SMV) {
                        window.SMV.toast('info', 'Sub unit "' + chosenNama + '" sudah ada dalam daftar.');
                    }
                    selectBu.value = '';
                    return;
                }

                const inputs = appendSubRow(chosenNama, '', chosenAlamat);
                if (inputs && inputs.kab) {
                    inputs.kab.focus();
                }
                selectBu.value = '';
            });
        }

        // Validasi NIB (13 digit) & NPWP (15/16 digit) saat blur dan submit
        const buForm = document.getElementById('buMasterForm');
        const nibInput = document.getElementById('buNib');
        const npwpInput = document.getElementById('buNpwp');

        function validateOptionalNumber(inputEl, checkFn) {
            if (!inputEl) {
                return true;
            }
            const raw = inputEl.value.trim();
            const errId = 'err-' + inputEl.id;
            let errEl = document.getElementById(errId);

            if (raw === '') {
                inputEl.classList.remove('is-invalid');
                inputEl.removeAttribute('aria-invalid');
                if (errEl) {
                    errEl.remove();
                }
                return true;
            }

            const msg = checkFn(raw);
            if (msg === null) {
                inputEl.classList.remove('is-invalid');
                inputEl.removeAttribute('aria-invalid');
                if (errEl) {
                    errEl.remove();
                }
                return true;
            }

            inputEl.classList.add('is-invalid');
            inputEl.setAttribute('aria-invalid', 'true');
            if (!errEl) {
                errEl = document.createElement('div');
                errEl.id = errId;
                errEl.className = 'smv-field-error';
                const group = inputEl.closest('.input-group');
                if (group && group.parentElement) {
                    group.parentElement.appendChild(errEl);
                } else {
                    inputEl.insertAdjacentElement('afterend', errEl);
                }
            }
            errEl.textContent = msg;
            return false;
        }

        function checkNib(raw) {
            if (/[^\d\s-]/.test(raw)) {
                return 'NIB harus berupa 13 digit angka tanpa huruf atau simbol lain.';
            }
            const digits = raw.replace(/\D+/g, '');
            if (digits.length !== 13) {
                return 'NIB harus 13 digit angka (saat ini ' + digits.length + ' digit).';
            }
            return null;
        }

        function checkNpwp(raw) {
            if (/[^\d.\-\s]/.test(raw)) {
                return 'NPWP hanya boleh berisi angka, titik, atau tanda hubung.';
            }
            const digits = raw.replace(/\D+/g, '');
            if (digits.length !== 15 && digits.length !== 16) {
                return 'NPWP harus 15 atau 16 digit angka (saat ini ' + digits.length + ' digit).';
            }
            return null;
        }

        if (nibInput) {
            nibInput.addEventListener('blur', function () {
                validateOptionalNumber(nibInput, checkNib);
            });
        }
        if (npwpInput) {
            npwpInput.addEventListener('blur', function () {
                validateOptionalNumber(npwpInput, checkNpwp);
            });
        }
        if (buForm) {
            buForm.addEventListener('submit', function (ev) {
                const okNib = validateOptionalNumber(nibInput, checkNib);
                const okNpwp = validateOptionalNumber(npwpInput, checkNpwp);
                if (!okNib || !okNpwp) {
                    if (!ev.defaultPrevented) {
                        if (!okNib && nibInput) {
                            nibInput.focus();
                        } else if (npwpInput) {
                            npwpInput.focus();
                        }
                    }
                    ev.preventDefault();
                }
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        initMasterList();
        initSubUnitForm();
    });
})();
