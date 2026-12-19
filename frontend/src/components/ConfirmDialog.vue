<script setup>
import { computed } from 'vue';
import { CircleCheck, CircleHelp, Info, TriangleAlert } from '@lucide/vue';
import UiModal from '@/components/UiModal.vue';
import Spinner from '@/components/Spinner.vue';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    title: { type: String, default: 'Are you sure?' },
    message: { type: String, default: '' },
    confirmLabel: { type: String, default: 'Confirm' },
    cancelLabel: { type: String, default: 'Cancel' },
    tone: { type: String, default: 'primary' },
    loading: { type: Boolean, default: false },
    icon: { type: [Object, Function], default: null },
});

const emit = defineEmits(['update:modelValue', 'confirm']);

const TONES = {
    primary: { icon: CircleHelp, badge: 'bg-accent-soft text-accent', button: 'btn-primary' },
    danger: { icon: TriangleAlert, badge: 'bg-danger-soft text-danger', button: 'btn-danger' },
    warning: { icon: TriangleAlert, badge: 'bg-warning-soft text-warning', button: 'btn-primary' },
    success: { icon: CircleCheck, badge: 'bg-success-soft text-success', button: 'btn-primary' },
    info: { icon: Info, badge: 'bg-info-soft text-info', button: 'btn-primary' },
};

const meta = computed(() => TONES[props.tone] || TONES.primary);
const iconComponent = computed(() => props.icon || meta.value.icon);
const focusCancel = computed(() => props.tone === 'danger' || props.tone === 'warning');

function onModelUpdate(value) {
    if (!value && props.loading) return;
    emit('update:modelValue', value);
}
</script>

<template>
    <UiModal
        :model-value="modelValue"
        :title="title"
        size="sm"
        @update:model-value="onModelUpdate"
    >
        <div class="flex items-start gap-3.5">
            <span
                class="flex size-10 shrink-0 items-center justify-center rounded-full"
                :class="meta.badge"
                aria-hidden="true"
            >
                <component :is="iconComponent" class="size-[18px]" :stroke-width="1.75" />
            </span>
            <div class="min-w-0 flex-1 pt-0.5 text-sm leading-relaxed text-sub">
                <slot>{{ message }}</slot>
            </div>
        </div>
        <template #footer>
            <button
                type="button"
                class="btn btn-secondary"
                :disabled="loading"
                :data-autofocus="focusCancel ? '' : undefined"
                @click="emit('update:modelValue', false)"
            >
                {{ cancelLabel }}
            </button>
            <button
                type="button"
                class="btn"
                :class="meta.button"
                :disabled="loading"
                :data-autofocus="focusCancel ? undefined : ''"
                @click="emit('confirm')"
            >
                <Spinner v-if="loading" />
                {{ confirmLabel }}
            </button>
        </template>
    </UiModal>
</template>
