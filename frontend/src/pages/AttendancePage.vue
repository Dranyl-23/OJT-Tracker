<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { BellRing, Coffee, Info, Play, Square, Timer } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import LoadingState from '@/components/LoadingState.vue';
import PageHeader from '@/components/PageHeader.vue';
import TimeOutModal from '@/components/TimeOutModal.vue';
import { attendanceApi } from '@/services/endpoints';
import { errorMessage } from '@/services/api';
import { isSessionOverdue, maybeNotifyOverdueSession } from '@/services/reminders';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import {
    formatDate,
    formatElapsed,
    formatTime,
    minutesToHM,
    minutesToShort,
    todayInZone,
} from '@/utils/format';

const ojt = useOjtStore();
const ui = useUiStore();

const session = ref(null);
const todayRecords = ref([]);
const loading = ref(true);
const error = ref('');
const acting = ref(false);
const confirmingTimeOut = ref(false);
const now = ref(Date.now());
let timer = null;

const tz = computed(() => ojt.timezone);
const policy = computed(() => ojt.policy);
const active = computed(() => session.value);
const openBreak = computed(() => active.value?.breaks?.find((item) => item.is_open) || null);
const manualBreaks = computed(() => policy.value?.break_policy === 'manual');
const sessionOverdue = computed(() => isSessionOverdue(active.value, now.value));

watch([active, sessionOverdue], ([session, overdue]) => {
    if (session && overdue && session.shift_end_at) {
        maybeNotifyOverdueSession(session, formatTime(session.shift_end_at, tz.value));
    }
});

const elapsedSeconds = computed(() => {
    if (!active.value) return 0;
    return Math.max(0, (now.value - new Date(active.value.time_in_at).getTime()) / 1000);
});

const openBreakSeconds = computed(() => {
    if (!openBreak.value) return 0;
    return Math.max(0, (now.value - new Date(openBreak.value.break_start_at).getTime()) / 1000);
});

const todayLabel = computed(() =>
    formatDate(todayInZone(tz.value), { weekday: 'long', month: 'long', day: 'numeric' }),
);

async function load() {
    error.value = '';
    try {
        await ojt.fetchPolicy();
        const today = todayInZone(ojt.timezone);
        const [activeResponse, listResponse] = await Promise.all([
            attendanceApi.active(),
            attendanceApi.list({ from: today, to: today, per_page: 20 }),
        ]);
        session.value = activeResponse.data.data;
        todayRecords.value = [...listResponse.data.data].sort(
            (a, b) => new Date(b.time_in_at) - new Date(a.time_in_at),
        );
    } catch (requestError) {
        error.value = errorMessage(requestError, 'Unable to load your attendance.');
    } finally {
        loading.value = false;
    }
}

async function runAction(action, successMessage) {
    if (acting.value) return;
    acting.value = true;
    try {
        const response = await action();
        const message = typeof successMessage === 'function' ? successMessage(response) : successMessage;
        if (typeof message === 'string' && message) ui.success(message);
        confirmingTimeOut.value = false;
        await load();
    } catch (requestError) {
        confirmingTimeOut.value = false;
        ui.error(errorMessage(requestError, 'The action could not be completed.'));
        await load();
    } finally {
        acting.value = false;
    }
}

function timeIn() {
    runAction(
        () => attendanceApi.timeIn(),
        (response) => `Timed in at ${formatTime(response.data.data.time_in_at, tz.value)}.`,
    );
}

function timeOut(payload = {}) {
    runAction(
        () => attendanceApi.timeOut(payload),
        (response) => {
            const record = response.data.data;
            const loggedActivity = response.data.activity;
            const activityNote = loggedActivity?.title
                ? ` Activity “${loggedActivity.title}” was also linked to this shift.`
                : '';
            ui.notifyDialog({
                tone: 'success',
                title: 'Session completed',
                message: `You timed out at ${formatTime(record.time_out_at, tz.value)}. The server recorded ${minutesToHM(record.rendered_minutes)} of rendered duty time.${activityNote}`,
                confirmLabel: 'Done',
            });
            return null;
        },
    );
}

function startBreak() {
    if (!active.value) return;
    runAction(() => attendanceApi.startBreak(active.value.id), 'Break started. Your session stays open.');
}

