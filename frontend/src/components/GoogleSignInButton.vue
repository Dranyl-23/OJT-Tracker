<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Copy, ExternalLink } from '@lucide/vue';
import GoogleMark from '@/components/GoogleMark.vue';
import Spinner from '@/components/Spinner.vue';
import { getCachedRuntimeConfig, getRuntimeConfig } from '@/services/config';
import { googleAuthUrl } from '@/services/endpoints';
import { useUiStore } from '@/stores/ui';
import { detectInAppBrowser } from '@/utils/browser';

const props = defineProps({
    label: { type: String, default: 'Continue with Google' },
    redirect: { type: String, default: null },
    dividerLabel: { type: String, default: 'or continue with email' },
});

const ui = useUiStore();
const initialConfig = getCachedRuntimeConfig();
const googleEnabled = ref(Boolean(initialConfig?.oauth?.google));
const navigating = ref(false);
const copied = ref(false);
const inApp = ref(typeof window !== 'undefined' ? detectInAppBrowser() : { isInApp: false, name: '' });
const href = computed(() => googleAuthUrl({ redirect: props.redirect }));

function onGoogleClick(event) {
    if (navigating.value) {
        event.preventDefault();
        return;
    }
    navigating.value = true;
}

function onPageShow() {
    navigating.value = false;
}

async function copyPageLink() {
    if (typeof window === 'undefined') return;
    try {
        await navigator.clipboard.writeText(window.location.href);
        copied.value = true;
        ui.success('Link copied — open Chrome or Safari and paste it into the address bar.');
        window.setTimeout(() => {
            copied.value = false;
        }, 3000);
    } catch {
        ui.info('Tap ••• and choose Open in external browser (Chrome or Safari).');
    }
}

onMounted(async () => {
    inApp.value = detectInAppBrowser();
    window.addEventListener('pageshow', onPageShow);
    const config = await getRuntimeConfig();
    googleEnabled.value = Boolean(config?.oauth?.google);
});

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('pageshow', onPageShow);
    }
});
</script>

<template>
    <div v-if="googleEnabled" class="vp-auth-google mt-5">
        <div
            v-if="inApp.isInApp"
            class="mb-3 rounded-[16px] border border-warning/35 bg-warning-soft/75 px-3.5 py-3 text-xs leading-relaxed text-fg"
            role="status"
        >
            <div class="flex items-start gap-2.5">
                <ExternalLink class="mt-0.5 size-4 shrink-0 text-warning" :stroke-width="1.75" aria-hidden="true" />
                <div class="min-w-0 flex-1 space-y-2">
                    <p>
                        Opened inside <strong class="font-medium">{{ inApp.name }}</strong>. Google Sign-In often loses
                        session cookies in in-app browsers — tap <strong class="font-medium">••• → Open in browser</strong>
                        (Chrome or Safari), or continue with email below.
                    </p>
                    <button type="button" class="btn btn-secondary btn-sm" @click="copyPageLink">
                        <Copy class="size-3.5" aria-hidden="true" />
                        {{ copied ? 'Link copied' : 'Copy page link' }}
                    </button>
                </div>
            </div>
        </div>

        <a
            :href="href"
            class="btn btn-secondary btn-lg w-full gap-2.5"
            :class="{ 'pointer-events-none opacity-75': navigating }"
            :aria-disabled="navigating || undefined"
            @click="onGoogleClick"
        >
            <Spinner v-if="navigating" />
            <GoogleMark v-else class="size-[18px]" />
            <span>{{ navigating ? 'Redirecting to Google…' : label }}</span>
        </a>

        <div class="vp-auth-google-divider relative my-4 flex items-center">
            <span class="flex-1 border-t border-line"></span>
            <span class="px-3 text-[11px] font-medium tracking-[0.08em] text-mute uppercase">{{ dividerLabel }}</span>
            <span class="flex-1 border-t border-line"></span>
        </div>
    </div>
</template>
