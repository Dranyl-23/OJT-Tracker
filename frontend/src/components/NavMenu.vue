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
        class="ui-scroll vp-sidebar-nav flex flex-1 flex-col overflow-y-auto"
        :class="collapsed ? 'gap-1.5 px-3 py-3' : 'gap-5 px-3.5 py-5'"
        aria-label="Main navigation"
    >
        <div v-for="(group, groupIndex) in groups" :key="group.label">
            <p
                v-if="!collapsed"
                class="vp-sidebar-group-title px-3 pb-1.5 text-[10.5px] font-medium tracking-[0.14em] text-mute uppercase"
            >
                {{ group.label }}
            </p>
            <div
                v-else-if="groupIndex > 0"
                class="mx-auto my-2.5 h-px w-6 bg-line"
                aria-hidden="true"
            ></div>
            <ul class="vp-sidebar-list flex flex-col gap-1">
                <li v-for="item in group.items" :key="item.name">
                    <RouterLink
                        :to="{ name: item.name }"
                        class="nav-link relative"
                        :class="[
                            route.name === item.name ? 'nav-link-active' : '',
                            collapsed ? 'mx-auto size-10 justify-center !px-0 !py-0' : '',
                        ]"
                        :aria-label="collapsed ? (item.badge ? `${item.label} (${item.badge} pending)` : item.label) : undefined"
                        :aria-current="route.name === item.name ? 'page' : undefined"
                        @pointerenter="collapsed && emit('tooltip-show', item.badge ? `${item.label} (${item.badge})` : item.label, $event)"
                        @pointerleave="emit('tooltip-hide')"
                        @focus="collapsed && emit('tooltip-show', item.badge ? `${item.label} (${item.badge})` : item.label, $event)"
                        @blur="emit('tooltip-hide')"
                    >
                        <component :is="item.icon" class="size-[18px] shrink-0" :stroke-width="1.75" aria-hidden="true" />
                        <span :class="collapsed ? 'sr-only' : 'flex-1 truncate'">{{ item.label }}</span>
                        <span
                            v-if="item.badge > 0 && !collapsed"
                            class="ml-auto inline-flex min-w-5 items-center justify-center rounded-full bg-warning-soft px-1.5 py-0.5 text-[11px] leading-none font-semibold text-warning tabular-nums"
                        >
                            {{ item.badge > 99 ? '99+' : item.badge }}
                        </span>
                        <span
                            v-else-if="item.badge > 0 && collapsed"
                            class="absolute top-1.5 right-1.5 size-2 rounded-full bg-warning ring-2 ring-bg"
                            aria-hidden="true"
                        ></span>
                    </RouterLink>
                </li>
            </ul>
        </div>
    </nav>
</template>
