<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { getCachedRuntimeConfig, getRuntimeConfig } from '@/services/config';
import { useUiStore } from '@/stores/ui';

const props = defineProps({
    modelValue: { type: String, default: '' },
    action: { type: String, required: true },
    error: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'ready']);

const ui = useUiStore();
const initialConfig = getCachedRuntimeConfig();
const container = ref(null);
const enabled = ref(Boolean(initialConfig?.turnstile?.enabled && initialConfig?.turnstile?.site_key));
const siteKey = ref(initialConfig?.turnstile?.site_key || '');
const loadError = ref('');
let widgetId = null;

function ensureTurnstileScript() {
    if (typeof window === 'undefined') return Promise.resolve();
    if (window.turnstile) return Promise.resolve();

    return new Promise((resolve, reject) => {
        const existing = document.querySelector('script[data-turnstile-api="true"]');
        if (existing) {
            existing.addEventListener('load', () => resolve(), { once: true });
            existing.addEventListener('error', () => reject(new Error('Failed to load Turnstile script.')), { once: true });
            return;
        }

        const script = document.createElement('script');
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        script.async = true;
        script.defer = true;
        script.dataset.turnstileApi = 'true';
        script.onload = () => resolve();
        script.onerror = () => reject(new Error('Failed to load Turnstile script.'));
        document.head.appendChild(script);
    });
}

function removeWidget() {
    if (widgetId !== null && window.turnstile) {
        try {
            window.turnstile.remove(widgetId);
        } catch {
            // Widget already disposed.
        }
    }
    widgetId = null;
}

async function renderWidget() {
    if (!enabled.value || !siteKey.value || !container.value) return;

    try {
        await ensureTurnstileScript();
        if (!window.turnstile || !container.value) return;

        removeWidget();
        emit('update:modelValue', '');

        widgetId = window.turnstile.render(container.value, {
            sitekey: siteKey.value,
            action: props.action,
            theme: ui.theme === 'dark' ? 'dark' : 'light',
            callback: (token) => {
                loadError.value = '';
                emit('update:modelValue', token || '');
            },
            'expired-callback': () => {
                emit('update:modelValue', '');
            },
            'error-callback': () => {
                emit('update:modelValue', '');
                loadError.value = 'Human verification could not initialize. Please refresh and try again.';
            },
        });
        emit('ready', true);
    } catch {
        loadError.value = 'Could not load Cloudflare Turnstile verification.';
    }
}

function reset() {
    emit('update:modelValue', '');
    if (widgetId !== null && window.turnstile) {
        try {
            window.turnstile.reset(widgetId);
        } catch {
            renderWidget();
        }
    }
}

defineExpose({ reset, enabled });

watch(
    () => ui.theme,
    () => {
        if (enabled.value) {
            renderWidget();
        }
    },
);

onMounted(async () => {
    const config = await getRuntimeConfig();
    if (config?.turnstile?.enabled && config?.turnstile?.site_key) {
        enabled.value = true;
        siteKey.value = config.turnstile.site_key;
        await nextTick();
        await renderWidget();
    } else {
        enabled.value = false;
        emit('ready', false);
    }
});

onBeforeUnmount(removeWidget);
</script>

<template>
    <div v-if="enabled" class="space-y-1.5">
        <div ref="container" class="min-h-[65px] overflow-x-auto"></div>
        <p v-if="error || loadError" class="field-error" role="alert">{{ error || loadError }}</p>
    </div>
</template>
