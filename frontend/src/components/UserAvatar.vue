<script setup>
import { computed, ref, watch } from 'vue';
import { resolveApiAssetUrl } from '@/services/endpoints';

const props = defineProps({
    src: { type: String, default: null },
    name: { type: String, default: '' },
    alt: { type: String, default: '' },
});

const loadFailed = ref(false);

const resolvedSrc = computed(() => resolveApiAssetUrl(props.src));

watch(resolvedSrc, () => {
    loadFailed.value = false;
});

const initials = computed(() => {
    const cleaned = (props.name || '').trim();
    if (!cleaned) return '?';
    return cleaned
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join('');
});

const imageAlt = computed(() => props.alt || (props.name ? `${props.name} profile photo` : 'Profile photo'));
</script>

<template>
    <span
        class="relative inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full bg-btn font-medium tracking-wide text-btn-fg select-none"
    >
        <img
            v-if="resolvedSrc && !loadFailed"
            :src="resolvedSrc"
            :alt="imageAlt"
            class="size-full object-cover ring-1 ring-inset ring-black/10 dark:ring-white/15"
            @error="loadFailed = true"
        />
        <span v-else aria-hidden="true">{{ initials }}</span>
    </span>
</template>
