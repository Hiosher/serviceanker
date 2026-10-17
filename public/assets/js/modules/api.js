/**
 * Zentraler Fetch-API-Wrapper für ServiceAnker (inkl. CSRF-Header & JSON-Envelope-Handling).
 */
export async function apiRequest(url, options = {}) {
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    const headers = {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {}),
        ...(options.headers || {}),
    };

    if (options.body && typeof options.body === 'object' && !(options.body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(options.body);
    }

    const response = await fetch(url, {
        ...options,
        headers,
    });

    const payload = await response.json();
    if (!response.ok || payload.success === false) {
        const message = payload?.error?.message || `HTTP ${response.status}`;
        throw new Error(message);
    }

    return payload.data;
}
