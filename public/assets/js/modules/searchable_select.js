import { t } from './i18n.js';

/**
 * Searchable Select Component (Vanilla JS, zero dependencies)
 *
 * Ermöglicht schnelles Suchen und Filtern von Auswahllisten (Single & Multi-Select).
 * Verhält sich wie ein natives Formularelement (Progressive Enhancement) und synchronisiert
 * Änderungen nahtlos mit dem darunterliegenden <select>.
 */

const SELECT_AUTO_THRESHOLD = 7; // Automatische Aktivierung ab 7 Optionen

let globalObserverAttached = false;

/**
 * Richtet einen globalen MutationObserver ein, damit dynamisch nachgeladene Selects
 * (z. B. via AJAX/Fetch, Modale oder dynamische Custom Fields) automatisch transformiert werden.
 */
function setupGlobalObserver(threshold = SELECT_AUTO_THRESHOLD) {
    if (globalObserverAttached || typeof MutationObserver === 'undefined') {
        return;
    }
    const target = document.body || document.documentElement;
    if (!target) return;

    globalObserverAttached = true;

    const observer = new MutationObserver((mutations) => {
        let needsScan = false;
        for (const m of mutations) {
            if (m.type === 'childList') {
                if (m.addedNodes.length > 0) {
                    for (const node of m.addedNodes) {
                        if (node.nodeType === Node.ELEMENT_NODE) {
                            if (node.tagName === 'SELECT' && !node.dataset.searchableInitialized) {
                                needsScan = true;
                                break;
                            } else if (node.querySelector && node.querySelector('select:not([data-searchable-initialized])')) {
                                needsScan = true;
                                break;
                            }
                        }
                    }
                }
                const selectTarget = m.target.tagName === 'SELECT' ? m.target : m.target.closest?.('select');
                if (selectTarget && !selectTarget.dataset.searchableInitialized) {
                    needsScan = true;
                }
            }
            if (needsScan) break;
        }

        if (needsScan) {
            initSearchableSelect(document, { threshold });
        }
    });

    observer.observe(target, {
        childList: true,
        subtree: true,
    });
}

/**
 * Initialisiert alle passenden <select>-Elemente im gegebenen Scope.
 *
 * @param {HTMLElement|Document} root
 * @param {Object} options
 * @returns {Array<SearchableSelect>}
 */
export function initSearchableSelect(root = document, options = {}) {
    const threshold = options.threshold ?? SELECT_AUTO_THRESHOLD;
    const instances = [];

    // Finde alle <select> die noch nicht initialisiert wurden
    const selects = root.querySelectorAll('select:not([data-searchable-initialized])');

    selects.forEach((select) => {
        // Ignorieren falls explizit deaktiviert
        if (select.dataset.noSearch === 'true' || select.classList.contains('no-search')) {
            return;
        }

        const isExplicit = select.dataset.searchable === 'true' || select.classList.contains('searchable');
        const hasEnoughOptions = select.options.length >= threshold;
        const isMultiple = select.multiple;

        if (isExplicit || hasEnoughOptions || isMultiple) {
            instances.push(new SearchableSelect(select, options));
        }
    });

    if (root === document || root === document.body) {
        setupGlobalObserver(threshold);
    }

    return instances;
}

export class SearchableSelect {
    /**
     * @param {HTMLSelectElement} select
     * @param {Object} options
     */
    constructor(select, options = {}) {
        this.select = select;
        this.options = options;
        this.isMultiple = select.multiple;
        this.isOpen = false;
        this.highlightedIndex = -1;
        this.visibleItems = [];

        this.init();
    }

