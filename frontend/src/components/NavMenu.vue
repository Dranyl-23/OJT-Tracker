<script setup>
import { RouterLink, useRoute } from 'vue-router';

defineProps({
    groups: { type: Array, required: true },
});

const route = useRoute();
</script>

<template>
    <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-4" aria-label="Main navigation">
        <div v-for="group in groups" :key="group.label">
            <p class="px-3 pb-1.5 text-[11px] font-semibold tracking-wider text-slate-400 uppercase dark:text-slate-500">
                {{ group.label }}
            </p>
            <ul class="space-y-0.5">
                <li v-for="item in group.items" :key="item.name">
                    <RouterLink
                        :to="{ name: item.name }"
                        class="nav-link"
                        :class="{ 'nav-link-active': route.name === item.name }"
                        :aria-current="route.name === item.name ? 'page' : undefined"
                    >
                        <component :is="item.icon" class="size-[18px] shrink-0" aria-hidden="true" />
                        {{ item.label }}
                    </RouterLink>
                </li>
            </ul>
        </div>
    </nav>
</template>
