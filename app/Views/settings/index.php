<?php

declare(strict_types=1);

/**
 * View: Pengaturan Aplikasi (GET/POST /pengaturan & /admin/pengaturan).
 * Variabel: $values, $defaults, $lastUpdated, $error.
 */

$formatRp = static fn (string|int $val): string => number_format((int) preg_replace('/\D/', '', (string) $val), 0, ',', '.');
$umkDisplay = ctype_digit((string) ($values['umk'] ?? ''))
    ? $formatRp((string) $values['umk'])
    : (string) ($values['umk'] ?? '');
$maksDisplay = ctype_digit((string) ($values['batas_atas'] ?? ''))
    ? $formatRp((string) $values['batas_atas'])
    : (string) ($values['batas_atas'] ?? '');
?>

<?php if (!empty($error)): ?>
    <div class="smv-alert smv-alert-danger mb-3" role="alert">
        <div class="smv-alert-body">
            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
            <span><?= $e($error) ?></span>
        </div>
        <button type="button" class="smv-alert-close" aria-label="Tutup">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>
<?php endif; ?>

<form id="formPengaturan" method="post" action="<?= $e($url('/pengaturan')) ?>" data-validate novalidate>
    <?= $csrfField() ?>

    <div class="row g-3">
        <!-- Kolom Kiri: Formulir Pengaturan -->
        <div class="col-lg-7">
            <div class="smv-card mb-3">
                <div class="smv-card-head">
                    <h2>
                        <span class="smv-chip"><i class="fa-solid fa-calculator" aria-hidden="true"></i></span>
                        <span>Aturan Hitung Iuran (PDTT)</span>
                    </h2>
                    <span class="small text-muted">Kepesertaan</span>
                </div>
                <div class="smv-card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="smv-label" for="fUmk">
                                Batas Bawah Upah / UMK <span class="smv-req" aria-hidden="true">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text smv-input-group-text">Rp</span>
                                <input
                                    id="fUmk"
                                    name="umk"
                                    type="text"
                                    inputmode="numeric"
                                    class="form-control smv-num"
                                    required
                                    value="<?= $e($umkDisplay) ?>"
                                >
                            </div>
                            <div class="smv-help">Upah di bawah UMK dinaikkan ke angka ini.</div>
                        </div>

                        <div class="col-md-6">
                            <label class="smv-label" for="fMaks">
                                Batas Atas Upah <span class="smv-req" aria-hidden="true">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text smv-input-group-text">Rp</span>
                                <input
                                    id="fMaks"
                                    name="batas_atas"
                                    type="text"
                                    inputmode="numeric"
                                    class="form-control smv-num"
                                    required
                                    value="<?= $e($maksDisplay) ?>"
                                >
                            </div>
                            <div class="smv-help">Upah di atas batas ini dipotong ke angka maksimal.</div>
                        </div>

                        <div class="col-md-6">
                            <label class="smv-label" for="fTarif">
                                Tarif Iuran <span class="smv-req" aria-hidden="true">*</span>
                            </label>
                            <div class="input-group">
                                <input
                                    id="fTarif"
                                    name="tarif"
                                    type="text"
                                    inputmode="decimal"
                                    class="form-control smv-num"
                                    required
                                    value="<?= $e($values['tarif_persen'] ?? '') ?>"
                                >
                                <span class="input-group-text smv-input-group-text">%</span>
                            </div>
                            <div class="smv-help">Contoh: 5 atau 5,5 (maksimal 100%).</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="smv-card mb-3">
                <div class="smv-card-head">
                    <h2>
                        <span class="smv-chip"><i class="fa-solid fa-file-excel" aria-hidden="true"></i></span>
                        <span>Judul &amp; Penandatangan Excel BAR</span>
                    </h2>
                    <span class="small text-muted">Cetak Berita Acara</span>
                </div>
                <div class="smv-card-body">
                    <div class="mb-3">
                        <label class="smv-label" for="fJ1">
                            Judul Baris 1 <span class="smv-req" aria-hidden="true">*</span>
                        </label>
                        <input
                            id="fJ1"
                            name="judul_1"
                            type="text"
                            class="form-control"
                            maxlength="200"
                            required
                            value="<?= $e($values['judul_1'] ?? '') ?>"
                        >
                    </div>
                    <div class="mb-3">
                        <label class="smv-label" for="fJ2">
                            Judul Baris 2 <span class="smv-req" aria-hidden="true">*</span>
                        </label>
                        <input
                            id="fJ2"
                            name="judul_2"
                            type="text"
                            class="form-control"
                            maxlength="200"
                            required
                            value="<?= $e($values['judul_2'] ?? '') ?>"
                        >
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <label class="smv-label" for="fJ3">
                                Judul Baris 3 <span class="smv-req" aria-hidden="true">*</span>
                            </label>
                            <input
                                id="fJ3"
                                name="judul_3"
                                type="text"
                                class="form-control"
                                maxlength="100"
                                required
                                value="<?= $e($values['judul_3'] ?? '') ?>"
                            >
                            <div class="smv-help">Nama Badan Usaha otomatis ditambahkan di belakang teks ini.</div>
                        </div>
                        <div class="col-md-5">
                            <label class="smv-label" for="fKota">
                                Kota Tanda Tangan <span class="smv-req" aria-hidden="true">*</span>
                            </label>
                            <input
                                id="fKota"
                                name="kota_ttd"
                                type="text"
                                class="form-control"
                                maxlength="60"
                                required
                                value="<?= $e($values['kota_ttd'] ?? '') ?>"
                            >
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="smv-label" for="fPejabat">
                            Nama Penandatangan (Pihak Pertama) <span class="smv-req" aria-hidden="true">*</span>
                        </label>
                        <input
                            id="fPejabat"
                            name="pejabat_bpjs"
                            type="text"
                            class="form-control"
                            maxlength="100"
                            required
                            value="<?= $e($values['pejabat_bpjs'] ?? '') ?>"
                        >
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="smv-label" for="fJab1">
                                Jabatan Baris 1 <span class="smv-req" aria-hidden="true">*</span>
                            </label>
                            <input
                                id="fJab1"
                                name="jabatan_1"
                                type="text"
                                class="form-control"
                                maxlength="100"
                                required
                                value="<?= $e($values['jabatan_1'] ?? '') ?>"
                            >
                        </div>
                        <div class="col-md-6">
                            <label class="smv-label" for="fJab2">
                                Jabatan Baris 2 <span class="smv-req" aria-hidden="true">*</span>
                            </label>
                            <input
                                id="fJab2"
                                name="jabatan_2"
                                type="text"
                                class="form-control"
                                maxlength="100"
                                required
                                value="<?= $e($values['jabatan_2'] ?? '') ?>"
                            >
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 mb-2">
                <button type="submit" name="aksi" value="simpan" class="smv-btn smv-btn-primary">
                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                    <span>Simpan Pengaturan</span>
                </button>
                <button
                    id="btnResetDefaults"
                    type="button"
                    class="smv-btn smv-btn-ghost"
                >
                    <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                    <span>Kembalikan ke Bawaan</span>
                </button>
            </div>
            <div class="smv-help">
                <?php if (!empty($lastUpdated) && !empty($lastUpdated['diubah_pada'])): ?>
                    Terakhir diubah oleh <strong><?= $e($lastUpdated['diubah_oleh'] ?: 'Admin') ?></strong>
                    pada <?= $e(date('d/m/Y H:i', strtotime((string) $lastUpdated['diubah_pada']))) ?>.
                <?php else: ?>
                    Belum pernah diubah manual; aplikasi memakai nilai bawaan sistem.
                <?php endif; ?>
            </div>
        </div>

        <!-- Kolom Kanan: Pratinjau Langsung (Sticky di Desktop) -->
        <div class="col-lg-5">
            <div class="position-sticky" style="top: 84px;">
                <div class="smv-card mb-3">
                    <div class="smv-card-head">
                        <h2>
                            <span class="smv-chip"><i class="fa-solid fa-eye" aria-hidden="true"></i></span>
                            <span>Pratinjau Dampak Iuran</span>
                        </h2>
                        <span class="small text-muted">Live</span>
                    </div>
                    <div class="smv-card-body">
                        <p class="small text-muted mb-2">Simulasi iuran per pekerja berdasarkan nilai di samping:</p>
                        <div class="smv-table-wrap mb-3">
                            <table class="smv-table">
                                <thead>
                                    <tr>
                                        <th>Upah Riil</th>
                                        <th>Upah Dipakai</th>
                                        <th class="text-end">Iuran</th>
                                    </tr>
                                </thead>
                                <tbody id="pvBody"></tbody>
                            </table>
                        </div>
                        <div class="smv-alert smv-alert-info mb-0" role="status">
                            <div class="smv-alert-body">
                                <i class="fa-solid fa-lightbulb" aria-hidden="true"></i>
                                <span id="pvRingkas"></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="smv-card">
                    <div class="smv-card-head">
                        <h2>
                            <span class="smv-chip"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></span>
                            <span>Pratinjau Header &amp; Tanda Tangan BAR</span>
                        </h2>
                    </div>
                    <div class="smv-card-body">
                        <div class="p-3 bg-light border rounded-3 text-center mb-3">
                            <div id="pv1" class="fw-bold small"></div>
                            <div id="pv2" class="fw-bold small"></div>
                            <div id="pv3" class="fw-semibold small text-muted mt-1"></div>
                        </div>
                        <div class="p-3 border rounded-3 small">
                            <div class="text-muted mb-1"><span id="pvKota"></span>, <?= $e(date('d F Y')) ?></div>
                            <div class="text-muted mb-1">PIHAK PERTAMA</div>
                            <div id="pvJab1" class="fw-semibold"></div>
                            <div id="pvJab2" class="fw-semibold"></div>
                            <div id="pvPejabat" class="fw-bold mt-4 text-decoration-underline"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Form tersembunyi untuk reset ke bawaan via modal konfirmasi -->
