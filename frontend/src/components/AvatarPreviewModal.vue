<script setup>
import { computed, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { Upload } from '@lucide/vue';
import UiModal from '@/components/UiModal.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import { resolveApiAssetUrl } from '@/services/endpoints';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    src: { type: String, default: null },
    name: { type: String, default: '' },
    email: { type: String, default: '' },
    canChange: { type: Boolean, default: false },
    manageTo: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'change']);

const imageError = ref(false);
const resolvedSrc = computed(() => resolveApiAssetUrl(props.src));

watch(
    () => [props.modelValue, resolvedSrc.value],
    () => {
        imageError.value = false;
    },
);

const imageAlt = computed(() => (props.name ? `${props.name} full-size profile photo` : 'Full-size profile photo'));

function close() {
    emit('update:modelValue', false);
}

function handleChange() {
    close();
    emit('change');
}
</script>

<template>
    <UiModal
        :model-value="modelValue"
        title="Profile photo preview"
        size="md"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <div class="flex flex-col items-center text-center">
            <div
                class="flex w-full items-center justify-center overflow-hidden rounded-[20px] border border-line bg-surface/40 p-3 sm:p-5"
            >
                <img
                    v-if="resolvedSrc && !imageError"
                    :src="resolvedSrc"
                    :alt="imageAlt"
                    class="max-h-[60vh] min-h-[220px] w-auto max-w-full min-w-[220px] rounded-[16px] object-contain shadow-sm sm:min-h-[280px] sm:min-w-[280px]"
                    @error="imageError = true"
                />
                <UserAvatar
                    v-else
                    :name="name"
                    class="size-40 text-4xl sm:size-48 sm:text-5xl"
                />
            </div>

            <div v-if="name || email" class="mt-4 min-w-0 max-w-full">
                <p v-if="name" class="truncate text-base font-medium text-fg">{{ name }}</p>
                <p v-if="email" class="mt-0.5 truncate text-xs text-sub">{{ email }}</p>
            </div>
        </div>

        <template #footer>
            <button
                v-if="canChange"
                type="button"
                class="btn btn-secondary"
                @click="handleChange"
            >
                <Upload class="size-4" :stroke-width="1.75" aria-hidden="true" />
                Change photo
            </button>
            <RouterLink
                v-else-if="manageTo"
                :to="manageTo"
                class="btn btn-secondary"
                @click="close"
            >
                <Upload class="size-4" :stroke-width="1.75" aria-hidden="true" />
                Manage photo
            </RouterLink>
            <button
                type="button"
                class="btn btn-primary"
                data-autofocus
                @click="close"
            >
                Close
            </button>
        </template>
    </UiModal>
</template>