    init() {
        if (this.select.dataset.searchableInitialized) {
            return;
        }
        this.select.dataset.searchableInitialized = 'true';

        // 1. Wrapper bauen
        this.wrapper = document.createElement('div');
        this.wrapper.className = 'searchable-select';
        if (this.select.classList.contains('form-control-sm') || this.select.classList.contains('input-sm')) {
            this.wrapper.classList.add('searchable-select-sm');
        }
        if (this.select.disabled) {
            this.wrapper.classList.add('is-disabled');
        }

        // Inline-Maße des Quell-Selects übernehmen (z. B. min-width in Flex-Containern)
        if (this.select.style.minWidth) {
            this.wrapper.style.minWidth = this.select.style.minWidth;
        }
        if (this.select.style.maxWidth) {
            this.wrapper.style.maxWidth = this.select.style.maxWidth;
        }
        if (this.select.style.width && this.select.style.width !== '100%') {
            this.wrapper.style.width = this.select.style.width;
        }
        if (this.select.style.flex) {
            this.wrapper.style.flex = this.select.style.flex;
        }

        // 2. Control Button (Trigger)
        this.control = document.createElement('button');
        this.control.type = 'button';
        this.control.className = 'searchable-select-control';
        this.control.setAttribute('aria-haspopup', 'listbox');
        this.control.setAttribute('aria-expanded', 'false');
        if (this.select.id) {
            this.control.id = `${this.select.id}-searchable-control`;
            this.control.setAttribute('aria-labelledby', `${this.select.id}-label ${this.control.id}`);
            const label = document.querySelector(`label[for="${this.select.id}"]`);
            if (label) {
                this._onLabelClick = (e) => {
                    e.preventDefault();
                    this.control.focus();
                };
                label.addEventListener('click', this._onLabelClick);
                this._labelRef = label;
            }
        }
        if (this.select.disabled) {
            this.control.disabled = true;
        }

        this.displayEl = document.createElement('span');
        this.displayEl.className = 'searchable-select-display';
        this.control.appendChild(this.displayEl);

        const actionsEl = document.createElement('span');
        actionsEl.className = 'searchable-select-actions';

        this.clearBtn = document.createElement('span');
        this.clearBtn.className = 'searchable-select-clear';
        this.clearBtn.setAttribute('role', 'button');
        this.clearBtn.setAttribute('tabindex', '-1');
        const clearLabel = t('searchable_select.clear_aria', {}, 'Auswahl aufheben');
        this.clearBtn.setAttribute('aria-label', clearLabel);
        this.clearBtn.setAttribute('title', clearLabel);
        this.clearBtn.innerHTML = '&times;';
        this.clearBtn.style.display = 'none';
        actionsEl.appendChild(this.clearBtn);

        const caretEl = document.createElement('span');
        caretEl.className = 'searchable-select-caret';
        caretEl.innerHTML = `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>`;
        actionsEl.appendChild(caretEl);

        this.control.appendChild(actionsEl);
        this.wrapper.appendChild(this.control);

        // 3. Dropdown Menu
        this.dropdown = document.createElement('div');
        this.dropdown.className = 'searchable-select-dropdown';
        this.dropdown.setAttribute('role', 'listbox');
        this.dropdown.style.display = 'none';

        // Search Bar im Dropdown
        const searchWrap = document.createElement('div');
        searchWrap.className = 'searchable-select-search';

        const searchIcon = document.createElement('span');
        searchIcon.className = 'searchable-select-search-icon';
        searchIcon.innerHTML = `<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>`;
        searchWrap.appendChild(searchIcon);

        this.searchInput = document.createElement('input');
        this.searchInput.type = 'text';
        this.searchInput.className = 'searchable-select-input';
        this.searchInput.placeholder = this.select.dataset.searchPlaceholder || t('searchable_select.search_ph', {}, 'Suchen...');
        this.searchInput.autocomplete = 'off';
        this.searchInput.spellcheck = false;
        searchWrap.appendChild(this.searchInput);

        this.dropdown.appendChild(searchWrap);

        // Optionsliste
        this.listEl = document.createElement('div');
        this.listEl.className = 'searchable-select-list';
        this.dropdown.appendChild(this.listEl);

        // Empty Notice
        this.emptyEl = document.createElement('div');
        this.emptyEl.className = 'searchable-select-empty';
        this.emptyEl.textContent = t('searchable_select.no_entries', {}, 'Keine passenden Einträge');
        this.emptyEl.style.display = 'none';
        this.dropdown.appendChild(this.emptyEl);

        this.wrapper.appendChild(this.dropdown);

        // 4. In DOM einfügen
        this.select.classList.add('searchable-select-native');
        this.select.parentNode.insertBefore(this.wrapper, this.select.nextSibling);
        // Original-Select in Wrapper mit hineinlegen, damit absolute Positionierung greift
        this.wrapper.appendChild(this.select);

        // 5. Optionen initial aufbauen & syncen
        this.buildOptions();
        this.syncFromSelect();

        // 6. Events registrieren
        this.bindEvents();
        this.hookProgrammaticChanges();
    }

