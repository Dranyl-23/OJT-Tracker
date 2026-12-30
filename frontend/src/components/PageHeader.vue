<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
});
</script>

<template>
    <div class="vp-header mb-5 flex flex-col gap-2.5 sm:mb-6 sm:flex-row sm:items-end sm:justify-between">
        <div class="max-w-4xl">
            <h1 class="display-title">{{ title }}</h1>
            <p v-if="subtitle" class="mt-1.5 max-w-3xl text-sm leading-relaxed text-sub">
                {{ subtitle }}
            </p>
        </div>
        <div v-if="$slots.default" class="flex shrink-0 flex-wrap items-center gap-2">
            <slot />
        </div>
    </div>
</template>
