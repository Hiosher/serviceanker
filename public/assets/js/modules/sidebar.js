/**
 * Verwaltet den Ein-/Ausklapp-Status der Sidebar-TOPs.
 * Standardmäßig sind alle Abschnitte eingeklappt.
 * Geöffnete Bereiche werden während der Sitzung in sessionStorage persistiert.
 */
export function initSidebar() {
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
