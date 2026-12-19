(function () {
    'use strict';

    function toggleKepFields(selectEl, containerEl) {
        if (!selectEl || !containerEl) {
            return;
        }
        var show = selectEl.value === 'kepesertaan';
        containerEl.style.display = show ? '' : 'none';
        containerEl.querySelectorAll('input').forEach(function (inp) {
            inp.disabled = !show;
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var addDiv = document.getElementById('addDivisi');
        var addKep = document.getElementById('addKepFields');
        if (addDiv) {
            addDiv.addEventListener('change', function () {
                toggleKepFields(addDiv, addKep);
            });
            toggleKepFields(addDiv, addKep);
        }

        document.querySelectorAll('[data-random-pw]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
                var bytes = new Uint32Array(12);
                (window.crypto || window.msCrypto).getRandomValues(bytes);
                var pw = '';
                for (var i = 0; i < bytes.length; i++) {
                    pw += chars[bytes[i] % chars.length];
                }
                var target = document.getElementById(btn.getAttribute('data-random-pw'));
                if (target) {
                    target.value = pw;
                    target.type = 'text';
                    var toggleIcon = target.parentElement ? target.parentElement.querySelector('.smv-toggle-pw i') : null;
                    if (toggleIcon) {
                        toggleIcon.className = 'fa-regular fa-eye-slash';
                    }
                }
            });
        });

        var editModal = document.getElementById('modalEditUser');
        var editForm = document.getElementById('formEditUser');
        var editDiv = document.getElementById('editDivisi');
        var editKep = document.getElementById('editKepFields');
        var baseAction = editForm ? (editForm.getAttribute('data-base-action') || '/pengguna') : '/pengguna';

        if (editDiv) {
            editDiv.addEventListener('change', function () {
                toggleKepFields(editDiv, editKep);
            });
        }

        if (editModal) {
            editModal.addEventListener('show.bs.modal', function (event) {
                var btn = event.relatedTarget;
                if (!btn) {
                    return;
                }
                var id = btn.getAttribute('data-id');
                if (editForm) {
                    editForm.action = baseAction + '/' + id + '/update';
                }
                document.getElementById('editUsernameView').value = '@' + (btn.getAttribute('data-username') || '');
                document.getElementById('editNama').value = btn.getAttribute('data-nama') || '';
                var divVal = btn.getAttribute('data-divisi') || 'kepesertaan';
                editDiv.value = divVal;
                document.getElementById('editIdPetugas').value = btn.getAttribute('data-idp') || '';
                document.getElementById('editUnitKerja').value = btn.getAttribute('data-unit') || '';
                var isSelf = btn.getAttribute('data-self') === '1';
                Array.from(editDiv.options).forEach(function (opt) {
                    opt.disabled = isSelf && opt.value !== 'admin';
                });
                var note = document.getElementById('editSelfDivNote');
                if (note) {
                    note.style.display = isSelf ? '' : 'none';
                }
                toggleKepFields(editDiv, editKep);
            });
        }

        var resetModal = document.getElementById('modalResetPassword');
        if (resetModal) {
            resetModal.addEventListener('show.bs.modal', function (event) {
                var btn = event.relatedTarget;
                if (!btn) {
                    return;
                }
                var id = btn.getAttribute('data-id');
                var form = document.getElementById('formResetPassword');
                if (form) {
                    form.action = baseAction + '/' + id + '/reset-password';
                }
                document.getElementById('resetUserLabel').textContent = btn.getAttribute('data-nama') || '';
                var inp = document.getElementById('resetNewPassword');
                if (inp) {
                    inp.value = '';
                    inp.type = 'password';
                }
            });
        }

        var searchInput = document.getElementById('searchUserInput');
        var filterDiv = document.getElementById('filterDivisiSelect');
        var filterStatus = document.getElementById('filterStatusSelect');

        function filterTable() {
            var q = searchInput ? searchInput.value.toLowerCase().trim() : '';
            var d = filterDiv ? filterDiv.value : '';
            var s = filterStatus ? filterStatus.value : '';
            var rows = document.querySelectorAll('#usersTable tbody tr[data-divisi]');
            var visible = 0;

            rows.forEach(function (tr) {
                var matchDiv = (d === '' || tr.getAttribute('data-divisi') === d);
                var matchStatus = (s === '' || tr.getAttribute('data-status') === s);
                var matchText = (q === '' || tr.textContent.toLowerCase().indexOf(q) !== -1);
                var ok = matchDiv && matchStatus && matchText;
                tr.style.display = ok ? '' : 'none';
                if (ok) {
                    visible++;
                }
            });

            var emptyEl = document.getElementById('emptyUserFilter');
            if (emptyEl) {
                emptyEl.style.display = (rows.length > 0 && visible === 0) ? '' : 'none';
            }
        }

        if (searchInput) {
            searchInput.addEventListener('input', filterTable);
        }
        if (filterDiv) {
            filterDiv.addEventListener('change', filterTable);
        }
        if (filterStatus) {
            filterStatus.addEventListener('change', filterTable);
        }
    });
})();
