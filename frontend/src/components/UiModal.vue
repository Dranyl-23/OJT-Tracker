<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { X } from '@lucide/vue';
import { useModalStack } from '@/composables/useModalStack';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    title: { type: String, default: '' },
    size: { type: String, default: 'md' },
});

const emit = defineEmits(['update:modelValue']);

const panel = ref(null);
const { id, zIndex, push, remove } = useModalStack();
const titleId = `ui-modal-title-${id}`;

let previouslyFocused = null;

const sizeClass = computed(
    () =>
        ({
            sm: 'sm:max-w-md',
            md: 'sm:max-w-lg',
            lg: 'sm:max-w-2xl',
            xl: 'sm:max-w-3xl',
            '2xl': 'sm:max-w-4xl',
        })[props.size] || 'sm:max-w-lg',
);

function close() {
    emit('update:modelValue', false);
}

function openModal() {
    previouslyFocused = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    push({
        panelRef: panel,
        close,
    });
    nextTick(() => {
        const preferred = panel.value?.querySelector('[data-autofocus]');
        const target = preferred || panel.value;
        target?.focus?.();
    });
}

function release() {
    const wasTop = remove();
    if (wasTop && previouslyFocused && previouslyFocused.isConnected && previouslyFocused !== document.body) {
        const target = previouslyFocused;
        nextTick(() => target.focus?.());
    }
    previouslyFocused = null;
}

watch(
    () => props.modelValue,
    (open) => {
        if (open) openModal();
        else release();
    },
);

onBeforeUnmount(() => {
    if (props.modelValue) release();
});
</script>

<template>
    <Teleport to="body">
        <Transition name="modal">
            <div
                v-if="modelValue"
                class="fixed inset-0 flex items-end justify-center sm:items-center sm:p-4"
                :style="{ zIndex }"
                role="dialog"
                aria-modal="true"
                :aria-labelledby="title ? titleId : undefined"
                :aria-label="title ? undefined : 'Dialog'"
            >
                <div class="absolute inset-0 bg-black/45 backdrop-blur-[3px] dark:bg-black/70" @click="close"></div>
                <div
                    ref="panel"
                    tabindex="-1"
                    class="relative flex max-h-[92dvh] w-full flex-col overflow-hidden rounded-t-[28px] border border-line bg-card shadow-[var(--float-shadow)] focus:outline-none sm:rounded-[28px]"
                    :class="sizeClass"
                >
                    <div class="flex items-center justify-between gap-4 border-b border-line px-5 py-5 sm:px-7">
                        <h2 :id="titleId" class="text-lg font-medium tracking-[-0.025em] text-fg">{{ title }}</h2>
                        <button
                            type="button"
                            class="flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-sub transition hover:bg-surface hover:text-fg"
                            aria-label="Close dialog"
                            @click="close"
                        >
                            <X class="size-[18px]" aria-hidden="true" />
                        </button>
                    </div>
                    <div class="overflow-y-auto px-5 py-5 sm:px-7 sm:py-6">
                        <slot />
                    </div>
                    <div
                        v-if="$slots.footer"
                        class="flex flex-col-reverse gap-2 border-t border-line bg-surface/30 px-5 py-4 sm:flex-row sm:justify-end sm:px-7"
                    >
                        <slot name="footer" />
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.modal-enter-active,
.modal-leave-active {
    transition: opacity 0.2s ease;
}
.modal-enter-active > div:last-child,
.modal-leave-active > div:last-child {
    transition: transform 0.24s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.modal-enter-from,
.modal-leave-to {
    opacity: 0;
}
.modal-enter-from > div:last-child,
.modal-leave-to > div:last-child {
    transform: translateY(14px) scale(0.985);
}
</style>
