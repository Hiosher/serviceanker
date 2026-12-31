import { t } from './i18n.js';
import {
    restoreSidebarStateEarly,
    saveSidebarScrollPosition,
    restoreSidebarScrollPosition,
} from './scroll_restoration.js';

export {
    restoreSidebarStateEarly,
    saveSidebarScrollPosition,
    restoreSidebarScrollPosition,
};

const COLLAPSED_KEY = 'serviceanker_sidebar_collapsed';

/**
 * Verwaltet den Ein-/Ausklapp-Status der Sidebar, Flyout-Popover und Navigation.
 * - Umschalten Desktop-Sidebar (Icon-Rail via LocalStorage) inkl. getrennter Scroll-Stände
 * - Flyout-Popover für Navigationsgruppen im eingeklappten Zustand
 * - Mobile Off-Canvas Navigation mit Backdrop
 * - Persistenz einzelner Navigationsgruppen & Scroll-Position via SessionStorage (F-130)
 */
export function initSidebar() {
    restoreSidebarStateEarly();

    const layout = document.getElementById('app-layout') || document.querySelector('.layout-app');
    const sidebar = document.getElementById('app-sidebar') || document.querySelector('.app-sidebar');
    const sidebarNav = sidebar ? sidebar.querySelector('.sidebar-nav') : document.querySelector('.sidebar-nav');
    const backdrop = document.getElementById('sidebar-backdrop');
    const toggleBtns = document.querySelectorAll('.sidebar-toggle-btn, #sidebar-toggle-btn, #sidebar-mobile-toggle');

    if (sidebar instanceof HTMLElement) {
        if (sidebar.dataset.sidebarInit === '1') {
            return;
        }
        sidebar.dataset.sidebarInit = '1';
    }

    // Flyout-Element für eingeklappte Sidebar (Icon-Rail)
    let flyout = document.getElementById('sidebar-flyout');
    if (!flyout && layout) {
        flyout = document.createElement('div');
        flyout.id = 'sidebar-flyout';
        flyout.className = 'sidebar-flyout';
        flyout.setAttribute('role', 'menu');
        flyout.setAttribute('aria-hidden', 'true');
        layout.appendChild(flyout);
    }

    let activeFlyoutGroup = null;
    let hideTimeout = null;

    const isCollapsedDesktop = () => Boolean(layout && layout.classList.contains('sidebar-collapsed') && window.innerWidth > 768);

    const clearHideTimeout = () => {
        if (hideTimeout !== null) {
            window.clearTimeout(hideTimeout);
            hideTimeout = null;
        }
    };

    const hideFlyout = () => {
        clearHideTimeout();
        if (flyout) {
            flyout.classList.remove('is-visible');
            flyout.setAttribute('aria-hidden', 'true');
        }
        if (activeFlyoutGroup) {
            activeFlyoutGroup.classList.remove('flyout-open');
            activeFlyoutGroup = null;
        }
    };

    const scheduleHideFlyout = () => {
        clearHideTimeout();
        hideTimeout = window.setTimeout(() => {
            hideFlyout();
        }, 130);
    };

    const showFlyoutForGroup = (group) => {
        if (!flyout || !isCollapsedDesktop()) {
            return;
        }

        clearHideTimeout();

        const summary = group.querySelector('summary.nav-section');
        const titleSpan = group.querySelector('.nav-section-title > span:not(.nav-section-icon)');
        const itemsContainer = group.querySelector('.nav-group-items');

        if (!summary || !itemsContainer) {
            return;
        }

        if (activeFlyoutGroup && activeFlyoutGroup !== group) {
            activeFlyoutGroup.classList.remove('flyout-open');
        }

        activeFlyoutGroup = group;
        group.classList.add('flyout-open');

        const titleText = titleSpan ? titleSpan.textContent.trim() : '';
        flyout.innerHTML = '';

        if (titleText) {
            const headerEl = document.createElement('div');
            headerEl.className = 'sidebar-flyout-header';
            headerEl.textContent = titleText;
            flyout.appendChild(headerEl);
        }

        const listEl = document.createElement('div');
        listEl.className = 'sidebar-flyout-items';

        itemsContainer.querySelectorAll('.nav-link').forEach((link) => {
            const clonedLink = link.cloneNode(true);
            clonedLink.setAttribute('role', 'menuitem');
            listEl.appendChild(clonedLink);
        });

        flyout.appendChild(listEl);
        flyout.classList.add('is-visible');
        flyout.setAttribute('aria-hidden', 'false');

        // Positionierung rechts neben der Icon-Rail, vertikal am Viewport ausgerichtet
        const summaryRect = summary.getBoundingClientRect();
        const sidebarRect = sidebar ? sidebar.getBoundingClientRect() : summaryRect;
        const flyoutRect = flyout.getBoundingClientRect();

        const leftPos = Math.round(sidebarRect.right + 6);
        const maxTop = Math.max(12, window.innerHeight - flyoutRect.height - 12);
        const topPos = Math.max(12, Math.min(Math.round(summaryRect.top), maxTop));

        flyout.style.left = `${leftPos}px`;
        flyout.style.top = `${topPos}px`;
    };

    if (flyout) {
        flyout.addEventListener('mouseenter', () => {
            clearHideTimeout();
        });
        flyout.addEventListener('mouseleave', () => {
            scheduleHideFlyout();
        });
        flyout.addEventListener('click', (event) => {
            const link = event.target instanceof Element ? event.target.closest('a.nav-link') : null;
            if (link) {
                saveSidebarScrollPosition();
            }
        });
    }

    const updateButtonTitles = (isCollapsed) => {
        const label = isCollapsed
            ? t('sidebar.expand', {}, 'Navigation ausklappen')
            : t('sidebar.collapse', {}, 'Navigation einklappen');
        toggleBtns.forEach((btn) => {
            btn.setAttribute('title', label);
            btn.setAttribute('aria-label', label);
        });
    };

    const persistCollapsedState = (isCollapsed) => {
        const val = isCollapsed ? 'true' : 'false';
        try {
            localStorage.setItem(COLLAPSED_KEY, val);
        } catch (e) {}
        const secureAttr = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `${COLLAPSED_KEY}=${val}; path=/; max-age=31536000; SameSite=Lax${secureAttr}`;
    };

    const toggleSidebar = () => {
        if (!layout) {
            return;
        }

        hideFlyout();

        if (window.innerWidth <= 768) {
            const wasMobileOpen = layout.classList.contains('sidebar-mobile-open');
            if (wasMobileOpen) {
                saveSidebarScrollPosition('expanded');
            }
            const isMobileOpen = layout.classList.toggle('sidebar-mobile-open');
            if (isMobileOpen) {
                window.requestAnimationFrame(() => {
                    restoreSidebarScrollPosition({ force: true });
                });
            }
        } else {
            const prevMode = isCollapsedDesktop() ? 'collapsed' : 'expanded';
            saveSidebarScrollPosition(prevMode);

            layout.classList.add('sidebar-ready');
            const isCollapsed = layout.classList.toggle('sidebar-collapsed');
            persistCollapsedState(isCollapsed);
            updateButtonTitles(isCollapsed);

            window.requestAnimationFrame(() => {
                restoreSidebarScrollPosition({ force: true });
            });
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
            saveSidebarScrollPosition('expanded');
            layout.classList.remove('sidebar-mobile-open');
        });
    }

    // Cookie & lokalisierte Button-Titel synchronisieren und Transition erst nach Initial-Render aktivieren
    if (layout && window.innerWidth > 768) {
        const isCollapsed = layout.classList.contains('sidebar-collapsed');
        persistCollapsedState(isCollapsed);
        updateButtonTitles(isCollapsed);
        window.requestAnimationFrame(() => {
            window.requestAnimationFrame(() => {
                layout.classList.add('sidebar-ready');
            });
        });
    }

    // Detail-Gruppen & Flyout-Events
    const groups = document.querySelectorAll('.app-sidebar .nav-group');
    if (!groups.length) {
        return;
    }

    groups.forEach((group) => {
        const navId = group.dataset.navId;
        const summary = group.querySelector('summary.nav-section');

        if (navId) {
            const storageKey = `serviceanker_sidebar_${navId}`;

            group.addEventListener('toggle', () => {
                if (!isCollapsedDesktop()) {
                    try {
                        sessionStorage.setItem(storageKey, group.open ? 'open' : 'closed');
                    } catch {
                        // Ignoriere Speicherfehler
                    }
                    if (sidebarNav instanceof HTMLElement) {
                        window.requestAnimationFrame(() => {
                            saveSidebarScrollPosition('expanded');
                        });
                    }
                }
            });
        }

        if (summary) {
            summary.addEventListener('click', (event) => {
                if (isCollapsedDesktop()) {
                    event.preventDefault();
                    if (activeFlyoutGroup === group && flyout && flyout.classList.contains('is-visible')) {
                        hideFlyout();
                    } else {
                        showFlyoutForGroup(group);
                    }
                }
            });
        }

        group.addEventListener('mouseenter', () => {
            if (isCollapsedDesktop()) {
                showFlyoutForGroup(group);
            }
        });

        group.addEventListener('mouseleave', () => {
            if (isCollapsedDesktop()) {
                scheduleHideFlyout();
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            hideFlyout();
        }
    });

    document.addEventListener('click', (event) => {
        if (!isCollapsedDesktop() || !flyout || !flyout.classList.contains('is-visible')) {
            return;
        }
        if (!flyout.contains(event.target) && (!sidebar || !sidebar.contains(event.target))) {
            hideFlyout();
        }
    });
}
