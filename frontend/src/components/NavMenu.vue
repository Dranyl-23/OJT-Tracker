<script setup>
import { RouterLink, useRoute } from 'vue-router';

defineProps({
    groups: { type: Array, required: true },
});

const route = useRoute();
</script>

<template>
    <nav class="flex-1 space-y-6 overflow-y-auto px-4 py-6" aria-label="Main navigation">
        <div v-for="group in groups" :key="group.label">
            <p class="px-3.5 pb-2 text-[10.5px] font-medium tracking-[0.14em] text-mute uppercase">
                {{ group.label }}
            </p>
            <ul class="space-y-1">
                <li v-for="item in group.items" :key="item.name">
                    <RouterLink
                        :to="{ name: item.name }"
                        class="nav-link"
                        :class="{ 'nav-link-active': route.name === item.name }"
                        :aria-current="route.name === item.name ? 'page' : undefined"
                    >
                        <component :is="item.icon" class="size-[18px] shrink-0" :stroke-width="1.75" aria-hidden="true" />
                        <span>{{ item.label }}</span>
                    </RouterLink>
                </li>
            </ul>
        </div>
    </nav>
</template>
