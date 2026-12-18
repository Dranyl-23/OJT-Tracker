<script setup>
import { computed } from 'vue';

const props = defineProps({
    value: { type: Number, default: 0 },
    size: { type: Number, default: 140 },
    stroke: { type: Number, default: 12 },
});

const clamped = computed(() => Math.max(0, Math.min(100, Number(props.value) || 0)));
const radius = computed(() => (props.size - props.stroke) / 2);
const circumference = computed(() => 2 * Math.PI * radius.value);
const dashOffset = computed(() => circumference.value * (1 - clamped.value / 100));
</script>

<template>
    <div class="relative inline-flex shrink-0 items-center justify-center" :style="{ width: `${size}px`, height: `${size}px` }">
        <svg :width="size" :height="size" :viewBox="`0 0 ${size} ${size}`" class="-rotate-90" aria-hidden="true">
            <circle
                :cx="size / 2"
                :cy="size / 2"
                :r="radius"
                fill="none"
                :stroke-width="stroke"
                class="stroke-slate-200 dark:stroke-slate-800"
            />
            <circle
                :cx="size / 2"
                :cy="size / 2"
                :r="radius"
                fill="none"
                :stroke-width="stroke"
                stroke-linecap="round"
                :stroke-dasharray="circumference"
                :stroke-dashoffset="dashOffset"
                class="stroke-indigo-500 transition-[stroke-dashoffset] duration-700 ease-out dark:stroke-indigo-400"
            />
        </svg>
        <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
            <slot />
        </div>
    </div>
</template>
