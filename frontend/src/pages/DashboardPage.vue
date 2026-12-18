<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import {
    ArrowRight,
    CalendarClock,
    Clock,
    Coffee,
    Info,
    NotebookPen,
    Play,
    Square,
    TrendingUp,
} from '@lucide/vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import LoadingState from '@/components/LoadingState.vue';
import ProgressRing from '@/components/ProgressRing.vue';
import { attendanceApi, dashboardApi } from '@/services/endpoints';
import { errorMessage } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import {
    formatDate,
    formatDateLong,
    formatElapsed,
    formatShortDate,
    formatTime,
    minutesToHM,
} from '@/utils/format';

const auth = useAuthStore();
const ojt = useOjtStore();
const ui = useUiStore();

const data = ref(null);
const loading = ref(true);
const error = ref('');
const acting = ref(false);
const confirmTimeOut = ref(false);
const now = ref(Date.now());
let timer = null;

const active = computed(() => data.value?.active_session || null);
const progress = computed(() => data.value?.progress || null);
const estimate = computed(() => data.value?.estimate || null);
const tz = computed(() => data.value?.policy?.timezone || ojt.timezone);

const greeting = computed(() => {
    const hour = Number(
        new Intl.DateTimeFormat('en-US', { hour: 'numeric', hourCycle: 'h23', timeZone: tz.value }).format(new Date()),
    );
    if (hour < 12) return 'Good morning';
    if (hour < 18) return 'Good afternoon';
    return 'Good evening';
});

const elapsedSeconds = computed(() => {
    if (!active.value) return 0;
    return Math.max(0, (now.value - new Date(active.value.time_in_at).getTime()) / 1000);
});

const openBreak = computed(() => active.value?.breaks?.find((item) => item.is_open) || null);

const percentLabel = computed(() => {
    const value = progress.value?.progress_percent ?? 0;
    return `${Number(value).toFixed(1)}%`;
});

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const response = await dashboardApi.get();
        data.value = response.data.data;
        if (data.value?.policy) ojt.setPolicy(data.value.policy);
    } catch (requestError) {
        error.value = errorMessage(requestError, 'Unable to load your dashboard.');
    } finally {
        loading.value = false;
    }
}

async function timeIn() {
    if (acting.value) return;
    acting.value = true;
    try {
        const response = await attendanceApi.timeIn();
        ui.success(`Timed in at ${formatTime(response.data.data.time_in_at, tz.value)}.`);
        await load();
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Unable to time in.'));
        await load();
    } finally {
        acting.value = false;
    }
}

async function timeOut() {
    if (acting.value) return;
    acting.value = true;
    try {
        const response = await attendanceApi.timeOut();
        const rendered = response.data.data.rendered_minutes;
        confirmTimeOut.value = false;
        ui.success(`Timed out. Rendered time recorded: ${minutesToHM(rendered)}.`);
        await load();
    } catch (requestError) {
        confirmTimeOut.value = false;
        ui.error(errorMessage(requestError, 'Unable to time out.'));
        await load();
    } finally {
        acting.value = false;
    }
}

onMounted(() => {
    load();
    timer = window.setInterval(() => {
        now.value = Date.now();
    }, 1000);
});

onBeforeUnmount(() => {
    if (timer) window.clearInterval(timer);
});
</script>

