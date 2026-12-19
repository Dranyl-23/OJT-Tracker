<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { CalendarDays, CalendarOff, ChevronLeft, ChevronRight, Clock, Trash2 } from '@lucide/vue';
import ErrorState from '@/components/ErrorState.vue';
import LoadingState from '@/components/LoadingState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Spinner from '@/components/Spinner.vue';
import UiSelect from '@/components/UiSelect.vue';
import { calendarApi } from '@/services/endpoints';
import { errorMessage, fieldErrors } from '@/services/api';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import { formatDate, formatDateLong, formatTime, minutesToHM, todayInZone } from '@/utils/format';

const route = useRoute();
const ojt = useOjtStore();
const ui = useUiStore();

const tz = computed(() => ojt.timezone);
const today = computed(() => todayInZone(tz.value));

const currentMonth = ref(today.value.slice(0, 7));
const selectedDate = ref(route.query.date ? String(route.query.date) : today.value);
const daysData = ref({});
const overridesData = ref({});
const loading = ref(true);
const error = ref('');

const savingOverride = ref(false);
const deletingOverride = ref(false);
const overrideErrors = ref({});
const overrideForm = reactive({
    type: 'holiday',
    label: '',
    notes: '',
});

const OVERRIDE_TYPES = [
    { value: 'holiday', label: 'Holiday', hint: 'Public or company holiday — skipped in completion projections.' },
    { value: 'suspended', label: 'Work suspended', hint: 'Weather, campus closure, or company shutdown.' },
    { value: 'leave', label: 'Excused / leave', hint: 'Approved absence or academic obligation.' },
];

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

const monthLabel = computed(() => {
    const [year, month] = currentMonth.value.split('-').map(Number);
    return new Intl.DateTimeFormat('en-US', { month: 'long', year: 'numeric' }).format(new Date(year, month - 1, 1));
});

const cells = computed(() => {
    const [year, month] = currentMonth.value.split('-').map(Number);
    const firstWeekday = (new Date(year, month - 1, 1).getDay() + 6) % 7;
    const totalDays = new Date(year, month, 0).getDate();
    const result = [];

    for (let i = 0; i < firstWeekday; i++) result.push(null);

    for (let day = 1; day <= totalDays; day++) {
        const date = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        result.push({
            date,
            day,
            info: daysData.value[date] || null,
            override: overridesData.value[date] || null,
        });
    }

    return result;
});

const selectedInfo = computed(() => daysData.value[selectedDate.value] || null);
const selectedOverride = computed(() => overridesData.value[selectedDate.value] || null);

function syncOverrideForm() {
    overrideErrors.value = {};
    if (selectedOverride.value) {
        overrideForm.type = selectedOverride.value.type;
        overrideForm.label = selectedOverride.value.label;
        overrideForm.notes = selectedOverride.value.notes || '';
    } else {
        overrideForm.type = 'holiday';
        overrideForm.label = '';
        overrideForm.notes = '';
    }
}

watch(selectedDate, syncOverrideForm, { immediate: true });

function overrideBadgeClass(type) {
    return (
        {
            holiday: 'badge-violet',
            suspended: 'badge-amber',
            leave: 'badge-sky',
        }[type] || 'badge-slate'
    );
}

function overrideLabel(type) {
    return OVERRIDE_TYPES.find((item) => item.value === type)?.label || type;
}

const selectedDateLabel = computed(() =>
    selectedDate.value ? formatDateLong(selectedDate.value) : '',
);

async function load() {
    loading.value = true;
    error.value = '';
    try {
        await ojt.fetchPolicy();
        const response = await calendarApi.get(currentMonth.value);
        daysData.value = response.data.data.days || {};
        overridesData.value = response.data.data.overrides || {};
        syncOverrideForm();
    } catch (requestError) {
        error.value = errorMessage(requestError, 'Unable to load the calendar.');
    } finally {
        loading.value = false;
    }
}

