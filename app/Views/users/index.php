<?php

declare(strict_types=1);

/**
 * View: Kelola Pengguna (GET /pengguna & /admin/pengguna).
 * Variabel: $usersList, $summary, $divisions, $currentUserId, $filters, $formError, $oldForm.
 */

$divisiBadgeMap = [
    'admin' => ['label' => 'Admin', 'class' => 'smv-badge-info'],
    'pkp' => ['label' => 'PKP', 'class' => 'smv-badge-success'],
    'kepesertaan' => ['label' => 'Kepesertaan', 'class' => 'smv-badge-info'],
    'yanfaskes' => ['label' => 'Yanfaskes', 'class' => 'smv-badge-warning'],
];

$initials = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        if ($part !== '') {
            $out .= mb_strtoupper(mb_substr($part, 0, 1));
        }
    }
    return $out !== '' ? $out : 'U';
};
?>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="smv-stat-card">
            <div class="smv-stat-icon is-blue" aria-hidden="true"><i class="fa-solid fa-users"></i></div>
            <div>
                <div class="smv-stat-label">Total Akun</div>
                <div class="smv-stat-value smv-num"><?= (int) ($summary['total'] ?? 0) ?></div>
                <div class="smv-stat-sub">Seluruh divisi terdaftar</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="smv-stat-card">
            <div class="smv-stat-icon is-green" aria-hidden="true"><i class="fa-solid fa-user-check"></i></div>
            <div>
                <div class="smv-stat-label">Akun Aktif</div>
                <div class="smv-stat-value smv-num"><?= (int) ($summary['aktif'] ?? 0) ?></div>
                <div class="smv-stat-sub">Memiliki akses masuk</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="smv-stat-card">
            <div class="smv-stat-icon is-red" aria-hidden="true"><i class="fa-solid fa-user-slash"></i></div>
            <div>
                <div class="smv-stat-label">Akun Nonaktif</div>
                <div class="smv-stat-value smv-num"><?= (int) ($summary['nonaktif'] ?? 0) ?></div>
                <div class="smv-stat-sub">Sesi otomatis terputus</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <!-- Kolom Kiri: Form Tambah Pengguna -->
    <div class="col-lg-4">
        <div class="smv-card">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-user-plus" aria-hidden="true"></i></span>
                    <span>Tambah Akun Baru</span>
                </h2>
            </div>
            <div class="smv-card-body">
                <?php if (!empty($formError)): ?>
                    <div class="smv-alert smv-alert-danger mb-3" role="alert">
                        <div class="smv-alert-body">
                            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                            <span><?= $e($formError) ?></span>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= $e($url('/pengguna')) ?>" data-validate novalidate>
                    <?= $csrfField() ?>

                    <div class="mb-3">
                        <label class="smv-label" for="addUsername">
                            Username <span class="smv-req" aria-hidden="true">*</span>
                        </label>
                        <input
                            id="addUsername"
                            name="username"
                            type="text"
                            class="form-control"
                            required
                            minlength="3"
                            maxlength="30"
                            autocomplete="off"
                            placeholder="cth: budi.santoso"
                            value="<?= $e($oldForm['username'] ?? '') ?>"
                        >
                        <div class="smv-help">3–30 karakter tanpa spasi (huruf, angka, titik, atau garis bawah).</div>
                    </div>

                    <div class="mb-3">
                        <label class="smv-label" for="addNama">
                            Nama Lengkap <span class="smv-req" aria-hidden="true">*</span>
                        </label>
                        <input
                            id="addNama"
                            name="nama"
                            type="text"
                            class="form-control"
                            required
                            maxlength="100"
                            placeholder="cth: Budi Santoso"
                            value="<?= $e($oldForm['nama'] ?? '') ?>"
                        >
                    </div>

                    <div class="mb-3">
                        <label class="smv-label" for="addDivisi">
                            Divisi / Hak Akses <span class="smv-req" aria-hidden="true">*</span>
                        </label>
                        <select id="addDivisi" name="divisi" class="form-select" required>
                            <?php foreach ($divisions as $divKey => $divLabel): ?>
                                <option value="<?= $e($divKey) ?>" <?= ($oldForm['divisi'] ?? '') === $divKey ? 'selected' : '' ?>>
                                    <?= $e($divLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div id="addKepFields">
                        <div class="mb-3">
                            <label class="smv-label" for="addIdPetugas">ID Petugas (Kepesertaan)</label>
                            <input
                                id="addIdPetugas"
                                name="id_petugas"
                                type="text"
                                class="form-control"
                                maxlength="30"
                                placeholder="Opsional, cth: PTG-014"
                                value="<?= $e($oldForm['id_petugas'] ?? '') ?>"
                            >
                        </div>
                        <div class="mb-3">
                            <label class="smv-label" for="addUnitKerja">Unit Kerja (Kepesertaan)</label>
                            <input
                                id="addUnitKerja"
                                name="unit_kerja"
                                type="text"
                                class="form-control"
                                maxlength="100"
                                placeholder="Opsional, cth: KC Makassar"
                                value="<?= $e($oldForm['unit_kerja'] ?? '') ?>"
                            >
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="smv-label" for="addPassword">
                            Password Awal <span class="smv-req" aria-hidden="true">*</span>
                        </label>
                        <div class="input-group">
                            <input
                                id="addPassword"
                                name="password"
                                type="password"
                                class="form-control"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Minimal 8 karakter"
                            >
                            <button
                                type="button"
                                class="btn btn-outline-secondary smv-toggle-pw"
                                data-target="addPassword"
                                aria-label="Tampilkan password"
                                aria-pressed="false"
                            >
                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                            </button>
                            <button
                                type="button"
                                class="btn btn-outline-secondary"
                                data-random-pw="addPassword"
                                title="Buat password acak 12 karakter"
                                aria-label="Buat password acak"
                            >
                                <i class="fa-solid fa-dice" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="smv-help">Minimal 8 karakter. Gunakan tombol dadu untuk membuat password acak yang kuat.</div>
                    </div>

                    <button type="submit" class="smv-btn smv-btn-primary w-100">
                        <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
                        <span>Simpan Pengguna Baru</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Kolom Kanan: Daftar Pengguna -->
    <div class="col-lg-8">
        <div class="smv-card">
            <div class="smv-card-head">
                <h2>
                    <span class="smv-chip"><i class="fa-solid fa-users-gear" aria-hidden="true"></i></span>
                    <span>Daftar Akun Pengguna</span>
                </h2>
                <span class="small text-muted smv-num"><?= count($usersList) ?> akun ditampilkan</span>
            </div>
            <div class="smv-card-body">
                <!-- Filter Pencarian, Divisi & Status -->
                <form method="get" action="<?= $e($url('/pengguna')) ?>" class="smv-toolbar mb-3">
                    <div class="smv-search flex-grow-1" style="min-width: 200px;">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input
                            id="searchUserInput"
                            name="q"
                            type="search"
                            class="form-control form-control-sm"
                            placeholder="Cari nama, username, atau ID petugas..."
                            value="<?= $e($filters['q'] ?? '') ?>"
                            aria-label="Cari pengguna"
                        >
                    </div>
                    <select id="filterDivisiSelect" name="divisi" class="form-select form-select-sm" style="width: auto; min-width: 150px;" aria-label="Filter divisi">
                        <option value="">Semua Divisi</option>
                        <?php foreach ($divisions as $divKey => $divLabel): ?>
                            <option value="<?= $e($divKey) ?>" <?= ($filters['divisi'] ?? '') === $divKey ? 'selected' : '' ?>>
                                <?= $e($divLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <select id="filterStatusSelect" name="status" class="form-select form-select-sm" style="width: auto; min-width: 135px;" aria-label="Filter status">
                        <option value="">Semua Status</option>
                        <option value="1" <?= ($filters['status'] ?? '') === '1' ? 'selected' : '' ?>>Aktif</option>
                        <option value="0" <?= ($filters['status'] ?? '') === '0' ? 'selected' : '' ?>>Nonaktif</option>
                    </select>
                    <button type="submit" class="smv-btn smv-btn-outline smv-btn-sm">
                        <i class="fa-solid fa-filter" aria-hidden="true"></i>
                        <span>Terapkan</span>
                    </button>
                    <?php if (($filters['q'] ?? '') !== '' || ($filters['divisi'] ?? '') !== '' || ($filters['status'] ?? '') !== ''): ?>
                        <a href="<?= $e($url('/pengguna')) ?>" class="smv-btn smv-btn-ghost smv-btn-sm">Reset</a>
                    <?php endif; ?>
                </form>

                <?php if (!empty($usersList)): ?>
                    <div class="smv-table-wrap">
                        <table id="usersTable" class="smv-table">
                            <thead>
                                <tr>
                                    <th>Pengguna</th>
                                    <th>Divisi</th>
                                    <th>Status</th>
                                    <th>Login Terakhir</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($usersList as $row): ?>
                                    <?php
                                    $uid = (int) ($row['id'] ?? 0);
                                    $isSelf = ($uid === (int) $currentUserId);
                                    $isActive = ((int) ($row['aktif'] ?? 0)) === 1;
                                    $divKey = strtolower((string) ($row['divisi'] ?? ''));
                                    $badge = $divisiBadgeMap[$divKey] ?? ['label' => strtoupper($divKey), 'class' => 'smv-badge-neutral'];
                                    $isLocked = !empty($row['terkunci_sampai']) && strtotime((string) $row['terkunci_sampai']) > time();
                                    $loginAt = (string) ($row['login_terakhir'] ?? '');
                                    $loginText = $loginAt !== '' ? date('d/m/Y H:i', strtotime($loginAt)) : 'Belum pernah';
                                    ?>
                                    <tr data-divisi="<?= $e($divKey) ?>" data-status="<?= $isActive ? '1' : '0' ?>">
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="smv-avatar" aria-hidden="true"><?= $e($initials((string) ($row['nama'] ?? ''))) ?></span>
                                                <div>
                                                    <div class="fw-semibold">
                                                        <?= $e($row['nama'] ?? '') ?>
                                                        <?php if ($isSelf): ?>
                                                            <span class="smv-badge smv-badge-info ms-1">Anda</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="small text-muted">
                                                        @<?= $e($row['username'] ?? '') ?>
                                                        <?php if ($divKey === 'kepesertaan' && (!empty($row['id_petugas']) || !empty($row['unit_kerja']))): ?>
                                                            &middot; <?= $e(trim(($row['id_petugas'] ?? '') . ' ' . ($row['unit_kerja'] ?? ''))) ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="smv-badge <?= $e($badge['class']) ?>"><?= $e($badge['label']) ?></span>
                                        </td>
                                        <td>
                                            <?php if ($isActive): ?>
                                                <span class="smv-badge smv-badge-success">Aktif</span>
                                            <?php else: ?>
                                                <span class="smv-badge smv-badge-danger">Nonaktif</span>
                                            <?php endif; ?>
                                            <?php if ($isLocked): ?>
                                                <span class="smv-badge smv-badge-warning ms-1">Terkunci</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small text-muted smv-num"><?= $e($loginText) ?></td>
                                        <td class="text-end">
                                            <div class="d-inline-flex gap-1 align-items-center">
                                                <!-- Edit -->
                                                <button
                                                    type="button"
                                                    class="smv-btn-icon is-edit"
                                                    title="Edit nama &amp; divisi"
                                                    aria-label="Edit pengguna <?= $e($row['nama'] ?? '') ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalEditUser"
                                                    data-id="<?= $uid ?>"
                                                    data-nama="<?= $e($row['nama'] ?? '') ?>"
                                                    data-username="<?= $e($row['username'] ?? '') ?>"
                                                    data-divisi="<?= $e($divKey) ?>"
                                                    data-idp="<?= $e($row['id_petugas'] ?? '') ?>"
                                                    data-unit="<?= $e($row['unit_kerja'] ?? '') ?>"
                                                    data-self="<?= $isSelf ? '1' : '0' ?>"
                                                >
                                                    <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                                </button>

                                                <!-- Reset Password -->
                                                <button
                                                    type="button"
                                                    class="smv-btn-icon is-info"
                                                    title="Reset password"
                                                    aria-label="Reset password <?= $e($row['nama'] ?? '') ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalResetPassword"
                                                    data-id="<?= $uid ?>"
                                                    data-nama="<?= $e($row['nama'] ?? '') ?>"
                                                >
                                                    <i class="fa-solid fa-key" aria-hidden="true"></i>
                                                </button>

                                                <!-- Toggle Aktif/Nonaktif -->
                                                <form
                                                    method="post"
                                                    action="<?= $e($url('/pengguna/' . $uid . '/toggle')) ?>"
                                                    class="d-inline"
                                                    <?php if (!$isSelf && $isActive): ?>
                                                        data-confirm-title="Nonaktifkan Akun?"
                                                        data-confirm-message="Akun <?= $e($row['nama'] ?? '') ?> (@<?= $e($row['username'] ?? '') ?>) akan dinonaktifkan dan sesi loginnya langsung diputus."
                                                        data-confirm-label="Ya, Nonaktifkan"
                                                        data-confirm-variant="warning"
                                                    <?php endif; ?>
                                                >
                                                    <?= $csrfField() ?>
                                                    <button
                                                        type="submit"
                                                        class="smv-btn-icon <?= $isActive ? 'is-danger' : 'is-info' ?>"
                                                        title="<?= $isSelf ? 'Tidak dapat menonaktifkan akun sendiri' : ($isActive ? 'Nonaktifkan akun' : 'Aktifkan akun') ?>"
                                                        aria-label="<?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?> <?= $e($row['nama'] ?? '') ?>"
                                                        <?= $isSelf ? 'disabled' : '' ?>
                                                    >
                                                        <i class="fa-solid <?= $isActive ? 'fa-user-slash' : 'fa-user-check' ?>" aria-hidden="true"></i>
                                                    </button>
                                                </form>

                                                <!-- Hapus -->
                                                <form
                                                    method="post"
                                                    action="<?= $e($url('/pengguna/' . $uid . '/delete')) ?>"
                                                    class="d-inline"
                                                    <?php if (!$isSelf): ?>
                                                        data-confirm-title="Hapus Pengguna Permanen?"
                                                        data-confirm-message="Akun <?= $e($row['nama'] ?? '') ?> (@<?= $e($row['username'] ?? '') ?>) akan dihapus permanen dan tidak dapat dikembalikan."
                                                        data-confirm-label="Ya, Hapus"
                                                        data-confirm-variant="danger"
                                                    <?php endif; ?>
                                                >
                                                    <?= $csrfField() ?>
                                                    <button
                                                        type="submit"
                                                        class="smv-btn-icon is-danger"
                                                        title="<?= $isSelf ? 'Tidak dapat menghapus akun sendiri' : 'Hapus pengguna' ?>"
                                                        aria-label="Hapus <?= $e($row['nama'] ?? '') ?>"
                                                        <?= $isSelf ? 'disabled' : '' ?>
                                                    >
                                                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div id="emptyUserFilter" class="smv-empty" style="display: none;">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <p class="mb-0">Tidak ada akun yang cocok dengan filter pencarian.</p>
                    </div>
                <?php else: ?>
                    <div class="smv-empty">
                        <i class="fa-solid fa-users" aria-hidden="true"></i>
                        <p class="mb-0">Belum ada pengguna yang sesuai dengan kriteria filter.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal Edit Pengguna -->
<div class="modal fade" id="modalEditUser" tabindex="-1" aria-labelledby="modalEditUserTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formEditUser" method="post" action="<?= $e($url('/pengguna/0/update')) ?>" class="modal-content" data-validate novalidate>
            <?= $csrfField() ?>
            <div class="modal-header">
                <h3 id="modalEditUserTitle" class="modal-title h6 fw-bold">Edit Data Pengguna</h3>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="smv-label" for="editUsernameView">Username</label>
                    <input id="editUsernameView" type="text" class="form-control" readonly>
                </div>
                <div class="mb-3">
                    <label class="smv-label" for="editNama">
                        Nama Lengkap <span class="smv-req" aria-hidden="true">*</span>
                    </label>
                    <input id="editNama" name="nama" type="text" class="form-control" required maxlength="100">
                </div>
                <div class="mb-3">
                    <label class="smv-label" for="editDivisi">
                        Divisi / Hak Akses <span class="smv-req" aria-hidden="true">*</span>
                    </label>
                    <select id="editDivisi" name="divisi" class="form-select" required>
                        <?php foreach ($divisions as $divKey => $divLabel): ?>
                            <option value="<?= $e($divKey) ?>"><?= $e($divLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div id="editSelfDivNote" class="smv-help" style="display: none;">
                        Divisi akun Anda sendiri tetap Administrator agar akses admin tidak terkunci.
                    </div>
                </div>
                <div id="editKepFields">
                    <div class="mb-3">
                        <label class="smv-label" for="editIdPetugas">ID Petugas</label>
                        <input id="editIdPetugas" name="id_petugas" type="text" class="form-control" maxlength="30">
                    </div>
                    <div class="mb-0">
                        <label class="smv-label" for="editUnitKerja">Unit Kerja</label>
                        <input id="editUnitKerja" name="unit_kerja" type="text" class="form-control" maxlength="100">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="smv-btn smv-btn-ghost" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="smv-btn smv-btn-primary">
                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                    <span>Simpan Perubahan</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Reset Password -->
<div class="modal fade" id="modalResetPassword" tabindex="-1" aria-labelledby="modalResetPasswordTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formResetPassword" method="post" action="<?= $e($url('/pengguna/0/reset-password')) ?>" class="modal-content" data-validate novalidate>
            <?= $csrfField() ?>
            <div class="modal-header">
                <h3 id="modalResetPasswordTitle" class="modal-title h6 fw-bold">Reset Password Pengguna</h3>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Tetapkan password baru untuk <strong id="resetUserLabel"></strong>. Jika akun terkunci, status kunci otomatis dibuka.
                </p>
                <div class="mb-0">
                    <label class="smv-label" for="resetNewPassword">
                        Password Baru <span class="smv-req" aria-hidden="true">*</span>
                    </label>
                    <div class="input-group">
                        <input
                            id="resetNewPassword"
                            name="password"
                            type="password"
                            class="form-control"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            placeholder="Minimal 8 karakter"
                        >
                        <button
                            type="button"
                            class="btn btn-outline-secondary smv-toggle-pw"
                            data-target="resetNewPassword"
                            aria-label="Tampilkan password"
                            aria-pressed="false"
                        >
                            <i class="fa-regular fa-eye" aria-hidden="true"></i>
                        </button>
                        <button
                            type="button"
                            class="btn btn-outline-secondary"
                            data-random-pw="resetNewPassword"
                            title="Buat password acak 12 karakter"
                            aria-label="Buat password acak"
                        >
                            <i class="fa-solid fa-dice" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="smv-btn smv-btn-ghost" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="smv-btn smv-btn-primary">
                    <i class="fa-solid fa-key" aria-hidden="true"></i>
                    <span>Simpan Password Baru</span>
                </button>
            </div>
        </form>
    </div>
</div>

<?php
$baseUserAction = $url('/pengguna');
$extraScripts = '<script>'
    . '(function () {'
    . 'var baseAction = ' . $js($baseUserAction) . ';'
    . 'function toggleKepFields(selectEl, containerEl) {'
    . 'if (!selectEl || !containerEl) return;'
    . 'var show = selectEl.value === "kepesertaan";'
    . 'containerEl.style.display = show ? "" : "none";'
    . 'containerEl.querySelectorAll("input").forEach(function (inp) { inp.disabled = !show; });'
    . '}'
    . 'var addDiv = document.getElementById("addDivisi");'
    . 'var addKep = document.getElementById("addKepFields");'
    . 'if (addDiv) { addDiv.addEventListener("change", function () { toggleKepFields(addDiv, addKep); }); toggleKepFields(addDiv, addKep); }'
    . 'document.querySelectorAll("[data-random-pw]").forEach(function (btn) {'
    . 'btn.addEventListener("click", function () {'
    . 'var chars = "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789";'
    . 'var bytes = new Uint32Array(12);'
    . '(window.crypto || window.msCrypto).getRandomValues(bytes);'
    . 'var pw = "";'
    . 'for (var i = 0; i < bytes.length; i++) pw += chars[bytes[i] % chars.length];'
    . 'var target = document.getElementById(btn.getAttribute("data-random-pw"));'
    . 'if (target) {'
    . 'target.value = pw;'
    . 'target.type = "text";'
    . 'var toggleIcon = target.parentElement ? target.parentElement.querySelector(".smv-toggle-pw i") : null;'
    . 'if (toggleIcon) toggleIcon.className = "fa-regular fa-eye-slash";'
    . '}'
    . '});'
    . '});'
    . 'var editModal = document.getElementById("modalEditUser");'
    . 'var editDiv = document.getElementById("editDivisi");'
    . 'var editKep = document.getElementById("editKepFields");'
    . 'if (editDiv) { editDiv.addEventListener("change", function () { toggleKepFields(editDiv, editKep); }); }'
    . 'if (editModal) {'
    . 'editModal.addEventListener("show.bs.modal", function (event) {'
    . 'var btn = event.relatedTarget;'
    . 'if (!btn) return;'
    . 'var id = btn.getAttribute("data-id");'
    . 'var form = document.getElementById("formEditUser");'
    . 'if (form) form.action = baseAction + "/" + id + "/update";'
    . 'document.getElementById("editUsernameView").value = "@" + (btn.getAttribute("data-username") || "");'
    . 'document.getElementById("editNama").value = btn.getAttribute("data-nama") || "";'
    . 'var divVal = btn.getAttribute("data-divisi") || "kepesertaan";'
    . 'editDiv.value = divVal;'
    . 'document.getElementById("editIdPetugas").value = btn.getAttribute("data-idp") || "";'
    . 'document.getElementById("editUnitKerja").value = btn.getAttribute("data-unit") || "";'
    . 'var isSelf = btn.getAttribute("data-self") === "1";'
    . 'Array.from(editDiv.options).forEach(function (opt) { opt.disabled = isSelf && opt.value !== "admin"; });'
    . 'var note = document.getElementById("editSelfDivNote");'
    . 'if (note) note.style.display = isSelf ? "" : "none";'
    . 'toggleKepFields(editDiv, editKep);'
    . '});'
    . '}'
    . 'var resetModal = document.getElementById("modalResetPassword");'
    . 'if (resetModal) {'
    . 'resetModal.addEventListener("show.bs.modal", function (event) {'
    . 'var btn = event.relatedTarget;'
    . 'if (!btn) return;'
    . 'var id = btn.getAttribute("data-id");'
    . 'var form = document.getElementById("formResetPassword");'
    . 'if (form) form.action = baseAction + "/" + id + "/reset-password";'
    . 'document.getElementById("resetUserLabel").textContent = btn.getAttribute("data-nama") || "";'
    . 'var inp = document.getElementById("resetNewPassword");'
    . 'if (inp) { inp.value = ""; inp.type = "password"; }'
    . '});'
    . '}'
    . 'var searchInput = document.getElementById("searchUserInput");'
    . 'var filterDiv = document.getElementById("filterDivisiSelect");'
    . 'var filterStatus = document.getElementById("filterStatusSelect");'
    . 'function filterTable() {'
    . 'var q = searchInput ? searchInput.value.toLowerCase().trim() : "";'
    . 'var d = filterDiv ? filterDiv.value : "";'
    . 'var s = filterStatus ? filterStatus.value : "";'
    . 'var rows = document.querySelectorAll("#usersTable tbody tr[data-divisi]");'
    . 'var visible = 0;'
    . 'rows.forEach(function (tr) {'
    . 'var matchDiv = (d === "" || tr.getAttribute("data-divisi") === d);'
    . 'var matchStatus = (s === "" || tr.getAttribute("data-status") === s);'
    . 'var matchText = (q === "" || tr.textContent.toLowerCase().indexOf(q) !== -1);'
    . 'var ok = matchDiv && matchStatus && matchText;'
    . 'tr.style.display = ok ? "" : "none";'
    . 'if (ok) visible++;'
    . '});'
    . 'var emptyEl = document.getElementById("emptyUserFilter");'
    . 'if (emptyEl) emptyEl.style.display = (rows.length > 0 && visible === 0) ? "" : "none";'
    . '}'
    . 'if (searchInput) searchInput.addEventListener("input", filterTable);'
    . 'if (filterDiv) filterDiv.addEventListener("change", filterTable);'
    . 'if (filterStatus) filterStatus.addEventListener("change", filterTable);'
    . '})();'
    . '</script>';
?>
