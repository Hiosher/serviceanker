/**
 * ServiceAnker – Rückwärtskompatible Fassade für die automatische Scroll-Wiederherstellung (F-111 / F-130).
 *
 * Delegiert sämtliche Aufrufe (z. B. aus `forms.js` und `modal.js`) an die zentrale Engine
 * in `./scroll_restoration.js`, damit ein gemeinsamer Modulzustand genutzt wird und bestehende
 * statische Import-Pfade ohne Browser-Cache-Konflikte weiterfunktionieren.
 */
export {
    normalizeScrollUrlKey,
    ensureElementVisibleInScrollContainer,
    preserveScroll,
    resetPreservedScroll,
    reapplyPreservedScroll,
    restorePreservedScroll,
    saveDocExplorerScroll,
    restoreDocExplorerScroll,
    restoreDocExplorerSidebarEarly,
    saveSidebarScrollPosition,
    restoreSidebarScrollPosition,
    restoreSidebarStateEarly,
    initScrollPreservation,
} from './scroll_restoration.js';
