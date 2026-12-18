<script setup>
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { CalendarDays, ChevronLeft, ChevronRight, Clock } from '@lucide/vue';
import ErrorState from '@/components/ErrorState.vue';
import LoadingState from '@/components/LoadingState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { calendarApi } from '@/services/endpoints';
import { errorMessage } from '@/services/api';
import { useOjtStore } from '@/stores/ojt';
import { formatDate, formatDateLong, formatTime, minutesToHM, todayInZone } from '@/utils/format';

const route = useRoute();
const ojt = useOjtStore();

const tz = computed(() => ojt.timezone);
const today = computed(() => todayInZone(tz.value));

const currentMonth = ref(today.value.slice(0, 7));
const selectedDate = ref(route.query.date ? String(route.query.date) : today.value);
const daysData = ref({});
const loading = ref(true);
const error = ref('');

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
        result.push({ date, day, info: daysData.value[date] || null });
    }

    return result;
});

const selectedInfo = computed(() => daysData.value[selectedDate.value] || null);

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
    } catch (requestError) {
        error.value = errorMessage(requestError, 'Unable to load the calendar.');
    } finally {
        loading.value = false;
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
        <PageHeader title="Calendar" subtitle="See rendered time day by day. Times are shown in your policy timezone." />

        <div class="grid gap-6 xl:grid-cols-[1.4fr_0.6fr]">
            <section class="card overflow-hidden">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3.5 sm:px-5 dark:border-slate-800">
                    <button type="button" class="btn btn-secondary btn-sm" :disabled="loading" @click="shiftMonth(-1)">
                        <ChevronLeft class="size-4" aria-hidden="true" />
                        <span class="sr-only sm:not-sr-only">Previous</span>
                    </button>
                    <h2 class="text-base font-semibold tracking-tight text-slate-900 dark:text-white" aria-live="polite">
                        {{ monthLabel }}
                    </h2>
                    <div class="flex items-center gap-2">
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="loading" @click="goToday">Today</button>
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="loading" @click="shiftMonth(1)">
                            <span class="sr-only sm:not-sr-only">Next</span>
                            <ChevronRight class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-7 border-b border-slate-200 bg-slate-50/70 text-center text-[11px] font-semibold tracking-wider text-slate-500 uppercase dark:border-slate-800 dark:bg-slate-950/40 dark:text-slate-400">
                    <div v-for="day in WEEKDAYS" :key="day" class="px-1 py-2.5">{{ day }}</div>
                </div>

                <LoadingState v-if="loading" label="Loading calendar…" />
                <ErrorState v-else-if="error" :message="error" @retry="load" />

                <div v-else class="grid grid-cols-7 gap-px bg-slate-200 p-px dark:bg-slate-800">
                    <template v-for="(cell, index) in cells" :key="cell ? cell.date : `empty-${index}`">
                        <div v-if="!cell" class="min-h-20 bg-slate-50/60 sm:min-h-24 dark:bg-slate-950/30"></div>
                        <button
                            v-else
                            type="button"
                            class="flex min-h-20 flex-col items-stretch gap-1 bg-white p-1.5 text-left transition hover:bg-indigo-50/60 focus-visible:z-10 sm:min-h-24 sm:p-2 dark:bg-slate-900 dark:hover:bg-indigo-500/10"
                            :class="{
                                'bg-indigo-50/70 ring-1 ring-indigo-400 ring-inset dark:bg-indigo-500/10': selectedDate === cell.date,
                            }"
                            :aria-label="`${formatDate(cell.date, { weekday: 'long', month: 'long', day: 'numeric' })}${cell.info ? `, rendered ${minutesToHM(cell.info.rendered_minutes)}` : ', no sessions'}`"
                            :aria-pressed="selectedDate === cell.date"
                            @click="selectDay(cell)"
                        >
                            <span
                                class="flex size-6 items-center justify-center rounded-full text-xs font-semibold"
                                :class="cell.date === today ? 'bg-indigo-600 text-white' : 'text-slate-700 dark:text-slate-200'"
                            >
                                {{ cell.day }}
                            </span>

                            <template v-if="cell.info">
                                <span class="text-[11px] font-semibold leading-tight text-indigo-700 tabular-nums sm:text-xs dark:text-indigo-300">
                                    {{ minutesToHM(cell.info.rendered_minutes) }}
                                </span>
                                <span class="flex flex-wrap gap-1">
                                    <span v-if="cell.info.records.some((r) => r.status === 'open')" class="size-1.5 rounded-full bg-emerald-500" title="Active session"></span>
                                    <span v-if="cell.info.records.some((r) => r.is_late)" class="size-1.5 rounded-full bg-amber-500" title="Late arrival"></span>
                                    <span v-if="cell.info.records.some((r) => r.is_self_corrected)" class="size-1.5 rounded-full bg-sky-500" title="Self-corrected"></span>
                                </span>
                            </template>
                        </button>
                    </template>
                </div>

                <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 border-t border-slate-200 px-4 py-3 text-xs text-slate-500 sm:px-5 dark:border-slate-800 dark:text-slate-400">
                    <span class="flex items-center gap-1.5"><span class="size-1.5 rounded-full bg-emerald-500"></span> Active / open</span>
                    <span class="flex items-center gap-1.5"><span class="size-1.5 rounded-full bg-amber-500"></span> Late arrival</span>
                    <span class="flex items-center gap-1.5"><span class="size-1.5 rounded-full bg-sky-500"></span> Self-corrected</span>
                    <span class="ml-auto">Open sessions are not counted in rendered totals.</span>
                </div>
            </section>

            <!-- Selected day panel -->
            <section class="card self-start">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <p class="flex items-center gap-2 text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">
                        <CalendarDays class="size-4" aria-hidden="true" />
                        Selected day
                    </p>
                    <h2 class="mt-1.5 text-base font-semibold text-slate-900 dark:text-white">
                        {{ selectedDate ? selectedDateLabel : 'Pick a day' }}
                    </h2>
                </div>

                <div v-if="!selectedDate" class="px-5 py-8 text-sm text-slate-500 dark:text-slate-400">
                    Select a day on the calendar to see its sessions.
                </div>

                <div v-else-if="!selectedInfo" class="px-5 py-8">
                    <p class="text-sm font-medium text-slate-700 dark:text-slate-200">No duty sessions on this day.</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Time in on a day to begin recording it here.</p>
                </div>

                <div v-else>
                    <div class="flex items-center justify-between gap-3 px-5 py-3.5">
                        <span class="text-sm text-slate-500 dark:text-slate-400">Rendered total</span>
                        <span class="text-lg font-bold text-slate-900 tabular-nums dark:text-white">{{ minutesToHM(selectedInfo.rendered_minutes) }}</span>
                    </div>
                    <ul class="divide-y divide-slate-100 border-t border-slate-100 dark:divide-slate-800 dark:border-slate-800">
                        <li v-for="record in selectedInfo.records" :key="record.id" class="px-5 py-3.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="flex items-center gap-1.5 text-sm font-semibold text-slate-800 tabular-nums dark:text-slate-100">
                                    <Clock class="size-3.5 text-slate-400" aria-hidden="true" />
                                    {{ formatTime(record.time_in_at, tz) }}
                                    <template v-if="record.time_out_at"> – {{ formatTime(record.time_out_at, tz) }}</template>
                                    <template v-else> – in progress</template>
                                </span>
                                <span class="text-sm font-semibold text-slate-900 tabular-nums dark:text-slate-100">
                                    {{ record.status === 'completed' ? minutesToHM(record.rendered_minutes) : '—' }}
                                </span>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                <span class="badge" :class="record.status === 'open' ? 'badge-emerald' : 'badge-slate'">
                                    {{ record.status === 'open' ? 'Active' : 'Completed' }}
                                </span>
                                <span v-if="record.is_late" class="badge badge-amber">Late</span>
                                <span v-if="record.is_self_corrected" class="badge badge-sky">Self-corrected</span>
                                <RouterLink
                                    :to="{ name: 'history', query: { record: record.id } }"
                                    class="ml-auto text-xs font-semibold text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                                >
                                    Open record
                                </RouterLink>
                            </div>
                        </li>
                    </ul>
                </div>
            </section>
        </div>
    </div>
</template>
