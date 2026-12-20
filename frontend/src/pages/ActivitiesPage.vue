<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { ChevronLeft, ChevronRight, Info, NotebookPen, Pencil, Plus, Search, Trash2 } from '@lucide/vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PageHeader from '@/components/PageHeader.vue';
import SavedPresetsBar from '@/components/SavedPresetsBar.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import Spinner from '@/components/Spinner.vue';
import UiDatePicker from '@/components/UiDatePicker.vue';
import UiModal from '@/components/UiModal.vue';
import UiSelect from '@/components/UiSelect.vue';
import { activitiesApi, attendanceApi } from '@/services/endpoints';
import { errorMessage, fieldErrors } from '@/services/api';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import { formatDate, minutesToShort, todayInZone } from '@/utils/format';

const ojt = useOjtStore();
const ui = useUiStore();

const tz = computed(() => ojt.timezone);

const filters = reactive({ from: '', to: '', q: '' });
const activities = ref([]);
const meta = ref(null);
const loading = ref(true);
const error = ref('');

const linkOptions = ref([]);
const hasActiveFilters = computed(() => Boolean(filters.from || filters.to || filters.q.trim()));

async function load(page = 1) {
    loading.value = true;
    error.value = '';
    try {
        const params = { page, per_page: 10 };
        if (filters.from) params.from = filters.from;
        if (filters.to) params.to = filters.to;
        if (filters.q.trim()) params.q = filters.q.trim();
        const response = await activitiesApi.list(params);
        activities.value = response.data.data;
        meta.value = response.data.meta;
    } catch (requestError) {
        error.value = errorMessage(requestError, 'Unable to load your activity logs.');
    } finally {
        loading.value = false;
    }
}

function clearFilters() {
    filters.from = '';
    filters.to = '';
    filters.q = '';
    load(1);
}

function applyDatePreset({ from, to }) {
    filters.from = from;
    filters.to = to;
    load(1);
}

