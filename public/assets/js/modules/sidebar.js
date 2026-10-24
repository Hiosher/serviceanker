/**
 * Verwaltet den Ein-/Ausklapp-Status der Sidebar und Navigation.
 * - Umschalten Desktop-Sidebar (Icon-Rail via LocalStorage)
 * - Mobile Off-Canvas Navigation mit Backdrop
 * - Persistenz einzelner Navigationsgruppen via SessionStorage
 */
export function initSidebar() {
    const layout = document.getElementById('app-layout') || document.querySelector('.layout-app');
    const backdrop = document.getElementById('sidebar-backdrop');
    const toggleBtns = document.querySelectorAll('.sidebar-toggle-btn, #sidebar-toggle-btn, #sidebar-toggle-topbar, #sidebar-mobile-toggle');

    const collapsedKey = 'serviceanker_sidebar_collapsed';

    const updateButtonTitles = (isCollapsed) => {
        toggleBtns.forEach((btn) => {
            btn.setAttribute('title', isCollapsed ? 'Navigation ausklappen' : 'Navigation einklappen');
            btn.setAttribute('aria-label', isCollapsed ? 'Navigation ausklappen' : 'Navigation einklappen');
        });
    };

    const toggleSidebar = () => {
        if (!layout) {
            return;
        }

        if (window.innerWidth <= 768) {
            layout.classList.toggle('sidebar-mobile-open');
        } else {
            const isCollapsed = layout.classList.toggle('sidebar-collapsed');
            localStorage.setItem(collapsedKey, isCollapsed ? 'true' : 'false');
            updateButtonTitles(isCollapsed);
        }
    };

    toggleBtns.forEach((btn) => {
        btn.addEventListener('click', (event) => {
            event.preventDefault();
            toggleSidebar();
        });
    });

    if (backdrop && layout) {
        backdrop.addEventListener('click', () => {
            layout.classList.remove('sidebar-mobile-open');
        });
    }

    // Initialen Zustand aus LocalStorage laden
    if (layout && window.innerWidth > 768) {
        const isCollapsed = localStorage.getItem(collapsedKey) === 'true';
        if (isCollapsed) {
            layout.classList.add('sidebar-collapsed');
        }
        updateButtonTitles(isCollapsed);
    }

    // Detail-Gruppen
    const groups = document.querySelectorAll('.app-sidebar .nav-group');
    if (!groups.length) {
        return;
    }

    groups.forEach((group) => {
        const navId = group.dataset.navId;
        if (!navId) {
            return;
        }

        const storageKey = `serviceanker_sidebar_${navId}`;
        const savedState = sessionStorage.getItem(storageKey);

        if (savedState === 'open') {
            group.open = true;
        } else if (savedState === 'closed') {
            group.open = false;
        }

        group.addEventListener('toggle', () => {
            sessionStorage.setItem(storageKey, group.open ? 'open' : 'closed');
        });
    });
}
