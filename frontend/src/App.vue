<script setup>
import { onMounted } from 'vue';
import { RouterView } from 'vue-router';
import NotificationDialog from '@/components/NotificationDialog.vue';
import ToastHost from '@/components/ToastHost.vue';
import { useUiStore } from '@/stores/ui';

const ui = useUiStore();

onMounted(() => {
    ui.initTheme();
    ui.initSidebar();
});
</script>

<template>
    <RouterView />
    <ToastHost />
    <NotificationDialog />
</template>