async function saveOverride() {
    if (!selectedDate.value || savingOverride.value || ojt.isViewingArchived) return;
    overrideErrors.value = {};
    if (!overrideForm.label.trim()) {
        overrideErrors.value.label = 'Enter a short name (for example, Regular Holiday or Typhoon Suspension).';
        return;
    }
    savingOverride.value = true;
    try {
        await calendarApi.saveOverride({
            override_date: selectedDate.value,
            type: overrideForm.type,
            label: overrideForm.label.trim(),
            notes: overrideForm.notes.trim() || null,
        });
        ui.success('Calendar override saved. Completion estimates will skip this date.');
        await load();
    } catch (requestError) {
        overrideErrors.value = fieldErrors(requestError);
        if (Object.keys(overrideErrors.value).length === 0) {
            ui.error(errorMessage(requestError, 'Unable to save calendar override.'));
        }
    } finally {
        savingOverride.value = false;
    }
}

async function removeOverride() {
    if (!selectedOverride.value || deletingOverride.value || ojt.isViewingArchived) return;
    deletingOverride.value = true;
    try {
        await calendarApi.deleteOverride(selectedOverride.value.id);
        ui.success('Calendar override removed.');
        await load();
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Unable to remove calendar override.'));
    } finally {
        deletingOverride.value = false;
    }
}

function shiftMonth(delta) {
    const [year, month] = currentMonth.value.split('-').map(Number);
    const date = new Date(year, month - 1 + delta, 1);
    currentMonth.value = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
    selectedDate.value = '';
    load();
}

function goToday() {
    currentMonth.value = today.value.slice(0, 7);
    selectedDate.value = today.value;
    load();
}

function selectDay(cell) {
    if (!cell) return;
    selectedDate.value = cell.date;
}

onMounted(load);
</script>

