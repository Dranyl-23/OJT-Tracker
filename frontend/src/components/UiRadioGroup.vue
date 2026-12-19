<script setup>
const props = defineProps({
    modelValue: { type: [String, Number, Boolean, null], default: null },
    options: { type: Array, default: () => [] },
    name: { type: String, required: true },
    ariaLabel: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue']);

function isChecked(value) {
    if (props.modelValue === value) return true;
    if (props.modelValue === null || props.modelValue === undefined) return false;
    return String(props.modelValue) === String(value);
}

function select(option) {
    if (props.disabled || option.disabled) return;
    emit('update:modelValue', option.value);
}
</script>

<template>
    <div
        class="grid gap-2.5"
        role="radiogroup"
        :aria-label="ariaLabel || undefined"
        :aria-invalid="invalid || undefined"
    >
        <label
            v-for="option in options"
            :key="String(option.value)"
            class="ui-radio-card"
            :class="{
                'is-checked': isChecked(option.value),
                'is-disabled': disabled || option.disabled,
            }"
        >
            <input
                type="radio"
                class="peer sr-only"
                :name="name"
                :value="option.value"
                :checked="isChecked(option.value)"
                :disabled="disabled || option.disabled"
                @change="select(option)"
            />
            <span
                class="ui-radio-dot peer-focus-visible:ring-4 peer-focus-visible:ring-fg/10"
                aria-hidden="true"
            >
                <span class="ui-radio-dot-inner"></span>
            </span>
            <span class="min-w-0">
                <span class="block text-sm font-medium text-fg">{{ option.label }}</span>
                <span v-if="option.hint || option.description" class="mt-0.5 block text-xs leading-relaxed text-sub">
                    {{ option.hint || option.description }}
                </span>
            </span>
        </label>
    </div>
</template>
