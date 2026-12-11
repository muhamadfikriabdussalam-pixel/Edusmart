// EduSmart Admin Web UI helpers (CP-04).
// Tokens and credentials are strictly managed server-side via PHP session; NEVER stored in localStorage.
document.addEventListener('DOMContentLoaded', () => {
    const layout = document.querySelector('.layout');
    const toggleBtn = document.getElementById('sidebar-toggle');
    if (layout && toggleBtn) {
        toggleBtn.addEventListener('click', () => {
            if (window.innerWidth <= 900) {
                layout.classList.toggle('sidebar-open');
            } else {
                layout.classList.toggle('sidebar-collapsed');
            }
        });
    }

    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-toggle-password');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) return;
            const isHidden = input.getAttribute('type') === 'password';
            input.setAttribute('type', isHidden ? 'text' : 'password');
            btn.textContent = isHidden ? 'Sembunyikan' : 'Tampilkan';
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (ev) => {
            const msg = form.getAttribute('data-confirm') || 'Apakah Anda yakin?';
            if (!window.confirm(msg)) {
                ev.preventDefault();
            }
        });
    });

    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', () => {
            const btn = form.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) {
                btn.dataset.originalText = btn.textContent || '';
                btn.textContent = 'Memproses...';
            }
        });
    });
});
