<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { Check, History, Info, RotateCcw, Save, ShieldCheck } from '@lucide/vue';
import ErrorState from '@/components/ErrorState.vue';
import LoadingState from '@/components/LoadingState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Spinner from '@/components/Spinner.vue';
import { settingsApi } from '@/services/endpoints';
import { errorMessage, fieldErrors } from '@/services/api';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import {
    formatDate,
    formatDateTime,
    hoursToMinutes,
    minutesToHM,
    minutesToHoursInput,
    minutesToShort,
} from '@/utils/format';

const ojt = useOjtStore();
const ui = useUiStore();

const DAYS = [
    { value: 1, label: 'Mon' },
    { value: 2, label: 'Tue' },
    { value: 3, label: 'Wed' },
    { value: 4, label: 'Thu' },
    { value: 5, label: 'Fri' },
    { value: 6, label: 'Sat' },
    { value: 7, label: 'Sun' },
];

const BREAK_POLICIES = [
    { value: 'none', label: 'No breaks', hint: 'No break time is deducted from elapsed duty time.' },
    { value: 'fixed', label: 'Fixed break', hint: 'A fixed number of break minutes is deducted from each completed session.' },
    { value: 'manual', label: 'Manual breaks', hint: 'Only breaks started and ended on the attendance page are deducted.' },
];

const ROUNDING_MODES = [
    { value: 'none', label: 'No rounding' },
    { value: 'floor', label: 'Round down (floor)' },
    { value: 'nearest', label: 'Round to nearest' },
    { value: 'ceiling', label: 'Round up (ceiling)' },
];

const FALLBACK_ZONES = [
    'Asia/Manila',
    'Asia/Singapore',
    'Asia/Hong_Kong',
    'Asia/Tokyo',
    'Asia/Seoul',
    'Asia/Kolkata',
    'Asia/Dubai',
    'Asia/Bangkok',
    'Asia/Jakarta',
    'Australia/Sydney',
    'Pacific/Auckland',
    'Europe/London',
    'Europe/Paris',
    'Europe/Berlin',
    'America/New_York',
    'America/Chicago',
    'America/Denver',
    'America/Los_Angeles',
    'UTC',
];

const active = ref(null);
const history = ref([]);
const loading = ref(true);
const error = ref('');
const saving = ref(false);
const formErrors = ref({});

const form = reactive({
    required_hours: '',
    start_date: '',
    target_end_date: '',
    workdays: [],
    shift_start: '',
    shift_end: '',
    timezone: 'Asia/Manila',
    break_policy: 'fixed',
    fixed_break_minutes: 60,
    breaks_deductible: true,
    grace_minutes: 0,
    rounding_mode: 'none',
    rounding_increment_minutes: 15,
    daily_regular_hours: '8',
    overtime_enabled: false,
});

const tz = computed(() => active.value?.timezone || ojt.timezone);

const timezones = computed(() => {
    let zones = [];
    try {
        if (typeof Intl.supportedValuesOf === 'function') {
            zones = Intl.supportedValuesOf('timeZone');
        }
    } catch {
        zones = [];
    }
    const set = new Set([...(zones.length ? zones : FALLBACK_ZONES), ...FALLBACK_ZONES, active.value?.timezone, form.timezone].filter(Boolean));
    return Array.from(set).sort((a, b) => a.localeCompare(b));
});

const breakHint = computed(() => BREAK_POLICIES.find((item) => item.value === form.break_policy)?.hint || '');
const roundingDisabled = computed(() => form.rounding_mode === 'none');

const breakSummary = (policy) => {
    if (policy.break_policy === 'none') return 'None';
    if (policy.break_policy === 'fixed') {
        return `${policy.breaks_deductible ? 'Fixed ' + policy.fixed_break_minutes + ' min' : 'Fixed ' + policy.fixed_break_minutes + ' min (not deducted)'}`;
    }
    return `Manual${policy.breaks_deductible ? '' : ' (not deductible)'}`;
};

const roundingSummary = (policy) => {
    if (policy.rounding_mode === 'none') return 'None';
    return `${policy.rounding_mode} · ${policy.rounding_increment_minutes} min`;
};

const shiftSummary = (policy) => (policy.shift_start && policy.shift_end ? `${policy.shift_start} – ${policy.shift_end}` : 'Not set');

