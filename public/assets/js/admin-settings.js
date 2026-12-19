(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var $ = function (id) {
            return document.getElementById(id);
        };
        var rp = function (n) {
            return 'Rp ' + Math.round(n).toLocaleString('id-ID');
        };
        var angka = function (el) {
            return parseInt((el && el.value ? el.value : '').replace(/\D/g, ''), 10) || 0;
        };
        var persen = function () {
            var el = $('fTarif');
            var v = parseFloat(el ? el.value.replace(',', '.') : '0');
            return isNaN(v) ? 0 : v;
        };
        var CONTOH = [3500000, 7000000, 15000000];

        function formatRibuan(el) {
            var before = el.value.slice(0, el.selectionStart || 0).replace(/\D/g, '').length;
            var digits = el.value.replace(/\D/g, '');
            el.value = digits ? Number(digits).toLocaleString('id-ID') : '';
            if (document.activeElement === el) {
                var count = 0;
                var pos = 0;
                while (pos < el.value.length && count < before) {
                    if (/\d/.test(el.value.charAt(pos))) {
                        count++;
                    }
                    pos++;
                }
                el.setSelectionRange(pos, pos);
            }
        }

        function renderPreview() {
            var u = angka($('fUmk'));
            var m = angka($('fMaks'));
            var t = persen() / 100;
            var tbody = $('pvBody');

            if (tbody) {
                tbody.textContent = '';
                CONTOH.forEach(function (w) {
                    var pakai = w;
                    var ket = '';
                    if (u > 0 && w < u) {
                        pakai = u;
                        ket = 'dinaikkan ke UMK';
                    } else if (m > 0 && w > m) {
                        pakai = m;
                        ket = 'dipotong ke batas atas';
                    }

                    var tr = document.createElement('tr');
                    var td1 = document.createElement('td');
                    td1.className = 'smv-num';
                    td1.textContent = rp(w);

                    var td2 = document.createElement('td');
                    td2.className = 'smv-num';
                    td2.textContent = rp(pakai);
                    if (ket) {
                        var sub = document.createElement('div');
                        sub.className = 'small text-muted';
                        sub.textContent = '(' + ket + ')';
                        td2.appendChild(sub);
                    }

                    var td3 = document.createElement('td');
                    td3.className = 'text-end fw-semibold smv-num';
                    td3.textContent = rp(pakai * t);

                    tr.append(td1, td2, td3);
                    tbody.appendChild(tr);
                });
            }

            var ringkas = $('pvRingkas');
            if (ringkas) {
                ringkas.textContent = (m >= u && u > 0)
                    ? 'Iuran minimal ' + rp(u * t) + ' dan maksimal ' + rp(m * t) + ' per pekerja.'
                    : 'Batas atas upah harus sama dengan atau lebih besar dari batas bawah (UMK).';
            }

            if ($('pv1') && $('fJ1')) $('pv1').textContent = $('fJ1').value;
            if ($('pv2') && $('fJ2')) $('pv2').textContent = $('fJ2').value;
            if ($('pv3') && $('fJ3')) $('pv3').textContent = ($('fJ3').value.trim() + ' PT Mitra Sejahtera Makassar').trim();
            if ($('pvKota') && $('fKota')) $('pvKota').textContent = $('fKota').value;
            if ($('pvJab1') && $('fJab1')) $('pvJab1').textContent = $('fJab1').value;
            if ($('pvJab2') && $('fJab2')) $('pvJab2').textContent = $('fJab2').value;
            if ($('pvPejabat') && $('fPejabat')) $('pvPejabat').textContent = $('fPejabat').value;
        }

        ['fUmk', 'fMaks'].forEach(function (id) {
            var el = $(id);
            if (el) {
                el.addEventListener('input', function () {
                    formatRibuan(this);
                    renderPreview();
                });
            }
        });

        ['fTarif', 'fJ1', 'fJ2', 'fJ3', 'fKota', 'fPejabat', 'fJab1', 'fJab2'].forEach(function (id) {
            var el = $(id);
            if (el) {
                el.addEventListener('input', renderPreview);
            }
        });

        var btnReset = $('btnResetDefaults');
        if (btnReset) {
            btnReset.addEventListener('click', function () {
                if (window.SMV && typeof window.SMV.confirm === 'function') {
                    window.SMV.confirm({
                        title: 'Kembalikan ke Nilai Bawaan?',
                        message: 'Semua pengaturan UMK, batas atas, tarif, dan judul Excel BAR yang sudah disimpan akan diganti dengan nilai bawaan sistem.',
                        confirmLabel: 'Ya, Kembalikan',
                        variant: 'warning',
                        onConfirm: function (_modal, okBtn) {
                            window.SMV.setLoading(okBtn, true, 'Mengembalikan...');
                            $('formResetBawaan').submit();
                        },
                    });
                } else {
                    $('formResetBawaan').submit();
                }
            });
        }

        renderPreview();
    });
})();
