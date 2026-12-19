<?php

declare(strict_types=1);

/**
 * View: Menu LUNAS — Daftar Pelunasan Lintas 3 Sub-Modul (/pkp/lunas).
 * Variabel dari PkpController: $selectedModule, $searchQuery, $moduleOptions.
 */

$lunasConfig = [
    'apiBase' => $url('/pkp/api'),
    'selectedModule' => (string) ($selectedModule ?? 'all'),
    'searchQuery' => (string) ($searchQuery ?? ''),
    'pageSize' => 25,
];
?>

<div id="pkpLunasApp">
    <script type="application/json" id="pkpLunasConfig"><?= $js($lunasConfig) ?></script>

    <!-- Banner Ringkasan Akumulasi Pelunasan -->
    <section class="smv-hero-banner mb-4" aria-labelledby="lunasHeroTitle">
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
            <div>
                <span class="smv-hero-pill">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    <span>Monitoring Pelunasan Lintas Sub-Modul</span>
                </span>
                <h2 id="lunasHeroTitle">Daftar LUNAS Alihsegmen <?= $e(date('Y')) ?></h2>
                <p>
                    Rekapitulasi peserta berstatus <strong>Lunas</strong> langsung dari server lintas modul
                    <strong>SiBlast-WE</strong>, <strong>AutoDebit</strong>, dan <strong>REHAB</strong>.
                </p>
            </div>

            <div class="smv-hero-stat">
                <div class="smv-hero-stat-label">Total Akumulasi Pembayaran Lunas</div>
                <div id="lunasTotalRupiah" class="smv-hero-stat-value smv-num">Rp 0</div>
                <div id="lunasTotalCount" class="small text-white-50 smv-num mt-1">0 Peserta Lunas</div>
            </div>
        </div>
    </section>

    <!-- 3 Kartu Ringkasan per Sub-Modul -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-green" aria-hidden="true">
                    <i class="fa-solid fa-paper-plane"></i>
                </div>
                <div>
                    <div class="smv-stat-label">Lunas SiBlast-WE</div>
                    <div id="lunasSumSiblastNominal" class="smv-stat-value smv-num">Rp 0</div>
                    <div id="lunasSumSiblastCount" class="smv-stat-sub smv-num">0 Peserta</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-blue" aria-hidden="true">
                    <i class="fa-solid fa-credit-card"></i>
                </div>
                <div>
                    <div class="smv-stat-label">Lunas AutoDebit</div>
                    <div id="lunasSumAutodebitNominal" class="smv-stat-value smv-num">Rp 0</div>
                    <div id="lunasSumAutodebitCount" class="smv-stat-sub smv-num">0 Peserta</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="smv-stat-card">
                <div class="smv-stat-icon is-amber" aria-hidden="true">
                    <i class="fa-solid fa-handshake-angle"></i>
                </div>
                <div>
                    <div class="smv-stat-label">Lunas REHAB</div>
                    <div id="lunasSumRehabNominal" class="smv-stat-value smv-num">Rp 0</div>
                    <div id="lunasSumRehabCount" class="smv-stat-sub smv-num">0 Peserta</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabel Daftar Peserta Lunas -->
    <div class="smv-card">
        <div class="smv-card-head">
            <h2>
                <span class="smv-chip"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span>
                <span>Daftar Peserta Berstatus Lunas</span>
            </h2>
            <span id="lunasResultCount" class="small text-muted smv-num" aria-live="polite">Memuat data...</span>
        </div>

        <div class="smv-card-body pb-0">
            <div class="smv-toolbar">
                <div class="smv-search">
                    <label for="lunasSearchInput" class="visually-hidden">Cari peserta lunas, badan usaha, NOKA, VA, atau nomor WhatsApp</label>
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input
                        type="search"
                        id="lunasSearchInput"
                        class="form-control"
                        value="<?= $e((string) ($searchQuery ?? '')) ?>"
                        placeholder="Cari Nama Peserta / Badan Usaha / NOKA / VA / No HP..."
                    >
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div>
                        <label for="lunasModuleFilter" class="visually-hidden">Filter sub-modul PKP</label>
                        <select id="lunasModuleFilter" class="form-select">
                            <?php foreach (($moduleOptions ?? []) as $opt): ?>
                                <option
                                    value="<?= $e((string) $opt['value']) ?>"
                                    <?= ((string) $opt['value'] === (string) ($selectedModule ?? 'all')) ? 'selected' : '' ?>
                                >
                                    <?= $e((string) $opt['label']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="button" id="btnRefreshLunas" class="smv-btn smv-btn-ghost">
                        <i class="fa-solid fa-rotate" aria-hidden="true"></i>
                        <span>Muat Ulang</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="smv-table-wrap">
            <table class="smv-table smv-num">
                <thead>
                    <tr>
                        <th scope="col" class="smv-col-num">No</th>
                        <th scope="col">Sub-Modul</th>
                        <th scope="col">Nama Peserta / Badan Usaha</th>
                        <th scope="col">Nomor Kartu (NOKA)</th>
                        <th scope="col">Kode Virtual Account</th>
                        <th scope="col">Nomor WhatsApp</th>
                        <th scope="col" class="text-end">Nominal Tagihan Lunas</th>
                        <th scope="col" class="text-center">Status &amp; Aksi</th>
                    </tr>
                </thead>
                <tbody id="lunasTableBody">
                    <tr>
                        <td colspan="8" class="text-center py-4 text-muted">Memuat daftar peserta lunas...</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div id="lunasPagination" class="smv-pagination no-print d-none"></div>
    </div>
</div>
