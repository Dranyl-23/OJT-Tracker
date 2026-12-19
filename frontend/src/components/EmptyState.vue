<script setup>
defineProps({
    title: { type: String, default: 'Nothing here yet' },
    description: { type: String, default: '' },
});
</script>

<template>
    <div class="flex flex-col items-center justify-center px-6 py-14 text-center">
        <div
            v-if="$slots.icon"
            class="mb-4 flex size-14 items-center justify-center rounded-full border border-line bg-surface/50 text-sub [&_svg]:size-6"
        >
            <slot name="icon" />
        </div>
        <h3 class="text-base font-medium tracking-[-0.015em] text-fg">{{ title }}</h3>
        <p v-if="description" class="mt-2 max-w-sm text-sm leading-relaxed text-sub">{{ description }}</p>
        <div v-if="$slots.action" class="mt-6">
            <slot name="action" />
        </div>
    </div>
</template>
