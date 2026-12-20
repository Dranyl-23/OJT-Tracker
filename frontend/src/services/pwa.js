import { computed, reactive, ref } from 'vue';

const onlineRef = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);
const deferredPrompt = ref(null);
const installingRef = ref(false);
const installedStandalone = ref(false);
let listenersInstalled = false;
let swRegistered = false;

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
    });

    window.addEventListener('offline', () => {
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
    isStandalone: installedStandalone,
    canInstall: computed(() => Boolean(deferredPrompt.value) && !installedStandalone.value),
    installing: installingRef,
    promptInstall: null,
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
