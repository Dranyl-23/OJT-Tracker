<script setup>
import { CircleAlert, CircleCheck, Info, X } from '@lucide/vue';
import { useUiStore } from '@/stores/ui';

const ui = useUiStore();

const icons = { success: CircleCheck, error: CircleAlert, info: Info };
const tones = {
    success: 'border-emerald-200 bg-white text-slate-800 dark:border-emerald-500/30 dark:bg-slate-900 dark:text-slate-100 [&_svg]:text-emerald-500',
    error: 'border-rose-200 bg-white text-slate-800 dark:border-rose-500/30 dark:bg-slate-900 dark:text-slate-100 [&_svg]:text-rose-500',
    info: 'border-sky-200 bg-white text-slate-800 dark:border-sky-500/30 dark:bg-slate-900 dark:text-slate-100 [&_svg]:text-sky-500',
};
</script>

<template>
    <div
        class="pointer-events-none fixed inset-x-0 bottom-4 z-[80] flex flex-col items-center gap-2 px-4 sm:inset-x-auto sm:right-5 sm:bottom-5 sm:items-end"
        role="status"
        aria-live="polite"
    >
        <TransitionGroup name="toast">
            <div
                v-for="toast in ui.toasts"
                :key="toast.id"
                class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl border px-4 py-3 shadow-lg shadow-slate-900/10"
                :class="tones[toast.type] || tones.info"
            >
                <component :is="icons[toast.type] || Info" class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
                <p class="flex-1 text-sm font-medium leading-snug">{{ toast.message }}</p>
                <button
                    type="button"
                    class="rounded-lg p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                    aria-label="Dismiss notification"
                    @click="ui.dismiss(toast.id)"
                >
                    <X class="size-4" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>

<style scoped>
.toast-enter-active,
.toast-leave-active {
    transition: all 0.2s ease;
}
.toast-enter-from,
.toast-leave-to {
    opacity: 0;
    transform: translateY(8px);
}
</style>
