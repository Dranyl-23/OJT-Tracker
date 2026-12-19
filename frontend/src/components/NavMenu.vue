<script setup>
import { RouterLink, useRoute } from 'vue-router';

defineProps({
    groups: { type: Array, required: true },
    collapsed: { type: Boolean, default: false },
});

const emit = defineEmits(['tooltip-show', 'tooltip-hide']);

const route = useRoute();
</script>

<template>
    <nav
        class="ui-scroll flex-1 overflow-y-auto"
        :class="collapsed ? 'space-y-1.5 px-3 py-3' : 'space-y-6 px-4 py-6'"
        aria-label="Main navigation"
    >
        <div v-for="(group, groupIndex) in groups" :key="group.label">
            <p
                v-if="!collapsed"
                class="px-3.5 pb-2 text-[10.5px] font-medium tracking-[0.14em] text-mute uppercase"
            >
                {{ group.label }}
            </p>
            <div
                v-else-if="groupIndex > 0"
                class="mx-auto my-2.5 h-px w-6 bg-line"
                aria-hidden="true"
            ></div>
            <ul class="space-y-1">
                <li v-for="item in group.items" :key="item.name">
                    <RouterLink
                        :to="{ name: item.name }"
                        class="nav-link"
                        :class="[
                            route.name === item.name ? 'nav-link-active' : '',
                            collapsed ? 'mx-auto size-10 justify-center !px-0 !py-0' : '',
                        ]"
                        :aria-label="collapsed ? item.label : undefined"
                        :aria-current="route.name === item.name ? 'page' : undefined"
                        @pointerenter="collapsed && emit('tooltip-show', item.label, $event)"
                        @pointerleave="emit('tooltip-hide')"
                        @focus="collapsed && emit('tooltip-show', item.label, $event)"
                        @blur="emit('tooltip-hide')"
                    >
                        <component :is="item.icon" class="size-[18px] shrink-0" :stroke-width="1.75" aria-hidden="true" />
                        <span :class="collapsed ? 'sr-only' : 'truncate'">{{ item.label }}</span>
                    </RouterLink>
                </li>
            </ul>
        </div>
    </nav>
</template>