function endBreak() {
    if (!openBreak.value) return;
    runAction(() => attendanceApi.endBreak(openBreak.value.id), 'Break ended.');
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
        <PageHeader
            title="Attendance"
            subtitle="Time in and out with server timestamps. Breaks follow your active OJT policy."
        />

        <LoadingState v-if="loading" label="Checking your duty status…" />

        <div v-else-if="error" class="card">
            <ErrorState :message="error" @retry="load" />
        </div>

        <div v-else class="space-y-4 sm:space-y-5">
            <!-- Active session / Time in -->
            <section class="card relative overflow-hidden">
                <div
                    class="glow-warm pointer-events-none absolute -top-28 -right-20 size-80 rounded-full opacity-80 blur-3xl"
                    aria-hidden="true"
                ></div>

                <div v-if="active" class="relative p-5 sm:p-6">
                    <div class="flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="badge badge-emerald">
                                    <span class="size-1.5 animate-pulse rounded-full bg-success" aria-hidden="true"></span>
                                    On duty
                                </span>
                                <span v-if="active.is_late" class="badge badge-amber">Late arrival</span>
                                <span v-if="openBreak" class="badge badge-amber">
                                    <Coffee class="size-3.5" aria-hidden="true" />
                                    On break
                                </span>
                            </div>

                            <p class="eyebrow mt-4">Elapsed since time in</p>
                            <p
                                class="mt-2 text-[clamp(2.5rem,5.4vw,4rem)] leading-none font-medium tracking-[-0.055em] text-fg tabular-nums"
                            >
                                {{ formatElapsed(elapsedSeconds) }}
                            </p>
                            <p class="mt-2.5 text-sm leading-relaxed text-sub">
                                Timed in at
                                <strong class="font-medium text-fg">{{ formatTime(active.time_in_at, tz) }}</strong>
                                <span class="text-mute">·</span> {{ todayLabel }}
                                <span class="text-mute">·</span> {{ tz }}
                            </p>
                            <p class="mt-1.5 max-w-xl text-xs leading-relaxed text-sub">
                                This clock is a display preview. Rendered minutes are calculated and stored by the
                                server on time out.
                            </p>

                            <div
                                v-if="sessionOverdue"
                                class="mt-4 flex max-w-xl items-start gap-2.5 rounded-[14px] border border-warning/35 bg-warning-soft/80 px-3.5 py-2.5 text-xs leading-relaxed text-fg"
                                role="status"
                            >
                                <BellRing class="mt-0.5 size-4 shrink-0 text-warning" aria-hidden="true" />
                                <span>
                                    Scheduled shift ended at
                                    <strong class="font-medium">{{ formatTime(active.shift_end_at, tz) }}</strong>.
                                    Record your Time Out if you are finished for today.
                                </span>
                            </div>
                        </div>

                        <div class="flex w-full shrink-0 flex-col gap-2.5 sm:w-auto sm:min-w-[220px]">
                            <button
                                v-if="manualBreaks && !openBreak"
                                type="button"
                                class="btn btn-secondary btn-lg w-full"
                                :disabled="acting || ojt.isViewingArchived"
                                @click="startBreak"
                            >
                                <Coffee class="size-4" aria-hidden="true" />
                                Start break
                            </button>
                            <button
                                v-if="manualBreaks && openBreak"
                                type="button"
                                class="btn btn-success btn-lg w-full"
                                :disabled="acting || ojt.isViewingArchived"
                                @click="endBreak"
                            >
                                <Play class="size-4" aria-hidden="true" />
                                End break ({{ formatElapsed(openBreakSeconds) }})
                            </button>
                            <button
                                type="button"
                                class="btn btn-danger btn-lg w-full"
                                :disabled="acting || ojt.isViewingArchived"
                                @click="confirmingTimeOut = true"
                            >
                                <Square class="size-3.5" aria-hidden="true" />
                                {{ acting ? 'Please wait…' : 'Time out' }}
                            </button>
                        </div>
                    </div>

                    <!-- Policy notes on breaks -->
                    <div class="notice relative mt-7">
                        <Info class="mt-0.5 size-4 shrink-0 text-mute" :stroke-width="1.75" aria-hidden="true" />
                        <span v-if="policy?.break_policy === 'fixed'">
                            Your policy deducts a fixed break of {{ policy.fixed_break_minutes }} minutes
                            {{ policy.breaks_deductible ? '(unpaid, deducted at time out, capped at session length)' : '(recorded but not deducted)' }}.
                        </span>
                        <span v-else-if="policy?.break_policy === 'none'">
                            Your policy does not deduct any break time. Elapsed time counts in full except rounding.
                        </span>
                        <span v-else>
                            Manual breaks: start and end each break as it happens. Breaks are
                            {{ policy?.breaks_deductible ? 'deducted from rendered minutes at time out' : 'recorded but not deducted from rendered minutes' }}.
                            End an open break before timing out.
                        </span>
                    </div>

                    <!-- Manual break list -->
                    <div v-if="manualBreaks && active.breaks?.length" class="relative mt-6">
                        <h2 class="text-sm font-medium text-fg">Breaks this session</h2>
                        <ul class="mt-3 divide-y divide-line overflow-hidden rounded-[16px] border border-line">
                            <li
                                v-for="item in active.breaks"
                                :key="item.id"
                                class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
                            >
                                <span class="text-sub">
                                    {{ formatTime(item.break_start_at, tz) }}
                                    <template v-if="item.break_end_at">– {{ formatTime(item.break_end_at, tz) }}</template>
                                    <template v-else><span class="text-mute">·</span> in progress</template>
                                </span>
                                <span class="font-medium text-fg tabular-nums">
                                    {{ item.is_open ? '—' : minutesToShort(item.minutes) }}
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>

                <div v-else class="relative p-5 sm:p-6">
                    <div class="flex flex-col items-start gap-6 lg:flex-row lg:items-end lg:justify-between">
                        <div class="max-w-3xl">
                            <span class="badge badge-slate">
                                <span class="size-1.5 rounded-full bg-mute" aria-hidden="true"></span>
                                Off duty
                            </span>
                            <h2
                                class="mt-4 text-[clamp(1.7rem,3vw,2.35rem)] leading-[1.06] font-medium tracking-[-0.045em] text-fg"
                            >
                                You have no active duty session.
                            </h2>
                            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-sub">
                                Timing in records the current server time and opens a session. You can only have one
                                active session at a time.
                            </p>
                            <p v-if="policy" class="mt-3 text-xs leading-relaxed text-sub">
                                Active policy v{{ policy.version }} <span class="text-mute">·</span> required
                                {{ minutesToHM(policy.required_minutes) }} <span class="text-mute">·</span> break policy:
                                <template v-if="policy.break_policy === 'fixed'">fixed {{ policy.fixed_break_minutes }} min</template>
                                <template v-else-if="policy.break_policy === 'manual'">manual breaks</template>
                                <template v-else>none</template>
                            </p>
                        </div>
                        <button
                            type="button"
                            class="btn btn-primary btn-lg w-full shrink-0 sm:w-auto"
                            :disabled="acting || ojt.isViewingArchived"
                            @click="timeIn"
                        >
                            <Play class="size-4" aria-hidden="true" />
                            {{ ojt.isViewingArchived ? 'Archived term (read-only)' : acting ? 'Timing in…' : 'Time in now' }}
                        </button>
                    </div>
                </div>
            </section>

            <!-- Today's sessions -->
            <section class="card overflow-hidden">
                <div class="flex items-center justify-between gap-3 px-5 py-4 sm:px-6">
                    <div>
                        <h2 class="card-title">Today's sessions</h2>
                        <p class="mt-0.5 text-xs text-sub">{{ todayLabel }} <span class="text-mute">·</span> times shown in {{ tz }}</p>
                    </div>
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface/70 text-sub">
                        <Timer class="size-[17px]" :stroke-width="1.75" aria-hidden="true" />
                    </span>
                </div>

                <EmptyState
                    v-if="todayRecords.length === 0"
                    title="Nothing recorded today yet"
                    description="Your sessions for today will be listed here after you time in."
                />

                <ul v-else class="divide-y divide-line border-t border-line">
                    <li
                        v-for="record in todayRecords"
                        :key="record.id"
                        class="flex flex-wrap items-center justify-between gap-4 px-5 py-3.5 transition hover:bg-surface/30 sm:px-6"
                    >
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-fg">
                                {{ formatTime(record.time_in_at, tz) }}
                                <template v-if="record.time_out_at"> – {{ formatTime(record.time_out_at, tz) }}</template>
                                <template v-else><span class="text-mute">·</span> in progress</template>
                            </p>
                            <p class="mt-1 text-xs leading-relaxed text-sub">
                                <template v-if="record.status === 'completed'">
                                    Gross {{ minutesToShort(record.gross_minutes) }} <span class="text-mute">·</span> break
                                    {{ minutesToShort(record.break_minutes) }}
                                </template>
                                <template v-else>Session is open. Rendered time is calculated when you time out.</template>
                            </p>
                        </div>
                        <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                            <span v-if="record.is_late" class="badge badge-amber">Late</span>
                            <span v-if="record.is_self_corrected" class="badge badge-sky">Self-corrected</span>
                            <span v-if="record.status === 'open'" class="badge badge-emerald">Active</span>
                            <span v-else class="text-sm font-medium text-fg tabular-nums">
                                {{ minutesToHM(record.rendered_minutes) }} rendered
                            </span>
                        </div>
                    </li>
                </ul>
            </section>
        </div>

        <TimeOutModal
            v-model="confirmingTimeOut"
            :session-summary="active ? `Your session started at ${formatTime(active.time_in_at, tz)}. Timing out ends this session and the server will calculate your rendered minutes using policy v${active.policy_version ?? policy?.version ?? ''}.` : ''"
            :loading="acting"
            @confirm="timeOut"
        />
    </div>
</template>