function workdaySummary(days) {
    const sorted = [...(days || [])].sort((a, b) => a - b);
    return sorted.map((day) => DAYS.find((item) => item.value === day)?.label || day).join(', ') || 'None';
}

function fillForm(policy) {
    form.required_hours = minutesToHoursInput(policy.required_minutes);
    form.start_date = policy.start_date || '';
    form.target_end_date = policy.target_end_date || '';
    form.workdays = [...(policy.workdays || [])].map(Number).sort((a, b) => a - b);
    form.shift_start = policy.shift_start ? policy.shift_start.slice(0, 5) : '';
    form.shift_end = policy.shift_end ? policy.shift_end.slice(0, 5) : '';
    form.timezone = policy.timezone || 'Asia/Manila';
    form.break_policy = policy.break_policy || 'fixed';
    form.fixed_break_minutes = policy.fixed_break_minutes ?? 0;
    form.breaks_deductible = Boolean(policy.breaks_deductible);
    form.grace_minutes = policy.grace_minutes ?? 0;
    form.rounding_mode = policy.rounding_mode || 'none';
    form.rounding_increment_minutes = policy.rounding_increment_minutes ?? 15;
    form.daily_regular_hours = minutesToHoursInput(policy.daily_regular_minutes ?? 480);
    form.overtime_enabled = Boolean(policy.overtime_enabled);
}

function applySettings(data) {
    active.value = data.active;
    history.value = data.history || [];
    ojt.setPolicy(data.active);
}

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const response = await settingsApi.get();
        applySettings(response.data.data);
        fillForm(active.value);
    } catch (requestError) {
        error.value = errorMessage(requestError, 'Unable to load your settings.');
    } finally {
        loading.value = false;
    }
}

function resetForm() {
    if (!active.value) return;
    fillForm(active.value);
    formErrors.value = {};
}

function validate() {
    const errors = {};
    if (!form.start_date) errors.start_date = 'Choose a start date.';
    if (form.workdays.length === 0) errors.workdays = 'Select at least one workday.';
    if (form.target_end_date && form.start_date && form.target_end_date < form.start_date) {
        errors.target_end_date = 'The target end date must be on or after the start date.';
    }
    if ((form.shift_start && !form.shift_end) || (!form.shift_start && form.shift_end)) {
        const message = 'Set both the shift start and shift end, or leave both empty.';
        if (!form.shift_start) errors.shift_start = message;
        if (!form.shift_end) errors.shift_end = message;
    }
    formErrors.value = errors;
    return Object.keys(errors).length === 0;
}

async function save() {
    if (saving.value || !active.value) return;
    if (!validate()) return;

    const payload = {
        required_minutes: hoursToMinutes(form.required_hours),
        start_date: form.start_date,
        target_end_date: form.target_end_date || null,
        workdays: form.workdays.map(Number).sort((a, b) => a - b),
        shift_start: form.shift_start ? form.shift_start.slice(0, 5) : null,
        shift_end: form.shift_end ? form.shift_end.slice(0, 5) : null,
        timezone: form.timezone,
        break_policy: form.break_policy,
        fixed_break_minutes: Number(form.fixed_break_minutes || 0),
        breaks_deductible: Boolean(form.breaks_deductible),
        grace_minutes: Number(form.grace_minutes || 0),
        rounding_mode: form.rounding_mode,
        rounding_increment_minutes: Number(form.rounding_increment_minutes || 15),
        daily_regular_minutes: hoursToMinutes(form.daily_regular_hours),
        overtime_enabled: Boolean(form.overtime_enabled),
    };

    saving.value = true;
    formErrors.value = {};
    try {
        const response = await settingsApi.save(payload);
        applySettings(response.data.data);
        fillForm(active.value);
        const created = Boolean(response.data.meta?.created);
        if (created) {
            ui.success(response.data.meta?.message || 'A new policy version was saved.');
        } else {
            ui.info(response.data.meta?.message || 'No changes detected; the active policy was kept.');
        }
    } catch (requestError) {
        const errors = fieldErrors(requestError);
        if (errors['workdays.0'] && !errors.workdays) errors.workdays = errors['workdays.0'];
        formErrors.value = errors;
        if (Object.keys(errors).length === 0) {
            ui.error(errorMessage(requestError, 'Unable to save your settings.'));
        }
    } finally {
        saving.value = false;
    }
}

