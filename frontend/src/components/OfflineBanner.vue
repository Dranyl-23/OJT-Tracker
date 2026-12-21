<script setup>
import { computed } from 'vue';
import { RefreshCw, WifiOff } from '@lucide/vue';
import Spinner from '@/components/Spinner.vue';
import { usePwa } from '@/services/pwa';

const props = defineProps({
    variant: {
        type: String,
        default: 'public',
        validator: (value) => ['app', 'auth', 'public'].includes(value),
    },
});

const emit = defineEmits(['reconnected']);
const pwa = usePwa();

const copy = computed(() => {
    if (props.variant === 'app') {
        return 'You are offline — app pages remain available, while Time In, Break, and Time Out require a live server connection for authoritative timestamps.';
    }
    if (props.variant === 'auth') {
        return 'You are offline — reconnect to the internet to sign in, register, or restore your session.';
    }
    return 'You are offline — connect to the internet to sign in or track duty hours with server-stamped precision.';
});

async function retry() {
    const ok = await pwa.checkConnection();
    if (ok) {
        emit('reconnected');
    }
}
</script>

<template>
    <div
        v-if="!pwa.isOnline"
        class="flex flex-wrap items-center justify-between gap-3 rounded-[18px] border border-warning/35 bg-warning-soft/75 px-4 py-3 text-sm text-fg"
        role="status"
        aria-live="polite"
    >
        <div class="flex min-w-0 flex-1 items-start gap-2.5 sm:items-center">
            <WifiOff class="mt-0.5 size-4 shrink-0 text-warning sm:mt-0" aria-hidden="true" />
            <span class="leading-snug">{{ copy }}</span>
        </div>
        <button
            type="button"
            class="btn btn-secondary btn-sm shrink-0"
            :disabled="pwa.checkingConnection"
            @click="retry"
        >
            <Spinner v-if="pwa.checkingConnection" />
            <RefreshCw v-else class="size-3.5" aria-hidden="true" />
            Retry
        </button>
    </div>
</template>
