/**
 * ServiceAnker – Documentation & Markdown Enhancement Module
 * 
 * Bietet:
 * - Präzise In-Page Sprungmarken-Navigation (TOC / Inhaltsverzeichnis)
 * - 1-Klick Code-Kopierfunktion für Codeblöcke
 * - Sanftes Scrollen und visuelles Hervorheben (Pulse-Effekt) der Zielüberschriften
 * - Reines Zero-JS Vektor-Rendering für Diagramme (kein Mermaid.js erforderlich)
 */
import { t } from './i18n.js';

function scrollToAnchorTarget(targetId) {
    if (!targetId) return false;

    // 1. Nach oben scrollen
    if (targetId === 'top') {
        const scrollArea = document.querySelector('.app-scroll-area');
        const docCard = document.querySelector('#tab-documentation .markdown-body');
        if (docCard && docCard.scrollTop > 0) {
            docCard.scrollTo({ top: 0, behavior: 'smooth' });
        }
        if (scrollArea) {
            scrollArea.scrollTo({ top: 0, behavior: 'smooth' });
        } else {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
        return true;
    }

    // 2. Direkte ID- oder Name-Übereinstimmung
    let target = document.getElementById(targetId)
        || document.querySelector(`[name="${CSS.escape(targetId)}"]`)
        || document.querySelector(`[data-anchor="${CSS.escape(targetId)}"]`);

    // 3. Fallback: Suche nach Abschnittsnummer (z. B. "12-" für "1.2")
    if (!target) {
        const numMatch = targetId.match(/^(\d+)(?:-|$)/);
        if (numMatch) {
            const num = numMatch[1];
            target = document.querySelector(
                `h1[id^="${num}-"], h2[id^="${num}-"], h3[id^="${num}-"], h4[id^="${num}-"], ` +
                `[data-section="${num}"], [id*="${CSS.escape(targetId)}"]`
            );
        }
    }

    // 4. Fallback: Fuzzy-Text-Suche in Überschriften
    if (!target) {
        const cleanId = targetId.replace(/[-_]+/g, ' ').trim().toLowerCase();
        const headings = document.querySelectorAll('.markdown-body h1, .markdown-body h2, .markdown-body h3, .markdown-body h4');
        for (const h of headings) {
            const text = h.textContent.toLowerCase().replace(/[^a-z0-9äöüß\s]/g, '');
            if (text.includes(cleanId) || cleanId.includes(text.slice(0, 15))) {
                target = h;
                break;
            }
        }
    }

    if (target) {
        // Sanftes Scrollen zum Ziel
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });

        // Visuelle Hervorhebung (Puls-Effekt)
        target.classList.remove('anchor-highlight');
        // Force reflow
        void target.offsetWidth;
        target.classList.add('anchor-highlight');
        setTimeout(() => target.classList.remove('anchor-highlight'), 2000);
        return true;
    }

    return false;
}

function initAnchorNavigation() {
    // Interzeptiere Klicks auf Sprungmarken
    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[href*="#"]');
        if (!link) return;

        const href = link.getAttribute('href');
        if (!href || href === '#') return;

        let hash = '';
        if (href.startsWith('#')) {
            hash = href.slice(1);
        } else {
            try {
                const url = new URL(link.href, window.location.href);
                if (url.pathname === window.location.pathname && url.hash) {
                    hash = url.hash.slice(1);
                }
            } catch (_) {}
        }

        if (hash) {
            const targetId = decodeURIComponent(hash);
            if (scrollToAnchorTarget(targetId)) {
                e.preventDefault();
                const newUrl = new URL(window.location.href);
                newUrl.hash = targetId;
                window.history.pushState(null, '', newUrl.toString());
            }
        }
    });

    // Hash beim initialen Laden prüfen
    if (window.location.hash) {
        const initialId = decodeURIComponent(window.location.hash.slice(1));
        setTimeout(() => {
            scrollToAnchorTarget(initialId);
        }, 300);
    }
}

function initCodeCopyButtons() {
    const codeWrappers = document.querySelectorAll('.code-block-wrapper, .markdown-body pre');
    codeWrappers.forEach(wrapper => {
        if (wrapper.querySelector('.btn-copy-code')) {
            return;
        }

        const pre = wrapper.tagName === 'PRE' ? wrapper : wrapper.querySelector('pre');
        if (!pre) {
            return;
        }

        if (wrapper.tagName === 'PRE') {
            wrapper.style.position = 'relative';
        }

        const copyIconSvg = '<svg class="icon" style="width:12px;height:12px;margin-right:0.25rem;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
        const checkIconSvg = '<svg class="icon" style="width:12px;height:12px;margin-right:0.25rem;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn-copy-code';
        btn.title = t('docs.copy_code_title');
        btn.innerHTML = `${copyIconSvg}${t('docs.copy')}`;
        btn.style.cssText = 'position:absolute; top:0.5rem; right:0.5rem; z-index:5; display:inline-flex; align-items:center; font-size:0.75rem; padding:0.2rem 0.55rem; background:rgba(255,255,255,0.15); color:#f8fafc; border:1px solid rgba(255,255,255,0.25); border-radius:4px; cursor:pointer; backdrop-filter:blur(4px); transition:all 0.15s ease;';

        btn.addEventListener('mouseenter', () => {
            btn.style.background = 'rgba(255,255,255,0.3)';
        });
        btn.addEventListener('mouseleave', () => {
            btn.style.background = 'rgba(255,255,255,0.15)';
        });

        btn.addEventListener('click', async () => {
            const codeElem = pre.querySelector('code') || pre;
            const codeText = codeElem.innerText || codeElem.textContent || '';
            try {
                await navigator.clipboard.writeText(codeText.trim());
                btn.innerHTML = `${checkIconSvg}${t('docs.copied')}`;
                btn.style.borderColor = 'var(--success)';
                btn.style.color = 'var(--success-light)';
                setTimeout(() => {
                    btn.innerHTML = `${copyIconSvg}${t('docs.copy')}`;
                    btn.style.borderColor = 'rgba(255,255,255,0.25)';
                    btn.style.color = '#f8fafc';
                }, 2000);
            } catch (err) {
                console.error('[ServiceAnker] Kopieren fehlgeschlagen:', err);
            }
        });

        if (wrapper.tagName === 'PRE') {
            wrapper.appendChild(btn);
        } else {
            wrapper.appendChild(btn);
        }
    });
}

export function initMarkdownDocs() {
    initAnchorNavigation();
    initCodeCopyButtons();

    // Event-Listener für dynamische Tab-Wechsel (z. B. Admin-Einstellungen -> Dokumentation)
    document.querySelectorAll('.tab-btn[data-tab="tab-documentation"]').forEach(btn => {
        btn.addEventListener('click', () => {
            setTimeout(() => {
                initCodeCopyButtons();
            }, 100);
        });
    });
}
