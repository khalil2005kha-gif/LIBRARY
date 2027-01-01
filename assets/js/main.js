/**
 * KHALIL LIBRARY - Main JavaScript
 * Handles login form validation, password visibility toggle, loading state,
 * and dashboard responsive sidebar navigation.
 */

document.addEventListener('DOMContentLoaded', () => {
    initPasswordToggle();
    initLoginForm();
    initDashboardSidebar();
    initModals();
    initLoadingForms();
});

/**
 * Show / Hide password toggle button
 */
function initPasswordToggle() {
    const toggleBtn = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');

    if (!toggleBtn || !passwordInput) {
        return;
    }

    const eyeOpen = toggleBtn.querySelector('.icon-eye');
    const eyeClosed = toggleBtn.querySelector('.icon-eye-off');

    toggleBtn.addEventListener('click', () => {
        const isPassword = passwordInput.type === 'password';
        passwordInput.type = isPassword ? 'text' : 'password';
        toggleBtn.setAttribute('aria-label', isPassword ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');

        if (eyeOpen && eyeClosed) {
            eyeOpen.classList.toggle('is-hidden', isPassword);
            eyeClosed.classList.toggle('is-hidden', !isPassword);
        }
    });
}

/**
 * Client-side validation & loading state for Admin Login form
 */
function initLoginForm() {
    const form = document.getElementById('loginForm');
    if (!form) {
        return;
    }

    const emailInput = document.getElementById('email');
    const passwordInput = document.getElementById('password');
    const emailError = document.getElementById('emailError');
    const passwordError = document.getElementById('passwordError');
    const submitBtn = document.getElementById('loginBtn');
    const btnText = submitBtn ? submitBtn.querySelector('.btn-text') : null;

    const showFieldError = (input, errorEl, message) => {
        if (input) input.classList.add('is-invalid');
        if (errorEl) {
            errorEl.textContent = message;
            errorEl.classList.add('visible');
        }
    };

    const clearFieldError = (input, errorEl) => {
        if (input) input.classList.remove('is-invalid');
        if (errorEl) {
            errorEl.textContent = '';
            errorEl.classList.remove('visible');
        }
    };

    if (emailInput) {
        emailInput.addEventListener('input', () => clearFieldError(emailInput, emailError));
    }

    if (passwordInput) {
        passwordInput.addEventListener('input', () => clearFieldError(passwordInput, passwordError));
    }

    form.addEventListener('submit', (event) => {
        let isValid = true;
        const emailVal = emailInput ? emailInput.value.trim() : '';
        const passwordVal = passwordInput ? passwordInput.value : '';
        const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        clearFieldError(emailInput, emailError);
        clearFieldError(passwordInput, passwordError);

        if (!emailVal) {
            showFieldError(emailInput, emailError, 'يرجى إدخال البريد الإلكتروني.');
            isValid = false;
        } else if (!emailPattern.test(emailVal)) {
            showFieldError(emailInput, emailError, 'يرجى إدخال بريد إلكتروني صحيح.');
            isValid = false;
        }

        if (!passwordVal) {
            showFieldError(passwordInput, passwordError, 'يرجى إدخال كلمة المرور.');
            isValid = false;
        }

        if (!isValid) {
            event.preventDefault();
            return;
        }

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.classList.add('is-loading');
            if (btnText) {
                btnText.textContent = 'جاري تسجيل الدخول...';
            }
        }
    });
}

/**
 * Dashboard sidebar toggle for mobile/tablet & collapsible desktop support
 */
function initDashboardSidebar() {
    const sidebar = document.getElementById('adminSidebar');
    const toggleBtn = document.getElementById('sidebarToggle');
    const overlay = document.getElementById('sidebarOverlay');

    if (!sidebar || !toggleBtn) {
        return;
    }

    const closeMobileSidebar = () => {
        sidebar.classList.remove('is-open');
        if (overlay) {
            overlay.classList.remove('is-active');
        }
    };

    toggleBtn.addEventListener('click', () => {
        if (window.innerWidth <= 992) {
            const isOpen = sidebar.classList.toggle('is-open');
            if (overlay) {
                overlay.classList.toggle('is-active', isOpen);
            }
        } else {
            document.body.classList.toggle('sidebar-collapsed');
        }
    });

    if (overlay) {
        overlay.addEventListener('click', closeMobileSidebar);
    }

    window.addEventListener('resize', () => {
        if (window.innerWidth > 992) {
            closeMobileSidebar();
        }
    });
}

/**
 * Generic modal open/close handlers
 */
function initModals() {
    document.querySelectorAll('[data-modal-open]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const targetId = trigger.getAttribute('data-modal-open');
            const modal = targetId ? document.getElementById(targetId) : null;
            if (modal) {
                modal.classList.add('is-open');
            }
        });
    });

    document.querySelectorAll('[data-modal-close]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const modal = btn.closest('.modal-backdrop');
            if (modal) {
                modal.classList.remove('is-open');
            }
        });
    });

    document.querySelectorAll('.modal-backdrop').forEach((backdrop) => {
        backdrop.addEventListener('click', (event) => {
            if (event.target === backdrop) {
                backdrop.classList.remove('is-open');
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            document.querySelectorAll('.modal-backdrop.is-open').forEach((modal) => {
                modal.classList.remove('is-open');
            });
        }
    });
}

/**
 * Prevent double-submit and show loading spinner on modal/action forms
 */
function initLoadingForms() {
    document.querySelectorAll('form.js-loading-form').forEach((form) => {
        form.addEventListener('submit', () => {
            if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                return;
            }
            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn && !submitBtn.disabled) {
                submitBtn.disabled = true;
                submitBtn.classList.add('is-loading');
                const label = submitBtn.querySelector('.btn-label');
                if (label && submitBtn.dataset.loadingText) {
                    label.textContent = submitBtn.dataset.loadingText;
                }
            }
        });
    });
}
