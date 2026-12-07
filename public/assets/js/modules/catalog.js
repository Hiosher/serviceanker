/**
 * Modul zur interaktiven Durchsuchung und Filterung des Servicekatalogs.
 * Ermöglicht Echtzeit-Filterung nach Text (Titel, Beschreibung, Kategorie, Keywords)
 * sowie Filterung nach Kategorien mit automatischer Aktualisierung des Zählers.
 */
import { t } from './i18n.js';
export function initCatalog() {
    const container = document.getElementById('catalog-grid');
    if (!container) {
        return;
    }

    const searchInput = document.getElementById('catalog-search-input');
    const searchClear = document.getElementById('catalog-search-clear');
    const countBadge = document.getElementById('catalog-count-badge');
    const emptyState = document.getElementById('catalog-empty-state');
    const resetBtn = document.getElementById('catalog-reset-filters');
    const categoryBtns = document.querySelectorAll('.catalog-category-btn');
    const cards = Array.from(container.querySelectorAll('[data-catalog-item]'));

    let currentCategory = 'all';
    let currentQuery = '';

    // Initiale Werte auslesen
    if (searchInput) {
        currentQuery = searchInput.value.trim().toLowerCase();
    }
    const activeCategoryBtn = document.querySelector('.catalog-category-btn.active');
    if (activeCategoryBtn && activeCategoryBtn.dataset.category) {
        currentCategory = activeCategoryBtn.dataset.category;
    }

    function applyFilters() {
        let visibleCount = 0;

        cards.forEach((card) => {
            const name = card.dataset.name || '';
            const desc = card.dataset.description || '';
            const cat = card.dataset.category || '';
            const catLower = card.dataset.categoryLower || '';
            const keywords = card.dataset.keywords || '';

            const matchesCategory = currentCategory === 'all' || cat === currentCategory;
            const matchesQuery = currentQuery === ''
                || name.includes(currentQuery)
                || desc.includes(currentQuery)
                || catLower.includes(currentQuery)
                || keywords.includes(currentQuery);

            if (matchesCategory && matchesQuery) {
                card.style.display = '';
                visibleCount++;
            } else {
                card.style.display = 'none';
            }
        });

        if (countBadge) {
            countBadge.textContent = visibleCount === 1
                ? t('catalog.count_one', {}, '1 Leistung')
                : t('catalog.count_other', { count: visibleCount }, `${visibleCount} Leistungen`);
        }

        if (emptyState) {
            emptyState.style.display = visibleCount === 0 ? 'block' : 'none';
        }

        if (searchClear && searchInput) {
            searchClear.style.display = searchInput.value.trim() !== '' ? 'inline-flex' : 'none';
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            currentQuery = searchInput.value.trim().toLowerCase();
            applyFilters();
        });

        searchInput.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                searchInput.value = '';
                currentQuery = '';
                applyFilters();
            }
        });
    }

    if (searchClear && searchInput) {
        searchClear.addEventListener('click', () => {
            searchInput.value = '';
            currentQuery = '';
            searchInput.focus();
            applyFilters();
        });
    }

    categoryBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const cat = btn.dataset.category || 'all';
            currentCategory = cat;

            categoryBtns.forEach((b) => {
                const isActive = (b.dataset.category || 'all') === currentCategory;
                b.classList.toggle('btn-primary', isActive);
                b.classList.toggle('btn-outline', !isActive);
                b.classList.toggle('active', isActive);
            });

            applyFilters();
        });
    });

    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            if (searchInput) {
                searchInput.value = '';
                currentQuery = '';
            }
            currentCategory = 'all';
            categoryBtns.forEach((b) => {
                const isActive = (b.dataset.category || 'all') === 'all';
                b.classList.toggle('btn-primary', isActive);
                b.classList.toggle('btn-outline', !isActive);
                b.classList.toggle('active', isActive);
            });
            applyFilters();
        });
    }

    // Klick auf die gesamte Karte leitet zur Auswahl weiter
    cards.forEach((card) => {
        card.addEventListener('click', (e) => {
            if (e.target.closest('a, button')) {
                return;
            }
            const link = card.querySelector('a.btn');
            if (link && link.href) {
                window.location.href = link.href;
            }
        });
    });

    // Initialen Filter anwenden
    applyFilters();
}
