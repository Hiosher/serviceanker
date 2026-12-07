/**
 * ServiceAnker – Frontend-i18n-Modul (F-074).
 *
 * - Lädt den über `<meta name="i18n-url">` referenzierten ES6-Sprachkatalog (`/i18n/{locale}.js?v={hash}`)
 *   einmalig beim App-Start – vollständig CSP-konform (`script-src 'self'`, keine Inline-Skripte).
 * - Stellt `t(key, params, fallback)` und `getLocale()` für alle 32 Frontend-Module bereit.
 */
let activeLocale = document.documentElement.getAttribute('lang') || 'de';
let activeMessages = {};
let initPromise = null;

function lookupKey(obj, path) {
    if (!obj || typeof obj !== 'object') {
        return null;
    }
    if (Object.prototype.hasOwnProperty.call(obj, path) && typeof obj[path] === 'string') {
        return obj[path];
    }
    const parts = path.split('.');
    let current = obj;
    for (const part of parts) {
        if (!current || typeof current !== 'object' || !Object.prototype.hasOwnProperty.call(current, part)) {
            return null;
        }
        current = current[part];
    }
    return typeof current === 'string' ? current : null;
}

function interpolate(template, params) {
    if (!params || typeof params !== 'object') {
        return template;
    }
    return template.replace(/\{([a-zA-Z0-9_]+)\}/g, (match, name) => {
        if (Object.prototype.hasOwnProperty.call(params, name) && params[name] !== null && params[name] !== undefined) {
            return String(params[name]);
        }
        return match;
    });
}

export async function initI18n() {
    if (initPromise) {
        return initPromise;
    }

    const metaUrl = document.querySelector('meta[name="i18n-url"]')?.getAttribute('content') || '';
    const metaLocale = document.querySelector('meta[name="app-locale"]')?.getAttribute('content')
        || document.documentElement.getAttribute('lang')
        || 'de';
    activeLocale = metaLocale;

    if (!metaUrl || !metaUrl.startsWith('/i18n/')) {
        initPromise = Promise.resolve();
        return initPromise;
    }

    initPromise = import(metaUrl)
        .then((mod) => {
            const payload = mod && mod.default ? mod.default : {};
            if (typeof payload.locale === 'string' && payload.locale) {
                activeLocale = payload.locale;
            }
            if (payload.messages && typeof payload.messages === 'object') {
                activeMessages = payload.messages;
            }
        })
        .catch(() => {
            // Graceful fallback auf eingebaute Fallbacks, falls der Katalog offline nicht erreichbar ist
        });

    return initPromise;
}

export function getLocale() {
    return activeLocale;
}

export function t(key, params = {}, fallback = null) {
    const resolved = lookupKey(activeMessages, key);
    const base = resolved !== null ? resolved : (fallback !== null ? fallback : key);
    return interpolate(base, params);
}
