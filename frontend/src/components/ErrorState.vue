<script setup>
import { AlertCircle, RotateCcw } from '@lucide/vue';

defineProps({
    title: { type: String, default: "We couldn't load this" },
    message: { type: String, default: 'Please try again. If the problem continues, sign out and back in.' },
    showRetry: { type: Boolean, default: true },
});

defineEmits(['retry']);
</script>

<template>
    <div class="flex flex-col items-center justify-center px-6 py-14 text-center" role="alert">
        <div class="mb-4 flex size-12 items-center justify-center rounded-full bg-danger-soft text-danger">
            <AlertCircle class="size-5" :stroke-width="1.75" aria-hidden="true" />
        </div>
        <h3 class="text-base font-medium tracking-[-0.015em] text-fg">{{ title }}</h3>
        <p class="mt-2 max-w-md text-sm leading-relaxed text-sub">{{ message }}</p>
        <button v-if="showRetry" type="button" class="btn btn-secondary btn-sm mt-5" @click="$emit('retry')">
            <RotateCcw class="size-3.5" aria-hidden="true" />
            Try again
        </button>
    </div>
</template>
