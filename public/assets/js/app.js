(function () {
    'use strict';

    const SMV = {
        getCsrfToken: function () {
            const meta = document.querySelector('meta[name="csrf-token"]');
            return meta ? meta.getAttribute('content') || '' : '';
        },

        setLoading: function (btn, isLoading, loadingText) {
            if (!btn) {
                return;
            }
            if (isLoading) {
                if (!btn.dataset.originalHtml) {
                    btn.dataset.originalHtml = btn.innerHTML;
                }
                btn.disabled = true;
                btn.classList.add('is-loading');
                btn.setAttribute('aria-busy', 'true');
                btn.textContent = '';

                const icon = document.createElement('i');
                icon.className = 'fa-solid fa-spinner fa-spin';
                icon.setAttribute('aria-hidden', 'true');
                const span = document.createElement('span');
                span.textContent = loadingText || 'Memproses...';
                btn.append(icon, document.createTextNode(' '), span);
            } else {
                btn.disabled = false;
                btn.classList.remove('is-loading');
                btn.removeAttribute('aria-busy');
                if (btn.dataset.originalHtml) {
                    btn.innerHTML = btn.dataset.originalHtml;
                }
            }
        },

        toast: function (type, message) {
            const container = document.getElementById('smvToastContainer');
            if (!container) {
                return;
            }

            const variant = ['success', 'danger', 'warning', 'info'].includes(type) ? type : 'info';
            const toastEl = document.createElement('div');
            toastEl.className = 'smv-toast is-' + variant;
            toastEl.setAttribute('role', variant === 'danger' ? 'alert' : 'status');
            toastEl.setAttribute('aria-live', variant === 'danger' ? 'assertive' : 'polite');

            const body = document.createElement('div');
            body.className = 'smv-alert-body';

            const icon = document.createElement('i');
            const iconMap = {
                success: 'fa-solid fa-circle-check text-success',
                danger: 'fa-solid fa-circle-exclamation text-danger',
                warning: 'fa-solid fa-triangle-exclamation text-warning',
                info: 'fa-solid fa-circle-info text-primary',
            };
            icon.className = iconMap[variant];
            icon.setAttribute('aria-hidden', 'true');

            const text = document.createElement('span');
            text.textContent = String(message || '');
            body.append(icon, text);

            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'smv-alert-close';
            closeBtn.setAttribute('aria-label', 'Tutup notifikasi');
            const closeIcon = document.createElement('i');
            closeIcon.className = 'fa-solid fa-xmark';
            closeIcon.setAttribute('aria-hidden', 'true');
            closeBtn.appendChild(closeIcon);

            closeBtn.addEventListener('click', function () {
                toastEl.remove();
            });

            toastEl.append(body, closeBtn);
            container.appendChild(toastEl);

            if (variant !== 'danger') {
                window.setTimeout(function () {
                    if (toastEl.parentNode) {
                        toastEl.remove();
                    }
                }, 4000);
            }
        },

        confirm: function (options) {
            const modalEl = document.getElementById('smvConfirmModal');
            if (!modalEl || typeof window.bootstrap === 'undefined') {
                return;
            }

            const titleEl = modalEl.querySelector('[data-confirm-title]');
            const messageEl = modalEl.querySelector('[data-confirm-message]');
            const iconWrap = modalEl.querySelector('[data-confirm-icon]');
            const okBtn = modalEl.querySelector('[data-confirm-ok]');

            const opts = options || {};
            if (titleEl) {
                titleEl.textContent = opts.title || 'Konfirmasi Tindakan';
            }
            if (messageEl) {
                messageEl.textContent = opts.message || 'Apakah Anda yakin ingin melanjutkan tindakan ini?';
            }
            if (iconWrap) {
                iconWrap.className = 'smv-modal-icon' + (opts.variant === 'warning' ? ' is-warning' : '');
            }

            if (okBtn) {
                okBtn.className = 'smv-btn ' + (opts.variant === 'warning' ? 'smv-btn-secondary' : 'smv-btn-danger');
                okBtn.textContent = opts.confirmLabel || 'Ya, Lanjutkan';

                const freshBtn = okBtn.cloneNode(true);
                okBtn.parentNode.replaceChild(freshBtn, okBtn);

                const modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
                freshBtn.addEventListener('click', function () {
                    if (typeof opts.onConfirm === 'function') {
                        opts.onConfirm(modal, freshBtn);
                    } else {
                        modal.hide();
                    }
                });
                modal.show();
            }
        },

        fetchJson: async function (url, payload, method) {
            const httpMethod = method || (payload ? 'POST' : 'GET');
            const headers = {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': SMV.getCsrfToken(),
            };

            const init = {
                method: httpMethod,
                headers: headers,
                credentials: 'same-origin',
            };

            if (payload !== undefined && payload !== null && httpMethod !== 'GET') {
                if (payload instanceof FormData) {
                    init.body = payload;
                } else {
                    headers['Content-Type'] = 'application/json';
                    init.body = JSON.stringify(payload);
                }
            }

            const response = await fetch(url, init);
            if (response.status === 401) {
                const loginUrl = document.body.dataset.loginUrl || '/login?reason=inactive';
                window.location.href = loginUrl;
                throw new Error('Sesi berakhir. Silakan login kembali.');
            }

            let data = null;
            try {
                data = await response.json();
            } catch (_e) {
                data = { ok: false, error: 'Respons server tidak valid.' };
            }

            if (!response.ok) {
                throw new Error((data && (data.error || data.message)) || ('Terjadi kesalahan (' + response.status + ').'));
            }

            return data;
        },

        validateField: function (field) {
            if (!field || field.disabled || field.type === 'hidden') {
                return true;
            }

            let errorMessage = '';
            const val = (field.value || '').trim();

            if (field.hasAttribute('required') && val === '') {
                errorMessage = field.dataset.msgRequired || 'Kolom ini wajib diisi.';
            } else if (val !== '' && field.minLength > 0 && val.length < field.minLength) {
                errorMessage = 'Minimal ' + field.minLength + ' karakter (saat ini ' + val.length + ').';
            } else if (val !== '' && field.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
                errorMessage = 'Format email tidak valid.';
            } else if (val !== '' && field.dataset.match) {
                const target = document.getElementById(field.dataset.match);
                if (target && target.value !== field.value) {
                    errorMessage = field.dataset.msgMatch || 'Konfirmasi isian tidak cocok.';
                }
            } else if (val !== '' && field.pattern) {
                const regex = new RegExp('^' + field.pattern + '$');
                if (!regex.test(val)) {
                    errorMessage = field.dataset.msgPattern || 'Format isian tidak sesuai.';
                }
            }

            const wrapper = field.closest('.mb-3, .smv-field, .col-md-6, .col-12') || field.parentElement;
            const errId = field.id ? 'err-' + field.id : '';
            let errEl = errId ? document.getElementById(errId) : wrapper.querySelector('.smv-field-error');

            if (errorMessage !== '') {
                field.classList.add('is-invalid');
                field.setAttribute('aria-invalid', 'true');
                if (!errEl) {
                    errEl = document.createElement('div');
                    errEl.className = 'smv-field-error';
                    if (errId) {
                        errEl.id = errId;
                        field.setAttribute('aria-describedby', errId);
                    }
                    const group = field.closest('.input-group');
                    if (group && group.parentElement) {
                        group.parentElement.appendChild(errEl);
                    } else {
                        field.insertAdjacentElement('afterend', errEl);
                    }
                }
                errEl.textContent = errorMessage;
                return false;
            }

            field.classList.remove('is-invalid');
            field.removeAttribute('aria-invalid');
            if (errEl && errEl.dataset.serverError !== '1') {
                errEl.remove();
            }
            return true;
        },

        validateForm: function (form) {
            let valid = true;
            let firstInvalid = null;
            const fields = form.querySelectorAll('input, select, textarea');
            fields.forEach(function (field) {
                const ok = SMV.validateField(field);
                if (!ok) {
                    valid = false;
                    if (!firstInvalid) {
                        firstInvalid = field;
                    }
                }
            });
            if (firstInvalid) {
                firstInvalid.focus();
            }
            return valid;
        },
    };

    window.SMV = SMV;

    document.addEventListener('DOMContentLoaded', function () {
        // 1. Sidebar Drawer Mobile/Tablet
        const sidebar = document.getElementById('smvSidebar');
        const toggleBtn = document.getElementById('smvSidebarToggle');
        const closeBtn = document.getElementById('smvSidebarClose');
        const backdrop = document.getElementById('smvSidebarBackdrop');

        function setSidebarOpen(open) {
            if (!sidebar) {
                return;
            }
            sidebar.classList.toggle('is-open', open);
            if (backdrop) {
                backdrop.classList.toggle('is-open', open);
            }
            if (toggleBtn) {
                toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            if (open && closeBtn) {
                closeBtn.focus();
            } else if (!open && toggleBtn && document.activeElement && sidebar.contains(document.activeElement)) {
                toggleBtn.focus();
            }
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                const isOpen = sidebar && sidebar.classList.contains('is-open');
                setSidebarOpen(!isOpen);
            });
        }
        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                setSidebarOpen(false);
            });
        }
        if (backdrop) {
            backdrop.addEventListener('click', function () {
                setSidebarOpen(false);
            });
        }
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && sidebar && sidebar.classList.contains('is-open')) {
                setSidebarOpen(false);
            }
        });

        // 2. Auto-dismiss Flash Banners & Tombol Tutup
        document.querySelectorAll('.smv-alert').forEach(function (alertEl) {
            const closeAlert = alertEl.querySelector('.smv-alert-close');
            if (closeAlert) {
                closeAlert.addEventListener('click', function () {
                    alertEl.remove();
                });
            }
            if (alertEl.dataset.autohide === '1') {
                window.setTimeout(function () {
                    if (alertEl.parentNode) {
                        alertEl.remove();
                    }
                }, 5000);
            }
        });

        // 3. Toggle Tampilkan / Sembunyikan Password
        document.addEventListener('click', function (event) {
            const btn = event.target.closest('.smv-toggle-pw');
            if (!btn) {
                return;
            }
            const targetId = btn.getAttribute('data-target');
            let input = targetId ? document.getElementById(targetId) : null;
            if (!input) {
                const group = btn.closest('.input-group');
                input = group ? group.querySelector('input') : null;
            }
            if (!input) {
                return;
            }

            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            btn.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');

            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
            }
        });

        // 4. Konfirmasi Form Destruktif via data-confirm-message
        document.addEventListener('submit', function (event) {
            const form = event.target;
            if (!(form instanceof HTMLFormElement)) {
                return;
            }

            if (form.hasAttribute('data-validate') && !SMV.validateForm(form)) {
                event.preventDefault();
                return;
            }

            const message = form.getAttribute('data-confirm-message');
            if (message && form.dataset.confirmed !== '1') {
                event.preventDefault();
                SMV.confirm({
                    title: form.getAttribute('data-confirm-title') || 'Konfirmasi Hapus',
                    message: message,
                    confirmLabel: form.getAttribute('data-confirm-label') || 'Ya, Lanjutkan',
                    variant: form.getAttribute('data-confirm-variant') || 'danger',
                    onConfirm: function (_modal, okBtn) {
                        SMV.setLoading(okBtn, true, 'Memproses...');
                        form.dataset.confirmed = '1';
                        form.submit();
                    },
                });
            }
        });

        // 5. Validasi Real-Time pada Blur untuk Form dengan data-validate
        document.querySelectorAll('form[data-validate]').forEach(function (form) {
            form.addEventListener('blur', function (event) {
                const target = event.target;
                if (target instanceof HTMLInputElement || target instanceof HTMLSelectElement || target instanceof HTMLTextAreaElement) {
                    SMV.validateField(target);
                }
            }, true);
        });

        // 6. Auto-submit select filter yang memiliki atribut data-smv-autosubmit
        document.addEventListener('change', function (event) {
            const target = event.target;
            if (target instanceof HTMLSelectElement && target.dataset.smvAutosubmit === '1' && target.form) {
                target.form.submit();
            }
        });

        // 7. Sinkronisasi label divisi & warna aksen halaman Login
        const loginDivSelect = document.getElementById('divisi');
        const loginLiveLabel = document.getElementById('smvLoginLiveLabel');
        if (loginDivSelect && document.body.classList.contains('smv-auth-body')) {
            const syncDivision = function () {
                const opt = loginDivSelect.options[loginDivSelect.selectedIndex];
                const val = loginDivSelect.value || 'pkp';
                document.body.setAttribute('data-division', val);
                if (loginLiveLabel) {
                    loginLiveLabel.textContent = (opt && opt.value)
                        ? (opt.getAttribute('data-label') || opt.textContent)
                        : 'Pilih level akses';
                }
            };
            loginDivSelect.addEventListener('change', syncDivision);
        }

        // 8. Indikator kekuatan & kesesuaian password di halaman Akun (/akun)
        const pwInput = document.getElementById('new_password');
        const pwConfirm = document.getElementById('new_password_confirmation');
        const meterBar = document.getElementById('smvPwMeterBar');
        const meterText = document.getElementById('smvPwMeterText');
        const matchText = document.getElementById('smvPwMatchText');

        if (pwInput || pwConfirm) {
            const updateMatch = function () {
                if (!pwInput || !pwConfirm || !matchText) {
                    return;
                }
                if (pwConfirm.value === '') {
                    matchText.textContent = '';
                    matchText.style.color = '';
                    return;
                }
                const ok = pwInput.value === pwConfirm.value;
                matchText.textContent = ok ? 'Password cocok.' : 'Password belum sama.';
                matchText.style.color = ok ? '#006934' : '#A61E2B';
            };

            if (pwInput && meterBar && meterText) {
                pwInput.addEventListener('input', function () {
                    const val = pwInput.value;
                    let score = 0;
                    if (val.length >= 8) score++;
                    if (val.length >= 12) score++;
                    if (/[a-z]/.test(val) && /[A-Z]/.test(val)) score++;
                    if (/\d/.test(val)) score++;
                    if (/[^A-Za-z0-9]/.test(val)) score++;

                    const colors = ['#C62F3B', '#C62F3B', '#92400E', '#92400E', '#006934', '#006934'];
                    const labels = ['Terlalu pendek', 'Lemah', 'Cukup', 'Cukup', 'Kuat', 'Sangat kuat'];

                    meterBar.style.width = (val !== '' ? Math.max(12, score * 20) : 0) + '%';
                    meterBar.style.backgroundColor = colors[score];
                    meterText.textContent = val !== '' ? ('Kekuatan: ' + labels[score]) : 'Kekuatan password';
                    updateMatch();
                });
            }

            if (pwConfirm) {
                pwConfirm.addEventListener('input', updateMatch);
            }
        }
    });
})();