function applySavedPreset(saved) {
    filters.from = saved.from || '';
    filters.to = saved.to || '';
    filters.q = saved.q || '';
    load(1);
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

const linkSelectOptions = computed(() => {
    const options = [
        { value: '', label: 'No linked session', hint: 'Keep this activity independent of attendance.' },
    ];
    const seen = new Set();
    for (const record of linkOptions.value) {
        seen.add(String(record.id));
        options.push({
            value: record.id,
            label: `${formatDate(record.attendance_date)} · ${minutesToShort(record.rendered_minutes)} rendered`,
        });
    }
    if (
        form.attendance_record_id !== '' &&
        form.attendance_record_id !== null &&
        !seen.has(String(form.attendance_record_id))
    ) {
        options.push({ value: form.attendance_record_id, label: linkLabel(form.attendance_record_id) });
    }
    return options;
});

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
        <PageHeader
            title="Daily activities"
            subtitle="Document what you worked on each day. Logs never add or change duty hours."
        >
            <button type="button" class="btn btn-primary" :disabled="ojt.isViewingArchived" @click="openCreate">
                <Plus class="size-4" aria-hidden="true" />
                Log activity
            </button>
        </PageHeader>

        <div class="notice mb-5">
            <Info class="mt-0.5 size-4 shrink-0 text-mute" :stroke-width="1.75" aria-hidden="true" />
            <span>
                Activity logs are a diary of your tasks and are tracked separately from attendance. The duration
                field is informational only — rendered hours come strictly from Time In / Time Out sessions.
            </span>
        </div>

        <section class="card card-pad mb-5" aria-label="Filter activities">
            <form class="grid gap-4 sm:grid-cols-2 xl:grid-cols-[1.4fr_1fr_1fr_auto]" @submit.prevent="load(1)">
                <div class="min-w-0">
                    <label for="activity-search" class="label">Search title, notes, or date</label>
                    <div class="relative">
                        <Search class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-mute" aria-hidden="true" />
                        <input
                            id="activity-search"
                            v-model="filters.q"
                            type="search"
                            maxlength="100"
                            class="input pl-10"
                            placeholder="Keyword or YYYY-MM-DD"
                        />
                    </div>
                </div>
                <div class="min-w-0">
                    <label for="activity-filter-from" class="label">From date</label>
                    <UiDatePicker id="activity-filter-from" v-model="filters.from" clearable placeholder="Any start date" />
                </div>
                <div class="min-w-0">
                    <label for="activity-filter-to" class="label">To date</label>
                    <UiDatePicker id="activity-filter-to" v-model="filters.to" clearable placeholder="Any end date" />
                </div>
                <div class="flex min-w-0 items-end gap-2">
                    <button type="submit" class="btn btn-primary flex-1 xl:flex-none">
                        <Search class="size-4" :stroke-width="1.75" aria-hidden="true" />
                        Apply
                    </button>
                    <button type="button" class="btn btn-secondary" @click="clearFilters">Clear</button>
                </div>
            </form>

            <SavedPresetsBar
                scope="activities"
                :current-filters="filters"
                :has-active-filters="hasActiveFilters"
                @apply-preset="applyDatePreset"
                @apply-saved="applySavedPreset"
            />
        </section>

        <section class="card overflow-hidden">
            <SkeletonLoader v-if="loading && activities.length === 0" variant="list" :rows="5" label="Loading activities…" />
            <ErrorState v-else-if="error" :message="error" @retry="load(meta?.current_page || 1)" />

            <EmptyState
                v-else-if="activities.length === 0"
                :title="hasActiveFilters ? 'No matching activities' : 'No activities logged yet'"
                :description="hasActiveFilters ? 'Try widening or clearing your search and date filters.' : 'Keep a short record of what you did each day — useful for weekly reports and your OJT journal.'"
            >
                <template #icon><NotebookPen class="size-6" aria-hidden="true" /></template>
                <template #action>
                    <button v-if="hasActiveFilters" type="button" class="btn btn-secondary" @click="clearFilters">
                        Clear filters
                    </button>
                    <button v-else type="button" class="btn btn-primary" :disabled="ojt.isViewingArchived" @click="openCreate">
                        <Plus class="size-4" aria-hidden="true" />
                        Log your first activity
                    </button>
                </template>
            </EmptyState>

            <template v-else>
                <ul class="divide-y divide-line" :class="{ 'opacity-60': loading }">
                    <li
                        v-for="activity in activities"
                        :key="activity.id"
                        class="flex flex-col gap-3 px-5 py-4 transition hover:bg-surface/25 sm:flex-row sm:items-start sm:justify-between sm:px-6"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-[15px] font-medium tracking-[-0.01em] text-fg">{{ activity.title }}</p>
                                <span v-if="activity.duration_minutes !== null" class="badge badge-slate">
                                    {{ minutesToShort(activity.duration_minutes) }} · informational
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-sub">
                                {{ formatDate(activity.log_date, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }) }}
                                <template v-if="activity.attendance_record_id">
                                    <span class="text-mute">·</span> linked session: {{ linkLabel(activity.attendance_record_id) }}
                                </template>
                            </p>
                            <p
                                v-if="activity.description"
                                class="mt-2 max-w-4xl text-sm leading-relaxed whitespace-pre-line text-sub"
                            >
                                {{ activity.description }}
                            </p>
                        </div>
                        <div v-if="!ojt.isViewingArchived" class="flex shrink-0 items-center gap-1.5">
                            <button
                                type="button"
                                class="btn btn-ghost btn-sm"
                                :aria-label="`Edit ${activity.title}`"
                                @click="openEdit(activity)"
                            >
                                <Pencil class="size-3.5" aria-hidden="true" />
                                Edit
                            </button>
                            <button
                                type="button"
                                class="btn btn-ghost btn-sm text-danger hover:bg-danger-soft hover:text-danger"
                                :aria-label="`Delete ${activity.title}`"
                                @click="deleteTarget = activity"
                            >
                                <Trash2 class="size-3.5" aria-hidden="true" />
                                Delete
                            </button>
                        </div>
                    </li>
                </ul>

                <div
                    v-if="meta && meta.last_page > 1"
                    class="flex flex-col items-center justify-between gap-3 border-t border-line px-5 py-3.5 sm:flex-row sm:px-6"
                >
                    <p class="text-xs text-sub">
                        Page {{ meta.current_page }} of {{ meta.last_page }} <span class="text-mute">·</span>
                        {{ meta.total }} activit{{ meta.total === 1 ? 'y' : 'ies' }}
                    </p>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm"
                            :disabled="meta.current_page <= 1 || loading"
                            @click="load(meta.current_page - 1)"
                        >
                            <ChevronLeft class="size-4" aria-hidden="true" />
                            Previous
                        </button>
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm"
                            :disabled="meta.current_page >= meta.last_page || loading"
                            @click="load(meta.current_page + 1)"
                        >
                            Next
                            <ChevronRight class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </template>
        </section>

        <!-- Form modal -->
        <UiModal v-model="formOpen" :title="editing ? 'Edit activity' : 'Log activity'" size="lg">
            <form id="activity-form" class="space-y-5" novalidate @submit.prevent="save">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="activity-date" class="label">Date</label>
                        <UiDatePicker
                            id="activity-date"
                            v-model="form.log_date"
                            :invalid="Boolean(formErrors.log_date)"
                        />
                        <p v-if="formErrors.log_date" class="field-error">{{ formErrors.log_date }}</p>
                    </div>
                    <div>
                        <label for="activity-duration" class="label">
                            Time spent (minutes) <span class="font-normal text-mute">optional</span>
                        </label>
                        <input
                            id="activity-duration"
                            v-model="form.duration_minutes"
                            type="number"
                            min="0"
                            max="1440"
                            class="input"
                            :class="{ 'input-error': formErrors.duration_minutes }"
                            placeholder="e.g. 90"
                        />
                        <p v-if="formErrors.duration_minutes" class="field-error">{{ formErrors.duration_minutes }}</p>
                        <p v-else class="hint">Informational only; never counted as duty hours.</p>
                    </div>
                </div>

                <div>
                    <label for="activity-title" class="label">Title</label>
                    <input
                        id="activity-title"
                        v-model.trim="form.title"
                        type="text"
                        maxlength="160"
                        class="input"
                        :class="{ 'input-error': formErrors.title }"
                        required
                        placeholder="e.g. Built the login page layout"
                    />
                    <p v-if="formErrors.title" class="field-error">{{ formErrors.title }}</p>
                </div>

                <div>
                    <label for="activity-description" class="label">
                        Description <span class="font-normal text-mute">optional</span>
                    </label>
                    <textarea
                        id="activity-description"
                        v-model="form.description"
                        rows="4"
                        maxlength="5000"
                        class="input"
                        :class="{ 'input-error': formErrors.description }"
                        placeholder="What did you work on? Tools used, tickets handled, things learned…"
                    ></textarea>
                    <p v-if="formErrors.description" class="field-error">{{ formErrors.description }}</p>
                </div>

                <div>
                    <label for="activity-link" class="label">
                        Link to a duty session <span class="font-normal text-mute">optional</span>
                    </label>
                    <UiSelect
                        id="activity-link"
                        v-model="form.attendance_record_id"
                        :options="linkSelectOptions"
                        placeholder="No linked session"
                        :invalid="Boolean(formErrors.attendance_record_id)"
                    />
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
