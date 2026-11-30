import * as bootstrap from 'bootstrap';
import '../scss/app.scss';

window.bootstrap = bootstrap;

// ---------------------------------------------------------------- theme

const THEME_KEY = 'siam.theme';
const SIDEBAR_KEY = 'siam.sidebar';

function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    document.querySelectorAll('[data-theme-icon]').forEach((el) => {
        el.className = theme === 'dark' ? 'bi bi-sun' : 'bi bi-moon-stars';
    });
}

function storedTheme() {
    try {
        return localStorage.getItem(THEME_KEY);
    } catch {
        return null;
    }
}

// Applied as early as possible so the page does not flash the wrong theme.
applyTheme(storedTheme() || 'light');

document.addEventListener('DOMContentLoaded', () => {
    applyTheme(storedTheme() || 'light');

    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            applyTheme(next);
            try {
                localStorage.setItem(THEME_KEY, next);
            } catch {
                /* private mode - theme just will not persist */
            }
        });
    });

    // ------------------------------------------------------------ sidebar

    const body = document.body;

    try {
        if (localStorage.getItem(SIDEBAR_KEY) === 'collapsed') {
            body.classList.add('sidebar-collapsed');
        }
    } catch {
        /* ignore */
    }

    document.querySelectorAll('[data-sidebar-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            // Below the lg breakpoint the sidebar is a drawer, not a rail.
            if (window.matchMedia('(max-width: 991.98px)').matches) {
                body.classList.toggle('sidebar-open');
                return;
            }

            body.classList.toggle('sidebar-collapsed');

            try {
                localStorage.setItem(
                    SIDEBAR_KEY,
                    body.classList.contains('sidebar-collapsed') ? 'collapsed' : 'expanded'
                );
            } catch {
                /* ignore */
            }
        });
    });

    document.querySelector('.sidebar-backdrop')?.addEventListener('click', () => {
        body.classList.remove('sidebar-open');
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            body.classList.remove('sidebar-open');
        }
    });

    // ------------------------------------------------------------ widgets

    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));

    document.querySelectorAll('[data-autodismiss]').forEach((el) => {
        setTimeout(() => bootstrap.Alert.getOrCreateInstance(el).close(), 6000);
    });

    document.querySelectorAll('[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (!window.confirm(form.dataset.confirm)) {
                e.preventDefault();
            }
        });
    });

    // Submit a filter form when a select changes, so filtering needs one tap.
    document.querySelectorAll('[data-autosubmit]').forEach((el) => {
        el.addEventListener('change', () => el.closest('form')?.submit());
    });
});
