<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
});
</script>

<template>
    <div class="mb-8 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="max-w-3xl">
            <h1 class="display-title">{{ title }}</h1>
            <p v-if="subtitle" class="mt-3 max-w-2xl text-sm leading-relaxed text-sub sm:text-[15px]">
                {{ subtitle }}
            </p>
        </div>
        <div v-if="$slots.default" class="flex shrink-0 flex-wrap items-center gap-2">
            <slot />
        </div>
    </div>
</template>
