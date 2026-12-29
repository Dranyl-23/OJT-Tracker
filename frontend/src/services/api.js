import axios from 'axios';

// In local dev the API is on another port/origin (see .env.development);
// production builds default to /api on the same origin.
const apiBaseUrl = (import.meta.env.VITE_API_BASE_URL || '/api').replace(/\/+$/, '');

const api = axios.create({
    baseURL: apiBaseUrl,
    // Session-cookie auth across origins requires cookies + the XSRF header.
    withCredentials: true,
    withXSRFToken: true,
    timeout: 30000,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
});

const TERM_STORAGE_KEY = 'ojt-selected-term-id';

let selectedTermId = (() => {
    try {
        const raw = localStorage.getItem(TERM_STORAGE_KEY);
        return raw && /^\d+$/.test(raw) ? Number(raw) : null;
    } catch {
        return null;
    }
})();

export function getSelectedTermId() {
    return selectedTermId;
}

export function setSelectedTermId(id) {
    const parsed = id !== null && id !== undefined && /^\d+$/.test(String(id)) ? Number(id) : null;
    selectedTermId = parsed && parsed > 0 ? parsed : null;
    try {
        if (selectedTermId) {
            localStorage.setItem(TERM_STORAGE_KEY, String(selectedTermId));
        } else {
            localStorage.removeItem(TERM_STORAGE_KEY);
        }
    } catch {
        // Storage may be unavailable; in-memory term selection still applies.
    }
}

let csrfCookieRequest = null;

function hasXsrfCookie() {
    return typeof document !== 'undefined' && document.cookie.split('; ').some((cookie) => cookie.startsWith('XSRF-TOKEN='));
}

/**
 * Make sure the readable XSRF-TOKEN cookie exists before a mutating request.
 * Axios echoes it back as the X-XSRF-TOKEN header, which Laravel verifies.
 */
export async function ensureCsrfCookie() {
    if (hasXsrfCookie()) return;

    csrfCookieRequest ??= api.get('/csrf-cookie').finally(() => {
        csrfCookieRequest = null;
    });

    await csrfCookieRequest;
}

let isPageUnloading = false;

if (typeof window !== 'undefined') {
    window.addEventListener('beforeunload', () => {
        isPageUnloading = true;
    });
    window.addEventListener('pageshow', () => {
        isPageUnloading = false;
    });
}

api.interceptors.request.use((config) => {
    if (selectedTermId && !config.headers['X-OJT-Term']) {
        config.headers['X-OJT-Term'] = String(selectedTermId);
    }
    return config;
});

api.interceptors.response.use(
    (response) => {
        if (typeof window !== 'undefined') {
            window.dispatchEvent(new CustomEvent('ojt:network-online'));
        }
        return response;
    },
    (error) => {
        if (typeof window !== 'undefined') {
            if (error?.response) {
                window.dispatchEvent(new CustomEvent('ojt:network-online'));
            } else if (!axios.isCancel(error) && error?.code !== 'ERR_CANCELED' && !isPageUnloading) {
                window.dispatchEvent(new CustomEvent('ojt:network-offline'));
            }
        }

        if (error?.response?.status === 401) {
            window.dispatchEvent(new CustomEvent('ojt:unauthenticated'));
        } else if (
            error?.response?.status === 403 &&
            error?.response?.data?.code === 'account_suspended'
        ) {
            window.dispatchEvent(
                new CustomEvent('ojt:suspended', {
                    detail: {
                        message:
                            error?.response?.data?.message ||
                            'This account has been suspended. Please contact the administrator.',
                    },
                }),
            );
        } else if (
            error?.response?.status === 403 &&
            error?.response?.data?.code === 'email_not_verified'
        ) {
            window.dispatchEvent(new CustomEvent('ojt:unverified'));
        }
        return Promise.reject(error);
    },
);

/** Human-friendly message for any API or network failure. */
export function errorMessage(error, fallback = 'Something went wrong. Please try again.') {
    if (error?.response) {
        const data = error.response.data || {};
        if (data.errors) {
            const first = Object.values(data.errors)[0];
            if (Array.isArray(first) && first.length > 0) return first[0];
        }
        if (data.message) return data.message;
        if (error.response.status === 419) return 'Your session expired. Please refresh the page and try again.';
        if (error.response.status === 429) return 'Too many attempts. Please wait a moment and try again.';
        if (error.response.status >= 500) return 'The server ran into a problem. Please try again.';
        return fallback;
    }
    if (error?.code === 'ECONNABORTED') {
        return 'The request timed out. Check your connection and try again.';
    }
    return 'Network error: could not reach the server. Check your connection and try again.';
}

/** Map of field => first error message from a 422 response. */
export function fieldErrors(error) {
    const result = {};
    const errors = error?.response?.data?.errors;
    if (errors && typeof errors === 'object') {
        for (const [key, messages] of Object.entries(errors)) {
            result[key] = Array.isArray(messages) ? messages[0] : String(messages);
        }
    }
    return result;
}

export default api;
