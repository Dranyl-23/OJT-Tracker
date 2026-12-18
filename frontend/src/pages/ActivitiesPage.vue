<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { ChevronLeft, ChevronRight, Info, NotebookPen, Pencil, Plus, Trash2 } from '@lucide/vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import LoadingState from '@/components/LoadingState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Spinner from '@/components/Spinner.vue';
import UiModal from '@/components/UiModal.vue';
import { activitiesApi, attendanceApi } from '@/services/endpoints';
import { errorMessage, fieldErrors } from '@/services/api';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import { formatDate, minutesToShort, todayInZone } from '@/utils/format';

const ojt = useOjtStore();
const ui = useUiStore();

const tz = computed(() => ojt.timezone);

const activities = ref([]);
const meta = ref(null);
const loading = ref(true);
const error = ref('');

const linkOptions = ref([]);

async function load(page = 1) {
    loading.value = true;
    error.value = '';
    try {
        const response = await activitiesApi.list({ page, per_page: 10 });
        activities.value = response.data.data;
        meta.value = response.data.meta;
    } catch (requestError) {
        error.value = errorMessage(requestError, 'Unable to load your activity logs.');
    } finally {
        loading.value = false;
    }
}

async function loadLinkOptions() {
    try {
        const response = await attendanceApi.list({ status: 'completed', per_page: 50 });
        linkOptions.value = response.data.data;
    } catch {
        linkOptions.value = [];
    }
}

function linkLabel(recordId) {
    const match = linkOptions.value.find((item) => item.id === recordId);
    if (!match) return recordId ? `Session #${recordId}` : '';
    return `${formatDate(match.attendance_date)} · ${minutesToShort(match.rendered_minutes)}`;
}

/* ------------------------------ Create / edit form ----------------------------- */
const formOpen = ref(false);
const editing = ref(null);
const form = reactive({ log_date: '', title: '', description: '', duration_minutes: '', attendance_record_id: '' });
const formErrors = ref({});
const saving = ref(false);

function openCreate() {
    editing.value = null;
    formErrors.value = {};
    form.log_date = todayInZone(tz.value);
    form.title = '';
    form.description = '';
    form.duration_minutes = '';
    form.attendance_record_id = '';
    loadLinkOptions();
    formOpen.value = true;
}

function openEdit(activity) {
    editing.value = activity;
    formErrors.value = {};
    form.log_date = activity.log_date;
    form.title = activity.title;
    form.description = activity.description || '';
    form.duration_minutes = activity.duration_minutes ?? '';
    form.attendance_record_id = activity.attendance_record_id ?? '';
    loadLinkOptions();
    formOpen.value = true;
}

async function save() {
    if (saving.value) return;
    saving.value = true;
    formErrors.value = {};

    const payload = {
        log_date: form.log_date,
        title: form.title,
        description: form.description || null,
        duration_minutes: form.duration_minutes === '' || form.duration_minutes === null ? null : Number(form.duration_minutes),
        attendance_record_id: form.attendance_record_id === '' || form.attendance_record_id === null ? null : Number(form.attendance_record_id),
    };

    try {
        if (editing.value) {
            await activitiesApi.update(editing.value.id, payload);
            ui.success('Activity updated. Duty hours are unchanged.');
        } else {
            await activitiesApi.create(payload);
            ui.success('Activity logged. Duty hours are unchanged.');
        }
        formOpen.value = false;
        await load(meta.value?.current_page || 1);
    } catch (requestError) {
        formErrors.value = fieldErrors(requestError);
        if (Object.keys(formErrors.value).length === 0) {
            ui.error(errorMessage(requestError, 'Unable to save the activity.'));
        }
    } finally {
        saving.value = false;
    }
}

/* ------------------------------ Delete ----------------------------- */
const deleteTarget = ref(null);
const deleting = ref(false);

async function confirmDelete() {
    if (!deleteTarget.value || deleting.value) return;
    deleting.value = true;
    try {
        await activitiesApi.remove(deleteTarget.value.id);
        deleteTarget.value = null;
        ui.success('Activity deleted. Duty hours are unchanged.');
        const lastPage = meta.value?.last_page || 1;
        const current = meta.value?.current_page || 1;
        await load(current > lastPage ? lastPage : current);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Unable to delete the activity.'));
    } finally {
        deleting.value = false;
    }
}

onMounted(() => {
    load(1);
    loadLinkOptions();
});
</script>