    buildOptions() {
        this.listEl.innerHTML = '';
        this.itemElements = [];

        const children = Array.from(this.select.children);

        children.forEach((child) => {
            if (child.tagName === 'OPTGROUP') {
                const groupHeader = document.createElement('div');
                groupHeader.className = 'searchable-select-group-header';
                groupHeader.textContent = child.label || '';
                this.listEl.appendChild(groupHeader);

                const groupOptions = Array.from(child.children);
                groupOptions.forEach((opt) => {
                    this.createOptionElement(opt, groupHeader);
                });
            } else if (child.tagName === 'OPTION') {
                this.createOptionElement(child);
            }
        });

        this.filterOptions('');
    }

    createOptionElement(opt, optGroupHeader = null) {
        const item = document.createElement('div');
        item.className = 'searchable-select-item';
        item.setAttribute('role', 'option');
        item.dataset.value = opt.value;
        item.dataset.text = opt.text;
        item.textContent = opt.text;
        item._optionRef = opt;
        item._optGroup = optGroupHeader;

        if (opt.disabled) {
            item.classList.add('is-disabled');
        }

        if (opt.selected) {
            item.classList.add('is-selected');
            item.setAttribute('aria-selected', 'true');
        } else {
            item.setAttribute('aria-selected', 'false');
        }

        item.addEventListener('click', (e) => {
            e.stopPropagation();
            if (opt.disabled) return;
            this.selectOption(opt);
        });

        item.addEventListener('mouseenter', () => {
            this.setHighlightedElement(item);
        });

        this.listEl.appendChild(item);
        this.itemElements.push(item);
    }

    bindEvents() {
        // Toggle Dropdown
        this.control.addEventListener('click', (e) => {
            if (e.target.closest('.searchable-select-tag-remove') || e.target.closest('.searchable-select-clear')) {
                return;
            }
            if (this.select.disabled) return;
            this.toggle();
        });

        // Keydown auf dem Control-Button
        this.control.addEventListener('keydown', (e) => {
            if (this.select.disabled) return;
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                this.open();
            }
        });

