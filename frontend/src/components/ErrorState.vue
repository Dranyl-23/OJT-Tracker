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
    <div class="flex flex-col items-center justify-center px-6 py-12 text-center" role="alert">
        <div class="mb-3 flex size-11 items-center justify-center rounded-full bg-rose-50 text-rose-500 dark:bg-rose-500/10 dark:text-rose-400">
            <AlertCircle class="size-6" aria-hidden="true" />
        </div>
        <h3 class="text-sm font-semibold text-slate-800 dark:text-slate-200">{{ title }}</h3>
        <p class="mt-1 max-w-md text-sm text-slate-500 dark:text-slate-400">{{ message }}</p>
        <button v-if="showRetry" type="button" class="btn btn-secondary btn-sm mt-5" @click="$emit('retry')">
            <RotateCcw class="size-3.5" aria-hidden="true" />
            Try again
        </button>
    </div>
</template>