<template>
    <div>
        <PageHeader
            title="Calendar"
            subtitle="See rendered time day by day. Times are shown in your policy timezone."
        />

        <div class="grid gap-4 sm:gap-5 xl:grid-cols-[1.45fr_0.55fr] 2xl:grid-cols-[1.5fr_0.5fr]">
            <section class="card overflow-hidden">
                <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-4 sm:px-6">
                    <button type="button" class="btn btn-secondary btn-sm" :disabled="loading" @click="shiftMonth(-1)">
                        <ChevronLeft class="size-4" aria-hidden="true" />
                        <span class="sr-only sm:not-sr-only">Previous</span>
                    </button>
                    <h2
                        class="text-base font-medium tracking-[-0.025em] text-fg sm:text-lg"
                        aria-live="polite"
                    >
                        {{ monthLabel }}
                    </h2>
                    <div class="flex items-center gap-2">
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="loading" @click="goToday">
                            Today
                        </button>
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="loading" @click="shiftMonth(1)">
                            <span class="sr-only sm:not-sr-only">Next</span>
                            <ChevronRight class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <div
                    class="grid grid-cols-7 border-b border-line bg-surface/40 text-center text-[10.5px] font-medium tracking-[0.12em] text-sub uppercase"
                >
                    <div v-for="day in WEEKDAYS" :key="day" class="px-1 py-3">{{ day }}</div>
                </div>

                <LoadingState v-if="loading" label="Loading calendar…" />
                <ErrorState v-else-if="error" :message="error" @retry="load" />

                <div v-else class="grid grid-cols-7 gap-px bg-line p-px">
                    <template v-for="(cell, index) in cells" :key="cell ? cell.date : `empty-${index}`">
                        <div v-if="!cell" class="min-h-[4.75rem] bg-surface/25 sm:min-h-[5.5rem]"></div>
                        <button
                            v-else
                            type="button"
                            class="group flex min-h-[4.75rem] cursor-pointer flex-col items-stretch gap-1 bg-card p-2 text-left transition duration-150 hover:bg-surface/40 focus-visible:z-10 sm:min-h-[5.5rem] sm:p-2.5"
                            :class="{
                                'bg-surface ring-1 ring-fg ring-inset hover:bg-surface': selectedDate === cell.date,
                            }"
                            :aria-label="`${formatDate(cell.date, { weekday: 'long', month: 'long', day: 'numeric' })}${cell.info ? `, rendered ${minutesToHM(cell.info.rendered_minutes)}` : ', no sessions'}`"
                            :aria-pressed="selectedDate === cell.date"
                            @click="selectDay(cell)"
                        >
                            <span
                                class="flex size-7 items-center justify-center rounded-full text-xs font-medium transition"
                                :class="
                                    cell.date === today
                                        ? 'bg-btn text-btn-fg'
                                        : 'text-fg group-hover:bg-surface'
                                "
                            >
                                {{ cell.day }}
                            </span>

                            <template v-if="cell.override">
                                <span
                                    class="inline-flex max-w-full items-center gap-1 truncate rounded-full px-1.5 py-0.5 text-[10px] font-medium"
                                    :class="overrideBadgeClass(cell.override.type)"
                                    :title="`${overrideLabel(cell.override.type)}: ${cell.override.label}`"
                                >
                                    {{ cell.override.label }}
                                </span>
                            </template>

                            <template v-if="cell.info">
                                <span
                                    class="text-[11px] leading-tight font-medium text-accent tabular-nums sm:text-xs"
                                >
                                    {{ minutesToHM(cell.info.rendered_minutes) }}
                                </span>
                                <span class="flex flex-wrap gap-1">
                                    <span
                                        v-if="cell.info.records.some((r) => r.status === 'open')"
                                        class="size-1.5 rounded-full bg-success"
                                        title="Active session"
                                    ></span>
                                    <span
                                        v-if="cell.info.records.some((r) => r.is_late)"
                                        class="size-1.5 rounded-full bg-warning"
                                        title="Late arrival"
                                    ></span>
                                    <span
                                        v-if="cell.info.records.some((r) => r.is_self_corrected)"
                                        class="size-1.5 rounded-full bg-info"
                                        title="Self-corrected"
                                    ></span>
                                </span>
                            </template>
                        </button>
                    </template>
                </div>

                <div
                    class="flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-line px-4 py-4 text-xs text-sub sm:px-6"
                >
                    <span class="flex items-center gap-2">
                        <span class="size-1.5 rounded-full bg-success" aria-hidden="true"></span>
                        Active / open
                    </span>
                    <span class="flex items-center gap-2">
                        <span class="size-1.5 rounded-full bg-warning" aria-hidden="true"></span>
                        Late arrival
                    </span>
                    <span class="flex items-center gap-2">
                        <span class="size-1.5 rounded-full bg-info" aria-hidden="true"></span>
                        Self-corrected
                    </span>
                    <span class="flex items-center gap-2">
                        <span class="size-1.5 rounded-full bg-plum" aria-hidden="true"></span>
                        Holiday / non-duty override
                    </span>
                    <span class="sm:ml-auto">Open sessions are not counted in rendered totals.</span>
                </div>
            </section>

            <!-- Selected day panel -->
            <section class="card self-start overflow-hidden">
                <div class="border-b border-line px-5 py-4 sm:px-6">
                    <p class="eyebrow flex items-center gap-2">
                        <CalendarDays class="size-3.5" :stroke-width="1.75" aria-hidden="true" />
                        Selected day
                    </p>
                    <h2 class="mt-2 text-xl leading-tight font-medium tracking-[-0.035em] text-fg">
                        {{ selectedDate ? selectedDateLabel : 'Pick a day' }}
                    </h2>
                </div>

                <div v-if="!selectedDate" class="px-5 py-8 text-sm leading-relaxed text-sub sm:px-6">
                    Select a day on the calendar to see its sessions.
                </div>

                <div v-else-if="!selectedInfo" class="px-5 py-6 sm:px-6">
                    <p class="text-sm font-medium text-fg">No duty sessions on this day.</p>
                    <p class="mt-1.5 text-xs leading-relaxed text-sub">
                        Time in on a day to begin recording it here.
                    </p>
                </div>

                <div v-else>
                    <div class="flex items-center justify-between gap-3 bg-surface/40 px-5 py-4 sm:px-6">
                        <span class="text-xs text-sub">Rendered total</span>
                        <span class="text-2xl font-medium tracking-[-0.04em] text-fg tabular-nums">
                            {{ minutesToHM(selectedInfo.rendered_minutes) }}
                        </span>
                    </div>
                    <ul class="divide-y divide-line border-t border-line">
                        <li v-for="record in selectedInfo.records" :key="record.id" class="px-5 py-4 sm:px-6">
                            <div class="flex items-center justify-between gap-3">
                                <span class="flex items-center gap-2 text-sm font-medium text-fg tabular-nums">
                                    <Clock class="size-3.5 text-mute" :stroke-width="1.75" aria-hidden="true" />
                                    {{ formatTime(record.time_in_at, tz) }}
                                    <template v-if="record.time_out_at">– {{ formatTime(record.time_out_at, tz) }}</template>
                                    <template v-else>– in progress</template>
                                </span>
                                <span class="text-sm font-medium text-fg tabular-nums">
                                    {{ record.status === 'completed' ? minutesToHM(record.rendered_minutes) : '—' }}
                                </span>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center gap-1.5">
                                <span class="badge" :class="record.status === 'open' ? 'badge-emerald' : 'badge-slate'">
                                    {{ record.status === 'open' ? 'Active' : 'Completed' }}
                                </span>
                                <span v-if="record.is_late" class="badge badge-amber">Late</span>
                                <span v-if="record.is_self_corrected" class="badge badge-sky">Self-corrected</span>
                                <RouterLink
                                    :to="{ name: 'history', query: { record: record.id } }"
                                    class="ml-auto text-xs font-medium text-fg underline decoration-line underline-offset-4 transition hover:decoration-fg"
                                >
                                    Open record
                                </RouterLink>
                            </div>
                        </li>
                    </ul>
                </div>

                <!-- Holiday / non-working day override -->
                <div v-if="selectedDate" class="border-t border-line px-5 py-5 sm:px-6">
                    <div class="flex items-center justify-between gap-2">
                        <p class="eyebrow flex items-center gap-2">
                            <CalendarOff class="size-3.5" :stroke-width="1.75" aria-hidden="true" />
                            Holiday / non-duty override
                        </p>
                        <span v-if="selectedOverride" class="badge" :class="overrideBadgeClass(selectedOverride.type)">
                            {{ overrideLabel(selectedOverride.type) }}
                        </span>
                    </div>
                    <p class="mt-1.5 text-xs leading-relaxed text-sub">
                        Mark holidays, typhoon suspensions, or approved leave days so your completion projection skips them.
                    </p>

                    <form class="mt-4 space-y-3" novalidate @submit.prevent="saveOverride">
                        <div>
                            <label for="override-type" class="label">Type</label>
                            <UiSelect
                                id="override-type"
                                v-model="overrideForm.type"
                                :options="OVERRIDE_TYPES"
                                size="sm"
                                :disabled="ojt.isViewingArchived"
                            />
                        </div>
                        <div>
                            <label for="override-label" class="label">Label</label>
                            <input
                                id="override-label"
                                v-model.trim="overrideForm.label"
                                type="text"
                                maxlength="120"
                                class="input"
                                :class="{ 'input-error': overrideErrors.label }"
                                :disabled="ojt.isViewingArchived"
                                placeholder="e.g. Christmas Day"
                            />
                            <p v-if="overrideErrors.label" class="field-error">{{ overrideErrors.label }}</p>
                        </div>
                        <div>
                            <label for="override-notes" class="label">Notes <span class="font-normal text-mute">optional</span></label>
                            <input
                                id="override-notes"
                                v-model.trim="overrideForm.notes"
                                type="text"
                                maxlength="500"
                                class="input"
                                :disabled="ojt.isViewingArchived"
                                placeholder="e.g. Office closed"
                            />
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            <button
                                type="submit"
                                class="btn btn-primary btn-sm flex-1"
                                :disabled="savingOverride || deletingOverride || ojt.isViewingArchived"
                            >
                                <Spinner v-if="savingOverride" />
                                {{ selectedOverride ? 'Update override' : 'Mark non-duty day' }}
                            </button>
                            <button
                                v-if="selectedOverride"
                                type="button"
                                class="btn btn-secondary btn-sm text-danger hover:border-danger/40"
                                :disabled="deletingOverride || savingOverride || ojt.isViewingArchived"
                                aria-label="Remove override"
                                @click="removeOverride"
                            >
                                <Trash2 class="size-3.5" aria-hidden="true" />
                            </button>
                        </div>
                    </form>
                </div>
            </section>
        </div>
    </div>
</template>
