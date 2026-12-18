<script setup>
import UiModal from '@/components/UiModal.vue';
import Spinner from '@/components/Spinner.vue';

defineProps({
    modelValue: { type: Boolean, default: false },
    title: { type: String, default: 'Are you sure?' },
    message: { type: String, default: '' },
    confirmLabel: { type: String, default: 'Confirm' },
    cancelLabel: { type: String, default: 'Cancel' },
    tone: { type: String, default: 'primary' },
    loading: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'confirm']);
</script>

<template>
    <UiModal
        :model-value="modelValue"
        :title="title"
        size="sm"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-300">
            <slot>{{ message }}</slot>
        </p>
        <template #footer>
            <button
                type="button"
                class="btn btn-secondary"
                :disabled="loading"
                @click="emit('update:modelValue', false)"
            >
                {{ cancelLabel }}
            </button>
            <button
                type="button"
                class="btn"
                :class="tone === 'danger' ? 'btn-danger' : 'btn-primary'"
                :disabled="loading"
                data-autofocus
                @click="emit('confirm')"
            >
                <Spinner v-if="loading" class="size-4" />
                {{ confirmLabel }}
            </button>
        </template>
    </UiModal>
</template>