        // Clear Button
        this.clearBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            this.clearSelection();
        });

        // Search Input
        this.searchInput.addEventListener('input', () => {
            this.filterOptions(this.searchInput.value);
        });

        this.searchInput.addEventListener('keydown', (e) => {
            this.handleKeydown(e);
        });

        // Native Select Change Listener
        this.select.addEventListener('change', () => {
            this.syncFromSelect();
        });

        // Native Select Invalid Listener (HTML5 validation)
        this.select.addEventListener('invalid', () => {
            this.wrapper.classList.add('is-invalid');
            this.control.focus();
        });

        // Form Reset Listener
        if (this.select.form) {
            this.select.form.addEventListener('reset', () => {
                setTimeout(() => {
                    this.syncFromSelect();
                    this.wrapper.classList.remove('is-invalid');
                }, 10);
            });
        }

        // Click outside
        this._onDocumentClick = (e) => {
            if (this.isOpen && !this.wrapper.contains(e.target)) {
                this.close();
            }
        };
        document.addEventListener('pointerdown', this._onDocumentClick);
    }

    hookProgrammaticChanges() {
        // Beobachte Änderungen an Kind-Elementen (dynamisches Hinzufügen von Optionen via JS)
        const observer = new MutationObserver(() => {
            this.buildOptions();
            this.syncFromSelect();
        });
        observer.observe(this.select, { childList: true, subtree: true, attributes: true });

        // Property Setter für value und selectedIndex abfangen
        const self = this;
        const proto = HTMLSelectElement.prototype;
        const valueDesc = Object.getOwnPropertyDescriptor(proto, 'value');
        const indexDesc = Object.getOwnPropertyDescriptor(proto, 'selectedIndex');

        if (valueDesc && indexDesc) {
            Object.defineProperty(this.select, 'value', {
                get() {
                    return valueDesc.get.call(this);
                },
                set(newVal) {
                    valueDesc.set.call(this, newVal);
                    self.syncFromSelect();
                },
                configurable: true,
            });

            Object.defineProperty(this.select, 'selectedIndex', {
                get() {
                    return indexDesc.get.call(this);
                },
                set(newIdx) {
                    indexDesc.set.call(this, newIdx);
                    self.syncFromSelect();
                },
                configurable: true,
            });
        }
    }

    filterOptions(query) {
        const q = (query || '').toLowerCase().trim();
        this.visibleItems = [];

        const groupMatchCounts = new Map();

        this.itemElements.forEach((item) => {
            const text = (item.dataset.text || '').toLowerCase();
            const matches = q === '' || text.includes(q);

            if (matches) {
                item.style.display = '';
                this.visibleItems.push(item);
                if (item._optGroup) {
                    groupMatchCounts.set(item._optGroup, (groupMatchCounts.get(item._optGroup) || 0) + 1);
                }
            } else {
                item.style.display = 'none';
            }
        });

        // Header von Optgroups ausblenden wenn alle Kinder gematcht oder versteckt sind
        this.dropdown.querySelectorAll('.searchable-select-group-header').forEach((header) => {
            const count = groupMatchCounts.get(header) || 0;
            header.style.display = count > 0 || q === '' ? '' : 'none';
        });

        if (this.visibleItems.length === 0) {
            this.emptyEl.textContent = q
                ? t('searchable_select.no_matches_for', { query: q }, `Keine Treffer für "${q}"`)
                : t('searchable_select.no_options', {}, 'Keine Optionen verfügbar');
            this.emptyEl.style.display = 'block';
            this.highlightedIndex = -1;
        } else {
            this.emptyEl.style.display = 'none';
            // Markiere das erste sichtbare Item
            this.highlightedIndex = 0;
            this.updateHighlight();
        }
    }

    updateHighlight() {
        this.itemElements.forEach((el) => el.classList.remove('is-highlighted'));
        if (this.highlightedIndex >= 0 && this.highlightedIndex < this.visibleItems.length) {
            const target = this.visibleItems[this.highlightedIndex];
            target.classList.add('is-highlighted');
            target.scrollIntoView({ block: 'nearest' });
        }
    }

    setHighlightedElement(el) {
        const idx = this.visibleItems.indexOf(el);
        if (idx !== -1) {
            this.highlightedIndex = idx;
            this.updateHighlight();
        }
    }

    handleKeydown(e) {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (this.visibleItems.length > 0) {
                this.highlightedIndex = (this.highlightedIndex + 1) % this.visibleItems.length;
                this.updateHighlight();
            }
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (this.visibleItems.length > 0) {
                this.highlightedIndex = (this.highlightedIndex - 1 + this.visibleItems.length) % this.visibleItems.length;
                this.updateHighlight();
            }
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (this.highlightedIndex >= 0 && this.highlightedIndex < this.visibleItems.length) {
                const item = this.visibleItems[this.highlightedIndex];
                if (item._optionRef && !item._optionRef.disabled) {
                    this.selectOption(item._optionRef);
                }
            }
        } else if (e.key === 'Escape') {
            e.preventDefault();
            this.close();
            this.control.focus();
        } else if (e.key === 'Tab') {
            this.close();
        }
    }

    selectOption(opt) {
        if (this.isMultiple) {
            opt.selected = !opt.selected;
        } else {
            this.select.value = opt.value;
            this.close();
            this.control.focus();
        }

        this.wrapper.classList.remove('is-invalid');
        this.select.dispatchEvent(new Event('input', { bubbles: true }));
        this.select.dispatchEvent(new Event('change', { bubbles: true }));
        this.syncFromSelect();
    }

    clearSelection() {
        if (this.isMultiple) {
            Array.from(this.select.options).forEach((opt) => (opt.selected = false));
        } else {
            // Finde leere Option falls vorhanden, sonst ersten Eintrag
            const emptyOpt = Array.from(this.select.options).find((opt) => opt.value === '');
            this.select.value = emptyOpt ? emptyOpt.value : '';
        }
        this.select.dispatchEvent(new Event('input', { bubbles: true }));
        this.select.dispatchEvent(new Event('change', { bubbles: true }));
        this.syncFromSelect();
    }

    syncFromSelect() {
        // Disabled-State synchronisieren
        if (this.select.disabled) {
            this.wrapper.classList.add('is-disabled');
            this.control.disabled = true;
        } else {
            this.wrapper.classList.remove('is-disabled');
            this.control.disabled = false;
        }

        if (this.isMultiple) {
            this.syncMultiple();
        } else {
            this.syncSingle();
        }
    }

    syncSingle() {
        const selectedOpt = this.select.options[this.select.selectedIndex];
        const placeholder = this.select.dataset.placeholder || t('searchable_select.placeholder_one', {}, '– Bitte wählen –');

        this.itemElements.forEach((item) => {
            const isSel = selectedOpt && item._optionRef === selectedOpt;
            item.classList.toggle('is-selected', isSel);
            item.setAttribute('aria-selected', isSel ? 'true' : 'false');
        });

        if (selectedOpt && selectedOpt.value !== '') {
            this.displayEl.textContent = selectedOpt.text;
            this.displayEl.classList.remove('is-placeholder');

            // Clear Button anzeigen wenn nicht Pflichtfeld oder leere Option existiert
            const hasEmptyOpt = Array.from(this.select.options).some((o) => o.value === '');
            if ((!this.select.required || hasEmptyOpt) && !this.select.disabled) {
                this.clearBtn.style.display = 'inline-flex';
            } else {
                this.clearBtn.style.display = 'none';
            }
        } else {
            this.displayEl.textContent = selectedOpt ? selectedOpt.text : placeholder;
            const text = selectedOpt ? selectedOpt.text.trim() : '';
            const isPlaceholderText = !selectedOpt || !text || selectedOpt.disabled || text.startsWith('–') || text.toLowerCase().includes('wählen') || text.toLowerCase().includes('select');
            if (isPlaceholderText) {
                this.displayEl.classList.add('is-placeholder');
            } else {
                this.displayEl.classList.remove('is-placeholder');
            }
            this.clearBtn.style.display = 'none';
        }
    }

    syncMultiple() {
        const selected = Array.from(this.select.selectedOptions);
        this.displayEl.innerHTML = '';

        this.itemElements.forEach((item) => {
            const isSel = selected.includes(item._optionRef);
            item.classList.toggle('is-selected', isSel);
            item.setAttribute('aria-selected', isSel ? 'true' : 'false');
        });

        if (selected.length === 0) {
            const placeholder = this.select.dataset.placeholder || t('searchable_select.placeholder_many', {}, '– Bitte auswählen –');
            this.displayEl.textContent = placeholder;
            this.displayEl.classList.add('is-placeholder');
            this.displayEl.classList.remove('has-tags');
            this.clearBtn.style.display = 'none';
        } else {
            this.displayEl.classList.remove('is-placeholder');
            this.displayEl.classList.add('has-tags');
            const tagsWrap = document.createElement('span');
            tagsWrap.className = 'searchable-select-tags';

            selected.forEach((opt) => {
                const tag = document.createElement('span');
                tag.className = 'searchable-select-tag';
                if (opt.text) {
                    tag.title = opt.text;
                }

                const label = document.createElement('span');
                label.className = 'searchable-select-tag-label';
                label.textContent = opt.dataset.badge || opt.dataset.label || opt.text;
                tag.appendChild(label);

                if (!this.select.disabled) {
                    const removeBtn = document.createElement('span');
                    removeBtn.className = 'searchable-select-tag-remove';
                    removeBtn.setAttribute('role', 'button');
                    removeBtn.setAttribute('aria-label', t('searchable_select.remove_tag_aria', { label: opt.text }, `${opt.text} entfernen`));
                    removeBtn.innerHTML = '&times;';
                    removeBtn.addEventListener('click', (e) => {
                        e.stopPropagation();
                        opt.selected = false;
                        this.select.dispatchEvent(new Event('input', { bubbles: true }));
                        this.select.dispatchEvent(new Event('change', { bubbles: true }));
                        this.syncFromSelect();
                    });
                    tag.appendChild(removeBtn);
                }

                tagsWrap.appendChild(tag);
            });

            this.displayEl.appendChild(tagsWrap);
            if (!this.select.disabled) {
                this.clearBtn.style.display = 'inline-flex';
            }
        }
    }

    open() {
        if (this.isOpen || this.select.disabled) return;
        this.isOpen = true;
        this.wrapper.classList.add('is-open');
        this.control.setAttribute('aria-expanded', 'true');
        this.dropdown.style.display = 'block';

        // Filter zurücksetzen & alle Optionen zeigen
        this.searchInput.value = '';
        this.filterOptions('');

        // Ausrichtung berechnen (Dropup wenn unten zu wenig Platz)
        const rect = this.wrapper.getBoundingClientRect();
        const dropdownHeight = 280;
        const spaceBelow = window.innerHeight - rect.bottom;
        const spaceAbove = rect.top;

        if (spaceBelow < dropdownHeight && spaceAbove > spaceBelow) {
            this.wrapper.classList.add('is-dropup');
        } else {
            this.wrapper.classList.remove('is-dropup');
        }

        // Horizontal: Menü rechtsbündig ausrichten falls es rechts über den Viewport ragen würde
        const expectedWidth = Math.max(this.wrapper.offsetWidth, 240);
        if (rect.left + expectedWidth > window.innerWidth - 16 && rect.right >= expectedWidth) {
            this.dropdown.style.left = 'auto';
            this.dropdown.style.right = '0';
        } else {
            this.dropdown.style.left = '0';
            this.dropdown.style.right = 'auto';
        }

        // Ausgewähltes Element in den sichtbaren Bereich scrollen
        const selectedItem = this.visibleItems.find((el) => el.classList.contains('is-selected'));
        if (selectedItem) {
            this.setHighlightedElement(selectedItem);
        } else if (this.visibleItems.length > 0) {
            this.highlightedIndex = 0;
            this.updateHighlight();
        }

        // Fokus auf Suchfeld setzen
        requestAnimationFrame(() => {
            this.searchInput.focus();
            this.searchInput.select();
        });
    }

    close() {
        if (!this.isOpen) return;
        this.isOpen = false;
        this.wrapper.classList.remove('is-open', 'is-dropup');
        this.control.setAttribute('aria-expanded', 'false');
        this.dropdown.style.display = 'none';
        this.dropdown.style.left = '';
        this.dropdown.style.right = '';
    }

    toggle() {
        if (this.isOpen) {
            this.close();
        } else {
            this.open();
        }
    }

    destroy() {
        document.removeEventListener('pointerdown', this._onDocumentClick);
        if (this._labelRef && this._onLabelClick) {
            this._labelRef.removeEventListener('click', this._onLabelClick);
        }
        this.select.classList.remove('searchable-select-native');
        delete this.select.dataset.searchableInitialized;
        if (this.wrapper.parentNode) {
            this.wrapper.parentNode.insertBefore(this.select, this.wrapper);
            this.wrapper.remove();
        }
    }
}
