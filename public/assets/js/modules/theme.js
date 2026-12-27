import { t } from './i18n.js';

/**
 * Verwaltet den dreistufigen Darstellungsmodus (System / Hell / Dunkel).
 * - Synchronisiert Präferenz zwischen LocalStorage und First-Party-Cookie (Zero-FOUC beim Server-Render)
 * - Aktualisiert data-theme="system|light|dark" auf <html> ohne Seiten-Reload
 * - Synchronisiert alle Segmented-Control-Umschalter ([data-theme-set]) im Benutzer-Menü und Profil
 */
const THEME_KEY = 'serviceanker_theme';
const VALID_THEMES = ['system', 'light', 'dark'];

function normalizeTheme(value) {
    return VALID_THEMES.includes(value) ? value : 'system';
}

function getSystemResolvedTheme() {
    if (typeof window.matchMedia === 'function' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        return 'dark';
    }
    return 'light';
}

function persistTheme(theme) {
    const normalized = normalizeTheme(theme);
    try {
        localStorage.setItem(THEME_KEY, normalized);
    } catch (e) {}
    const secureFlag = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${THEME_KEY}=${normalized}; path=/; max-age=31536000; SameSite=Lax${secureFlag}`;
}

function updateThemeControls(activeTheme) {
    const buttons = document.querySelectorAll('[data-theme-set]');
    buttons.forEach((btn) => {
        const targetTheme = normalizeTheme(btn.getAttribute('data-theme-set'));
        const isActive = targetTheme === activeTheme;
        btn.classList.toggle('is-active', isActive);
        btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
    });

    const badgeEl = document.getElementById('profile-theme-active-badge');
    if (badgeEl) {
        const labels = {
            system: t('theme.system', {}, 'Systemstandard (Automatisch)'),
            light: t('theme.light', {}, 'Heller Modus'),
            dark: t('theme.dark', {}, 'Dunkler Modus')
        };
        badgeEl.textContent = labels[activeTheme] || labels.system;
    }
}

export function setTheme(theme) {
    const normalized = normalizeTheme(theme);
    const resolved = normalized === 'system' ? getSystemResolvedTheme() : normalized;

    document.documentElement.setAttribute('data-theme', normalized);
    document.documentElement.setAttribute('data-resolved-theme', resolved);

    persistTheme(normalized);
    updateThemeControls(normalized);
}

export function initTheme() {
    let initialTheme = document.documentElement.getAttribute('data-theme') || 'system';
    try {
        const stored = localStorage.getItem(THEME_KEY);
        if (stored && VALID_THEMES.includes(stored)) {
            initialTheme = stored;
        }
    } catch (e) {}

    setTheme(initialTheme);

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-theme-set]');
        if (!trigger) {
            return;
        }
        event.preventDefault();
        const selectedTheme = normalizeTheme(trigger.getAttribute('data-theme-set'));
        setTheme(selectedTheme);
    });

    if (typeof window.matchMedia === 'function') {
        const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
        const handleSystemChange = () => {
            const current = normalizeTheme(document.documentElement.getAttribute('data-theme'));
            if (current === 'system') {
                document.documentElement.setAttribute('data-resolved-theme', getSystemResolvedTheme());
            }
        };
        if (typeof mediaQuery.addEventListener === 'function') {
            mediaQuery.addEventListener('change', handleSystemChange);
        }
    }
}
