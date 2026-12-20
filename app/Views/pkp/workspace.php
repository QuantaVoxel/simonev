<?php

declare(strict_types=1);

/**
 * View: Workspace Sub-Modul PKP — SiBlast (/pkp?modul=siblast|autodebit|rehab).
 * Variabel dari PkpController: $moduleKey, $moduleLabel, $moduleMeta, $defaultTemplates, $periodeTahun, $periodeBulan.
 */

$workspaceConfig = [
    'module' => $moduleKey,
    'moduleLabel' => $moduleLabel,
    'apiBase' => $url('/pkp/api'),
    'periode' => [
        'tahun' => (int) ($periodeTahun ?? date('Y')),
        'bulan' => (int) ($periodeBulan ?? date('n')),
    ],
    'emailSubjectPrefix' => $moduleMeta['emailSubjectPrefix'] ?? 'Informasi BPJS Kesehatan - ',
    'mailEnabled' => (bool) ($mailEnabled ?? false),
    'defaultTemplates' => $defaultTemplates ?? [],
    'pageSize' => 25,
];
?>

<div id="pkpWorkspaceApp" data-module="<?= $e($moduleKey) ?>">
    <script type="application/json" id="pkpWorkspaceConfig"><?= $js($workspaceConfig) ?></script>

    <!-- Pilihan Petugas Pengirim -->
    <div class="smv-card mb-4">
        <div class="smv-card-body d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2">
                <span class="smv-chip" aria-hidden="true">
                    <i class="fa-solid fa-user-check"></i>
                </span>
                <div>
                    <label for="teleOfficerSelect" class="smv-label mb-0">
                        Pilih Nama Petugas Pengirim (Telekolekting)
                    </label>
                    <div class="smv-help mt-0">
                        Setiap pengiriman WA/Email tercatat ke capaian M1 petugas terpilih pada periode berjalan.
                    </div>
                </div>
            </div>
            <div style="min-width: 260px; max-width: 360px; width: 100%;">
                <select id="teleOfficerSelect" class="form-select">
                    <option value="">Memuat daftar petugas...</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Kontrol Impor Excel, Tambah Peserta, Template & Export -->
    <div class="smv-card mb-4">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip"><i class="<?= $e($moduleMeta['icon'] ?? 'fa-solid fa-paper-plane') ?>" aria-hidden="true"></i></span>
                <span>Data Peserta &amp; Template Pesan — <?= $e($moduleMeta['title'] ?? $moduleLabel) ?></span>
            </h2>
            <span class="smv-badge smv-badge-info"><?= $e($moduleMeta['badge'] ?? 'PKP') ?></span>
        </div>
        <div class="smv-card-body">
            <div class="row g-3 align-items-end">
                <div class="col-lg-5">
                    <label for="excelFileInput" class="smv-label">
                        Upload Data Peserta (<span class="smv-mono">.xlsx / .xls</span>)
                    </label>
                    <input
                        type="file"
                        id="excelFileInput"
                        class="form-control"
                        accept=".xlsx,.xls"
                        aria-describedby="excelUploadHelp"
                    >
                    <div id="excelUploadHelp" class="smv-help">
                        Maksimal 15 MB dan 10.000 baris per unggahan. Duplikasi otomatis digabungkan berdasarkan identitas peserta.
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="d-flex flex-wrap align-items-center justify-content-lg-end gap-2" role="toolbar" aria-label="Aksi manajemen data peserta">
                        <button type="button" id="btnAddParticipant" class="smv-btn smv-btn-secondary" data-bs-toggle="modal" data-bs-target="#addParticipantModal">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                            <span>Tambah BU / Peserta</span>
                        </button>
                        <button type="button" id="btnDownloadSample" class="smv-btn smv-btn-outline">
                            <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
                            <span>Unduh Template Contoh</span>
                        </button>
                        <button
                            type="button"
                            id="btnToggleEditor"
                            class="smv-btn smv-btn-ghost"
                            aria-expanded="false"
                            aria-controls="editorContainer"
                        >
                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                            <span id="editorToggleLabel">Template Pesan</span>
                            <i id="editorToggleChevron" class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                        </button>
                        <button type="button" id="btnExport" class="smv-btn smv-btn-primary" disabled>
                            <i class="fa-solid fa-download" aria-hidden="true"></i>
                            <span>Export Rekap (.xlsx)</span>
                        </button>
                        <button type="button" id="btnReset" class="smv-btn smv-btn-danger-soft" disabled>
                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                            <span>Reset Data</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Panel Editor Template Pesan (Collapsible) -->
            <div id="editorContainer" class="smv-editor-panel mt-4 d-none">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <label for="templateTextarea" class="smv-label mb-0 text-primary">
                        <i class="fa-solid fa-pen-to-square me-1" aria-hidden="true"></i>
                        Editor Template Teks Pesan
                    </label>
                    <div class="small text-muted d-flex flex-wrap align-items-center gap-1">
                        <span>Placeholder tersedia:</span>
                        <code class="smv-code-token">[nama peserta]</code>
                        <code class="smv-code-token">[nomor kartu]</code>
                        <code class="smv-code-token">[jumlah tagihan]</code>
                    </div>
                </div>
                <textarea
                    id="templateTextarea"
                    rows="7"
                    class="form-control smv-mono"
                    maxlength="20000"
                    placeholder="Tulis isi pesan template blast..."
                ></textarea>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
                    <span class="smv-help mt-0">Tanda bintang (<span class="smv-mono">*teks*</span>) tampil tebal di WhatsApp dan otomatis dibersihkan saat kirim Email.</span>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" id="btnResetTemplate" class="smv-btn smv-btn-ghost smv-btn-sm">
                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                            <span>Reset Default</span>
                        </button>
                        <button type="button" id="btnSaveTemplate" class="smv-btn smv-btn-secondary smv-btn-sm">
                            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                            <span>Simpan Perubahan Template</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 3 Kartu Metrik Piutang & Pelunasan -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-blue" aria-hidden="true">
                    <i class="fa-solid fa-wallet"></i>
                </div>
                <div>
                    <div class="smv-stat-label">Total Nominal Piutang</div>
                    <div id="statTotalPiutang" class="smv-stat-value smv-num">Rp 0</div>
                    <div id="statTotalPeserta" class="smv-stat-sub smv-num">0 Peserta Terdata</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-amber" aria-hidden="true">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                </div>
                <div>
                    <div class="smv-stat-label">Sisa Tagihan (Belum Lunas)</div>
                    <div id="statSisaTagihan" class="smv-stat-value smv-num">Rp 0</div>
                    <div id="statPesertaBelumLunas" class="smv-stat-sub smv-num">0 Peserta Belum Bayar</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-green" aria-hidden="true">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <div>
                    <div class="smv-stat-label">Total Pembayaran Masuk</div>
                    <div id="statTotalLunas" class="smv-stat-value smv-num">Rp 0</div>
                    <div id="statPesertaLunas" class="smv-stat-sub smv-num">0 Peserta Sudah Lunas</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabel Daftar Peserta & Aksi Blast -->
    <div class="smv-card">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip"><i class="fa-solid fa-users" aria-hidden="true"></i></span>
                <span>Daftar Peserta Penagihan</span>
            </h2>
            <span id="pkpResultCount" class="small text-muted smv-num" aria-live="polite">Memuat data...</span>
        </div>
        <div class="smv-card-body pb-0">
            <div class="smv-toolbar">
                <div class="smv-search">
                    <label for="searchInput" class="visually-hidden">Cari nama peserta, badan usaha, NOKA, VA, atau nomor HP</label>
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input
                        type="search"
                        id="searchInput"
                        class="form-control"
                        placeholder="Cari Nama / Badan Usaha / NOKA / VA / No HP..."
                    >
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div>
                        <label for="filterPesan" class="visually-hidden">Filter status pesan</label>
                        <select id="filterPesan" class="form-select">
                            <option value="ALL">Semua Status Pesan</option>
                            <option value="Belum Dikirim">Belum Dikirim</option>
                            <option value="Terkirim">Sudah Terkirim</option>
                        </select>
                    </div>
                    <div>
                        <label for="filterBayar" class="visually-hidden">Filter status pembayaran</label>
                        <select id="filterBayar" class="form-select">
                            <option value="ALL">Semua Status Bayar</option>
                            <option value="Belum Lunas">Belum Lunas</option>
                            <option value="Lunas">Lunas</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="smv-table-wrap">
            <table class="smv-table smv-num">
                <thead>
                    <tr>
                        <th scope="col" class="smv-col-num">No</th>
                        <th scope="col">Badan Usaha / Peserta</th>
                        <th scope="col">Identitas (Noka / VA)</th>
                        <th scope="col">Kontak (WA / Email)</th>
                        <th scope="col" class="text-end">Nilai Tagihan</th>
                        <th scope="col" class="text-center">Status Pesan</th>
                        <th scope="col" class="text-center">Aksi Kirim Blast</th>
                        <th scope="col" class="text-center">Status Pembayaran</th>
                    </tr>
                </thead>
                <tbody id="pkpTableBody">
                    <tr>
                        <td colspan="8" class="text-center py-4 text-muted">Memuat data peserta...</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div id="pkpPagination" class="smv-pagination no-print d-none"></div>
    </div>

    <!-- Modal Tambah Badan Usaha / Peserta Manual -->
    <div class="modal fade" id="addParticipantModal" tabindex="-1" aria-labelledby="addParticipantModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <span class="smv-chip" aria-hidden="true"><i class="fa-solid fa-user-plus"></i></span>
                        <div>
                            <h2 id="addParticipantModalTitle" class="modal-title h6 fw-bold mb-0">
                                Tambah Badan Usaha / Peserta
                            </h2>
                            <div class="small text-muted">Input manual data peserta ke modul aktif</div>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup modal"></button>
                </div>

                <form id="addParticipantForm" novalidate>
                    <div class="modal-body">
                        <p class="small text-muted mb-3">
                            Kolom bertanda <span class="smv-req" aria-hidden="true">*</span> wajib diisi.
                        </p>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="addNamaBU" class="smv-label">Nama Badan Usaha</label>
                                <input
                                    type="text"
                                    id="addNamaBU"
                                    class="form-control"
                                    maxlength="190"
                                    placeholder="Cth: PT Sejahtera Abadi"
                                >
                                <div class="smv-help">Kosongkan bila peserta mandiri (otomatis diisi "Badan Usaha Mandiri").</div>
                            </div>
                            <div class="col-md-6">
                                <label for="addNamaPeserta" class="smv-label">
                                    Nama Peserta <span class="smv-req" aria-hidden="true">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="addNamaPeserta"
                                    class="form-control"
                                    required
                                    maxlength="190"
                                    data-msg-required="Nama peserta wajib diisi."
                                    placeholder="Cth: Budi Santoso"
                                >
                            </div>

                            <div class="col-md-6">
                                <label for="addNoka" class="smv-label">Nomor Kartu (NOKA)</label>
                                <input
                                    type="text"
                                    id="addNoka"
                                    class="form-control smv-mono"
                                    maxlength="50"
                                    placeholder="Cth: 0001234567891"
                                >
                            </div>
                            <div class="col-md-6">
                                <label for="addKodeVA" class="smv-label">Kode Virtual Account</label>
                                <input
                                    type="text"
                                    id="addKodeVA"
                                    class="form-control smv-mono"
                                    maxlength="80"
                                    placeholder="Cth: 8888800012345678"
                                >
                            </div>

                            <div class="col-md-6">
                                <label for="addNohp" class="smv-label">Nomor WhatsApp</label>
                                <input
                                    type="text"
                                    id="addNohp"
                                    class="form-control smv-mono"
                                    maxlength="40"
                                    placeholder="Cth: 081234567890"
                                >
                            </div>
                            <div class="col-md-6">
                                <label for="addEmail" class="smv-label">Email</label>
                                <input
                                    type="email"
                                    id="addEmail"
                                    class="form-control"
                                    maxlength="190"
                                    placeholder="Cth: peserta@contoh.id"
                                >
                            </div>

                            <div class="col-12">
                                <label for="addNilaiTagihan" class="smv-label">Nilai Tagihan (Rp)</label>
                                <div class="input-group">
                                    <span class="input-group-text smv-input-group-text">Rp</span>
                                    <input
                                        type="number"
                                        id="addNilaiTagihan"
                                        class="form-control smv-num"
                                        min="0"
                                        step="0.01"
                                        placeholder="0"
                                    >
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer border-top">
                        <button type="button" class="smv-btn smv-btn-ghost" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" id="btnSaveParticipant" class="smv-btn smv-btn-primary">
                            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                            <span>Simpan Data</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
