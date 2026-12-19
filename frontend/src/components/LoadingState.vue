<script setup>
import { LoaderCircle } from '@lucide/vue';

defineProps({
    label: { type: String, default: 'Loading…' },
});
</script>

<template>
    <div class="flex flex-col items-center justify-center gap-3 py-16 text-sub" role="status">
        <LoaderCircle class="size-6 animate-spin text-accent" :stroke-width="1.75" aria-hidden="true" />
        <p class="text-sm">{{ label }}</p>
    </div>
</template>
