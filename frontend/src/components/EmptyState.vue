<script setup>
defineProps({
    title: { type: String, default: 'Nothing here yet' },
    description: { type: String, default: '' },
});
</script>

<template>
    <div class="flex flex-col items-center justify-center px-6 py-12 text-center">
        <div v-if="$slots.icon" class="mb-3 text-slate-400 dark:text-slate-500">
            <slot name="icon" />
        </div>
        <h3 class="text-sm font-semibold text-slate-800 dark:text-slate-200">{{ title }}</h3>
        <p v-if="description" class="mt-1 max-w-sm text-sm text-slate-500 dark:text-slate-400">{{ description }}</p>
        <div v-if="$slots.action" class="mt-5">
            <slot name="action" />
        </div>
    </div>
</template>
