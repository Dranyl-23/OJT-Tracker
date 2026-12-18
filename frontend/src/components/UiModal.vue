<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { X } from '@lucide/vue';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    title: { type: String, default: '' },
    size: { type: String, default: 'md' },
});

const emit = defineEmits(['update:modelValue']);

const panel = ref(null);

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

function onKeydown(event) {
    if (event.key === 'Escape' && props.modelValue) {
        event.stopPropagation();
        close();
    }
}

function release() {
    document.removeEventListener('keydown', onKeydown);
    document.body.style.overflow = '';
}

watch(
    () => props.modelValue,
    async (open) => {
        if (open) {
            document.addEventListener('keydown', onKeydown);
            document.body.style.overflow = 'hidden';
            await nextTick();
            const target = panel.value?.querySelector(
                '[data-autofocus], input:not([type="hidden"]), select, textarea, button, [href]',
            );
            target?.focus?.();
        } else {
            release();
        }
    },
);

onBeforeUnmount(release);
</script>

<template>
    <Teleport to="body">
        <Transition name="modal">
            <div
                v-if="modelValue"
                class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4"
                role="dialog"
                aria-modal="true"
                :aria-label="title || 'Dialog'"
            >
                <div class="absolute inset-0 bg-slate-950/50 backdrop-blur-[2px]" @click="close"></div>
                <div
                    ref="panel"
                    class="relative flex max-h-[92dvh] w-full flex-col overflow-hidden rounded-t-2xl border border-slate-200 bg-white shadow-2xl sm:rounded-2xl dark:border-slate-800 dark:bg-slate-900"
                    :class="sizeClass"
                >
                    <div class="flex items-center justify-between gap-4 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                        <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ title }}</h2>
                        <button
                            type="button"
                            class="rounded-lg p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                            aria-label="Close dialog"
                            @click="close"
                        >
                            <X class="size-5" />
                        </button>
                    </div>
                    <div class="overflow-y-auto px-5 py-4 sm:px-6">
                        <slot />
                    </div>
                    <div
                        v-if="$slots.footer"
                        class="flex flex-col-reverse gap-2 border-t border-slate-200 px-5 py-4 sm:flex-row sm:justify-end dark:border-slate-800"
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
    transition: opacity 0.18s ease;
}
.modal-enter-from,
.modal-leave-to {
    opacity: 0;
}
</style>