<template>
    <div>
        <div class="mb-6 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-[1.7rem] dark:text-white">
                    {{ greeting }}, {{ auth.firstName || 'there' }}
                </h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    Here is where your OJT hours stand today.
                </p>
            </div>
            <RouterLink v-if="data?.policy" :to="{ name: 'settings' }" class="badge badge-indigo self-start sm:self-auto">
                Policy v{{ data.policy.version }} · {{ data.policy.timezone }}
            </RouterLink>
        </div>

        <LoadingState v-if="loading && !data" label="Loading your dashboard…" />

        <div v-else-if="error && !data" class="card">
            <ErrorState :message="error" @retry="load" />
        </div>

        <div v-else-if="data" class="space-y-6">
            <!-- Primary status & action -->
            <section class="card overflow-hidden" aria-labelledby="duty-status-heading">
                <div class="grid gap-0 lg:grid-cols-[1.15fr_0.85fr]">
                    <div class="card-pad">
                        <p id="duty-status-heading" class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">
                            Current duty status
                        </p>

                        <div v-if="active" class="mt-4">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <span class="badge badge-emerald">
                                    <span class="size-1.5 animate-pulse rounded-full bg-emerald-500" aria-hidden="true"></span>
                                    On duty
                                </span>
                                <span v-if="openBreak" class="badge badge-amber">
                                    <Coffee class="size-3.5" aria-hidden="true" />
                                    On break since {{ formatTime(openBreak.break_start_at, tz) }}
                                </span>
                            </div>
                            <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">
                                Timed in at <strong>{{ formatTime(active.time_in_at, tz) }}</strong>
                                on {{ formatDate(active.attendance_date) }}.
                            </p>
                            <p class="mt-2 font-mono text-4xl font-semibold tracking-tight text-slate-900 tabular-nums sm:text-5xl dark:text-white">
                                {{ formatElapsed(elapsedSeconds) }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                Elapsed since time in (display preview). Final rendered hours are calculated by the server when you time out.
                            </p>

                            <div class="mt-5 flex flex-wrap gap-2.5">
                                <RouterLink :to="{ name: 'attendance' }" class="btn btn-primary">
                                    Open attendance
                                    <ArrowRight class="size-4" aria-hidden="true" />
                                </RouterLink>
                                <button type="button" class="btn btn-secondary" :disabled="acting" @click="confirmTimeOut = true">
                                    <Square class="size-4" aria-hidden="true" />
                                    Time out
                                </button>
                            </div>
                        </div>

                        <div v-else class="mt-4">
                            <span class="badge badge-slate">
                                <span class="size-1.5 rounded-full bg-slate-400" aria-hidden="true"></span>
                                Off duty
                            </span>
                            <p class="mt-3 text-xl font-semibold tracking-tight text-slate-900 dark:text-white">
                                Ready to start your duty?
                            </p>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                Time in uses the server clock — the start time is recorded for you, not typed.
                            </p>
                            <div class="mt-5 flex flex-wrap gap-2.5">
                                <button type="button" class="btn btn-primary btn-lg" :disabled="acting" @click="timeIn">
                                    <Play class="size-4" aria-hidden="true" />
                                    {{ acting ? 'Timing in…' : 'Time in now' }}
                                </button>
                                <RouterLink :to="{ name: 'attendance' }" class="btn btn-secondary btn-lg">
                                    Attendance page
                                </RouterLink>
                            </div>
                        </div>
                    </div>

                    <div class="border-t border-slate-200 bg-slate-50/70 p-5 sm:p-6 lg:border-t-0 lg:border-l dark:border-slate-800 dark:bg-slate-950/40">
                        <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">Today</p>
                        <p class="mt-3 text-3xl font-bold tracking-tight text-slate-900 dark:text-white">
                            {{ minutesToHM(data.today.rendered_minutes) }}
                        </p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Completed rendered time on {{ formatDate(data.today.date, { weekday: 'short', month: 'short', day: 'numeric' }) }}
                            · {{ data.today.sessions }} session{{ data.today.sessions === 1 ? '' : 's' }}
                        </p>

                        <dl class="mt-5 space-y-3 border-t border-slate-200 pt-4 text-sm dark:border-slate-800">
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-slate-500 dark:text-slate-400">Shift</dt>
                                <dd class="font-medium text-slate-800 dark:text-slate-100">
                                    <template v-if="data.policy.shift_start && data.policy.shift_end">
                                        {{ data.policy.shift_start }} – {{ data.policy.shift_end }}
                                    </template>
                                    <template v-else>Not set</template>
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-slate-500 dark:text-slate-400">Break policy</dt>
                                <dd class="font-medium text-slate-800 capitalize dark:text-slate-100">
                                    {{
                                        data.policy.break_policy === 'none'
                                            ? 'No breaks'
                                            : data.policy.break_policy === 'fixed'
                                              ? `Fixed ${data.policy.fixed_break_minutes} min`
                                              : 'Manual breaks'
                                    }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-slate-500 dark:text-slate-400">Verification</dt>
                                <dd class="font-medium text-slate-800 dark:text-slate-100">Personal · unverified</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </section>

            <!-- Stat cards -->
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Hour totals">
                <div class="card p-5">
                    <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">Required</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                        {{ minutesToHM(progress.required_minutes) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        Target for policy v{{ data.policy.version }}
                    </p>
                </div>
                <div class="card p-5">
                    <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">Rendered</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-indigo-600 dark:text-indigo-400">
                        {{ minutesToHM(progress.rendered_minutes) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        {{ progress.sessions }} completed session{{ progress.sessions === 1 ? '' : 's' }}
                    </p>
                </div>
                <div class="card p-5">
                    <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">Remaining</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                        {{ minutesToHM(progress.remaining_minutes) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Never shown below zero</p>
                </div>
                <div class="card p-5">
                    <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">Beyond requirement</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                        {{ progress.excess_minutes > 0 ? minutesToHM(progress.excess_minutes) : '—' }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        Shown separately, not subtracted
                    </p>
                </div>
            </section>

            <!-- Progress + estimate -->
            <section class="grid gap-6 xl:grid-cols-[1fr_1fr]">
                <div class="card card-pad">
                    <h2 class="card-title">Progress toward required hours</h2>
                    <div class="mt-5 flex flex-col items-center gap-6 sm:flex-row sm:items-center">
                        <ProgressRing :value="progress.progress_percent" :size="148" :stroke="12">
                            <span class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">{{ percentLabel }}</span>
                            <span class="text-[11px] font-medium text-slate-500 dark:text-slate-400">completed</span>
                        </ProgressRing>

                        <dl class="w-full flex-1 space-y-2.5 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-slate-500 dark:text-slate-400">Regular rendered</dt>
                                <dd class="font-semibold text-slate-800 dark:text-slate-100">{{ minutesToHM(progress.regular_minutes) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-slate-500 dark:text-slate-400">Overtime</dt>
                                <dd class="font-semibold text-slate-800 dark:text-slate-100">{{ minutesToHM(progress.overtime_minutes) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-slate-500 dark:text-slate-400">Breaks deducted</dt>
                                <dd class="font-semibold text-slate-800 dark:text-slate-100">{{ minutesToHM(progress.break_minutes) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-slate-500 dark:text-slate-400">Late arrivals</dt>
                                <dd class="font-semibold text-slate-800 dark:text-slate-100">{{ progress.late_sessions }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-slate-500 dark:text-slate-400">Self-corrected records</dt>
                                <dd class="font-semibold text-slate-800 dark:text-slate-100">{{ progress.self_corrected_sessions }}</dd>
                            </div>
                        </dl>
                    </div>
                    <p class="mt-5 flex items-start gap-2 border-t border-slate-200 pt-4 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <Info class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                        <span>All totals are calculated by the server from completed sessions using each record's own policy version. Open sessions never count.</span>
                    </p>
                </div>

                <div class="card card-pad">
                    <div class="flex items-center gap-2.5">
                        <CalendarClock class="size-5 text-indigo-500" aria-hidden="true" />
                        <h2 class="card-title">Completion estimate</h2>
                    </div>

                    <div v-if="estimate?.already_met" class="mt-5">
                        <p class="text-lg font-semibold text-emerald-700 dark:text-emerald-400">Requirement already met</p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            You have rendered {{ minutesToHM(progress.rendered_minutes) }} of {{ minutesToHM(progress.required_minutes) }}.
                        </p>
                    </div>

                    <div v-else-if="estimate?.available" class="mt-5">
                        <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">Projected completion</p>
                        <p class="mt-1.5 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                            {{ formatDateLong(estimate.projected_date) }}
                        </p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            {{ estimate.workdays_needed }} scheduled working day{{ estimate.workdays_needed === 1 ? '' : 's' }} × {{ minutesToHM(estimate.minutes_per_day) }} per day
                        </p>
                        <ul class="mt-4 list-disc space-y-1.5 pl-5 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                            <li v-for="(assumption, index) in estimate.assumptions" :key="index">{{ assumption }}</li>
                        </ul>
                    </div>

                    <div v-else class="mt-5">
                        <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-300">{{ estimate?.reason }}</p>
                        <RouterLink :to="{ name: 'settings' }" class="btn btn-secondary btn-sm mt-4">
                            Update schedule in Settings
                            <ArrowRight class="size-3.5" aria-hidden="true" />
                        </RouterLink>
                    </div>
                </div>
            </section>

            <!-- Recent records & activities -->
            <section class="grid gap-6 xl:grid-cols-[1.2fr_0.8fr]">
                <div class="card">
                    <div class="flex items-center justify-between gap-3 px-5 pt-5 sm:px-6">
                        <h2 class="card-title">Recent attendance</h2>
                        <RouterLink :to="{ name: 'history' }" class="text-sm font-semibold text-indigo-600 hover:text-indigo-500 dark:text-indigo-400">
                            View all
                        </RouterLink>
                    </div>

                    <EmptyState
                        v-if="data.recent_records.length === 0"
                        title="No duty sessions yet"
                        description="When you time in for your first duty day, it will appear here."
                    >
                        <template #icon><Clock class="size-8" aria-hidden="true" /></template>
                    </EmptyState>

                    <ul v-else class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                        <li v-for="record in data.recent_records" :key="record.id" class="flex items-center justify-between gap-3 px-5 py-3 sm:px-6">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ formatDate(record.attendance_date) }}</p>
                                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                    {{ formatTime(record.time_in_at, tz) }}
                                    <template v-if="record.time_out_at">– {{ formatTime(record.time_out_at, tz) }}</template>
                                    <template v-else>· in progress</template>
                                </p>
                            </div>
                            <div class="flex shrink-0 flex-wrap items-center justify-end gap-1.5">
                                <span v-if="record.is_late" class="badge badge-amber">Late</span>
                                <span v-if="record.is_self_corrected" class="badge badge-sky">Self-corrected</span>
                                <span v-if="record.status === 'open'" class="badge badge-emerald">Active</span>
                                <span v-else class="text-sm font-semibold text-slate-800 tabular-nums dark:text-slate-100">
                                    {{ minutesToHM(record.rendered_minutes) }}
                                </span>
                            </div>
                        </li>
                    </ul>
                </div>

                <div class="card">
                    <div class="flex items-center justify-between gap-3 px-5 pt-5 sm:px-6">
                        <h2 class="card-title">Recent activities</h2>
                        <RouterLink :to="{ name: 'activities' }" class="text-sm font-semibold text-indigo-600 hover:text-indigo-500 dark:text-indigo-400">
                            View all
                        </RouterLink>
                    </div>

                    <EmptyState
                        v-if="data.recent_activities.length === 0"
                        title="No activities logged"
                        description="Document what you worked on each day. Activity logs never add duty hours."
                    >
                        <template #icon><NotebookPen class="size-8" aria-hidden="true" /></template>
                        <template #action>
                            <RouterLink :to="{ name: 'activities' }" class="btn btn-secondary btn-sm">Log an activity</RouterLink>
                        </template>
                    </EmptyState>

                    <ul v-else class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                        <li v-for="activity in data.recent_activities" :key="activity.id" class="px-5 py-3 sm:px-6">
                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ activity.title }}</p>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                {{ formatShortDate(activity.log_date) }}
                                <template v-if="activity.duration_minutes"> · {{ minutesToHM(activity.duration_minutes) }} (informational)</template>
                            </p>
                        </li>
                    </ul>
                </div>
            </section>
        </div>

        <ConfirmDialog
            v-model="confirmTimeOut"
            title="Time out now?"
            :message="active ? `Your session started at ${formatTime(active.time_in_at, tz)}. The server will record the time out and calculate your rendered minutes.` : ''"
            confirm-label="Time out"
            tone="danger"
            :loading="acting"
            @confirm="timeOut"
        />
    </div>
</template>
