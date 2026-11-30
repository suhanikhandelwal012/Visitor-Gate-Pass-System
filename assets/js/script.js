/**
 * Visitor Gate Pass System - Client-Side Validation & DOM Interactions
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Public Navigation Mobile Toggle
    const publicNavToggle = document.getElementById('publicNavToggle');
    const publicNav = document.getElementById('publicNav');
    if (publicNavToggle && publicNav) {
        publicNavToggle.addEventListener('click', () => {
            const isOpen = publicNav.classList.toggle('open');
            publicNavToggle.setAttribute('aria-expanded', String(isOpen));
        });
    }

    // 2. Dashboard Sidebar Mobile Toggle
    const sidebar = document.getElementById('dashboardSidebar');
    const sidebarToggle = document.getElementById('sidebarToggleBtn');
    const sidebarClose = document.getElementById('sidebarCloseBtn');
    const sidebarBackdrop = document.getElementById('sidebarBackdrop');

    const closeSidebar = () => {
        if (sidebar) sidebar.classList.remove('open');
        if (sidebarBackdrop) sidebarBackdrop.classList.remove('open');
    };

    if (sidebar && sidebarToggle) {
        sidebarToggle.addEventListener('click', () => {
            sidebar.classList.add('open');
            if (sidebarBackdrop) sidebarBackdrop.classList.add('open');
        });
    }
    if (sidebarClose) sidebarClose.addEventListener('click', closeSidebar);
    if (sidebarBackdrop) sidebarBackdrop.addEventListener('click', closeSidebar);

    // 3. Topbar User Dropdown Menu
    const userMenuBtn = document.getElementById('userMenuBtn');
    const userDropdownMenu = document.getElementById('userDropdownMenu');
    if (userMenuBtn && userDropdownMenu) {
        userMenuBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = userDropdownMenu.classList.toggle('open');
            userMenuBtn.setAttribute('aria-expanded', String(isOpen));
        });
        document.addEventListener('click', (e) => {
            if (!userDropdownMenu.contains(e.target) && !userMenuBtn.contains(e.target)) {
                userDropdownMenu.classList.remove('open');
                userMenuBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // 4. Password Visibility Toggle
    document.querySelectorAll('.password-toggle-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-target');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) return;
            if (input.type === 'password') {
                input.type = 'text';
                btn.textContent = 'Hide';
            } else {
                input.type = 'password';
                btn.textContent = 'Show';
            }
        });
    });

    // 5. Confirmation Prompts on Actions / Forms
    document.querySelectorAll('[data-confirm]').forEach((el) => {
        if (el.tagName === 'FORM') {
            el.addEventListener('submit', (e) => {
                const msg = el.getAttribute('data-confirm');
                if (msg && !window.confirm(msg)) {
                    e.preventDefault();
                }
            });
        } else {
            el.addEventListener('click', (e) => {
                const msg = el.getAttribute('data-confirm');
                if (msg && !window.confirm(msg)) {
                    e.preventDefault();
                }
            });
        }
    });

    // 6. Modal Dialog Handlers
    document.querySelectorAll('[data-modal-open]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const modalId = trigger.getAttribute('data-modal-open');
            const modal = modalId ? document.getElementById(modalId) : null;
            if (modal) {
                modal.classList.add('open');
            }
        });
    });

    document.querySelectorAll('[data-modal-close]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const modal = btn.closest('.modal-overlay');
            if (modal) modal.classList.remove('open');
        });
    });

    document.querySelectorAll('.modal-overlay').forEach((overlay) => {
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) {
                overlay.classList.remove('open');
            }
        });
    });

    // 7. Auto-select Department when selecting Person to Meet in Visitor Entry Form
    const hostSelect = document.getElementById('host_id');
    const deptSelect = document.getElementById('department');
    if (hostSelect && deptSelect) {
        hostSelect.addEventListener('change', () => {
            const selectedOption = hostSelect.options[hostSelect.selectedIndex];
            const hostDept = selectedOption ? selectedOption.getAttribute('data-department') : '';
            if (hostDept) {
                for (let i = 0; i < deptSelect.options.length; i++) {
                    if (deptSelect.options[i].value === hostDept) {
                        deptSelect.value = hostDept;
                        break;
                    }
                }
            }
        });
    }

    // 8. Print Gate Pass Button
    const printBtn = document.getElementById('printPassBtn');
    if (printBtn) {
        printBtn.addEventListener('click', () => {
            window.print();
        });
    }

    // 9. Client-Side Form Validation
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
    const phoneRegex = /^\+?[0-9]{10,15}$/;

    const setFieldError = (field, message) => {
        field.classList.add('is-invalid');
        const group = field.closest('.form-group');
        if (!group) return;
        let errEl = group.querySelector('.field-error');
        if (!errEl) {
            errEl = document.createElement('span');
            errEl.className = 'field-error';
            group.appendChild(errEl);
        }
        errEl.textContent = message;
    };

    const clearFieldError = (field) => {
        field.classList.remove('is-invalid');
        const group = field.closest('.form-group');
        if (!group) return;
        const errEl = group.querySelector('.field-error');
        if (errEl) {
            errEl.textContent = '';
        }
    };

    const validateField = (field) => {
        clearFieldError(field);
        const value = field.value.trim();

        if (field.hasAttribute('required') && value === '') {
            setFieldError(field, 'This field is required.');
            return false;
        }

        if (value !== '' && field.type === 'email' && !emailRegex.test(value)) {
            setFieldError(field, 'Please enter a valid email address.');
            return false;
        }

        if (value !== '' && field.hasAttribute('data-validate-phone')) {
            const digitsOnly = value.replace(/[\s\-()]/g, '');
            if (!phoneRegex.test(digitsOnly)) {
                setFieldError(field, 'Enter a valid 10 to 15 digit mobile number.');
                return false;
            }
        }

        const minLen = field.getAttribute('data-min-length');
        if (value !== '' && minLen && value.length < parseInt(minLen, 10)) {
            setFieldError(field, `Must be at least ${minLen} characters.`);
            return false;
        }

        const matchSelector = field.getAttribute('data-match');
        if (matchSelector) {
            const target = document.querySelector(matchSelector);
            if (target && field.value !== target.value) {
                setFieldError(field, 'Passwords do not match.');
                return false;
            }
        }

        if (value !== '' && field.hasAttribute('data-min-today')) {
            const now = new Date();
            const yyyy = now.getFullYear();
            const mm = String(now.getMonth() + 1).padStart(2, '0');
            const dd = String(now.getDate()).padStart(2, '0');
            const todayStr = `${yyyy}-${mm}-${dd}`;
            if (value < todayStr) {
                setFieldError(field, 'Visit date cannot be in the past.');
                return false;
            }
        }

        const afterTimeSelector = field.getAttribute('data-after-time');
        if (value !== '' && afterTimeSelector) {
            const startField = document.querySelector(afterTimeSelector);
            if (startField && startField.value !== '' && value <= startField.value) {
                setFieldError(field, 'Expected exit time must be after entry time.');
                return false;
            }
        }

        if (value !== '' && field.type === 'number') {
            const num = Number(value);
            const min = field.getAttribute('min') !== null ? Number(field.getAttribute('min')) : null;
            const max = field.getAttribute('max') !== null ? Number(field.getAttribute('max')) : null;
            if (min !== null && num < min) {
                setFieldError(field, `Value must be at least ${min}.`);
                return false;
            }
            if (max !== null && num > max) {
                setFieldError(field, `Value cannot exceed ${max}.`);
                return false;
            }
        }

        return true;
    };

    document.querySelectorAll('form[data-validate]').forEach((form) => {
        const fields = form.querySelectorAll('input, select, textarea');

        fields.forEach((field) => {
            field.addEventListener('blur', () => validateField(field));
            field.addEventListener('input', () => {
                if (field.classList.contains('is-invalid')) {
                    validateField(field);
                }
            });
        });

        form.addEventListener('submit', (e) => {
            let isValid = true;
            let firstInvalid = null;

            fields.forEach((field) => {
                if (field.disabled || field.type === 'hidden') return;
                if (!validateField(field)) {
                    isValid = false;
                    if (!firstInvalid) firstInvalid = field;
                }
            });

            if (!isValid) {
                e.preventDefault();
                if (firstInvalid) firstInvalid.focus();
            }
        });
    });
});
