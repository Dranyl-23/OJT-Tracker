<script setup>
import { LoaderCircle } from '@lucide/vue';

defineProps({
    label: { type: String, default: 'Loading…' },
});
</script>

<template>
    <div class="flex flex-col items-center justify-center gap-3 py-12 text-slate-500 dark:text-slate-400" role="status">
        <LoaderCircle class="size-7 animate-spin text-indigo-500" aria-hidden="true" />
        <p class="text-sm font-medium">{{ label }}</p>
    </div>
</template>
