import { configApi } from './endpoints';

const DEFAULT_CONFIG = {
    turnstile: { enabled: false, site_key: null },
    oauth: { google: false },
    client_error_reporting: true,
};

let cachedPromise = null;
let cachedValue = null;

export function getCachedRuntimeConfig() {
    return cachedValue;
}

export async function getRuntimeConfig(force = false) {
    if (!force && cachedPromise) {
        return cachedPromise;
    }

    cachedPromise = configApi
        .get()
        .then((response) => {
            cachedValue = response.data?.data || DEFAULT_CONFIG;
            return cachedValue;
        })
        .catch(() => {
            cachedValue = DEFAULT_CONFIG;
            return cachedValue;
        });

    return cachedPromise;
}
