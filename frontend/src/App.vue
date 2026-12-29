<script setup>
import { onMounted, ref } from 'vue';
import { RouterView, useRouter } from 'vue-router';
import NotificationDialog from '@/components/NotificationDialog.vue';
import ToastHost from '@/components/ToastHost.vue';
import { getRuntimeConfig } from '@/services/config';
import { useUiStore } from '@/stores/ui';
import { prepareShellEnter, runShellEnter, runShellLeave } from '@/utils/pageTransitions';

const ui = useUiStore();
const router = useRouter();

const transitionCtx = ref({ from: null, to: null, toHash: '' });

router.beforeResolve((to, from) => {
    transitionCtx.value = {
        from: from.name ? String(from.name) : null,
        to: to.name ? String(to.name) : null,
        toHash: to.hash || '',
    };
});

function shellKey(route) {
    return route.meta?.shell || String(route.name || route.path);
}

function onShellLeave(el, done) {
    runShellLeave(el, transitionCtx.value, done);
}

function onShellBeforeEnter(el) {
    prepareShellEnter(el, transitionCtx.value);
}

function onShellEnter(el, done) {
    runShellEnter(el, transitionCtx.value, done);
}

onMounted(() => {
    ui.initTheme();
    ui.initSidebar();
    // Pre-warm runtime config (Google OAuth / Turnstile) so Login & Register render at final height on frame 0
    getRuntimeConfig();
});
</script>

<template>
    <RouterView v-slot="{ Component, route }">
        <Transition
            :css="false"
            mode="out-in"
            @leave="onShellLeave"
            @before-enter="onShellBeforeEnter"
            @enter="onShellEnter"
        >
            <component :is="Component" :key="shellKey(route)" />
        </Transition>
    </RouterView>
    <ToastHost />
    <NotificationDialog />
</template>