<template>
    <div>
        <PageHeader title="Daily activities" subtitle="Document what you worked on each day. Logs never add or change duty hours.">
            <button type="button" class="btn btn-primary" @click="openCreate">
                <Plus class="size-4" aria-hidden="true" />
                Log activity
            </button>
        </PageHeader>

        <div class="mb-6 flex items-start gap-2.5 rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs leading-relaxed text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300">
            <Info class="mt-0.5 size-4 shrink-0 text-slate-400" aria-hidden="true" />
            <span>Activity logs are a diary of your tasks and are tracked separately from attendance. The duration field is informational only — rendered hours come strictly from Time In / Time Out sessions.</span>
        </div>

        <section class="card overflow-hidden">
            <LoadingState v-if="loading && activities.length === 0" label="Loading activities…" />
            <ErrorState v-else-if="error" :message="error" @retry="load(meta?.current_page || 1)" />

            <EmptyState
                v-else-if="activities.length === 0"
                title="No activities logged yet"
                description="Keep a short record of what you did each day — useful for weekly reports and your OJT journal."
            >
                <template #icon><NotebookPen class="size-8" aria-hidden="true" /></template>
                <template #action>
                    <button type="button" class="btn btn-primary" @click="openCreate">
                        <Plus class="size-4" aria-hidden="true" />
                        Log your first activity
                    </button>
                </template>
            </EmptyState>

            <template v-else>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    <li v-for="activity in activities" :key="activity.id" class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-start sm:justify-between sm:px-6">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ activity.title }}</p>
                                <span v-if="activity.duration_minutes !== null" class="badge badge-slate">
                                    {{ minutesToShort(activity.duration_minutes) }} · informational
                                </span>
                            </div>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                {{ formatDate(activity.log_date, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }) }}
                                <template v-if="activity.attendance_record_id"> · linked session: {{ linkLabel(activity.attendance_record_id) }}</template>
                            </p>
                            <p v-if="activity.description" class="mt-2 text-sm leading-relaxed whitespace-pre-line text-slate-600 dark:text-slate-300">{{ activity.description }}</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-1.5">
                            <button type="button" class="btn btn-ghost btn-sm" :aria-label="`Edit ${activity.title}`" @click="openEdit(activity)">
                                <Pencil class="size-3.5" aria-hidden="true" />
                                Edit
                            </button>
                            <button type="button" class="btn btn-ghost btn-sm text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:text-rose-400 dark:hover:bg-rose-500/10" :aria-label="`Delete ${activity.title}`" @click="deleteTarget = activity">
                                <Trash2 class="size-3.5" aria-hidden="true" />
                                Delete
                            </button>
                        </div>
                    </li>
                </ul>

                <div v-if="meta && meta.last_page > 1" class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 px-5 py-4 sm:flex-row dark:border-slate-800">
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Page {{ meta.current_page }} of {{ meta.last_page }} · {{ meta.total }} activit{{ meta.total === 1 ? 'y' : 'ies' }}
                    </p>
                    <div class="flex items-center gap-2">
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="meta.current_page <= 1 || loading" @click="load(meta.current_page - 1)">
                            <ChevronLeft class="size-4" aria-hidden="true" />
                            Previous
                        </button>
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="meta.current_page >= meta.last_page || loading" @click="load(meta.current_page + 1)">
                            Next
                            <ChevronRight class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </template>
        </section>

        <!-- Form modal -->
        <UiModal v-model="formOpen" :title="editing ? 'Edit activity' : 'Log activity'" size="lg">
            <form id="activity-form" class="space-y-4" novalidate @submit.prevent="save">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="activity-date" class="label">Date</label>
                        <input id="activity-date" v-model="form.log_date" type="date" class="input" :class="{ 'input-error': formErrors.log_date }" required />
                        <p v-if="formErrors.log_date" class="field-error">{{ formErrors.log_date }}</p>
                    </div>
                    <div>
                        <label for="activity-duration" class="label">Time spent (minutes) <span class="font-normal text-slate-400">optional</span></label>
                        <input id="activity-duration" v-model="form.duration_minutes" type="number" min="0" max="1440" class="input" :class="{ 'input-error': formErrors.duration_minutes }" placeholder="e.g. 90" />
                        <p v-if="formErrors.duration_minutes" class="field-error">{{ formErrors.duration_minutes }}</p>
                        <p v-else class="hint">Informational only; never counted as duty hours.</p>
                    </div>
                </div>

                <div>
                    <label for="activity-title" class="label">Title</label>
                    <input id="activity-title" v-model.trim="form.title" type="text" maxlength="160" class="input" :class="{ 'input-error': formErrors.title }" required placeholder="e.g. Built the login page layout" />
                    <p v-if="formErrors.title" class="field-error">{{ formErrors.title }}</p>
                </div>

                <div>
                    <label for="activity-description" class="label">Description <span class="font-normal text-slate-400">optional</span></label>
                    <textarea id="activity-description" v-model="form.description" rows="4" maxlength="5000" class="input" :class="{ 'input-error': formErrors.description }" placeholder="What did you work on? Tools used, tickets handled, things learned…"></textarea>
                    <p v-if="formErrors.description" class="field-error">{{ formErrors.description }}</p>
                </div>

                <div>
                    <label for="activity-link" class="label">Link to a duty session <span class="font-normal text-slate-400">optional</span></label>
                    <select id="activity-link" v-model="form.attendance_record_id" class="input" :class="{ 'input-error': formErrors.attendance_record_id }">
                        <option value="">No linked session</option>
                        <option v-for="record in linkOptions" :key="record.id" :value="record.id">
                            {{ formatDate(record.attendance_date) }} · {{ minutesToShort(record.rendered_minutes) }} rendered
                        </option>
                    </select>
                    <p v-if="formErrors.attendance_record_id" class="field-error">{{ formErrors.attendance_record_id }}</p>
                </div>
            </form>

            <template #footer>
                <button type="button" class="btn btn-secondary" :disabled="saving" @click="formOpen = false">Cancel</button>
                <button type="submit" form="activity-form" class="btn btn-primary" :disabled="saving">
                    <Spinner v-if="saving" />
                    {{ editing ? 'Save changes' : 'Log activity' }}
                </button>
            </template>
        </UiModal>

        <!-- Delete confirmation -->
        <ConfirmDialog
            :model-value="Boolean(deleteTarget)"
            title="Delete this activity?"
            :message="deleteTarget ? `“${deleteTarget.title}” will be removed from your activity diary. This does not affect any attendance hours.` : ''"
            confirm-label="Delete activity"
            tone="danger"
            :loading="deleting"
            @update:model-value="deleteTarget = null"
            @confirm="confirmDelete"
        />
    </div>
</template>