onMounted(load);
</script>

<template>
    <div>
        <PageHeader
            title="Settings &amp; policy"
            subtitle="Configure your OJT requirements and working rules. Every change creates a new, immutable policy version."
        />

        <LoadingState v-if="loading && !active" label="Loading your settings…" />

        <div v-else-if="error && !active" class="card">
            <ErrorState :message="error" @retry="load" />
        </div>

        <div v-else-if="active" class="space-y-6">
            <!-- How versioning works -->
            <div class="flex items-start gap-2.5 rounded-xl border border-indigo-200 bg-indigo-50/70 px-4 py-3 text-xs leading-relaxed text-indigo-900 dark:border-indigo-500/30 dark:bg-indigo-500/10 dark:text-indigo-200">
                <ShieldCheck class="mt-0.5 size-4 shrink-0 text-indigo-500 dark:text-indigo-400" aria-hidden="true" />
                <span>
                    You are editing <strong>policy v{{ active.version }}</strong> (active since {{ formatDateTime(active.created_at, tz) }} in {{ tz }}).
                    Saving changed values creates <strong>v{{ active.version + 1 }}</strong> and keeps older versions untouched.
                    Existing attendance records are never recalculated — each record keeps the policy version it was recorded under.
                    Changes apply only to sessions recorded after you save.
                </span>
            </div>

            <form novalidate @submit.prevent="save">
                <div class="grid gap-6 xl:grid-cols-[1.2fr_0.8fr]">
                    <!-- Left: requirement & schedule -->
                    <div class="space-y-6">
                        <section class="card card-pad">
                            <div class="flex items-center gap-2.5">
                                <span class="flex size-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-300">
                                    <Check class="size-4" aria-hidden="true" />
                                </span>
                                <div>
                                    <h2 class="card-title">Requirement &amp; schedule</h2>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">How many hours you need and when you are expected on duty.</p>
                                </div>
                            </div>

                            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="settings-required" class="label">Required OJT hours</label>
                                    <input
                                        id="settings-required"
                                        v-model="form.required_hours"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        class="input"
                                        :class="{ 'input-error': formErrors.required_minutes }"
                                        inputmode="decimal"
                                        required
                                    />
                                    <p v-if="formErrors.required_minutes" class="field-error">{{ formErrors.required_minutes }}</p>
                                    <p v-else class="hint">Default is 486 hours ({{ minutesToHM(active.required_minutes) }} currently).</p>
                                </div>

                                <div>
                                    <label for="settings-daily" class="label">Regular hours per day</label>
                                    <input
                                        id="settings-daily"
                                        v-model="form.daily_regular_hours"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        max="24"
                                        class="input"
                                        :class="{ 'input-error': formErrors.daily_regular_minutes }"
                                        inputmode="decimal"
                                        required
                                    />
                                    <p v-if="formErrors.daily_regular_minutes" class="field-error">{{ formErrors.daily_regular_minutes }}</p>
                                    <p v-else class="hint">Time beyond this in a day counts as overtime only if overtime is enabled.</p>
                                </div>

                                <div>
                                    <label for="settings-start" class="label">OJT start date</label>
                                    <input
                                        id="settings-start"
                                        v-model="form.start_date"
                                        type="date"
                                        class="input"
                                        :class="{ 'input-error': formErrors.start_date }"
                                        required
                                    />
                                    <p v-if="formErrors.start_date" class="field-error">{{ formErrors.start_date }}</p>
                                </div>

                                <div>
                                    <label for="settings-target" class="label">Target end date <span class="font-normal text-slate-400">optional</span></label>
                                    <input
                                        id="settings-target"
                                        v-model="form.target_end_date"
                                        type="date"
                                        class="input"
                                        :class="{ 'input-error': formErrors.target_end_date }"
                                        :min="form.start_date || undefined"
                                    />
                                    <p v-if="formErrors.target_end_date" class="field-error">{{ formErrors.target_end_date }}</p>
                                    <p v-else class="hint">Used for planning. Completion is always based on rendered hours.</p>
                                </div>
                            </div>

                            <fieldset class="mt-5">
                                <legend class="label">Workdays</legend>
                                <div class="flex flex-wrap gap-2">
                                    <label
                                        v-for="day in DAYS"
                                        :key="day.value"
                                        class="flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-sm font-medium transition select-none"
                                        :class="form.workdays.includes(day.value)
                                            ? 'border-indigo-300 bg-indigo-50 text-indigo-700 dark:border-indigo-500/40 dark:bg-indigo-500/15 dark:text-indigo-200'
                                            : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300 dark:hover:bg-slate-800/60'"
                                    >
                                        <input
                                            v-model="form.workdays"
                                            type="checkbox"
                                            :value="day.value"
                                            class="size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-900"
                                        />
                                        {{ day.label }}
                                    </label>
                                </div>
                                <p v-if="formErrors.workdays" class="field-error">{{ formErrors.workdays }}</p>
                                <p v-else class="hint">Scheduled days used for late checks, calendars and completion estimates.</p>
                            </fieldset>

                            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="settings-shift-start" class="label">Shift start <span class="font-normal text-slate-400">optional</span></label>
                                    <input
                                        id="settings-shift-start"
                                        v-model="form.shift_start"
                                        type="time"
                                        class="input"
                                        :class="{ 'input-error': formErrors.shift_start }"
                                    />
                                    <p v-if="formErrors.shift_start" class="field-error">{{ formErrors.shift_start }}</p>
                                </div>
                                <div>
                                    <label for="settings-shift-end" class="label">Shift end <span class="font-normal text-slate-400">optional</span></label>
                                    <input
                                        id="settings-shift-end"
                                        v-model="form.shift_end"
                                        type="time"
                                        class="input"
                                        :class="{ 'input-error': formErrors.shift_end }"
                                    />
                                    <p v-if="formErrors.shift_end" class="field-error">{{ formErrors.shift_end }}</p>
                                </div>
                            </div>
                            <p class="hint">Set both times or leave both empty. Shifts are used to flag late arrivals; they never block timing in or out.</p>

                            <div class="mt-5">
                                <label for="settings-timezone" class="label">Time zone</label>
                                <select
                                    id="settings-timezone"
                                    v-model="form.timezone"
                                    class="input"
                                    :class="{ 'input-error': formErrors.timezone }"
                                >
                                    <option v-for="zone in timezones" :key="zone" :value="zone">{{ zone }}</option>
                                </select>
                                <p v-if="formErrors.timezone" class="field-error">{{ formErrors.timezone }}</p>
                                <p v-else class="hint">All displayed times, business dates and reports follow this time zone. Stored timestamps remain UTC.</p>
                            </div>
                        </section>

                        <section class="card card-pad">
                            <h2 class="card-title">Breaks, grace &amp; rounding</h2>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Rules applied by the server when a session is timed out.</p>

                            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="settings-break-policy" class="label">Break policy</label>
                                    <select
                                        id="settings-break-policy"
                                        v-model="form.break_policy"
                                        class="input"
                                        :class="{ 'input-error': formErrors.break_policy }"
                                    >
                                        <option v-for="option in BREAK_POLICIES" :key="option.value" :value="option.value">{{ option.label }}</option>
                                    </select>
                                    <p v-if="formErrors.break_policy" class="field-error">{{ formErrors.break_policy }}</p>
                                    <p v-else class="hint">{{ breakHint }}</p>
                                </div>

                                <div>
                                    <label for="settings-fixed-break" class="label">Fixed break minutes</label>
                                    <input
                                        id="settings-fixed-break"
                                        v-model="form.fixed_break_minutes"
                                        type="number"
                                        min="0"
                                        max="720"
                                        step="1"
                                        class="input"
                                        :class="{ 'input-error': formErrors.fixed_break_minutes }"
                                    />
                                    <p v-if="formErrors.fixed_break_minutes" class="field-error">{{ formErrors.fixed_break_minutes }}</p>
                                    <p v-else class="hint">Deducted only when the break policy is “Fixed break”. Default: 60 minutes.</p>
                                </div>
                            </div>

                            <label class="mt-4 flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200 px-3.5 py-3 dark:border-slate-800">
                                <input v-model="form.breaks_deductible" type="checkbox" class="mt-0.5 size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-900" />
                                <span>
                                    <span class="block text-sm font-medium text-slate-800 dark:text-slate-100">Breaks reduce rendered duty hours</span>
                                    <span class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">Uncheck only if break time should still count as duty time.</span>
                                </span>
                            </label>

                            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="settings-grace" class="label">Late grace period (minutes)</label>
                                    <input
                                        id="settings-grace"
                                        v-model="form.grace_minutes"
                                        type="number"
                                        min="0"
                                        max="240"
                                        step="1"
                                        class="input"
                                        :class="{ 'input-error': formErrors.grace_minutes }"
                                    />
                                    <p v-if="formErrors.grace_minutes" class="field-error">{{ formErrors.grace_minutes }}</p>
                                    <p v-else class="hint">Time in after shift start + grace is flagged late. 0 = no grace.</p>
                                </div>

                                <div>
                                    <label for="settings-rounding-mode" class="label">Rounding mode</label>
                                    <select
                                        id="settings-rounding-mode"
                                        v-model="form.rounding_mode"
                                        class="input"
                                        :class="{ 'input-error': formErrors.rounding_mode }"
                                    >
                                        <option v-for="option in ROUNDING_MODES" :key="option.value" :value="option.value">{{ option.label }}</option>
                                    </select>
                                    <p v-if="formErrors.rounding_mode" class="field-error">{{ formErrors.rounding_mode }}</p>
                                    <p v-else class="hint">Applied to rendered minutes after break deduction.</p>
                                </div>
                            </div>

                            <div class="mt-4 sm:max-w-[calc(50%-0.5rem)]">
                                <label for="settings-rounding-increment" class="label">Rounding increment (minutes)</label>
                                <input
                                    id="settings-rounding-increment"
                                    v-model="form.rounding_increment_minutes"
                                    type="number"
                                    min="1"
                                    max="120"
                                    step="1"
                                    class="input"
                                    :class="{ 'input-error': formErrors.rounding_increment_minutes }"
                                    :disabled="roundingDisabled"
                                />
                                <p v-if="formErrors.rounding_increment_minutes" class="field-error">{{ formErrors.rounding_increment_minutes }}</p>
                                <p v-else class="hint">{{ roundingDisabled ? 'Ignored while rounding is set to “No rounding”.' : 'Rendered minutes are rounded to a multiple of this value. Default: 15.' }}</p>
                            </div>

                            <label class="mt-5 flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200 px-3.5 py-3 dark:border-slate-800">
                                <input v-model="form.overtime_enabled" type="checkbox" class="mt-0.5 size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-900" />
                                <span>
                                    <span class="block text-sm font-medium text-slate-800 dark:text-slate-100">Track overtime separately</span>
                                    <span class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">When disabled, all rendered minutes count toward your regular required hours.</span>
                                </span>
                            </label>
                        </section>
                    </div>

                    <!-- Right: summary + actions -->
                    <div class="space-y-6">
                        <section class="card card-pad xl:sticky xl:top-6">
                            <h2 class="card-title">Current active policy</h2>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                Version v{{ active.version }} · saved {{ formatDateTime(active.created_at, tz) }}
                            </p>

                            <dl class="mt-5 space-y-2.5 border-t border-slate-200 pt-4 text-sm dark:border-slate-800">
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500 dark:text-slate-400">Required hours</dt>
                                    <dd class="font-semibold text-slate-800 tabular-nums dark:text-slate-100">{{ minutesToHM(active.required_minutes) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500 dark:text-slate-400">Period</dt>
                                    <dd class="text-right font-medium text-slate-800 dark:text-slate-100">
                                        {{ formatDate(active.start_date) }}
                                        <template v-if="active.target_end_date"> → {{ formatDate(active.target_end_date) }}</template>
                                    </dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500 dark:text-slate-400">Workdays</dt>
                                    <dd class="font-medium text-slate-800 dark:text-slate-100">{{ workdaySummary(active.workdays) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500 dark:text-slate-400">Shift</dt>
                                    <dd class="font-medium text-slate-800 dark:text-slate-100">{{ shiftSummary(active) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500 dark:text-slate-400">Time zone</dt>
                                    <dd class="font-medium text-slate-800 dark:text-slate-100">{{ active.timezone }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500 dark:text-slate-400">Breaks</dt>
                                    <dd class="text-right font-medium text-slate-800 dark:text-slate-100">{{ breakSummary(active) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500 dark:text-slate-400">Late grace</dt>
                                    <dd class="font-medium text-slate-800 dark:text-slate-100">{{ active.grace_minutes }} min</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500 dark:text-slate-400">Rounding</dt>
                                    <dd class="font-medium text-slate-800 dark:text-slate-100">{{ roundingSummary(active) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500 dark:text-slate-400">Daily regular</dt>
                                    <dd class="font-medium text-slate-800 dark:text-slate-100">{{ minutesToHM(active.daily_regular_minutes) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500 dark:text-slate-400">Overtime tracking</dt>
                                    <dd class="font-medium text-slate-800 dark:text-slate-100">{{ active.overtime_enabled ? 'Enabled' : 'Disabled' }}</dd>
                                </div>
                            </dl>

                            <div class="mt-6 flex flex-col gap-2.5 border-t border-slate-200 pt-5 dark:border-slate-800">
                                <button type="submit" class="btn btn-primary w-full" :disabled="saving || loading">
                                    <Spinner v-if="saving" />
                                    <Save v-else class="size-4" aria-hidden="true" />
                                    {{ saving ? 'Saving…' : 'Save as new policy version' }}
                                </button>
                                <button type="button" class="btn btn-secondary w-full" :disabled="saving" @click="resetForm">
                                    <RotateCcw class="size-4" aria-hidden="true" />
                                    Reset form to active policy
                                </button>
                                <p class="flex items-start gap-2 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                                    <Info class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                                    <span>If nothing changed, no new version is created. Past sessions keep the policy they were recorded under.</span>
                                </p>
                            </div>
                        </section>
                    </div>
                </div>
            </form>

            <!-- Version history -->
            <section class="card overflow-hidden">
                <div class="flex items-center justify-between gap-3 px-5 py-4 sm:px-6">
                    <div class="flex items-center gap-2.5">
                        <History class="size-5 text-slate-400" aria-hidden="true" />
                        <div>
                            <h2 class="card-title">Policy version history</h2>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                Immutable snapshots, newest first. {{ history.length }} version{{ history.length === 1 ? '' : 's' }}.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[980px]">
                        <thead class="border-y border-slate-200 bg-slate-50/70 dark:border-slate-800 dark:bg-slate-950/40">
                            <tr>
                                <th class="th">Version</th>
                                <th class="th">Saved</th>
                                <th class="th text-right">Required</th>
                                <th class="th">Period</th>
                                <th class="th">Workdays</th>
                                <th class="th">Shift</th>
                                <th class="th">Breaks</th>
                                <th class="th text-right">Grace</th>
                                <th class="th">Rounding</th>
                                <th class="th text-right">Daily regular</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <tr v-for="policy in history" :key="policy.id" :class="policy.id === active.id ? 'bg-indigo-50/40 dark:bg-indigo-500/5' : ''">
                                <td class="td whitespace-nowrap">
                                    <span class="font-semibold text-slate-900 dark:text-slate-100">v{{ policy.version }}</span>
                                    <span v-if="policy.id === active.id" class="badge badge-indigo ml-2">Active</span>
                                </td>
                                <td class="td whitespace-nowrap text-xs">{{ formatDateTime(policy.created_at, policy.timezone || tz) }}</td>
                                <td class="td text-right font-medium tabular-nums">{{ minutesToHM(policy.required_minutes) }}</td>
                                <td class="td whitespace-nowrap text-xs">
                                    {{ formatDate(policy.start_date) }}
                                    <template v-if="policy.target_end_date"><br />→ {{ formatDate(policy.target_end_date) }}</template>
                                </td>
                                <td class="td text-xs">{{ workdaySummary(policy.workdays) }}</td>
                                <td class="td whitespace-nowrap text-xs">{{ shiftSummary(policy) }}<br /><span class="text-slate-400">{{ policy.timezone }}</span></td>
                                <td class="td text-xs">{{ breakSummary(policy) }}</td>
                                <td class="td text-right tabular-nums">{{ policy.grace_minutes }} min</td>
                                <td class="td text-xs">{{ roundingSummary(policy) }}<br /><span class="text-slate-400">OT {{ policy.overtime_enabled ? 'on' : 'off' }}</span></td>
                                <td class="td text-right tabular-nums">{{ minutesToShort(policy.daily_regular_minutes) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</template>
