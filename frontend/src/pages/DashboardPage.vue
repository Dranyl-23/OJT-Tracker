<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { BellRing, X } from '@lucide/vue';
import AnalyticsCharts from '@/components/AnalyticsCharts.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import OnboardingWizard from '@/components/OnboardingWizard.vue';
import ProgressRing from '@/components/ProgressRing.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import TimeOutModal from '@/components/TimeOutModal.vue';
import { attendanceApi, dashboardApi } from '@/services/endpoints';
import { errorMessage } from '@/services/api';
import { isSessionOverdue, maybeNotifyOverdueSession } from '@/services/reminders';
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

const router = useRouter();
const auth = useAuthStore();
const ojt = useOjtStore();
const ui = useUiStore();

const data = ref(null);
const loading = ref(true);
const error = ref('');
const acting = ref(false);
const confirmTimeOut = ref(false);
const reviewPromptDismissed = ref(false);
const wizardLatched = ref(false);
const now = ref(Date.now());
let timer = null;

function reviewPromptKey() {
    return `ojt-review-prompt-dismissed:${auth.user?.id || 'guest'}`;
}

function syncReviewPromptState() {
    try {
        reviewPromptDismissed.value = window.localStorage.getItem(reviewPromptKey()) === '1';
    } catch {
        reviewPromptDismissed.value = false;
    }
}

function dismissReviewPrompt() {
    reviewPromptDismissed.value = true;
    try {
        window.localStorage.setItem(reviewPromptKey(), '1');
    } catch {
        // Storage unavailable.
    }
}

const active = computed(() => data.value?.active_session || null);
const progress = computed(() => data.value?.progress || null);
const estimate = computed(() => data.value?.estimate || null);
const tz = computed(() => data.value?.policy?.timezone || ojt.timezone);

const shouldOfferOnboarding = computed(() =>
    Boolean(
        auth.user &&
            !auth.user.onboarding_completed &&
            data.value &&
            (data.value.progress?.sessions ?? 0) === 0 &&
            !active.value &&
            (data.value.policy?.version ?? 1) === 1 &&
            !ojt.isViewingArchived,
    ),
);

watch(
    shouldOfferOnboarding,
    (ready) => {
        if (ready) wizardLatched.value = true;
    },
    { immediate: true },
);

const showOnboarding = computed(() => !ojt.isViewingArchived && (wizardLatched.value || shouldOfferOnboarding.value));

function onOnboardingCompleted() {
    wizardLatched.value = false;
    load();
}

const showReviewPrompt = computed(() =>
    Boolean(
        data.value &&
            (data.value.progress?.sessions ?? 0) >= 1 &&
            !data.value.has_review &&
            !reviewPromptDismissed.value &&
            !showOnboarding.value &&
            !ojt.isViewingArchived,
    ),
);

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
const sessionOverdue = computed(() => isSessionOverdue(active.value, now.value));

watch([active, sessionOverdue], ([session, overdue]) => {
    if (session && overdue && session.shift_end_at) {
        maybeNotifyOverdueSession(session, formatTime(session.shift_end_at, tz.value), () => {
            router.push({ name: 'attendance' });
        });
    }
});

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
        wizardLatched.value = false;
        if (auth.user && !auth.user.onboarding_completed) {
            auth.setUser({ ...auth.user, onboarding_completed: true });
        }
        ui.success(`Timed in at ${formatTime(response.data.data.time_in_at, tz.value)}.`);
        await load();
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Unable to time in.'));
        await load();
    } finally {
        acting.value = false;
    }
}

