<script setup>
import { CircleAlert, CircleCheck, Info, X } from '@lucide/vue';
import { useUiStore } from '@/stores/ui';

const ui = useUiStore();

const icons = { success: CircleCheck, error: CircleAlert, info: Info };
const tones = {
    success: 'bg-success-soft text-success',
    error: 'bg-danger-soft text-danger',
    info: 'bg-info-soft text-info',
};
</script>

<template>
    <div
        class="pointer-events-none fixed inset-x-0 bottom-4 z-[80] flex flex-col items-center gap-2 px-4 sm:inset-x-auto sm:right-6 sm:bottom-6 sm:items-end"
        role="status"
        aria-live="polite"
    >
        <TransitionGroup name="toast">
            <div
                v-for="toast in ui.toasts"
                :key="toast.id"
                class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-[18px] border border-line bg-card px-4 py-3.5 text-fg shadow-[var(--float-shadow)]"
            >
                <span
                    class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full"
                    :class="tones[toast.type] || tones.info"
                >
                    <component :is="icons[toast.type] || Info" class="size-3.5" :stroke-width="2" aria-hidden="true" />
                </span>
                <p class="flex-1 text-sm leading-snug font-medium">{{ toast.message }}</p>
                <button
                    type="button"
                    class="-mr-1 flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-full text-sub transition hover:bg-surface hover:text-fg"
                    aria-label="Dismiss notification"
                    @click="ui.dismiss(toast.id)"
                >
                    <X class="size-3.5" aria-hidden="true" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>

<style scoped>
.toast-enter-active,
.toast-leave-active {
    transition: all 0.22s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.toast-enter-from,
.toast-leave-to {
    opacity: 0;
    transform: translateY(10px) scale(0.98);
}
</style>
