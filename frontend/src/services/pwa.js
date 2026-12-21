import { computed, reactive, ref } from 'vue';

const onlineRef = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);
const checkingConnectionRef = ref(false);
const deferredPrompt = ref(null);
const installingRef = ref(false);
const installedStandalone = ref(false);
let listenersInstalled = false;
let swRegistered = false;

function healthProbeUrl() {
    const apiBase = (import.meta.env.VITE_API_BASE_URL || '/api').replace(/\/+$/, '');
    return `${apiBase}/health`;
}

async function checkConnection() {
    if (checkingConnectionRef.value) return onlineRef.value;

    if (typeof navigator !== 'undefined' && navigator.onLine === false) {
        onlineRef.value = false;
        return false;
    }

    checkingConnectionRef.value = true;
    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    const timeoutId = controller ? window.setTimeout(() => controller.abort(), 5000) : null;

    try {
        await fetch(healthProbeUrl(), {
            method: 'GET',
            cache: 'no-store',
            credentials: 'same-origin',
            signal: controller?.signal,
        });
        onlineRef.value = true;
        return true;
    } catch {
        onlineRef.value = false;
        return false;
    } finally {
        if (timeoutId !== null) {
            window.clearTimeout(timeoutId);
        }
        checkingConnectionRef.value = false;
    }
}

function refreshStandalone() {
    if (typeof window === 'undefined') return;
    installedStandalone.value =
        Boolean(window.matchMedia?.('(display-mode: standalone)').matches) || window.navigator?.standalone === true;
}

function ensureListeners() {
    if (listenersInstalled || typeof window === 'undefined') return;
    listenersInstalled = true;
    refreshStandalone();

    window.addEventListener('online', () => {
        onlineRef.value = true;
        checkConnection();
    });

    window.addEventListener('offline', () => {
        onlineRef.value = false;
    });

    window.addEventListener('ojt:network-online', () => {
        onlineRef.value = true;
    });

    window.addEventListener('ojt:network-offline', () => {
        onlineRef.value = false;
    });

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt.value = event;
    });

    window.addEventListener('appinstalled', () => {
        deferredPrompt.value = null;
        installedStandalone.value = true;
    });
}

export function registerServiceWorker() {
    ensureListeners();

    if (swRegistered || !import.meta.env.PROD || typeof navigator === 'undefined' || !('serviceWorker' in navigator)) {
        return;
    }
    swRegistered = true;

    const register = () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {
            // Non-fatal if browser restricts workers (e.g. strict private browsing).
        });
    };

    if (document.readyState === 'complete') {
        register();
    } else {
        window.addEventListener('load', register, { once: true });
    }
}

const pwaState = reactive({
    isOnline: onlineRef,
    checkingConnection: checkingConnectionRef,
    isStandalone: installedStandalone,
    canInstall: computed(() => Boolean(deferredPrompt.value) && !installedStandalone.value),
    installing: installingRef,
    promptInstall: null,
    checkConnection,
});

async function promptInstall() {
    const promptEvent = deferredPrompt.value;
    if (!promptEvent || installingRef.value) return false;

    installingRef.value = true;
    try {
        await promptEvent.prompt();
        const choice = await promptEvent.userChoice;
        deferredPrompt.value = null;
        return choice?.outcome === 'accepted';
    } catch {
        return false;
    } finally {
        installingRef.value = false;
    }
}

pwaState.promptInstall = promptInstall;

export function usePwa() {
    ensureListeners();

    return pwaState;
}