async function timeOut(payload = {}) {
    if (acting.value) return;
    acting.value = true;
    try {
        const response = await attendanceApi.timeOut(payload);
        const record = response.data.data;
        const loggedActivity = response.data.activity;
        const activityNote = loggedActivity?.title
            ? ` Activity “${loggedActivity.title}” was also linked to this shift.`
            : '';
        confirmTimeOut.value = false;
        ui.notifyDialog({
            tone: 'success',
            title: 'Session completed',
            message: `You timed out at ${formatTime(record.time_out_at, tz.value)}. The server recorded ${minutesToHM(record.rendered_minutes)} of rendered duty time.${activityNote}`,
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
    syncReviewPromptState();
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
        <div class="vp-header mb-5 flex flex-col gap-2.5 sm:mb-6 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="display-title">
                    {{ greeting }}, {{ auth.firstName || 'there' }}.
                </h1>
                <p class="mt-1 text-sm leading-relaxed text-sub">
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

        <SkeletonLoader v-if="loading && !data" variant="dashboard" label="Loading your dashboard…" />

        <div v-else-if="error && !data" class="card">
            <ErrorState :message="error" @retry="load" />
        </div>

        <div v-else-if="data" class="vp-stack flex flex-col gap-4 sm:gap-5">
            <!-- Guided first-time onboarding wizard -->
            <OnboardingWizard v-if="showOnboarding" @policy-saved="load" @completed="onOnboardingCompleted" />

            <!-- Primary status & action -->
            <section class="card relative overflow-hidden" aria-labelledby="duty-status-heading">
                <div
                    class="glow-warm pointer-events-none absolute -top-28 -right-20 size-80 rounded-full opacity-80 blur-3xl"
                    aria-hidden="true"
                ></div>
                <div class="relative grid gap-0 lg:grid-cols-[1.24fr_0.76fr]">
                    <div class="card-pad">
                        <p id="duty-status-heading" class="eyebrow">Current duty status</p>

                        <div v-if="active" class="mt-4">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <span class="badge badge-emerald">On duty</span>
                                <span v-if="openBreak" class="badge badge-amber">
                                    On break since {{ formatTime(openBreak.break_start_at, tz) }}
                                </span>
                            </div>
                            <p class="mt-4 text-sm text-sub">
                                Timed in at <strong class="font-medium text-fg">{{ formatTime(active.time_in_at, tz) }}</strong>
                                on {{ formatDate(active.attendance_date) }}.
                            </p>
                            <p
                                class="mt-2 text-[clamp(2.4rem,4.8vw,3.8rem)] leading-none font-medium tracking-[-0.055em] text-fg tabular-nums"
                            >
                                {{ formatElapsed(elapsedSeconds) }}
                            </p>
                            <p class="mt-2.5 max-w-lg text-xs leading-relaxed text-sub">
                                Elapsed since time in (display preview). Final rendered hours are calculated by the
                                server when you time out.
                            </p>

                            <div
                                v-if="sessionOverdue"
                                class="mt-4 flex items-start gap-2.5 rounded-[14px] border border-warning/35 bg-warning-soft/80 px-3.5 py-2.5 text-xs leading-relaxed text-fg"
                                role="status"
                            >
                                <BellRing class="mt-0.5 size-4 shrink-0 text-warning" aria-hidden="true" />
                                <span>
                                    Your scheduled shift ended at
                                    <strong class="font-medium">{{ formatTime(active.shift_end_at, tz) }}</strong>.
                                    Remember to Time Out once your duty ends.
                                </span>
                            </div>

                            <div class="mt-5 flex flex-wrap gap-2.5">
                                <RouterLink :to="{ name: 'attendance' }" class="btn btn-primary">
                                    Open attendance
                                </RouterLink>
                                <button type="button" class="btn btn-secondary" :disabled="acting" @click="confirmTimeOut = true">
                                    Time out
                                </button>
                            </div>
                        </div>

                        <div v-else class="mt-4">
                            <span class="badge badge-slate">Off duty</span>
                            <h2
                                class="mt-4 max-w-xl text-[clamp(1.65rem,2.6vw,2.25rem)] leading-[1.08] font-medium tracking-[-0.045em] text-fg"
                            >
                                Ready to start your duty?
                            </h2>
                            <p class="mt-2 max-w-lg text-sm leading-relaxed text-sub">
                                Time in uses the server clock — the start time is recorded for you, not typed.
                            </p>
                            <div class="mt-5 flex flex-wrap gap-2.5">
                                <button
                                    type="button"
                                    class="btn btn-primary"
                                    :disabled="acting || ojt.isViewingArchived"
                                    @click="timeIn"
                                >
                                    {{ ojt.isViewingArchived ? 'Archived term' : acting ? 'Timing in…' : 'Time in now' }}
                                </button>
                                <RouterLink :to="{ name: 'attendance' }" class="btn btn-secondary">
                                    Attendance page
                                </RouterLink>
                            </div>
                        </div>
                    </div>

                    <div class="card-pad relative border-t border-line bg-surface/35 lg:border-t-0 lg:border-l">
                        <p class="eyebrow">Today</p>
                        <p
                            class="mt-3 text-[clamp(2rem,3.4vw,2.85rem)] leading-none font-medium tracking-tighter text-fg tabular-nums"
                        >
                            {{ minutesToHM(data.today.rendered_minutes) }}
                        </p>
                        <p class="mt-2 text-sm leading-relaxed text-sub">
                            Completed rendered time on
                            {{ formatDate(data.today.date, { weekday: 'short', month: 'short', day: 'numeric' }) }}
                            <span class="text-mute">·</span>
                            {{ data.today.sessions }} session{{ data.today.sessions === 1 ? '' : 's' }}
                        </p>

                        <dl class="mt-5 divide-y divide-line border-t border-line text-sm">
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="text-sub">Shift</dt>
                                <dd class="text-right font-medium text-fg">
                                    <template v-if="data.policy.shift_start && data.policy.shift_end">
                                        {{ data.policy.shift_start }} – {{ data.policy.shift_end }}
                                    </template>
                                    <template v-else>Not set</template>
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2.5">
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
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="text-sub">Verification</dt>
                                <dd class="text-right font-medium text-fg">Personal · unverified</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </section>

            <!-- Hour totals ledger -->
            <section
                class="overflow-hidden rounded-[22px] border border-line bg-line shadow-(--card-shadow)"
                aria-label="Hour totals"
            >
                <div class="grid grid-cols-2 gap-px xl:grid-cols-4">
                    <div class="bg-card p-4 sm:p-5">
                        <p class="stat-label">Required</p>
                        <p class="mt-3 text-[clamp(1.45rem,2vw,1.95rem)] leading-none font-medium tracking-[-0.045em] text-fg tabular-nums">
                            {{ minutesToHM(progress.required_minutes) }}
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            Target for policy v{{ data.policy.version }}
                        </p>
                    </div>
                    <div class="bg-card p-4 sm:p-5">
                        <p class="stat-label">Rendered</p>
                        <p class="mt-3 text-[clamp(1.45rem,2vw,1.95rem)] leading-none font-medium tracking-[-0.045em] text-accent tabular-nums">
                            {{ minutesToHM(progress.rendered_minutes) }}
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            <template v-if="progress.prior_rendered_minutes > 0">
                                {{ minutesToHM(progress.prior_rendered_minutes) }} prior
                                <span class="text-mute">·</span>
                                {{ minutesToHM(progress.logged_rendered_minutes) }} logged ({{ progress.sessions }} session{{ progress.sessions === 1 ? '' : 's' }})
                            </template>
                            <template v-else>
                                {{ progress.sessions }} completed session{{ progress.sessions === 1 ? '' : 's' }}
                            </template>
                        </p>
                    </div>
                    <div class="bg-card p-4 sm:p-5">
                        <p class="stat-label">Remaining</p>
                        <p class="mt-3 text-[clamp(1.45rem,2vw,1.95rem)] leading-none font-medium tracking-[-0.045em] text-fg tabular-nums">
                            {{ minutesToHM(progress.remaining_minutes) }}
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-sub">Never shown below zero</p>
                    </div>
                    <div class="bg-card p-4 sm:p-5">
                        <p class="stat-label">Beyond requirement</p>
                        <p
                            class="mt-3 text-[clamp(1.45rem,2vw,1.95rem)] leading-none font-medium tracking-[-0.045em] tabular-nums"
                            :class="progress.excess_minutes > 0 ? 'text-success' : 'text-fg'"
                        >
                            {{ progress.excess_minutes > 0 ? minutesToHM(progress.excess_minutes) : '—' }}
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-sub">Shown separately, not subtracted</p>
                    </div>
                </div>
            </section>

            <!-- Progress + estimate -->
            <section class="grid gap-4 sm:gap-5 xl:grid-cols-2">
                <div class="card card-pad">
                    <h2 class="card-title">Progress toward required hours</h2>
                    <p class="mt-1 text-xs text-sub">Rendered time compared with your policy requirement.</p>

                    <div class="mt-5 flex flex-col items-center gap-6 sm:flex-row">
                        <ProgressRing :value="progress.progress_percent" :size="136" :stroke="10">
                            <span class="text-[1.75rem] leading-none font-medium tracking-[-0.045em] text-fg tabular-nums">
                                {{ percentLabel }}
                            </span>
                            <span class="mt-1 text-[10px] font-medium tracking-[0.12em] text-sub uppercase">
                                completed
                            </span>
                        </ProgressRing>

                        <dl class="w-full flex-1 divide-y divide-line border-y border-line text-sm">
                            <div v-if="progress.prior_rendered_minutes > 0" class="flex items-center justify-between gap-3 py-2">
                                <dt class="text-sub">Prior hours (carried over)</dt>
                                <dd class="font-medium text-fg tabular-nums">{{ minutesToHM(progress.prior_rendered_minutes) }}</dd>
                            </div>
                            <div v-if="progress.prior_rendered_minutes > 0" class="flex items-center justify-between gap-3 py-2">
                                <dt class="text-sub">Logged sessions</dt>
                                <dd class="font-medium text-fg tabular-nums">{{ minutesToHM(progress.logged_rendered_minutes) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2">
                                <dt class="text-sub">Regular rendered</dt>
                                <dd class="font-medium text-fg">{{ minutesToHM(progress.regular_minutes) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2">
                                <dt class="text-sub">Overtime</dt>
                                <dd class="font-medium text-fg">{{ minutesToHM(progress.overtime_minutes) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2">
                                <dt class="text-sub">Breaks deducted</dt>
                                <dd class="font-medium text-fg">{{ minutesToHM(progress.break_minutes) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2">
                                <dt class="text-sub">Late arrivals</dt>
                                <dd class="font-medium text-fg">{{ progress.late_sessions }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2">
                                <dt class="text-sub">Self-corrected records</dt>
                                <dd class="font-medium text-fg">{{ progress.self_corrected_sessions }}</dd>
                            </div>
                        </dl>
                    </div>

                    <p class="mt-4 border-t border-line pt-3.5 text-xs leading-relaxed text-sub">
                        <template v-if="progress.prior_rendered_minutes > 0">
                            Total rendered combines your declared prior hours with server-calculated completed sessions.
                            Open sessions never count, and supervisor DTR verification certifies logged sessions only.
                        </template>
                        <template v-else>
                            All totals are calculated by the server from completed sessions using each record's own
                            policy version. Open sessions never count.
                            <template v-if="progress.sessions === 0 && !showOnboarding && !ojt.isViewingArchived">
                                Already logged hours elsewhere?
                                <RouterLink
                                    :to="{ name: 'settings' }"
                                    class="font-medium text-fg underline decoration-line underline-offset-4 transition hover:decoration-fg"
                                >
                                    Add prior hours in Settings
                                </RouterLink>.
                            </template>
                        </template>
                    </p>
                </div>

                <div class="card card-pad">
                    <div>
                        <h2 class="card-title">Completion estimate</h2>
                        <p class="mt-1 text-xs text-sub">A projection from your remaining hours and schedule.</p>
                    </div>

                    <div v-if="estimate?.already_met" class="mt-5 rounded-2xl border border-line bg-surface/50 p-4">
                        <p class="text-[1.4rem] leading-tight font-medium tracking-[-0.035em] text-success">
                            Requirement already met
                        </p>
                        <p class="mt-1.5 text-sm leading-relaxed text-sub">
                            You have rendered {{ minutesToHM(progress.rendered_minutes) }} of
                            {{ minutesToHM(progress.required_minutes) }}.
                        </p>
                    </div>

                    <div v-else-if="estimate?.available" class="mt-5">
                        <p class="eyebrow">Projected completion</p>
                        <p class="mt-1.5 text-[clamp(1.6rem,2.4vw,2.15rem)] leading-[1.1] font-medium tracking-[-0.04em] text-fg">
                            {{ formatDateLong(estimate.projected_date) }}
                        </p>
                        <p class="mt-1.5 text-sm leading-relaxed text-sub">
                            {{ estimate.workdays_needed }} scheduled working day{{ estimate.workdays_needed === 1 ? '' : 's' }}
                            × {{ minutesToHM(estimate.minutes_per_day) }} per day
                        </p>
                        <ul class="mt-4 space-y-1.5 border-t border-line pt-3.5 text-xs leading-relaxed text-sub">
                            <li v-for="(assumption, index) in estimate.assumptions" :key="index" class="flex items-start gap-2.5">
                                <span class="mt-1.75 size-1 shrink-0 rounded-full bg-mute" aria-hidden="true"></span>
                                <span>{{ assumption }}</span>
                            </li>
                        </ul>
                    </div>

                    <div v-else class="mt-5 rounded-2xl border border-line bg-surface/50 p-4">
                        <p class="text-sm leading-relaxed text-sub">{{ estimate?.reason }}</p>
                        <RouterLink :to="{ name: 'settings' }" class="btn btn-secondary btn-sm mt-3.5">
                            Update schedule in Settings
                        </RouterLink>
                    </div>
                </div>
            </section>

            <!-- Interactive analytics charts -->
            <AnalyticsCharts v-if="data.analytics" :analytics="data.analytics" context="dashboard" />

            <!-- Dismissible review nudge (shown after >= 1 completed session if user hasn't reviewed yet) -->
            <section
                v-if="showReviewPrompt"
                class="card flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-5"
                aria-label="Share a review"
            >
                <div class="min-w-0">
                    <p class="text-sm font-medium text-fg">Enjoying OJT Duty Hours Tracker?</p>
                    <p class="mt-0.5 text-xs leading-relaxed text-sub">
                        Share a short review to help incoming interns decide — your email and private records stay hidden.
                    </p>
                </div>
                <div class="flex shrink-0 items-center gap-2 self-end sm:self-center">
                    <RouterLink :to="{ name: 'profile', hash: '#review' }" class="btn btn-secondary btn-sm">
                        Leave a review
                    </RouterLink>
                    <button
                        type="button"
                        class="icon-btn size-8"
                        aria-label="Dismiss review reminder"
                        @click="dismissReviewPrompt"
                    >
                        <X class="size-4" aria-hidden="true" />
                    </button>
                </div>
            </section>

            <!-- Recent records & activities -->
            <section class="grid gap-4 sm:gap-5 xl:grid-cols-[1.15fr_0.85fr]">
                <div class="card overflow-hidden">
                    <div class="flex items-center justify-between gap-3 px-5 py-4 sm:px-6">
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
                    />

                    <ul v-else class="divide-y divide-line border-t border-line">
                        <li
                            v-for="record in data.recent_records"
                            :key="record.id"
                            class="flex items-center justify-between gap-4 px-5 py-3.5 transition hover:bg-surface/30 sm:px-6"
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
                    <div class="flex items-center justify-between gap-3 px-5 py-4 sm:px-6">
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
                            class="px-5 py-3.5 transition hover:bg-surface/30 sm:px-6"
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

        <TimeOutModal
            v-model="confirmTimeOut"
            :session-summary="active ? `Your session started at ${formatTime(active.time_in_at, tz)}. The server will record the time out and calculate your rendered minutes.` : ''"
            :loading="acting"
            @confirm="timeOut"
        />
    </div>
</template>
