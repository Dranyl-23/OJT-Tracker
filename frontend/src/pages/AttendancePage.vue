<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Coffee, Info, Play, Square, Timer } from '@lucide/vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import LoadingState from '@/components/LoadingState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { attendanceApi } from '@/services/endpoints';
import { errorMessage } from '@/services/api';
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
        ui.success(typeof successMessage === 'function' ? successMessage(response) : successMessage);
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

function timeOut() {
    runAction(
        () => attendanceApi.timeOut(),
        (response) => `Timed out. Rendered time recorded: ${minutesToHM(response.data.data.rendered_minutes)}.`,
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
        <PageHeader title="Attendance" subtitle="Time in and out with server timestamps. Breaks follow your active OJT policy." />

        <LoadingState v-if="loading" label="Checking your duty status…" />

        <div v-else-if="error" class="card">
            <ErrorState :message="error" @retry="load" />
        </div>

        <div v-else class="space-y-6">
            <!-- Active session / Time in -->
            <section class="card overflow-hidden">
                <div v-if="active" class="card-pad">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="badge badge-emerald">
                                    <span class="size-1.5 animate-pulse rounded-full bg-emerald-500" aria-hidden="true"></span>
                                    On duty
                                </span>
                                <span v-if="active.is_late" class="badge badge-amber">Late arrival</span>
                                <span v-if="openBreak" class="badge badge-amber">
                                    <Coffee class="size-3.5" aria-hidden="true" />
                                    On break
                                </span>
                            </div>
                            <p class="mt-4 text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">
                                Elapsed since time in
                            </p>
                            <p class="mt-1 font-mono text-4xl font-semibold tracking-tight text-slate-900 tabular-nums sm:text-5xl dark:text-white">
                                {{ formatElapsed(elapsedSeconds) }}
                            </p>
                            <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">
                                Timed in at <strong class="text-slate-700 dark:text-slate-200">{{ formatTime(active.time_in_at, tz) }}</strong>
                                · {{ todayLabel }} · {{ tz }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                This clock is a display preview. Rendered minutes are calculated and stored by the server on time out.
                            </p>
                        </div>

                        <div class="flex w-full flex-col gap-2 sm:w-auto sm:min-w-48">
                            <button
                                v-if="manualBreaks && !openBreak"
                                type="button"
                                class="btn btn-secondary btn-lg"
                                :disabled="acting"
                                @click="startBreak"
                            >
                                <Coffee class="size-4" aria-hidden="true" />
                                Start break
                            </button>
                            <button
                                v-if="manualBreaks && openBreak"
                                type="button"
                                class="btn btn-success btn-lg"
                                :disabled="acting"
                                @click="endBreak"
                            >
                                <Play class="size-4" aria-hidden="true" />
                                End break ({{ formatElapsed(openBreakSeconds) }})
                            </button>
                            <button
                                type="button"
                                class="btn btn-danger btn-lg"
                                :disabled="acting"
                                @click="confirmingTimeOut = true"
                            >
                                <Square class="size-4" aria-hidden="true" />
                                {{ acting ? 'Please wait…' : 'Time out' }}
                            </button>
                        </div>
                    </div>

                    <!-- Policy notes on breaks -->
                    <div class="mt-6 flex items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs leading-relaxed text-slate-600 dark:border-slate-800 dark:bg-slate-950/50 dark:text-slate-300">
                        <Info class="mt-0.5 size-4 shrink-0 text-slate-400" aria-hidden="true" />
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
                    <div v-if="manualBreaks && active.breaks?.length" class="mt-5">
                        <h2 class="text-sm font-semibold text-slate-800 dark:text-slate-200">Breaks this session</h2>
                        <ul class="mt-2 divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                            <li v-for="item in active.breaks" :key="item.id" class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                                <span class="text-slate-600 dark:text-slate-300">
                                    {{ formatTime(item.break_start_at, tz) }}
                                    <template v-if="item.break_end_at">– {{ formatTime(item.break_end_at, tz) }}</template>
                                    <template v-else>· in progress</template>
                                </span>
                                <span class="font-semibold text-slate-800 tabular-nums dark:text-slate-100">
                                    {{ item.is_open ? '—' : minutesToShort(item.minutes) }}
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>

                <div v-else class="card-pad">
                    <div class="flex flex-col items-start gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <span class="badge badge-slate">
                                <span class="size-1.5 rounded-full bg-slate-400" aria-hidden="true"></span>
                                Off duty
                            </span>
                            <h2 class="mt-4 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">You have no active duty session</h2>
                            <p class="mt-1 max-w-xl text-sm text-slate-500 dark:text-slate-400">
                                Timing in records the current server time and opens a session. You can only have one active session at a time.
                            </p>
                            <p v-if="policy" class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                Active policy v{{ policy.version }} · required {{ minutesToHM(policy.required_minutes) }} · break policy:
                                <template v-if="policy.break_policy === 'fixed'">fixed {{ policy.fixed_break_minutes }} min</template>
                                <template v-else-if="policy.break_policy === 'manual'">manual breaks</template>
                                <template v-else>none</template>
                            </p>
                        </div>
                        <button type="button" class="btn btn-primary btn-lg w-full shrink-0 sm:w-auto" :disabled="acting" @click="timeIn">
                            <Play class="size-4" aria-hidden="true" />
                            {{ acting ? 'Timing in…' : 'Time in now' }}
                        </button>
                    </div>
                </div>
            </section>

            <!-- Today's sessions -->
            <section class="card">
                <div class="flex items-center justify-between gap-3 px-5 pt-5 sm:px-6">
                    <div>
                        <h2 class="card-title">Today's sessions</h2>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ todayLabel }} · times shown in {{ tz }}</p>
                    </div>
                    <Timer class="size-5 text-slate-400" aria-hidden="true" />
                </div>

                <EmptyState
                    v-if="todayRecords.length === 0"
                    title="Nothing recorded today yet"
                    description="Your sessions for today will be listed here after you time in."
                />

                <ul v-else class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                    <li v-for="record in todayRecords" :key="record.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 sm:px-6">
                        <div>
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">
                                {{ formatTime(record.time_in_at, tz) }}
                                <template v-if="record.time_out_at"> – {{ formatTime(record.time_out_at, tz) }}</template>
                                <template v-else> · in progress</template>
                            </p>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                <template v-if="record.status === 'completed'">
                                    Gross {{ minutesToShort(record.gross_minutes) }} · break {{ minutesToShort(record.break_minutes) }}
                                </template>
                                <template v-else>Session is open. Rendered time is calculated when you time out.</template>
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span v-if="record.is_late" class="badge badge-amber">Late</span>
                            <span v-if="record.is_self_corrected" class="badge badge-sky">Self-corrected</span>
                            <span v-if="record.status === 'open'" class="badge badge-emerald">Active</span>
                            <span v-else class="text-sm font-semibold text-slate-800 tabular-nums dark:text-slate-100">
                                {{ minutesToHM(record.rendered_minutes) }} rendered
                            </span>
                        </div>
                    </li>
                </ul>
            </section>
        </div>

        <ConfirmDialog
            v-model="confirmingTimeOut"
            title="Time out now?"
            :message="active ? `Your session started at ${formatTime(active.time_in_at, tz)}. Timing out ends this session and the server will calculate your rendered minutes using policy v${active.policy_version ?? policy?.version ?? ''}.` : ''"
            confirm-label="Time out"
            tone="danger"
            :loading="acting"
            @confirm="timeOut"
        />
    </div>
</template>
