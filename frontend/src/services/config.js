import { configApi } from './endpoints';

const DEFAULT_CONFIG = {
    turnstile: { enabled: false, site_key: null },
    oauth: { google: false },
    client_error_reporting: true,
};

let cachedPromise = null;

export async function getRuntimeConfig(force = false) {
    if (!force && cachedPromise) {
        return cachedPromise;
    }

    cachedPromise = configApi
        .get()
        .then((response) => response.data?.data || DEFAULT_CONFIG)
        .catch(() => DEFAULT_CONFIG);

    return cachedPromise;
}
