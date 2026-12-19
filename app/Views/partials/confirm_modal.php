<?php

declare(strict_types=1);

/**
 * Partial: Modal Konfirmasi Aksi Destruktif Global (#smvConfirmModal).
 * Dipanggil lewat SMV.confirm(...) atau atribut form data-confirm-message="...".
 */
?>
<div class="modal fade" id="smvConfirmModal" tabindex="-1" aria-labelledby="smvConfirmModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body p-4 text-center">
                <div class="smv-modal-icon" data-confirm-icon aria-hidden="true">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
                <h3 id="smvConfirmModalTitle" class="h5 fw-bold mb-2" data-confirm-title>Konfirmasi Tindakan</h3>
                <p class="text-muted mb-4" data-confirm-message>Apakah Anda yakin ingin melanjutkan tindakan ini?</p>
                <div class="d-flex justify-content-center gap-2">
                    <button type="button" class="smv-btn smv-btn-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="smv-btn smv-btn-danger" data-confirm-ok>Ya, Lanjutkan</button>
                </div>
            </div>
        </div>
    </div>
</div>
