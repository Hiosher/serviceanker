/**
 * Verwaltet das interaktive Profil-Dropdown in der Topbar.
 */
export function initUserMenu() {
    const toggleBtn = document.getElementById('user-menu-toggle');
    const menu = document.getElementById('user-dropdown-menu');

    if (!toggleBtn || !menu) {
        return;
    }

    const closeMenu = () => {
        menu.classList.remove('is-open');
        toggleBtn.setAttribute('aria-expanded', 'false');
    };

    toggleBtn.addEventListener('click', (event) => {
        event.stopPropagation();
        const isOpen = menu.classList.toggle('is-open');
        toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    document.addEventListener('click', (event) => {
        if (!menu.contains(event.target) && !toggleBtn.contains(event.target)) {
            closeMenu();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.classList.contains('is-open')) {
            closeMenu();
            toggleBtn.focus();
        }
    });
}
