<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { BookmarkPlus, NotebookPen, Square, X } from '@lucide/vue';
import Spinner from '@/components/Spinner.vue';
import UiModal from '@/components/UiModal.vue';
import { useAuthStore } from '@/stores/auth';
import {
    loadActivityTemplates,
    removeActivityTemplate,
    saveActivityTemplate,
} from '@/utils/activityTemplates';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    sessionSummary: { type: String, default: '' },
    loading: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'confirm']);

const auth = useAuthStore();

const form = reactive({
    activity_title: '',
    activity_description: '',
    remarks: '',
});
const showRemarks = ref(false);
const validationError = ref('');
const templates = ref([]);
const templateSavedNotice = ref(false);

const open = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

watch(
    () => props.modelValue,
    (isOpen) => {
        if (isOpen) {
            form.activity_title = '';
            form.activity_description = '';
            form.remarks = '';
            showRemarks.value = false;
            validationError.value = '';
            templateSavedNotice.value = false;
            templates.value = loadActivityTemplates(auth.user?.id);
        }
    },
);

function applyTemplate(template) {
    form.activity_title = template.title;
    if (template.description) {
        form.activity_description = template.description;
    }
    validationError.value = '';
}

function saveCurrentAsTemplate() {
    if (!form.activity_title.trim()) return;
    templates.value = saveActivityTemplate(auth.user?.id, {
        title: form.activity_title,
        description: form.activity_description,
    });
    templateSavedNotice.value = true;
    window.setTimeout(() => {
        templateSavedNotice.value = false;
    }, 2200);
}

function deleteTemplate(id) {
    templates.value = removeActivityTemplate(auth.user?.id, id);
}

function submit() {
    if (props.loading) return;
    const title = form.activity_title.trim();
    const description = form.activity_description.trim();
    const remarks = form.remarks.trim();

    if (description && !title) {
        validationError.value = 'Add a short activity title when entering notes, or clear the notes box.';
        return;
    }

    validationError.value = '';
    const payload = {};
    if (title) payload.activity_title = title;
    if (description) payload.activity_description = description;
    if (remarks) payload.remarks = remarks;

    emit('confirm', payload);
}
</script>

<template>
    <UiModal v-model="open" title="Time out now?" size="md">
        <form id="time-out-quick-form" class="space-y-4" novalidate @submit.prevent="submit">
            <p class="text-sm leading-relaxed text-sub">
                {{ sessionSummary }}
            </p>

            <div class="rounded-[18px] border border-line bg-surface/40 p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <NotebookPen class="size-4 text-accent" :stroke-width="1.75" aria-hidden="true" />
                        <p class="text-sm font-medium text-fg">Log today's activity <span class="font-normal text-sub">(optional)</span></p>
                    </div>
                    <button
                        v-if="form.activity_title.trim()"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-full border border-line bg-card px-2.5 py-1 text-[11px] font-medium text-sub transition hover:border-line-strong hover:text-fg"
                        @click="saveCurrentAsTemplate"
                    >
                        <BookmarkPlus class="size-3 text-accent" aria-hidden="true" />
                        {{ templateSavedNotice ? 'Saved template' : 'Save quick chip' }}
                    </button>
                </div>

                <p class="mt-1 text-xs leading-relaxed text-sub">
                    Links straight to this shift for your Weekly Narrative Journal PDF. Never alters duty hours.
                </p>

                <div v-if="templates.length > 0" class="mt-3 flex flex-wrap gap-1.5">
                    <div
                        v-for="item in templates"
                        :key="item.id"
                        class="inline-flex max-w-full items-center rounded-full border border-line bg-card pl-2.5 pr-1 py-0.5 text-xs text-sub transition hover:border-line-strong hover:text-fg"
                    >
                        <button
                            type="button"
                            class="max-w-[230px] truncate py-0.5 text-left font-medium"
                            @click="applyTemplate(item)"
                        >
                            {{ item.title }}
                        </button>
                        <button
                            type="button"
                            class="ml-1 inline-flex size-4 shrink-0 items-center justify-center rounded-full text-mute transition hover:bg-surface hover:text-danger"
                            :aria-label="`Remove quick chip ${item.title}`"
                            @click="deleteTemplate(item.id)"
                        >
                            <X class="size-2.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <div class="mt-3 space-y-3">
                    <div>
                        <label for="timeout-activity-title" class="label">What did you work on today?</label>
                        <input
                            id="timeout-activity-title"
                            v-model="form.activity_title"
                            type="text"
                            maxlength="160"
                            class="input"
                            :class="{ 'input-error': validationError }"
                            placeholder="e.g. Built API tests and updated inventory module"
                            @input="validationError = ''"
                        />
                        <p v-if="validationError" class="field-error">{{ validationError }}</p>
                    </div>

                    <div>
                        <label for="timeout-activity-notes" class="label">Notes / accomplishments <span class="font-normal text-sub">(optional)</span></label>
                        <textarea
                            id="timeout-activity-notes"
                            v-model="form.activity_description"
                            rows="2"
                            maxlength="2000"
                            class="input"
                            placeholder="Short details to include in your weekly narrative journal…"
                        ></textarea>
                    </div>
                </div>
            </div>

            <div>
                <button
                    v-if="!showRemarks"
                    type="button"
                    class="text-xs font-medium text-sub underline decoration-line underline-offset-4 transition hover:text-fg hover:decoration-fg"
                    @click="showRemarks = true"
                >
                    + Add shift remark (optional)
                </button>
                <div v-else>
                    <label for="timeout-remarks" class="label">Shift remark <span class="font-normal text-sub">(optional)</span></label>
                    <input
                        id="timeout-remarks"
                        v-model="form.remarks"
                        type="text"
                        maxlength="500"
                        class="input"
                        placeholder="e.g. WFH setup, client site visit, or approved overtime note"
                    />
                </div>
            </div>
        </form>

        <template #footer>
            <button type="button" class="btn btn-secondary" :disabled="loading" @click="open = false">Cancel</button>
            <button type="submit" form="time-out-quick-form" class="btn btn-danger" :disabled="loading">
                <Spinner v-if="loading" />
                <Square v-else class="size-3.5" aria-hidden="true" />
                {{ form.activity_title.trim() ? 'Time out & log activity' : 'Time out' }}
            </button>
        </template>
    </UiModal>
</template>
