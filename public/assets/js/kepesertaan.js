(function () {
    'use strict';

    const root = document.getElementById('pdttRoot');
    const configScript = document.getElementById('pdttConfigJson');
    if (!root || !configScript) {
        return;
    }

    let config = {};
    try {
        config = JSON.parse(configScript.textContent || '{}');
    } catch (_e) {
        config = {};
    }

    const aturan = config.aturan || { umk: 4148179, batasAtas: 12000000, tarif: 0.05, tarifPersen: 5 };
    const BATAS_UMK = Number(aturan.umk || 4148179);
    const BATAS_ATAS = Number(aturan.batasAtas || 12000000);
    const TARIF_IURAN = Number(aturan.tarif || 0.05);
    const TARIF_PERSEN_LABEL = String(config.tarifPersenLabel || aturan.tarifPersen || '5');
    const BAR_DETAIL = config.barDetail || { tahun: '', nama: {}, bulan: {} };
    const BASE_URL = String(config.baseUrl || '/kepesertaan/rekonsiliasi').replace(/\/+$/, '');

    const KUNCI_STATE = 'kpVlookupTerakhir';
    const MAKS_BARIS_TAMPIL = 500;
    const NAMA_BULAN = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    const URUT_BULAN = Object.fromEntries(NAMA_BULAN.map(function (b, i) { return [b, i]; }));

    let hasilRekon = [];
    let dataGagal = [];
    let ringkasan = [];
    let infoProses = null;
    let noticeList = [];
    let bulanAktif = '';

    // Elemen DOM utama
    const fileBpjsEl = document.getElementById('fileBpjs');
    const fileBuEl = document.getElementById('fileBu');
    const dropBpjsEl = document.getElementById('dropBpjs');
    const dropBuEl = document.getElementById('dropBu');
    const chipBpjsEl = document.getElementById('chipBpjs');
    const chipBuEl = document.getElementById('chipBu');
    const tahunProsesEl = document.getElementById('tahunProses');
    const btnProsesEl = document.getElementById('btnProses');
    const areaHasilEl = document.getElementById('areaHasil');
    const txtBerhasilEl = document.getElementById('txtBerhasil');
    const txtGagalEl = document.getElementById('txtGagal');
    const vlookupNoticeEl = document.getElementById('vlookupNotice');
    const vlookupNoticeTextEl = document.getElementById('vlookupNoticeText');
    const btnCloseNoticeEl = document.getElementById('btnCloseNotice');

    const infoDetailEl = document.getElementById('infoDetail');
    const tbBulanEl = document.getElementById('tbBulan');
    const daftarPekerjaEl = document.getElementById('daftarPekerja');
    const labelBulanEl = document.getElementById('labelBulan');
    const btnSemuaBulanEl = document.getElementById('btnSemuaBulan');
    const tabCocokEl = document.getElementById('tabCocok');
    const tabGagalEl = document.getElementById('tabGagal');
    const nCocokEl = document.getElementById('nCocok');
    const nGagalEl = document.getElementById('nGagal');
    const wrapCocokEl = document.getElementById('wrapCocok');
    const wrapGagalEl = document.getElementById('wrapGagal');
    const tbCocokEl = document.getElementById('tbCocok');
    const tbGagalEl = document.getElementById('tbGagal');

    const btnUnduhDetailEl = document.getElementById('btnUnduhDetail');
    const btnUnduhDetailTopEl = document.getElementById('btnUnduhDetailTop');
    const btnBersihkanHasilEl = document.getElementById('btnBersihkanHasil');

    const formBanyakEl = document.getElementById('form-banyak');
    const bNamaEl = document.getElementById('bNama');
    const bTahunEl = document.getElementById('bTahun');
    const bDataEl = document.getElementById('bData');
    const formHapusBarEl = document.getElementById('formHapusBar');

    function createIcon(classes) {
        const icon = document.createElement('i');
        icon.className = classes;
        icon.setAttribute('aria-hidden', 'true');
        return icon;
    }

    function notify(type, message) {
        if (window.SMV && typeof window.SMV.toast === 'function') {
            window.SMV.toast(type, message);
        }
    }

    function round2(n) {
        return Math.round((Number(n || 0) + Number.EPSILON) * 100) / 100;
    }

    function rp(n) {
        const val = Math.round(Number(n || 0));
        return 'Rp ' + val.toLocaleString('id-ID');
    }

    function rpDecimal(val) {
        const num = Number(val || 0);
        return rp(num);
    }

    function teks(v) {
        return (v === undefined || v === null) ? '' : String(v).trim().toLowerCase();
    }

    function bersihkanKunci(v) {
        return (v === undefined || v === null) ? '' : String(v).replace(/[\s']/g, '');
    }

    function nikLengkap(n) {
        return /^\d{16}$/.test(n || '');
    }

    function angka(v) {
        if (typeof v === 'number') {
            return Number.isFinite(v) ? v : 0;
        }
        if (v === undefined || v === null || v === '') {
            return 0;
        }
        let t = String(v).replace(/[^0-9,.\-]/g, '');
        if (t === '') {
            return 0;
        }
        if (t.includes('.') && t.includes(',')) {
            if (t.lastIndexOf(',') > t.lastIndexOf('.')) {
                t = t.replace(/\./g, '').replace(',', '.');
            } else {
                t = t.replace(/,/g, '');
            }
        } else if (/^-?\d{1,3}(\.\d{3})+$/.test(t)) {
            t = t.replace(/\./g, '');
        } else if (/^-?\d{1,3}(,\d{3})+$/.test(t)) {
            t = t.replace(/,/g, '');
        } else {
            t = t.replace(',', '.');
        }
        return parseFloat(t) || 0;
    }

    function normalisasiBulan(nilai) {
        if (nilai === undefined || nilai === null || nilai === '') {
            return '';
        }
        if (nilai instanceof Date && !Number.isNaN(nilai.getTime())) {
            return NAMA_BULAN[nilai.getMonth()] || '';
        }
        if (typeof nilai === 'number') {
            if (nilai >= 1 && nilai <= 12) {
                return NAMA_BULAN[Math.floor(nilai) - 1] || '';
            }
            if (nilai < 20000 || typeof window.XLSX === 'undefined') {
                return '';
            }
            const d = window.XLSX.SSF.parse_date_code(nilai);
            return (d && d.m >= 1 && d.m <= 12) ? NAMA_BULAN[d.m - 1] : '';
        }
        const s = String(nilai).trim().toLowerCase();
        if (/^\d{1,2}$/.test(s)) {
            const n = parseInt(s, 10);
            return (n >= 1 && n <= 12) ? NAMA_BULAN[n - 1] : '';
        }
        const penuh = ['januari', 'februari', 'maret', 'april', 'mei', 'juni', 'juli', 'agustus', 'september', 'oktober', 'november', 'desember'];
        const inggris = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];
        for (let i = 0; i < 12; i++) {
            if (s.includes(penuh[i]) || s.includes(inggris[i])) {
                return NAMA_BULAN[i];
            }
        }
        const singkat = [
            ['jan'], ['feb', 'peb'], ['mar'], ['apr'], ['mei', 'may'], ['jun'],
            ['jul'], ['agu', 'agt', 'aug'], ['sep'], ['okt', 'oct'], ['nov', 'nop'], ['des', 'dec'],
        ];
        for (let i = 0; i < 12; i++) {
            if (singkat[i].some(function (k) { return new RegExp('(^|[^a-z])' + k).test(s); })) {
                return NAMA_BULAN[i];
            }
        }
        return '';
    }

    function cariBarisHeader(data) {
        for (let i = 0; i < Math.min(data.length, 15); i++) {
            const r = (data[i] || []).map(teks);
            if (r.filter(function (x) { return x !== ''; }).length >= 2 &&
                r.some(function (x) { return x.includes('nik') || x.includes('kartu'); })) {
                return i;
            }
        }
        return -1;
    }

    function awalData(data, hr) {
        let mulai = hr + 1;
        const nomor = (data[mulai] || []).filter(function (x) {
            return x !== undefined && x !== null && String(x).trim() !== '';
        });
        if (nomor.length > 0 && nomor.every(function (x) { return /^\d{1,3}$/.test(String(x).trim()); })) {
            mulai++;
        }
        return mulai;
    }

    function bacaBpjs(data) {
        const hr = cariBarisHeader(data);
        if (hr < 0) {
            throw new Error('KP:Baris judul kolom tidak ditemukan di File BPJS. Pastikan ada kolom NIK atau Nomor Kartu.');
        }
        const h = (data[hr] || []).map(teks);
        const iNik = h.findIndex(function (x) { return x.includes('nik'); });
        const iKartu = h.findIndex(function (x) { return x.includes('kartu'); });
        const iNama = h.findIndex(function (x) { return x.includes('nama'); });
        const iIuran = h.findIndex(function (x) { return x.includes('iuran'); });
        const iBulan = h.findIndex(function (x) { return x.includes('bulan') || x.includes('periode'); });

        if (iNik < 0 && iKartu < 0) {
            throw new Error('KP:Kolom NIK atau Nomor Kartu tidak ditemukan di File BPJS.');
        }
        if (iIuran < 0) {
            throw new Error('KP:Kolom "Total Iuran" tidak ditemukan di File BPJS.');
        }
        if (iBulan < 0) {
            throw new Error('KP:Kolom "Bulan" tidak ditemukan di File BPJS. Gunakan template File Master BPJS terbaru.');
        }

        const rekap = {};
        let tanpaBulan = 0;

        for (let i = awalData(data, hr); i < data.length; i++) {
            const row = data[i] || [];
            const nik = iNik >= 0 ? bersihkanKunci(row[iNik]) : '';
            const kartu = iKartu >= 0 ? bersihkanKunci(row[iKartu]) : '';
            if (!nik && !kartu) {
                continue;
            }
            const bulan = normalisasiBulan(row[iBulan]);
            if (!bulan) {
                tanpaBulan++;
                continue;
            }
            if (!rekap[bulan]) {
                rekap[bulan] = [];
            }
            rekap[bulan].push({
                nik: nik,
                kartu: kartu,
                nama: (iNama >= 0 && row[iNama]) ? String(row[iNama]).trim() : '',
                iuran: round2(angka(row[iIuran])),
            });
        }

        return { rekap: rekap, tanpaBulan: tanpaBulan };
    }

    function bacaBu(data) {
        const hr = cariBarisHeader(data);
        if (hr < 0) {
            throw new Error('KP:Baris judul kolom tidak ditemukan di File Data BU. Pastikan ada kolom NIK atau Nomor Kartu.');
        }
        const h = (data[hr] || []).map(teks);
        const iNik = h.findIndex(function (x) { return x.includes('nik'); });
        const iKartu = h.findIndex(function (x) { return x.includes('kartu'); });
        const iPerusahaan = h.findIndex(function (x) { return x.includes('perusahaan') || x.includes('badan usaha'); });
        const iNama = h.findIndex(function (x) { return x.includes('nama') && !x.includes('badan usaha') && !x.includes('perusahaan'); });
        const iGaji = h.findIndex(function (x) { return x.includes('gaji'); });
        const modeLama = iGaji >= 0;

        let iTunj = -1;
        let iBulanLama = -1;
        const kolom = [];

        if (modeLama) {
            iTunj = h.findIndex(function (x) {
                return x.includes('tunjangan') && x.includes('tetap') && !x.includes('tidak') && !x.includes('non');
            });
            if (iTunj < 0) {
                iTunj = h.findIndex(function (x) {
                    return x.includes('tunjangan') && !x.includes('tidak') && !x.includes('non');
                });
            }
            iBulanLama = h.findIndex(function (x) { return x.includes('bulan') || x.includes('periode'); });
            if (iBulanLama < 0) {
                throw new Error('KP:Kolom "Bulan" tidak ditemukan di File BU (format lama).');
            }
        } else {
            const barisBulan = hr > 0 ? (data[hr - 1] || []) : [];
            let terakhir = '';
            const sudah = new Set();
            for (let j = 0; j < h.length; j++) {
                const sel = barisBulan[j];
                if (typeof sel === 'string' && sel.trim() !== '') {
                    terakhir = sel;
                } else if (typeof sel === 'number' && sel >= 20000) {
                    terakhir = sel;
                } else if (sel instanceof Date) {
                    terakhir = sel;
                }
                if (!h[j].includes('upah')) {
                    continue;
                }
                const hj = data[hr][j];
                const b = normalisasiBulan(terakhir) || (typeof hj === 'string' ? normalisasiBulan(hj) : '');
                if (b && !sudah.has(b)) {
                    sudah.add(b);
                    kolom.push({ col: j, bulan: b });
                }
            }
            if (kolom.length === 0) {
                throw new Error('KP:Kolom "Upah Sebenarnya" per bulan tidak ditemukan di File BU. Gunakan template Data BU resmi.');
            }
        }

        if (iNik < 0 && iKartu < 0) {
            throw new Error('KP:Kolom NIK atau Nomor Kartu tidak ditemukan di File BU.');
        }

        const rekap = {};
        const namaBU = [];

        for (let i = awalData(data, hr); i < data.length; i++) {
            const row = data[i] || [];
            const nik = iNik >= 0 ? bersihkanKunci(row[iNik]) : '';
            const kartu = iKartu >= 0 ? bersihkanKunci(row[iKartu]) : '';
            if (!nik && !kartu) {
                continue;
            }
            if (iPerusahaan >= 0 && row[iPerusahaan]) {
                const n = String(row[iPerusahaan]).trim();
                if (n && !namaBU.includes(n)) {
                    namaBU.push(n);
                }
            }
            const nama = (iNama >= 0 && row[iNama]) ? String(row[iNama]).trim() : '';

            if (modeLama) {
                const bulan = normalisasiBulan(row[iBulanLama]);
                if (!bulan) {
                    continue;
                }
                if (!rekap[bulan]) {
                    rekap[bulan] = [];
                }
                const upahLama = round2(angka(row[iGaji]) + (iTunj >= 0 ? angka(row[iTunj]) : 0));
                rekap[bulan].push({ nik: nik, kartu: kartu, nama: nama, upah: upahLama });
            } else {
                kolom.forEach(function (k) {
                    const sel = row[k.col];
                    if (sel === undefined || sel === null || String(sel).trim() === '') {
                        return;
                    }
                    if (!rekap[k.bulan]) {
                        rekap[k.bulan] = [];
                    }
                    rekap[k.bulan].push({ nik: nik, kartu: kartu, nama: nama, upah: round2(angka(sel)) });
                });
            }
        }

        return { rekap: rekap, namaBU: namaBU };
    }

    // Pencocokan satu bulan: NIK terlebih dahulu, lalu Nomor Kartu (tidak pernah berdasarkan nama)
    function cocokkan(listBpjs, listBu) {
        const idxNik = new Map();
        const idxKartu = new Map();

        listBu.forEach(function (r, i) {
            if (r.nik && !idxNik.has(r.nik)) {
                idxNik.set(r.nik, i);
            }
            if (r.kartu && !idxKartu.has(r.kartu)) {
                idxKartu.set(r.kartu, i);
            }
        });

        const dipakai = new Set();
        const pasangan = [];
        const bpjsSisa = [];

        listBpjs.forEach(function (b) {
            let i;
            if (b.nik && idxNik.has(b.nik) && !dipakai.has(idxNik.get(b.nik))) {
                i = idxNik.get(b.nik);
            } else if (b.kartu && idxKartu.has(b.kartu) && !dipakai.has(idxKartu.get(b.kartu))) {
                i = idxKartu.get(b.kartu);
            }

            if (i !== undefined) {
                dipakai.add(i);
                pasangan.push([b, listBu[i]]);
            } else {
                bpjsSisa.push(b);
            }
        });

        return {
            pasangan: pasangan,
            bpjsSisa: bpjsSisa,
            buSisa: listBu.filter(function (_item, idx) { return !dipakai.has(idx); }),
        };
    }

    function ketGagal(nik, sisi) {
        if (!nikLengkap(nik)) {
            return 'NIK tidak lengkap';
        }
        return sisi === 'bpjs' ? '' : 'Belum didaftarkan di BPJS';
    }

    function bacaExcel(file) {
        return new Promise(function (resolve, reject) {
            if (typeof window.XLSX === 'undefined') {
                reject(new Error('KP:Pustaka SheetJS lokal tidak tersedia. Muat ulang halaman.'));
                return;
            }
            const reader = new FileReader();
            reader.onload = function (e) {
                try {
                    const workbook = window.XLSX.read(new Uint8Array(e.target.result), { type: 'array' });
                    const firstSheetName = workbook.SheetNames[0];
                    if (!firstSheetName) {
                        reject(new Error('KP:File Excel tidak memiliki sheet yang dapat dibaca.'));
                        return;
                    }
                    const rows = window.XLSX.utils.sheet_to_json(workbook.Sheets[firstSheetName], { header: 1 });
                    resolve(rows);
                } catch (err) {
                    reject(err);
                }
            };
            reader.onerror = function () {
                reject(new Error('KP:Gagal membaca berkas dari perangkat Anda.'));
            };
            reader.readAsArrayBuffer(file);
        });
    }

    function renderFileChip(file, chipEl) {
        if (!chipEl) {
            return;
        }
        chipEl.textContent = '';
        if (!file) {
            chipEl.classList.add('d-none');
            return;
        }
        const sizeKb = Math.max(1, Math.round(file.size / 1024));
        const chip = document.createElement('span');
        chip.className = 'smv-file-chip';
        chip.append(
            createIcon('fa-solid fa-file-excel'),
            document.createTextNode(' ' + file.name + ' (' + sizeKb + ' KB)')
        );
        chipEl.appendChild(chip);
        chipEl.classList.remove('d-none');
    }

    function setupDropzone(dropEl, inputEl, chipEl) {
        if (!dropEl || !inputEl) {
            return;
        }
        inputEl.addEventListener('change', function () {
            const file = inputEl.files && inputEl.files[0] ? inputEl.files[0] : null;
            renderFileChip(file, chipEl);
        });
        dropEl.addEventListener('dragover', function (ev) {
            ev.preventDefault();
            dropEl.classList.add('is-dragover');
        });
        dropEl.addEventListener('dragleave', function () {
            dropEl.classList.remove('is-dragover');
        });
        dropEl.addEventListener('drop', function (ev) {
            ev.preventDefault();
            dropEl.classList.remove('is-dragover');
            const files = ev.dataTransfer ? ev.dataTransfer.files : null;
            if (!files || files.length === 0) {
                return;
            }
            const file = files[0];
            if (!/\.(xlsx|xls)$/i.test(file.name)) {
                notify('warning', 'Hanya berkas Excel (.xlsx atau .xls) yang didukung.');
                return;
            }
            try {
                const dt = new DataTransfer();
                dt.items.add(file);
                inputEl.files = dt.files;
            } catch (_e) {
                // Fallback pada browser yang membatasi assignment FileList
            }
            renderFileChip(file, chipEl);
        });
    }

    function renderNotices() {
        if (!vlookupNoticeEl || !vlookupNoticeTextEl) {
            return;
        }
        vlookupNoticeTextEl.textContent = '';
        if (!Array.isArray(noticeList) || noticeList.length === 0) {
            vlookupNoticeEl.classList.add('d-none');
            return;
        }
        noticeList.forEach(function (item, idx) {
            const p = document.createElement('div');
            if (idx > 0) {
                p.className = 'mt-1';
            }
            p.textContent = item;
            vlookupNoticeTextEl.appendChild(p);
        });
        vlookupNoticeEl.classList.remove('d-none');
    }

    function simpanState() {
        try {
            window.sessionStorage.setItem(KUNCI_STATE, JSON.stringify({
                infoProses: infoProses,
                hasilRekon: hasilRekon,
                dataGagal: dataGagal,
                ringkasan: ringkasan,
                noticeList: noticeList,
            }));
        } catch (_e) {
            // Abaikan jika kuota sessionStorage penuh
        }
    }

    function pulihkanState() {
        try {
            const raw = window.sessionStorage.getItem(KUNCI_STATE);
            if (!raw) {
                return;
            }
            const parsed = JSON.parse(raw);
            if (!parsed || !Array.isArray(parsed.ringkasan)) {
                return;
            }
            hasilRekon = Array.isArray(parsed.hasilRekon) ? parsed.hasilRekon : [];
            dataGagal = Array.isArray(parsed.dataGagal) ? parsed.dataGagal : [];
            ringkasan = parsed.ringkasan;
            infoProses = parsed.infoProses || null;
            noticeList = Array.isArray(parsed.noticeList) ? parsed.noticeList : [];
            renderHasil();
        } catch (_e) {
            // Abaikan state rusak
        }
    }

    function bersihkanHasil() {
        hasilRekon = [];
        dataGagal = [];
        ringkasan = [];
        infoProses = null;
        noticeList = [];
        bulanAktif = '';
        try {
            window.sessionStorage.removeItem(KUNCI_STATE);
        } catch (_e) {
            // Abaikan
        }
        if (areaHasilEl) {
            areaHasilEl.classList.add('d-none');
        }
        renderHasil();
        notify('info', 'Tampilan hasil VLOOKUP sementara telah dibersihkan.');
    }

    function buildEmptyRow(colSpan, iconClass, message) {
        const tr = document.createElement('tr');
        const td = document.createElement('td');
        td.colSpan = colSpan;

        const box = document.createElement('div');
        box.className = 'smv-empty py-4';
        box.appendChild(createIcon(iconClass));
        const p = document.createElement('p');
        p.className = 'mb-0';
        p.textContent = message;
        box.appendChild(p);

        td.appendChild(box);
        tr.appendChild(td);
        return tr;
    }

    function renderHasil() {
        const ada = ringkasan.length > 0;
        if (txtBerhasilEl) {
            txtBerhasilEl.textContent = hasilRekon.length + ' Cocok';
        }
        if (txtGagalEl) {
            txtGagalEl.textContent = dataGagal.length + ' Gagal';
        }
        if (areaHasilEl) {
            areaHasilEl.classList.toggle('d-none', !ada);
        }

        if (infoDetailEl) {
            infoDetailEl.textContent = '';
            if (ada && infoProses) {
                infoDetailEl.append(document.createTextNode('Hasil VLOOKUP terakhir · '));
                const strongNama = document.createElement('strong');
                strongNama.textContent = String(infoProses.nama || '-');
                infoDetailEl.append(
                    strongNama,
                    document.createTextNode(' · bulan dibaca: ' + String(infoProses.bulan || '-') + ' · diproses ' + String(infoProses.waktu || '-') + ' '),
                );
                const hint = document.createElement('span');
                hint.className = 'text-muted';
                hint.textContent = '(disimpan di browser ini selama sesi)';
                infoDetailEl.appendChild(hint);
            } else {
                infoDetailEl.textContent = 'Belum ada hasil VLOOKUP pada sesi ini. Unggah dua file Excel di atas untuk memulai.';
            }
        }

        renderNotices();

        if (tbBulanEl) {
            tbBulanEl.textContent = '';
            if (!ada) {
                tbBulanEl.appendChild(buildEmptyRow(6, 'fa-regular fa-folder-open', 'Belum ada hasil VLOOKUP.'));
            } else {
                ringkasan.forEach(function (r, idx) {
                    const tr = document.createElement('tr');
                    if (bulanAktif === r.bulan) {
                        tr.classList.add('is-saved');
                    }

                    const tdNo = document.createElement('td');
                    tdNo.className = 'smv-col-num';
                    tdNo.textContent = String(idx + 1);

                    const tdBln = document.createElement('td');
                    tdBln.className = 'fw-semibold';
                    tdBln.textContent = String(r.bulan || '');

                    const tdCocok = document.createElement('td');
                    tdCocok.className = 'text-end smv-num';
                    tdCocok.textContent = String(r.cocok || 0);

                    const tdGagal = document.createElement('td');
                    tdGagal.className = 'text-end smv-num';
                    tdGagal.textContent = String(r.gagal || 0);

                    const tdIuran = document.createElement('td');
                    tdIuran.className = 'text-end smv-num';
                    tdIuran.textContent = rpDecimal(r.tercatat);

                    const tdAksi = document.createElement('td');
                    tdAksi.className = 'text-center';
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'smv-btn smv-btn-outline smv-btn-sm';
                    btn.setAttribute('data-bulan', String(r.bulan || ''));
                    btn.append(createIcon('fa-solid fa-list'), document.createTextNode(' Detail'));
                    tdAksi.appendChild(btn);

                    tr.append(tdNo, tdBln, tdCocok, tdGagal, tdIuran, tdAksi);
                    tbBulanEl.appendChild(tr);
                });
            }
        }

        renderDaftar();
    }

    function renderDaftar() {
        const cocok = hasilRekon.filter(function (r) { return !bulanAktif || r.bulan === bulanAktif; });
        const gagal = dataGagal.filter(function (r) { return !bulanAktif || r.bulan === bulanAktif; });

        if (nCocokEl) {
            nCocokEl.textContent = String(cocok.length);
        }
        if (nGagalEl) {
            nGagalEl.textContent = String(gagal.length);
        }
        if (labelBulanEl) {
            labelBulanEl.textContent = bulanAktif ? 'Bulan ' + bulanAktif : 'Semua bulan';
        }
        if (btnSemuaBulanEl) {
            btnSemuaBulanEl.classList.toggle('d-none', !bulanAktif);
        }

        if (tbCocokEl) {
            tbCocokEl.textContent = '';
            if (cocok.length === 0) {
                tbCocokEl.appendChild(buildEmptyRow(12, 'fa-regular fa-folder-open', 'Belum ada data yang cocok.'));
            } else {
                const frag = document.createDocumentFragment();
                cocok.slice(0, MAKS_BARIS_TAMPIL).forEach(function (r, idx) {
                    const tr = document.createElement('tr');

                    const tdNo = document.createElement('td');
                    tdNo.className = 'smv-col-num';
                    tdNo.textContent = String(idx + 1);

                    const tdBln = document.createElement('td');
                    tdBln.className = 'text-nowrap';
                    tdBln.textContent = String(r.bulan || '');

                    const tdNik = document.createElement('td');
                    tdNik.className = 'text-nowrap smv-mono';
                    tdNik.textContent = String(r.nik || r.kartu || '-');

                    const tdNama = document.createElement('td');
                    tdNama.className = 'fw-semibold text-nowrap';
                    tdNama.textContent = String(r.nama || '-');

                    const tdUpahBpjs = document.createElement('td');
                    tdUpahBpjs.className = 'text-end smv-num text-nowrap';
                    tdUpahBpjs.textContent = rpDecimal(r.upah_bpjs);

                    const tdUpahRiil = document.createElement('td');
                    tdUpahRiil.className = 'text-end smv-num text-nowrap';
                    tdUpahRiil.textContent = rpDecimal(r.upah_riil);

                    const tdUpahValid = document.createElement('td');
                    tdUpahValid.className = 'text-end smv-num text-nowrap';
                    tdUpahValid.textContent = rpDecimal(r.upah_validasi);

                    const tdSelUpah = document.createElement('td');
                    tdSelUpah.className = 'text-end smv-num text-nowrap';
                    tdSelUpah.textContent = rpDecimal(r.selisih_upah);

                    const tdIuranTercatat = document.createElement('td');
                    tdIuranTercatat.className = 'text-end smv-num text-nowrap';
                    tdIuranTercatat.textContent = rpDecimal(r.iuran_tercatat);

                    const tdIuranSeharusnya = document.createElement('td');
                    tdIuranSeharusnya.className = 'text-end smv-num text-nowrap';
                    tdIuranSeharusnya.textContent = rpDecimal(r.iuran_seharusnya);

                    const tdKoreksi = document.createElement('td');
                    const korNum = Number(r.koreksi || 0);
                    tdKoreksi.className = 'text-end smv-num smv-delta text-nowrap' + (korNum > 0.5 ? ' is-pos' : (korNum < -0.5 ? ' is-neg' : ''));
                    tdKoreksi.textContent = rpDecimal(korNum);

                    const tdCatatan = document.createElement('td');
                    const catList = Array.isArray(r.catatan) ? r.catatan : [];
                    const wrapCat = document.createElement('div');
                    wrapCat.className = 'd-flex flex-wrap gap-1';
                    catList.forEach(function (c) {
                        const badge = document.createElement('span');
                        if (String(c).includes('rendah') || String(c).includes('tidak lengkap')) {
                            badge.className = 'smv-badge smv-badge-danger';
                        } else if (String(c).includes('tinggi')) {
                            badge.className = 'smv-badge smv-badge-warning';
                        } else if (String(c) === 'Sesuai') {
                            badge.className = 'smv-badge smv-badge-success';
                        } else {
                            badge.className = 'smv-badge smv-badge-info';
                        }
                        badge.textContent = String(c);
                        wrapCat.appendChild(badge);
                    });
                    tdCatatan.appendChild(wrapCat);

                    tr.append(
                        tdNo, tdBln, tdNik, tdNama,
                        tdUpahBpjs, tdUpahRiil, tdUpahValid, tdSelUpah,
                        tdIuranTercatat, tdIuranSeharusnya, tdKoreksi, tdCatatan
                    );
                    frag.appendChild(tr);
                });

                if (cocok.length > MAKS_BARIS_TAMPIL) {
                    const trMore = document.createElement('tr');
                    const tdMore = document.createElement('td');
                    tdMore.colSpan = 12;
                    tdMore.className = 'text-center text-muted py-3';
                    tdMore.textContent = 'Menampilkan ' + MAKS_BARIS_TAMPIL + ' dari ' + cocok.length + ' pekerja. Unduh Excel untuk daftar lengkap.';
                    trMore.appendChild(tdMore);
                    frag.appendChild(trMore);
                }
                tbCocokEl.appendChild(frag);
            }
        }

        if (tbGagalEl) {
            tbGagalEl.textContent = '';
            if (gagal.length === 0) {
                const msg = ringkasan.length
                    ? 'Tidak ada data gagal. Semua pekerja terdaftar di BPJS dan di Badan Usaha.'
                    : 'Belum ada hasil VLOOKUP.';
                tbGagalEl.appendChild(buildEmptyRow(10, 'fa-regular fa-folder-open', msg));
            } else {
                const frag = document.createDocumentFragment();
                gagal.slice(0, MAKS_BARIS_TAMPIL).forEach(function (r, idx) {
                    const tr = document.createElement('tr');

                    const tdNo = document.createElement('td');
                    tdNo.className = 'smv-col-num';
                    tdNo.textContent = String(idx + 1);

                    const tdBln = document.createElement('td');
                    tdBln.className = 'text-nowrap';
                    tdBln.textContent = String(r.bulan || '');

                    const tdNik = document.createElement('td');
                    tdNik.className = 'text-nowrap smv-mono';
                    tdNik.textContent = String(r.nik || '-');

                    const tdKartu = document.createElement('td');
                    tdKartu.className = 'text-nowrap smv-mono';
                    tdKartu.textContent = String(r.kartu || '-');

                    const tdNama = document.createElement('td');
                    tdNama.className = 'fw-semibold text-nowrap';
                    tdNama.textContent = String(r.nama || '-');

                    const tdBpjs = document.createElement('td');
                    tdBpjs.className = 'text-center';
                    const bBpjs = document.createElement('span');
                    bBpjs.className = 'smv-badge ' + (r.bpjs === 'ADA' ? 'smv-badge-success' : 'smv-badge-danger');
                    bBpjs.textContent = String(r.bpjs || '-');
                    tdBpjs.appendChild(bBpjs);

                    const tdBu = document.createElement('td');
                    tdBu.className = 'text-center';
                    const bBu = document.createElement('span');
                    bBu.className = 'smv-badge ' + (r.bu === 'ADA' ? 'smv-badge-success' : 'smv-badge-danger');
                    bBu.textContent = String(r.bu || '-');
                    tdBu.appendChild(bBu);

                    const tdKet = document.createElement('td');
                    const ket = r.ket === 'Sudah resign, belum dilaporkan' ? '' : String(r.ket || '');
                    if (ket) {
                        const bKet = document.createElement('span');
                        bKet.className = 'smv-badge ' + (ket === 'Belum didaftarkan di BPJS' ? 'smv-badge-danger' : 'smv-badge-warning');
                        bKet.textContent = ket;
                        tdKet.appendChild(bKet);
                    } else {
                        const dash = document.createElement('span');
                        dash.className = 'text-muted';
                        dash.textContent = '-';
                        tdKet.appendChild(dash);
                    }

                    const tdIuran = document.createElement('td');
                    tdIuran.className = 'text-end smv-num text-nowrap';
                    tdIuran.textContent = (r.iuran === null || r.iuran === undefined) ? '-' : rpDecimal(r.iuran);

                    const tdUpah = document.createElement('td');
                    tdUpah.className = 'text-end smv-num text-nowrap';
                    tdUpah.textContent = (r.upah === null || r.upah === undefined) ? '-' : rpDecimal(r.upah);

                    tr.append(tdNo, tdBln, tdNik, tdKartu, tdNama, tdBpjs, tdBu, tdKet, tdIuran, tdUpah);
                    frag.appendChild(tr);
                });

                if (gagal.length > MAKS_BARIS_TAMPIL) {
                    const trMore = document.createElement('tr');
                    const tdMore = document.createElement('td');
                    tdMore.colSpan = 10;
                    tdMore.className = 'text-center text-muted py-3';
                    tdMore.textContent = 'Menampilkan ' + MAKS_BARIS_TAMPIL + ' dari ' + gagal.length + ' pekerja. Unduh Excel untuk daftar lengkap.';
                    trMore.appendChild(tdMore);
                    frag.appendChild(trMore);
                }
                tbGagalEl.appendChild(frag);
            }
        }
    }

    function pilihBulan(b) {
        bulanAktif = b || '';
        renderHasil();
        if (daftarPekerjaEl) {
            daftarPekerjaEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function tampilDetail(tab) {
        const isCocok = tab !== 'gagal';
        if (wrapCocokEl) {
            wrapCocokEl.classList.toggle('d-none', !isCocok);
        }
        if (wrapGagalEl) {
            wrapGagalEl.classList.toggle('d-none', isCocok);
        }
        if (tabCocokEl) {
            tabCocokEl.classList.toggle('is-active', isCocok);
            tabCocokEl.setAttribute('aria-selected', isCocok ? 'true' : 'false');
        }
        if (tabGagalEl) {
            tabGagalEl.classList.toggle('is-active', !isCocok);
            tabGagalEl.setAttribute('aria-selected', !isCocok ? 'true' : 'false');
        }
        if (daftarPekerjaEl) {
            daftarPekerjaEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function safeExcelString(val) {
        const s = String(val === undefined || val === null ? '' : val);
        if (/^[\s]*[=+\-@\t\r]/.test(s)) {
            return "'" + s;
        }
        return s;
    }

    function applyNumericFormat(ws, numCols, rowCount) {
        for (let r = 1; r <= rowCount; r++) {
            numCols.forEach(function (cIdx) {
                const ref = window.XLSX.utils.encode_cell({ r: r, c: cIdx });
                if (ws[ref] && typeof ws[ref].v === 'number') {
                    ws[ref].t = 'n';
                    ws[ref].z = '#,##0';
                }
            });
        }
    }

    function downloadHasilExcel() {
        if (ringkasan.length === 0) {
            notify('warning', 'Belum ada hasil VLOOKUP untuk diunduh.');
            return;
        }
        if (typeof window.XLSX === 'undefined') {
            notify('danger', 'Pustaka SheetJS lokal belum termuat. Muat ulang halaman.');
            return;
        }

        const wb = window.XLSX.utils.book_new();

        // Sheet 1: Ringkasan Bulan
        const aoa0 = [['Bulan', 'Cocok', 'Gagal', 'Iuran Tercatat', 'Iuran Seharusnya', 'Selisih Iuran']];
        ringkasan.forEach(function (r) {
            aoa0.push([
                safeExcelString(r.bulan),
                Number(r.cocok || 0),
                Number(r.gagal || 0),
                Number(r.tercatat || 0),
                Number(r.seharusnya || 0),
                Number(r.selisih || 0),
            ]);
        });
        const ws0 = window.XLSX.utils.aoa_to_sheet(aoa0);
        ws0['!cols'] = [
            { wch: 16 }, { wch: 12 }, { wch: 12 }, { wch: 20 }, { wch: 20 }, { wch: 20 },
        ];
        applyNumericFormat(ws0, [1, 2, 3, 4, 5], ringkasan.length);
        window.XLSX.utils.book_append_sheet(wb, ws0, 'Ringkasan Bulan');

        // Sheet 2: Hasil Rekonsiliasi
        const aoa1 = [[
            'Bulan',
            'NIK',
            'Nomor Kartu',
            'Nama',
            'Upah Dilaporkan (Iuran/' + TARIF_PERSEN_LABEL + '%)',
            'Upah Sebenarnya (Gapok + Tunj. Tetap)',
            'Upah Validasi (UMK/Maks)',
            'Selisih Upah',
            'Iuran Tercatat',
            'Iuran Seharusnya',
            'Selisih Iuran',
            'Catatan',
        ]];
        hasilRekon.forEach(function (r) {
            aoa1.push([
                safeExcelString(r.bulan),
                safeExcelString(r.nik || ''),
                safeExcelString(r.kartu || ''),
                safeExcelString(r.nama || ''),
                Number(r.upah_bpjs || 0),
                Number(r.upah_riil || 0),
                Number(r.upah_validasi || 0),
                Number(r.selisih_upah || 0),
                Number(r.iuran_tercatat || 0),
                Number(r.iuran_seharusnya || 0),
                Number(r.koreksi || 0),
                safeExcelString(Array.isArray(r.catatan) ? r.catatan.join('; ') : ''),
            ]);
        });
        const ws1 = window.XLSX.utils.aoa_to_sheet(aoa1);
        ws1['!cols'] = [
            { wch: 14 }, { wch: 20 }, { wch: 18 }, { wch: 30 },
            { wch: 22 }, { wch: 24 }, { wch: 22 }, { wch: 18 },
            { wch: 18 }, { wch: 18 }, { wch: 18 }, { wch: 34 },
        ];
        applyNumericFormat(ws1, [4, 5, 6, 7, 8, 9, 10], hasilRekon.length);
        window.XLSX.utils.book_append_sheet(wb, ws1, 'Hasil Rekonsiliasi');

        // Sheet 3 (opsional bila ada pekerja gagal dicocokkan): Gagal Dicocokkan
        if (dataGagal.length > 0) {
            const aoa2 = [[
                'Bulan', 'NIK', 'Nomor Kartu', 'Nama',
                'Kepesertaan BPJS', 'Kepesertaan BU', 'Iuran Tercatat', 'Upah BU', 'Keterangan',
            ]];
            dataGagal.forEach(function (e) {
                const ketVal = (e.ket && e.ket !== 'Sudah resign, belum dilaporkan') ? e.ket : '-';
                aoa2.push([
                    safeExcelString(e.bulan),
                    safeExcelString(e.nik || ''),
                    safeExcelString(e.kartu || ''),
                    safeExcelString(e.nama || ''),
                    safeExcelString(e.bpjs || ''),
                    safeExcelString(e.bu || ''),
                    (e.iuran === null || e.iuran === undefined) ? '' : Number(e.iuran),
                    (e.upah === null || e.upah === undefined) ? '' : Number(e.upah),
                    safeExcelString(ketVal),
                ]);
            });
            const ws2 = window.XLSX.utils.aoa_to_sheet(aoa2);
            ws2['!cols'] = [
                { wch: 14 }, { wch: 20 }, { wch: 18 }, { wch: 30 },
                { wch: 18 }, { wch: 16 }, { wch: 18 }, { wch: 18 }, { wch: 32 },
            ];
            applyNumericFormat(ws2, [6, 7], dataGagal.length);
            window.XLSX.utils.book_append_sheet(wb, ws2, 'Gagal Dicocokkan');
        }

        window.XLSX.writeFile(wb, 'Laporan_Detail_Pekerja.xlsx');
        notify('success', 'File Laporan_Detail_Pekerja.xlsx berhasil dibuat.');
    }

    async function prosesVlookup() {
        const fileBpjs = fileBpjsEl && fileBpjsEl.files ? fileBpjsEl.files[0] : null;
        const fileBu = fileBuEl && fileBuEl.files ? fileBuEl.files[0] : null;

        if (!fileBpjs || !fileBu) {
            notify('warning', 'Harap pilih File Master BPJS dan File Data Badan Usaha terlebih dahulu.');
            if (!fileBpjs && fileBpjsEl) {
                fileBpjsEl.focus();
            } else if (fileBuEl) {
                fileBuEl.focus();
            }
            return;
        }

        if (window.SMV && typeof window.SMV.setLoading === 'function') {
            window.SMV.setLoading(btnProsesEl, true, 'Memproses...');
        }

        try {
            const dataBpjs = await bacaExcel(fileBpjs);
            const dataBu = await bacaExcel(fileBu);
            const bpjs = bacaBpjs(dataBpjs);
            const bu = bacaBu(dataBu);

            const bulanBpjs = NAMA_BULAN.filter(function (b) { return Boolean(bpjs.rekap[b]); });
            const bulanBu = NAMA_BULAN.filter(function (b) { return Boolean(bu.rekap[b]); });
            const bulanProses = NAMA_BULAN.filter(function (b) { return Boolean(bpjs.rekap[b] && bu.rekap[b]); });

            if (bulanProses.length === 0) {
                throw new Error(
                    'KP:Tidak ada bulan yang sama di kedua file. ' +
                    'Bulan di File BPJS: ' + (bulanBpjs.join(', ') || '-') + '. ' +
                    'Bulan di File BU: ' + (bulanBu.join(', ') || '-') + '.'
                );
            }

            const dilewati = bulanBpjs
                .filter(function (b) { return !bu.rekap[b]; })
                .map(function (b) { return b + ' (hanya ada di File BPJS)'; })
                .concat(
                    bulanBu
                        .filter(function (b) { return !bpjs.rekap[b]; })
                        .map(function (b) { return b + ' (hanya ada di File BU)'; })
                );

            hasilRekon = [];
            dataGagal = [];
            ringkasan = [];
            bulanAktif = '';

            bulanProses.forEach(function (bln) {
                const m = cocokkan(bpjs.rekap[bln], bu.rekap[bln]);
                let tercatat = 0;
                let seharusnya = 0;

                m.pasangan.forEach(function (p) {
                    const b = p[0];
                    const u = p[1];
                    const upahDilaporkan = round2(b.iuran / TARIF_IURAN);

                    let upahValid = u.upah;
                    if (upahValid < BATAS_UMK) {
                        upahValid = BATAS_UMK;
                    } else if (upahValid > BATAS_ATAS) {
                        upahValid = BATAS_ATAS;
                    }
                    upahValid = round2(upahValid);

                    const iuranSeharusnya = round2(upahValid * TARIF_IURAN);
                    const selisihUpah = round2(upahValid - upahDilaporkan);
                    const koreksi = round2(iuranSeharusnya - b.iuran);
                    const nikTampil = [b.nik, u.nik].find(nikLengkap) || b.nik || u.nik;

                    tercatat = round2(tercatat + b.iuran);
                    seharusnya = round2(seharusnya + iuranSeharusnya);

                    const catatan = [];
                    if (Math.abs(upahDilaporkan - BATAS_UMK) <= 20) {
                        catatan.push('Dilaporkan sebesar UMK');
                    }
                    if (selisihUpah > 1) {
                        catatan.push('Upah dilaporkan lebih rendah');
                    } else if (selisihUpah < -1) {
                        catatan.push('Upah dilaporkan lebih tinggi');
                    } else {
                        catatan.push('Sesuai');
                    }
                    if (!nikLengkap(nikTampil)) {
                        catatan.push('NIK tidak lengkap');
                    }

                    hasilRekon.push({
                        bulan: bln,
                        nik: nikTampil,
                        kartu: b.kartu || u.kartu,
                        nama: b.nama || u.nama || '-',
                        upah_bpjs: upahDilaporkan,
                        upah_riil: u.upah,
                        upah_validasi: upahValid,
                        selisih_upah: selisihUpah,
                        iuran_tercatat: b.iuran,
                        iuran_seharusnya: iuranSeharusnya,
                        koreksi: koreksi,
                        catatan: catatan,
                    });
                });

                m.bpjsSisa.forEach(function (b) {
                    dataGagal.push({
                        bulan: bln,
                        nik: b.nik,
                        kartu: b.kartu,
                        nama: b.nama || '-',
                        iuran: b.iuran,
                        upah: null,
                        bpjs: 'ADA',
                        bu: 'TIDAK ADA',
                        ket: ketGagal(b.nik, 'bpjs'),
                    });
                });

                m.buSisa.forEach(function (u) {
                    dataGagal.push({
                        bulan: bln,
                        nik: u.nik,
                        kartu: u.kartu,
                        nama: u.nama || '-',
                        iuran: null,
                        upah: u.upah,
                        bpjs: 'TIDAK ADA',
                        bu: 'ADA',
                        ket: ketGagal(u.nik, 'bu'),
                    });
                });

                ringkasan.push({
                    bulan: bln,
                    cocok: m.pasangan.length,
                    gagal: m.bpjsSisa.length + m.buSisa.length,
                    tercatat: tercatat,
                    seharusnya: seharusnya,
                    selisih: round2(seharusnya - tercatat),
                });
            });

            const namaPakai = bu.namaBU.length ? bu.namaBU[0] : '';
            const notices = [];
            if (dilewati.length > 0) {
                notices.push('Bulan dilewati (tidak beririsan di kedua file): ' + dilewati.join('; ') + '.');
            }
            if (bpjs.tanpaBulan > 0) {
                notices.push(bpjs.tanpaBulan + ' baris pada File Master BPJS dilewati karena kolom Bulan kosong atau tidak terbaca.');
            }
            if (bu.namaBU.length > 1) {
                notices.push('File BU berisi lebih dari satu nama perusahaan. Yang dipakai: "' + namaPakai + '".');
            }

            const simpan = ringkasan
                .filter(function (r) { return r.cocok > 0; })
                .map(function (r) {
                    return {
                        bulan: r.bulan,
                        jml: r.cocok,
                        tag_bpjs: r.tercatat,
                        dib_bpjs: r.tercatat,
                        tag_bu: r.seharusnya,
                        dib_bu: r.tercatat,
                    };
                });

            if (!namaPakai) {
                notices.push('Nama Badan Usaha tidak ditemukan pada File Data BU. Data belum disimpan ke BAR; lengkapi kolom Nama Badan Usaha lalu jalankan ulang VLOOKUP.');
            } else if (simpan.length === 0) {
                notices.push('Tidak ada pekerja yang cocok pada bulan mana pun. Data tidak disimpan ke BAR.');
            }

            infoProses = {
                waktu: new Date().toLocaleString('id-ID'),
                nama: namaPakai,
                bulan: bulanProses.join(', '),
            };
            noticeList = notices;
            simpanState();
            renderHasil();

            if (!namaPakai || simpan.length === 0) {
                if (window.SMV && typeof window.SMV.setLoading === 'function') {
                    window.SMV.setLoading(btnProsesEl, false);
                }
                notify('warning', !namaPakai
                    ? 'VLOOKUP selesai, tetapi Nama Badan Usaha kosong sehingga belum disimpan ke BAR.'
                    : 'VLOOKUP selesai, tetapi tidak ada pekerja yang cocok sehingga tidak disimpan ke BAR.');
                return;
            }

            if (formBanyakEl && bNamaEl && bTahunEl && bDataEl && tahunProsesEl) {
                bNamaEl.value = namaPakai;
                bTahunEl.value = tahunProsesEl.value;
                bDataEl.value = JSON.stringify(simpan);
                formBanyakEl.submit();
            } else if (window.SMV && typeof window.SMV.setLoading === 'function') {
                window.SMV.setLoading(btnProsesEl, false);
            }
        } catch (err) {
            if (window.SMV && typeof window.SMV.setLoading === 'function') {
                window.SMV.setLoading(btnProsesEl, false);
            }
            const msg = (err && err.message && err.message.indexOf('KP:') === 0)
                ? err.message.slice(3)
                : 'Gagal membaca Excel. Pastikan File Master BPJS memiliki kolom NIK/Nomor Kartu, Bulan, Total Iuran, dan File BU memiliki kolom NIK/Nomor Kartu serta Upah Sebenarnya per bulan.';
            notify('danger', msg);
        }
    }

    function isiModalBulan(kunci) {
        const tbody = document.getElementById('isiBulanBar');
        const titleEl = document.getElementById('judulBulanBar');
        if (!tbody) {
            return;
        }

        const namaMap = BAR_DETAIL.nama || {};
        const bulanMap = BAR_DETAIL.bulan || {};
        const namaBu = String(namaMap[kunci] || '');
        const daftar = Array.isArray(bulanMap[kunci]) ? bulanMap[kunci].slice() : [];

        daftar.sort(function (a, b) {
            const diff = (URUT_BULAN[a.bulan] ?? 99) - (URUT_BULAN[b.bulan] ?? 99);
            return diff !== 0 ? diff : (Number(a.id || 0) - Number(b.id || 0));
        });

        if (titleEl) {
            titleEl.textContent = namaBu + ' – Tahun ' + String(BAR_DETAIL.tahun || '');
        }

        tbody.textContent = '';
        if (daftar.length === 0) {
            tbody.appendChild(buildEmptyRow(10, 'fa-regular fa-calendar', 'Belum ada rincian bulan.'));
            return;
        }

        const frag = document.createDocumentFragment();
        daftar.forEach(function (r) {
            const tr = document.createElement('tr');

            const tdBulan = document.createElement('td');
            tdBulan.className = 'fw-semibold text-nowrap';
            tdBulan.textContent = String(r.bulan || '');

            const tdJml = document.createElement('td');
            tdJml.className = 'text-center smv-num';
            tdJml.textContent = String(r.jml || 0);

            const tdTagBpjs = document.createElement('td');
            tdTagBpjs.className = 'text-end smv-num text-nowrap';
            tdTagBpjs.textContent = rpDecimal(r.tag_bpjs);

            const tdDibBpjs = document.createElement('td');
            tdDibBpjs.className = 'text-end smv-num text-nowrap';
            tdDibBpjs.textContent = rpDecimal(r.dib_bpjs);

            const tdTagBu = document.createElement('td');
            tdTagBu.className = 'text-end smv-num text-nowrap';
            tdTagBu.textContent = rpDecimal(r.tag_bu);

            const tdDibBu = document.createElement('td');
            tdDibBu.className = 'text-end smv-num text-nowrap';
            tdDibBu.textContent = rpDecimal(r.dib_bu);

            const tdTagRek = document.createElement('td');
            tdTagRek.className = 'text-end smv-num text-nowrap';
            tdTagRek.textContent = rpDecimal(r.tag_rek);

            const tdKor = document.createElement('td');
            tdKor.className = 'text-end smv-num smv-delta is-info text-nowrap';
            tdKor.textContent = rpDecimal(r.koreksi);

            const tdSel = document.createElement('td');
            const selVal = Number(r.selisih || 0);
            tdSel.className = 'text-end smv-num smv-delta ' + (selVal < 0 ? 'is-neg' : 'is-pos') + ' text-nowrap';
            tdSel.textContent = rpDecimal(selVal);

            const tdAksi = document.createElement('td');
            tdAksi.className = 'text-center';
            const btnDel = document.createElement('button');
            btnDel.type = 'button';
            btnDel.className = 'smv-btn-icon is-danger btn-hapus-bulan';
            btnDel.title = 'Hapus bulan ini';
            btnDel.setAttribute('aria-label', 'Hapus data ' + namaBu + ' bulan ' + String(r.bulan || ''));
            btnDel.setAttribute('data-id', String(r.id || 0));
            btnDel.setAttribute('data-nama', namaBu);
            btnDel.setAttribute('data-bulan', String(r.bulan || ''));
            btnDel.appendChild(createIcon('fa-solid fa-trash'));
            tdAksi.appendChild(btnDel);

            tr.append(tdBulan, tdJml, tdTagBpjs, tdDibBpjs, tdTagBu, tdDibBu, tdTagRek, tdKor, tdSel, tdAksi);
            frag.appendChild(tr);
        });
        tbody.appendChild(frag);
    }

    // Inisialisasi event listener
    setupDropzone(dropBpjsEl, fileBpjsEl, chipBpjsEl);
    setupDropzone(dropBuEl, fileBuEl, chipBuEl);

    if (btnProsesEl) {
        btnProsesEl.addEventListener('click', prosesVlookup);
    }
    if (txtBerhasilEl) {
        txtBerhasilEl.addEventListener('click', function () { tampilDetail('cocok'); });
    }
    if (txtGagalEl) {
        txtGagalEl.addEventListener('click', function () { tampilDetail('gagal'); });
    }
    if (tabCocokEl) {
        tabCocokEl.addEventListener('click', function () { tampilDetail('cocok'); });
    }
    if (tabGagalEl) {
        tabGagalEl.addEventListener('click', function () { tampilDetail('gagal'); });
    }
    if (btnSemuaBulanEl) {
        btnSemuaBulanEl.addEventListener('click', function () { pilihBulan(''); });
    }
    if (btnUnduhDetailEl) {
        btnUnduhDetailEl.addEventListener('click', downloadHasilExcel);
    }
    if (btnUnduhDetailTopEl) {
        btnUnduhDetailTopEl.addEventListener('click', downloadHasilExcel);
    }
    if (btnBersihkanHasilEl) {
        btnBersihkanHasilEl.addEventListener('click', bersihkanHasil);
    }
    if (btnCloseNoticeEl && vlookupNoticeEl) {
        btnCloseNoticeEl.addEventListener('click', function () {
            noticeList = [];
            simpanState();
            vlookupNoticeEl.classList.add('d-none');
        });
    }
    if (tbBulanEl) {
        tbBulanEl.addEventListener('click', function (ev) {
            const btn = ev.target.closest('[data-bulan]');
            if (btn) {
                pilihBulan(btn.getAttribute('data-bulan') || '');
            }
        });
    }

    // Modal Lihat Bulan & Konfirmasi Hapus via #smvConfirmModal
    document.addEventListener('click', function (ev) {
        const lihatBtn = ev.target.closest('.btn-lihat-bulan');
        if (lihatBtn) {
            const kunci = lihatBtn.getAttribute('data-key') || '';
            isiModalBulan(kunci);
            const modalEl = document.getElementById('modalBulanBar');
            if (modalEl && typeof window.bootstrap !== 'undefined') {
                window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
            return;
        }

        const hapusBtn = ev.target.closest('.btn-hapus-bulan');
        if (hapusBtn) {
            const id = hapusBtn.getAttribute('data-id') || '';
            const nama = hapusBtn.getAttribute('data-nama') || '';
            const bulan = hapusBtn.getAttribute('data-bulan') || '';
            const modalBarEl = document.getElementById('modalBulanBar');

            const openConfirm = function () {
                if (!window.SMV || typeof window.SMV.confirm !== 'function' || !formHapusBarEl) {
                    return;
                }
                window.SMV.confirm({
                    title: 'Hapus Baris Rekonsiliasi?',
                    message: 'Anda akan menghapus data "' + nama + '" bulan ' + bulan + ' dari BAR. Tindakan ini tidak dapat dibatalkan.',
                    confirmLabel: 'Ya, Hapus',
                    variant: 'danger',
                    onConfirm: function (_modal, okBtn) {
                        window.SMV.setLoading(okBtn, true, 'Menghapus...');
                        formHapusBarEl.action = BASE_URL + '/' + encodeURIComponent(id);
                        formHapusBarEl.submit();
                    },
                });
            };

            if (modalBarEl && typeof window.bootstrap !== 'undefined') {
                const instance = window.bootstrap.Modal.getOrCreateInstance(modalBarEl);
                modalBarEl.addEventListener('hidden.bs.modal', openConfirm, { once: true });
                instance.hide();
            } else {
                openConfirm();
            }
        }
    });

    pulihkanState();
})();