<form id="formResetBawaan" method="post" action="<?= $e($url('/pengaturan')) ?>" class="d-none">
    <?= $csrfField() ?>
    <input type="hidden" name="aksi" value="bawaan">
</form>

<?php
$extraScripts = '<script>'
    . '(function () {'
    . 'var $ = function (id) { return document.getElementById(id); };'
    . 'var rp = function (n) { return "Rp " + Math.round(n).toLocaleString("id-ID"); };'
    . 'var angka = function (el) { return parseInt((el && el.value ? el.value : "").replace(/\\D/g, ""), 10) || 0; };'
    . 'var persen = function () { var el = $("fTarif"); var v = parseFloat(el ? el.value.replace(",", ".") : "0"); return isNaN(v) ? 0 : v; };'
    . 'var CONTOH = [3500000, 7000000, 15000000];'
    . 'function formatRibuan(el) {'
    . 'var before = el.value.slice(0, el.selectionStart || 0).replace(/\\D/g, "").length;'
    . 'var digits = el.value.replace(/\\D/g, "");'
    . 'el.value = digits ? Number(digits).toLocaleString("id-ID") : "";'
    . 'if (document.activeElement === el) {'
    . 'var count = 0, pos = 0;'
    . 'while (pos < el.value.length && count < before) { if (/\\d/.test(el.value.charAt(pos))) count++; pos++; }'
    . 'el.setSelectionRange(pos, pos);'
    . '}'
    . '}'
    . 'function renderPreview() {'
    . 'var u = angka($("fUmk")), m = angka($("fMaks")), t = persen() / 100;'
    . 'var tbody = $("pvBody");'
    . 'if (tbody) {'
    . 'tbody.textContent = "";'
    . 'CONTOH.forEach(function (w) {'
    . 'var pakai = w, ket = "";'
    . 'if (u > 0 && w < u) { pakai = u; ket = "dinaikkan ke UMK"; }'
    . 'else if (m > 0 && w > m) { pakai = m; ket = "dipotong ke batas atas"; }'
    . 'var tr = document.createElement("tr");'
    . 'var td1 = document.createElement("td"); td1.className = "smv-num"; td1.textContent = rp(w);'
    . 'var td2 = document.createElement("td"); td2.className = "smv-num"; td2.textContent = rp(pakai);'
    . 'if (ket) { var sub = document.createElement("div"); sub.className = "small text-muted"; sub.textContent = "(" + ket + ")"; td2.appendChild(sub); }'
    . 'var td3 = document.createElement("td"); td3.className = "text-end fw-semibold smv-num"; td3.textContent = rp(pakai * t);'
    . 'tr.append(td1, td2, td3);'
    . 'tbody.appendChild(tr);'
    . '});'
    . '}'
    . 'var ringkas = $("pvRingkas");'
    . 'if (ringkas) {'
    . 'ringkas.textContent = (m >= u && u > 0)'
    . '? "Iuran minimal " + rp(u * t) + " dan maksimal " + rp(m * t) + " per pekerja."'
    . ': "Batas atas upah harus sama dengan atau lebih besar dari batas bawah (UMK).";'
    . '}'
    . '$("pv1").textContent = $("fJ1").value;'
    . '$("pv2").textContent = $("fJ2").value;'
    . '$("pv3").textContent = ($("fJ3").value.trim() + " PT Mitra Sejahtera Makassar").trim();'
    . '$("pvKota").textContent = $("fKota").value;'
    . '$("pvJab1").textContent = $("fJab1").value;'
    . '$("pvJab2").textContent = $("fJab2").value;'
    . '$("pvPejabat").textContent = $("fPejabat").value;'
    . '}'
    . '["fUmk", "fMaks"].forEach(function (id) {'
    . 'var el = $(id);'
    . 'if (el) el.addEventListener("input", function () { formatRibuan(this); renderPreview(); });'
    . '});'
    . '["fTarif", "fJ1", "fJ2", "fJ3", "fKota", "fPejabat", "fJab1", "fJab2"].forEach(function (id) {'
    . 'var el = $(id);'
    . 'if (el) el.addEventListener("input", renderPreview);'
    . '});'
    . 'var btnReset = $("btnResetDefaults");'
    . 'if (btnReset) {'
    . 'btnReset.addEventListener("click", function () {'
    . 'if (window.SMV && typeof window.SMV.confirm === "function") {'
    . 'window.SMV.confirm({'
    . 'title: "Kembalikan ke Nilai Bawaan?",'
    . 'message: "Semua pengaturan UMK, batas atas, tarif, dan judul Excel BAR yang sudah disimpan akan diganti dengan nilai bawaan sistem.",'
    . 'confirmLabel: "Ya, Kembalikan",'
    . 'variant: "warning",'
    . 'onConfirm: function (_modal, okBtn) {'
    . 'window.SMV.setLoading(okBtn, true, "Mengembalikan...");'
    . '$("formResetBawaan").submit();'
    . '}'
    . '});'
    . '} else {'
    . '$("formResetBawaan").submit();'
    . '}'
    . '});'
    . '}'
    . 'renderPreview();'
    . '})();'
    . '</script>';
?>
