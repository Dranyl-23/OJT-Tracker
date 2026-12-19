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
        const record = response.data.data;
        confirmTimeOut.value = false;
        ui.notifyDialog({
            tone: 'success',
            title: 'Session completed',
            message: `You timed out at ${formatTime(record.time_out_at, tz.value)}. The server recorded ${minutesToHM(record.rendered_minutes)} of rendered duty time.`,
            confirmLabel: 'Done',
        });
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
        <div class="mb-8 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1
                    class="text-[clamp(2.15rem,4.2vw,3.35rem)] leading-[1.03] font-medium tracking-[-0.052em] text-fg"
                >
                    <span class="block">{{ greeting }},</span>
                    {{ auth.firstName || 'there' }}.
                </h1>
                <p class="mt-3 text-sm leading-relaxed text-sub sm:text-[15px]">
                    Here is where your OJT hours stand today.
                </p>
            </div>
            <RouterLink
                v-if="data?.policy"
                :to="{ name: 'settings' }"
                class="inline-flex w-fit items-center gap-2 self-start rounded-full border border-line bg-card px-4 py-2 text-xs font-medium text-sub transition hover:bg-surface hover:text-fg sm:self-auto"
            >
                Policy v{{ data.policy.version }}
                <span class="text-mute">·</span>
                {{ data.policy.timezone }}
            </RouterLink>
        </div>

        <LoadingState v-if="loading && !data" label="Loading your dashboard…" />

        <div v-else-if="error && !data" class="card">
            <ErrorState :message="error" @retry="load" />
        </div>

        <div v-else-if="data" class="space-y-6">
            <!-- Primary status & action -->
            <section class="card relative overflow-hidden" aria-labelledby="duty-status-heading">
                <div
                    class="pointer-events-none absolute -top-28 -right-20 size-80 rounded-full opacity-80 blur-3xl"
                    style="background: radial-gradient(circle, var(--glow-warm), transparent 65%)"
                    aria-hidden="true"
                ></div>
                <div class="relative grid gap-0 lg:grid-cols-[1.18fr_0.82fr]">
                    <div class="p-6 sm:p-8">
                        <p id="duty-status-heading" class="eyebrow">Current duty status</p>

                        <div v-if="active" class="mt-5">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <span class="badge badge-emerald">
                                    <span class="size-1.5 animate-pulse rounded-full bg-success" aria-hidden="true"></span>
                                    On duty
                                </span>
                                <span v-if="openBreak" class="badge badge-amber">
                                    <Coffee class="size-3.5" aria-hidden="true" />
                                    On break since {{ formatTime(openBreak.break_start_at, tz) }}
                                </span>
                            </div>
                            <p class="mt-5 text-sm text-sub">
                                Timed in at <strong class="font-medium text-fg">{{ formatTime(active.time_in_at, tz) }}</strong>
                                on {{ formatDate(active.attendance_date) }}.
                            </p>
                            <p
                                class="mt-2 text-[clamp(2.8rem,6vw,4.6rem)] leading-none font-medium tracking-[-0.055em] text-fg tabular-nums"
                            >
                                {{ formatElapsed(elapsedSeconds) }}
                            </p>
                            <p class="mt-3 max-w-md text-xs leading-relaxed text-sub">
                                Elapsed since time in (display preview). Final rendered hours are calculated by the
                                server when you time out.
                            </p>

                            <div class="mt-7 flex flex-wrap gap-2.5">
                                <RouterLink :to="{ name: 'attendance' }" class="btn btn-primary">
                                    Open attendance
                                    <ArrowRight class="size-4" aria-hidden="true" />
                                </RouterLink>
                                <button type="button" class="btn btn-secondary" :disabled="acting" @click="confirmTimeOut = true">
                                    <Square class="size-3.5" aria-hidden="true" />
                                    Time out
                                </button>
                            </div>
                        </div>

                        <div v-else class="mt-5">
                            <span class="badge badge-slate">
                                <span class="size-1.5 rounded-full bg-mute" aria-hidden="true"></span>
                                Off duty
                            </span>
                            <h2
                                class="mt-5 max-w-lg text-[clamp(1.9rem,3.5vw,2.75rem)] leading-[1.05] font-medium tracking-[-0.048em] text-fg"
                            >
                                Ready to start your duty?
                            </h2>
                            <p class="mt-3 max-w-md text-sm leading-relaxed text-sub">
                                Time in uses the server clock — the start time is recorded for you, not typed.
                            </p>
                            <div class="mt-7 flex flex-wrap gap-2.5">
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

                    <div class="relative border-t border-line bg-surface/35 p-6 sm:p-8 lg:border-t-0 lg:border-l">
                        <p class="eyebrow">Today</p>
                        <p
                            class="mt-4 text-[clamp(2.4rem,4.2vw,3.35rem)] leading-none font-medium tracking-[-0.05em] text-fg tabular-nums"
                        >
                            {{ minutesToHM(data.today.rendered_minutes) }}
                        </p>
                        <p class="mt-3 text-sm leading-relaxed text-sub">
                            Completed rendered time on
                            {{ formatDate(data.today.date, { weekday: 'short', month: 'short', day: 'numeric' }) }}
                            <span class="text-mute">·</span>
                            {{ data.today.sessions }} session{{ data.today.sessions === 1 ? '' : 's' }}
                        </p>

                        <dl class="mt-6 divide-y divide-line border-t border-line text-sm">
                            <div class="flex items-center justify-between gap-3 py-3">
                                <dt class="text-sub">Shift</dt>
                                <dd class="text-right font-medium text-fg">
                                    <template v-if="data.policy.shift_start && data.policy.shift_end">
                                        {{ data.policy.shift_start }} – {{ data.policy.shift_end }}
                                    </template>
                                    <template v-else>Not set</template>
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-3">
                                <dt class="text-sub">Break policy</dt>
                                <dd class="text-right font-medium text-fg">
                                    {{
                                        data.policy.break_policy === 'none'
                                            ? 'No breaks'
                                            : data.policy.break_policy === 'fixed'
                                              ? `Fixed ${data.policy.fixed_break_minutes} min`
                                              : 'Manual breaks'
                                    }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-3">
                                <dt class="text-sub">Verification</dt>
                                <dd class="text-right font-medium text-fg">Personal · unverified</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </section>

            <!-- Hour totals ledger -->
            <section
                class="overflow-hidden rounded-[24px] border border-line bg-line shadow-[var(--card-shadow)]"
                aria-label="Hour totals"
            >
                <div class="grid grid-cols-2 gap-px xl:grid-cols-4">
                    <div class="bg-card p-5 sm:p-6">
                        <p class="stat-label">Required</p>
                        <p class="mt-4 text-[clamp(1.65rem,2.5vw,2.15rem)] leading-none font-medium tracking-[-0.045em] text-fg tabular-nums">
                            {{ minutesToHM(progress.required_minutes) }}
                        </p>
                        <p class="mt-3 text-xs leading-relaxed text-sub">
                            Target for policy v{{ data.policy.version }}
                        </p>
                    </div>
                    <div class="bg-card p-5 sm:p-6">
                        <p class="stat-label">Rendered</p>
                        <p class="mt-4 text-[clamp(1.65rem,2.5vw,2.15rem)] leading-none font-medium tracking-[-0.045em] text-accent tabular-nums">
                            {{ minutesToHM(progress.rendered_minutes) }}
                        </p>
                        <p class="mt-3 text-xs leading-relaxed text-sub">
                            {{ progress.sessions }} completed session{{ progress.sessions === 1 ? '' : 's' }}
                        </p>
                    </div>
                    <div class="bg-card p-5 sm:p-6">
                        <p class="stat-label">Remaining</p>
                        <p class="mt-4 text-[clamp(1.65rem,2.5vw,2.15rem)] leading-none font-medium tracking-[-0.045em] text-fg tabular-nums">
                            {{ minutesToHM(progress.remaining_minutes) }}
                        </p>
                        <p class="mt-3 text-xs leading-relaxed text-sub">Never shown below zero</p>
                    </div>
                    <div class="bg-card p-5 sm:p-6">
                        <p class="stat-label">Beyond requirement</p>
                        <p
                            class="mt-4 text-[clamp(1.65rem,2.5vw,2.15rem)] leading-none font-medium tracking-[-0.045em] tabular-nums"
                            :class="progress.excess_minutes > 0 ? 'text-success' : 'text-fg'"
                        >
                            {{ progress.excess_minutes > 0 ? minutesToHM(progress.excess_minutes) : '—' }}
                        </p>
                        <p class="mt-3 text-xs leading-relaxed text-sub">Shown separately, not subtracted</p>
                    </div>
                </div>
            </section>

            <!-- Progress + estimate -->
            <section class="grid gap-6 xl:grid-cols-2">
                <div class="card card-pad">
                    <h2 class="card-title">Progress toward required hours</h2>
                    <p class="mt-1 text-xs text-sub">Rendered time compared with your policy requirement.</p>

                    <div class="mt-7 flex flex-col items-center gap-7 sm:flex-row">
                        <ProgressRing :value="progress.progress_percent" :size="148" :stroke="11">
                            <span class="text-[2rem] leading-none font-medium tracking-[-0.045em] text-fg tabular-nums">
                                {{ percentLabel }}
                            </span>
                            <span class="mt-1.5 text-[10.5px] font-medium tracking-[0.12em] text-sub uppercase">
                                completed
                            </span>
                        </ProgressRing>

                        <dl class="w-full flex-1 divide-y divide-line border-y border-line text-sm">
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="text-sub">Regular rendered</dt>
                                <dd class="font-medium text-fg">{{ minutesToHM(progress.regular_minutes) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="text-sub">Overtime</dt>
                                <dd class="font-medium text-fg">{{ minutesToHM(progress.overtime_minutes) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="text-sub">Breaks deducted</dt>
                                <dd class="font-medium text-fg">{{ minutesToHM(progress.break_minutes) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="text-sub">Late arrivals</dt>
                                <dd class="font-medium text-fg">{{ progress.late_sessions }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="text-sub">Self-corrected records</dt>
                                <dd class="font-medium text-fg">{{ progress.self_corrected_sessions }}</dd>
                            </div>
                        </dl>
                    </div>

                    <p class="mt-5 flex items-start gap-2 border-t border-line pt-4 text-xs leading-relaxed text-sub">
                        <Info class="mt-0.5 size-3.5 shrink-0 text-mute" :stroke-width="1.75" aria-hidden="true" />
                        <span>
                            All totals are calculated by the server from completed sessions using each record's own
                            policy version. Open sessions never count.
                        </span>
                    </p>
                </div>

                <div class="card card-pad">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="card-title">Completion estimate</h2>
                            <p class="mt-1 text-xs text-sub">A projection from your remaining hours and schedule.</p>
                        </div>
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-surface/70 text-sub">
                            <CalendarClock class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                        </span>
                    </div>

                    <div v-if="estimate?.already_met" class="mt-7 rounded-[18px] border border-line bg-surface/50 p-5">
                        <p class="text-[1.5rem] leading-tight font-medium tracking-[-0.035em] text-success">
                            Requirement already met
                        </p>
                        <p class="mt-2 text-sm leading-relaxed text-sub">
                            You have rendered {{ minutesToHM(progress.rendered_minutes) }} of
                            {{ minutesToHM(progress.required_minutes) }}.
                        </p>
                    </div>

                    <div v-else-if="estimate?.available" class="mt-6">
                        <p class="eyebrow">Projected completion</p>
                        <p class="mt-2 text-[clamp(1.75rem,3vw,2.4rem)] leading-[1.1] font-medium tracking-[-0.04em] text-fg">
                            {{ formatDateLong(estimate.projected_date) }}
                        </p>
                        <p class="mt-2 text-sm leading-relaxed text-sub">
                            {{ estimate.workdays_needed }} scheduled working day{{ estimate.workdays_needed === 1 ? '' : 's' }}
                            × {{ minutesToHM(estimate.minutes_per_day) }} per day
                        </p>
                        <ul class="mt-5 space-y-2 border-t border-line pt-4 text-xs leading-relaxed text-sub">
                            <li v-for="(assumption, index) in estimate.assumptions" :key="index" class="flex items-start gap-2.5">
                                <span class="mt-[7px] size-1 shrink-0 rounded-full bg-mute" aria-hidden="true"></span>
                                <span>{{ assumption }}</span>
                            </li>
                        </ul>
                    </div>

                    <div v-else class="mt-6 rounded-[18px] border border-line bg-surface/50 p-5">
                        <p class="text-sm leading-relaxed text-sub">{{ estimate?.reason }}</p>
                        <RouterLink :to="{ name: 'settings' }" class="btn btn-secondary btn-sm mt-4">
                            Update schedule in Settings
                            <ArrowRight class="size-3.5" aria-hidden="true" />
                        </RouterLink>
                    </div>
                </div>
            </section>

            <!-- Recent records & activities -->
            <section class="grid gap-6 xl:grid-cols-[1.15fr_0.85fr]">
                <div class="card overflow-hidden">
                    <div class="flex items-center justify-between gap-3 px-5 py-5 sm:px-7">
                        <h2 class="card-title">Recent attendance</h2>
                        <RouterLink
                            :to="{ name: 'history' }"
                            class="text-xs font-medium text-sub underline decoration-line underline-offset-4 transition hover:text-fg hover:decoration-fg"
                        >
                            View all
                        </RouterLink>
                    </div>

                    <EmptyState
                        v-if="data.recent_records.length === 0"
                        title="No duty sessions yet"
                        description="When you time in for your first duty day, it will appear here."
                    >
                        <template #icon><Clock class="size-6" aria-hidden="true" /></template>
                    </EmptyState>

                    <ul v-else class="divide-y divide-line border-t border-line">
                        <li
                            v-for="record in data.recent_records"
                            :key="record.id"
                            class="flex items-center justify-between gap-4 px-5 py-4 transition hover:bg-surface/30 sm:px-7"
                        >
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-fg">{{ formatDate(record.attendance_date) }}</p>
                                <p class="mt-1 text-xs text-sub">
                                    {{ formatTime(record.time_in_at, tz) }}
                                    <template v-if="record.time_out_at">– {{ formatTime(record.time_out_at, tz) }}</template>
                                    <template v-else><span class="text-mute">·</span> in progress</template>
                                </p>
                            </div>
                            <div class="flex shrink-0 flex-wrap items-center justify-end gap-1.5">
                                <span v-if="record.is_late" class="badge badge-amber">Late</span>
                                <span v-if="record.is_self_corrected" class="badge badge-sky">Self-corrected</span>
                                <span v-if="record.status === 'open'" class="badge badge-emerald">Active</span>
                                <span v-else class="text-sm font-medium text-fg tabular-nums">
                                    {{ minutesToHM(record.rendered_minutes) }}
                                </span>
                            </div>
                        </li>
                    </ul>
                </div>

                <div class="card overflow-hidden">
                    <div class="flex items-center justify-between gap-3 px-5 py-5 sm:px-7">
                        <h2 class="card-title">Recent activities</h2>
                        <RouterLink
                            :to="{ name: 'activities' }"
                            class="text-xs font-medium text-sub underline decoration-line underline-offset-4 transition hover:text-fg hover:decoration-fg"
                        >
                            View all
                        </RouterLink>
                    </div>

                    <EmptyState
                        v-if="data.recent_activities.length === 0"
                        title="No activities logged"
                        description="Document what you worked on each day. Activity logs never add duty hours."
                    >
                        <template #icon><NotebookPen class="size-6" aria-hidden="true" /></template>
                        <template #action>
                            <RouterLink :to="{ name: 'activities' }" class="btn btn-secondary btn-sm">
                                Log an activity
                            </RouterLink>
                        </template>
                    </EmptyState>

                    <ul v-else class="divide-y divide-line border-t border-line">
                        <li
                            v-for="activity in data.recent_activities"
                            :key="activity.id"
                            class="px-5 py-4 transition hover:bg-surface/30 sm:px-7"
                        >
                            <p class="truncate text-sm font-medium text-fg">{{ activity.title }}</p>
                            <p class="mt-1 text-xs text-sub">
                                {{ formatShortDate(activity.log_date) }}
                                <template v-if="activity.duration_minutes">
                                    <span class="text-mute">·</span> {{ minutesToHM(activity.duration_minutes) }} (informational)
                                </template>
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
