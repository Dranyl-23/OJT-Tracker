<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { Check } from '@lucide/vue';
import ErrorState from '@/components/ErrorState.vue';
import LoadingState from '@/components/LoadingState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Spinner from '@/components/Spinner.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import UiDatePicker from '@/components/UiDatePicker.vue';
import UiModal from '@/components/UiModal.vue';
import UiRadioGroup from '@/components/UiRadioGroup.vue';
import UiSelect from '@/components/UiSelect.vue';
import UiTimePicker from '@/components/UiTimePicker.vue';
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
const resetConfirmOpen = ref(false);

const termModalOpen = ref(false);
const editingTerm = ref(null);
const termSaving = ref(false);
const termActingId = ref(null);
const termErrors = ref({});
const confirmArchiveTarget = ref(null);
const termForm = reactive({
    name: '',
    code: '',
    company: '',
    supervisor_name: '',
    required_hours: '486',
    prior_hours: 0,
    prior_minutes: 0,
    start_date: '',
    make_active: true,
});

const form = reactive({
    required_hours: '',
    prior_hours: 0,
    prior_minutes: 0,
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

const roundingDisabled = computed(() => form.rounding_mode === 'none');
const timezoneOptions = computed(() => timezones.value.map((zone) => ({ value: zone, label: zone })));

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
    const priorTotal = Number(policy.prior_rendered_minutes ?? 0);
    form.prior_hours = Math.floor(priorTotal / 60);
    form.prior_minutes = priorTotal % 60;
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
        await ojt.fetchTerms(true);
        const response = await settingsApi.get();
        applySettings(response.data.data);
        fillForm(active.value);
    } catch (requestError) {
        error.value = errorMessage(requestError, 'Unable to load your settings.');
    } finally {
        loading.value = false;
    }
}

function openCreateTerm() {
    editingTerm.value = null;
    termErrors.value = {};
    const nextNumber = ojt.terms.length + 1;
    termForm.name = `Practicum ${nextNumber}`;
    termForm.code = `OJT-${nextNumber}`;
    termForm.company = '';
    termForm.supervisor_name = '';
    termForm.required_hours = active.value ? minutesToHoursInput(active.value.required_minutes) : '486';
    termForm.prior_hours = 0;
    termForm.prior_minutes = 0;
    termForm.start_date = active.value?.start_date || '';
    termForm.make_active = true;
    termModalOpen.value = true;
}

function openEditTerm(term) {
    editingTerm.value = term;
    termErrors.value = {};
    termForm.name = term.name || '';
    termForm.code = term.code || '';
    termForm.company = term.company || '';
    termForm.supervisor_name = term.supervisor_name || '';
    termForm.make_active = Boolean(term.is_active);
    termModalOpen.value = true;
}

async function saveTerm() {
    if (termSaving.value) return;
    termSaving.value = true;
    termErrors.value = {};
    try {
        if (editingTerm.value) {
            await ojt.updateTerm(editingTerm.value.id, {
                name: termForm.name,
                code: termForm.code || null,
                company: termForm.company || null,
                supervisor_name: termForm.supervisor_name || null,
            });
            ui.success('OJT term details updated.');
        } else {
            const rawTermPriorHours = termForm.prior_hours === '' || termForm.prior_hours === null ? 0 : Number(termForm.prior_hours);
            const rawTermPriorMins = termForm.prior_minutes === '' || termForm.prior_minutes === null ? 0 : Number(termForm.prior_minutes);
            if (!Number.isInteger(rawTermPriorHours) || rawTermPriorHours < 0 || rawTermPriorHours > 10000) {
                termErrors.value = { prior_rendered_minutes: 'Enter whole prior hours (0 or more).' };
                termSaving.value = false;
                return;
            }
            if (!Number.isInteger(rawTermPriorMins) || rawTermPriorMins < 0 || rawTermPriorMins > 59) {
                termErrors.value = { prior_rendered_minutes: 'Prior minutes must be between 0 and 59.' };
                termSaving.value = false;
                return;
            }
            const payload = {
                name: termForm.name,
                code: termForm.code || null,
                company: termForm.company || null,
                supervisor_name: termForm.supervisor_name || null,
                required_minutes: hoursToMinutes(termForm.required_hours || '486'),
                prior_rendered_minutes: rawTermPriorHours * 60 + rawTermPriorMins,
                make_active: Boolean(termForm.make_active),
            };
            if (termForm.start_date) {
                payload.start_date = termForm.start_date;
            }
            const created = await ojt.createTerm(payload);
            ui.success(`${created.name} created.`);
        }
        termModalOpen.value = false;
        await load();
    } catch (requestError) {
        termErrors.value = fieldErrors(requestError);
        if (Object.keys(termErrors.value).length === 0) {
            ui.error(errorMessage(requestError, 'Unable to save OJT term.'));
        }
    } finally {
        termSaving.value = false;
    }
}

async function inspectTerm(term) {
    if (Number(term.id) === Number(ojt.selectedTermId)) return;
    await ojt.selectTerm(term.id);
}

async function makeTermActive(term) {
    if (termActingId.value) return;
    termActingId.value = term.id;
    try {
        await ojt.activateTerm(term.id);
        ui.success(`${term.name} is now your active OJT term.`);
        await load();
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Unable to switch active term.'));
    } finally {
        termActingId.value = null;
    }
}

async function confirmArchive() {
    if (!confirmArchiveTarget.value || termActingId.value) return;
    const target = confirmArchiveTarget.value;
    termActingId.value = target.id;
    try {
        await ojt.archiveTerm(target.id);
        confirmArchiveTarget.value = null;
        ui.success(`${target.name} archived. Records remain preserved read-only.`);
        await load();
    } catch (requestError) {
        confirmArchiveTarget.value = null;
        ui.error(errorMessage(requestError, 'Unable to archive this term.'));
    } finally {
        termActingId.value = null;
    }
}

async function reopenSelectedTerm(term) {
    if (termActingId.value) return;
    termActingId.value = term.id;
    try {
        await ojt.reopenTerm(term.id);
        ui.success(`${term.name} reopened.`);
        await load();
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Unable to reopen this term.'));
    } finally {
        termActingId.value = null;
    }
}

function resetForm() {
    if (!active.value) return;
    fillForm(active.value);
    formErrors.value = {};
}

function validate() {
    const errors = {};
    const rawPriorHours = form.prior_hours === '' || form.prior_hours === null ? 0 : Number(form.prior_hours);
    const rawPriorMins = form.prior_minutes === '' || form.prior_minutes === null ? 0 : Number(form.prior_minutes);
    if (!Number.isInteger(rawPriorHours) || rawPriorHours < 0 || rawPriorHours > 10000) {
        errors.prior_rendered_minutes = 'Enter whole prior hours (0 or more).';
    } else if (!Number.isInteger(rawPriorMins) || rawPriorMins < 0 || rawPriorMins > 59) {
        errors.prior_rendered_minutes = 'Prior minutes must be between 0 and 59.';
    } else if (rawPriorHours * 60 + rawPriorMins > 600000) {
        errors.prior_rendered_minutes = 'Prior rendered hours exceed the maximum allowed.';
    }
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

function formPayload() {
    const priorHours = Math.max(0, Math.round(Number(form.prior_hours || 0)));
    const priorMinutes = Math.max(0, Math.round(Number(form.prior_minutes || 0)));
    return {
        required_minutes: hoursToMinutes(form.required_hours),
        prior_rendered_minutes: priorHours * 60 + priorMinutes,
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
}

function policyPayload(policy) {
    return {
        required_minutes: Number(policy.required_minutes ?? 0),
        prior_rendered_minutes: Number(policy.prior_rendered_minutes ?? 0),
        start_date: policy.start_date || '',
        target_end_date: policy.target_end_date || null,
        workdays: [...(policy.workdays || [])].map(Number).sort((a, b) => a - b),
        shift_start: policy.shift_start ? policy.shift_start.slice(0, 5) : null,
        shift_end: policy.shift_end ? policy.shift_end.slice(0, 5) : null,
        timezone: policy.timezone || 'Asia/Manila',
        break_policy: policy.break_policy || 'fixed',
        fixed_break_minutes: Number(policy.fixed_break_minutes ?? 0),
        breaks_deductible: Boolean(policy.breaks_deductible),
        grace_minutes: Number(policy.grace_minutes ?? 0),
        rounding_mode: policy.rounding_mode || 'none',
        rounding_increment_minutes: Number(policy.rounding_increment_minutes ?? 15),
        daily_regular_minutes: Number(policy.daily_regular_minutes ?? 480),
        overtime_enabled: Boolean(policy.overtime_enabled),
    };
}

const isDirty = computed(() => {
    if (!active.value) return false;
    return JSON.stringify(formPayload()) !== JSON.stringify(policyPayload(active.value));
});

function requestReset() {
    if (saving.value) return;
    if (!isDirty.value) {
        resetForm();
        return;
    }
    resetConfirmOpen.value = true;
}

function confirmReset() {
    resetForm();
    resetConfirmOpen.value = false;
}

async function save() {
    if (saving.value || !active.value) return;
    if (!validate()) return;

    const payload = formPayload();

    saving.value = true;
    formErrors.value = {};
    try {
        const response = await settingsApi.save(payload);
        applySettings(response.data.data);
        fillForm(active.value);
        const created = Boolean(response.data.meta?.created);
        const savedVersion = response.data.data.active?.version ?? active.value?.version;
        if (created) {
            ui.notifyDialog({
                tone: 'success',
                title: `Policy v${savedVersion} saved`,
                message:
                    'Your updated rules are now active. Sessions recorded from this point on use the new version; existing attendance keeps the policy version it was recorded under.',
                confirmLabel: 'Continue',
            });
        } else {
            ui.notifyDialog({
                tone: 'info',
                title: 'No changes detected',
                message:
                    response.data.meta?.message ||
                    `The form matches active policy v${savedVersion}. No new version was created.`,
                confirmLabel: 'OK',
            });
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

        <div v-else-if="active" class="space-y-4 sm:space-y-5">
            <!-- OJT Terms & Practicum Archiving -->
            <section id="terms" class="card card-pad">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 class="card-title">OJT terms &amp; archiving</h2>
                        <p class="mt-1 text-xs leading-relaxed text-sub">
                            Keep separate practicums or internship placements isolated with their own policies, attendance logs, activities, and reports. Archived terms stay readable forever as read-only portfolios.
                        </p>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm shrink-0 self-start" @click="openCreateTerm">
                        New OJT term
                    </button>
                </div>

                <div class="mt-5 grid gap-3 lg:grid-cols-2">
                    <article
                        v-for="term in ojt.terms"
                        :key="term.id"
                        class="flex flex-col justify-between gap-4 rounded-[18px] border p-4 transition"
                        :class="
                            Number(ojt.currentTerm?.id) === Number(term.id)
                                ? 'border-fg bg-surface/50'
                                : 'border-line bg-card'
                        "
                    >
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-sm font-medium text-fg">{{ term.name }}</h3>
                                <span v-if="term.code" class="badge badge-slate">{{ term.code }}</span>
                                <span v-if="term.is_archived" class="badge badge-amber">Archived</span>
                                <span v-else-if="term.is_active" class="badge badge-emerald">Active term</span>
                                <span v-else class="badge badge-sky">Open</span>
                                <span
                                    v-if="Number(ojt.currentTerm?.id) === Number(term.id)"
                                    class="badge badge-indigo ml-auto"
                                >
                                    Viewing
                                </span>
                            </div>
                            <p v-if="term.company || term.supervisor_name" class="mt-1.5 text-xs text-sub">
                                {{ [term.company, term.supervisor_name].filter(Boolean).join(' · ') }}
                            </p>
                            <p class="mt-2.5 text-xs text-sub tabular-nums">
                                <strong class="font-medium text-fg">
                                    {{ minutesToHM(term.rendered_minutes ?? 0) }}
                                </strong>
                                <template v-if="term.required_minutes">
                                    of {{ minutesToHM(term.required_minutes) }} required
                                </template>
                                <template v-if="term.prior_rendered_minutes > 0">
                                    <span class="text-mute">·</span>
                                    incl. {{ minutesToShort(term.prior_rendered_minutes) }} prior
                                </template>
                                <span class="text-mute">·</span>
                                {{ term.sessions_count ?? 0 }} session{{ (term.sessions_count ?? 0) === 1 ? '' : 's' }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 border-t border-line pt-3">
                            <button
                                v-if="Number(ojt.currentTerm?.id) !== Number(term.id)"
                                type="button"
                                class="btn btn-secondary btn-sm"
                                @click="inspectTerm(term)"
                            >
                                Inspect
                            </button>
                            <button
                                v-if="!term.is_archived && !term.is_active"
                                type="button"
                                class="btn btn-secondary btn-sm"
                                :disabled="termActingId === term.id"
                                @click="makeTermActive(term)"
                            >
                                Set active
                            </button>
                            <button
                                type="button"
                                class="btn btn-ghost btn-sm"
                                @click="openEditTerm(term)"
                            >
                                Edit
                            </button>
                            <button
                                v-if="!term.is_archived"
                                type="button"
                                class="btn btn-ghost btn-sm ml-auto text-warning hover:bg-warning-soft"
                                :disabled="termActingId === term.id"
                                @click="confirmArchiveTarget = term"
                            >
                                Archive
                            </button>
                            <button
                                v-else
                                type="button"
                                class="btn btn-secondary btn-sm ml-auto"
                                :disabled="termActingId === term.id"
                                @click="reopenSelectedTerm(term)"
                            >
                                Reopen
                            </button>
                        </div>
                    </article>
                </div>
            </section>

            <!-- How versioning works -->
            <div class="notice sm:text-[13px]">
                <span>
                    You are editing <strong class="font-medium text-fg">policy v{{ active.version }}</strong> (active since {{ formatDateTime(active.created_at, tz) }} in {{ tz }}).
                    Saving changed values creates <strong class="font-medium text-fg">v{{ active.version + 1 }}</strong> and keeps older versions untouched.
                    Existing attendance records are never recalculated — each record keeps the policy version it was recorded under.
                    Changes apply only to sessions recorded after you save.
                </span>
            </div>

            <form novalidate @submit.prevent="save">
                <div class="grid gap-4 sm:gap-5 xl:grid-cols-[1.28fr_0.72fr]">
                    <!-- Left: requirement & schedule -->
                    <div class="space-y-4 sm:space-y-5">
                        <section class="card card-pad">
                            <div>
                                <h2 class="card-title">Requirement &amp; schedule</h2>
                                <p class="mt-1 text-xs leading-relaxed text-sub">How many hours you need and when you are expected on duty.</p>
                            </div>

                            <div class="mt-6 grid gap-4 sm:grid-cols-2">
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

                                <div class="sm:col-span-2 rounded-2xl border border-line bg-surface/35 p-4">
                                    <label for="settings-prior-hours" class="label">
                                        Prior rendered hours
                                        <span class="font-normal text-mute">optional · carried over before joining</span>
                                    </label>
                                    <div class="grid max-w-70 grid-cols-2 gap-3">
                                        <div class="relative">
                                            <input
                                                id="settings-prior-hours"
                                                v-model.number="form.prior_hours"
                                                type="number"
                                                min="0"
                                                max="10000"
                                                step="1"
                                                inputmode="numeric"
                                                class="input pr-10 tabular-nums"
                                                :class="{ 'input-error': formErrors.prior_rendered_minutes }"
                                            />
                                            <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-sub">hrs</span>
                                        </div>
                                        <div class="relative">
                                            <input
                                                id="settings-prior-minutes"
                                                v-model.number="form.prior_minutes"
                                                type="number"
                                                min="0"
                                                max="59"
                                                step="1"
                                                inputmode="numeric"
                                                aria-label="Prior rendered minutes"
                                                class="input pr-10 tabular-nums"
                                                :class="{ 'input-error': formErrors.prior_rendered_minutes }"
                                            />
                                            <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-sub">min</span>
                                        </div>
                                    </div>
                                    <p v-if="formErrors.prior_rendered_minutes" class="field-error">{{ formErrors.prior_rendered_minutes }}</p>
                                    <p v-else class="hint">
                                        Hours already completed in a spreadsheet or paper logbook before using this tracker. Counted toward term progress and completion estimates, but kept separate from server-timestamped DTR sessions.
                                    </p>
                                </div>

                                <div>
                                    <label for="settings-start" class="label">OJT start date</label>
                                    <UiDatePicker
                                        id="settings-start"
                                        v-model="form.start_date"
                                        :invalid="Boolean(formErrors.start_date)"
                                    />
                                    <p v-if="formErrors.start_date" class="field-error">{{ formErrors.start_date }}</p>
                                </div>

                                <div>
                                    <label for="settings-target" class="label">Target end date <span class="font-normal text-mute">optional</span></label>
                                    <UiDatePicker
                                        id="settings-target"
                                        v-model="form.target_end_date"
                                        clearable
                                        placeholder="Optional target date"
                                        :min="form.start_date || undefined"
                                        :invalid="Boolean(formErrors.target_end_date)"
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
                                        class="flex cursor-pointer items-center gap-2 rounded-full border px-3.5 py-2 text-sm font-medium transition duration-200 select-none focus-within:ring-4 focus-within:ring-fg/10"
                                        :class="form.workdays.includes(day.value)
                                            ? 'border-fg bg-surface text-fg'
                                            : 'border-line bg-card text-sub hover:bg-surface/60 hover:text-fg'"
                                    >
                                        <input
                                            v-model="form.workdays"
                                            type="checkbox"
                                            :value="day.value"
                                            class="sr-only"
                                        />
                                        <span
                                            class="flex size-3.5 items-center justify-center rounded-full border transition"
                                            :class="form.workdays.includes(day.value)
                                                ? 'border-fg bg-btn text-btn-fg'
                                                : 'border-line-strong'"
                                            aria-hidden="true"
                                        >
                                            <Check v-if="form.workdays.includes(day.value)" class="size-2.5" :stroke-width="2.5" />
                                        </span>
                                        {{ day.label }}
                                    </label>
                                </div>
                                <p v-if="formErrors.workdays" class="field-error">{{ formErrors.workdays }}</p>
                                <p v-else class="hint">Scheduled days used for late checks, calendars and completion estimates.</p>
                            </fieldset>

                            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="settings-shift-start" class="label">Shift start <span class="font-normal text-mute">optional</span></label>
                                    <UiTimePicker
                                        id="settings-shift-start"
                                        v-model="form.shift_start"
                                        panel-title="Shift start"
                                        panel-hint="Local shift time"
                                        placeholder="Set shift start"
                                        default-time="08:00"
                                        :invalid="Boolean(formErrors.shift_start)"
                                        clearable
                                    />
                                    <p v-if="formErrors.shift_start" class="field-error">{{ formErrors.shift_start }}</p>
                                </div>
                                <div>
                                    <label for="settings-shift-end" class="label">Shift end <span class="font-normal text-mute">optional</span></label>
                                    <UiTimePicker
                                        id="settings-shift-end"
                                        v-model="form.shift_end"
                                        panel-title="Shift end"
                                        panel-hint="Local shift time"
                                        placeholder="Set shift end"
                                        default-time="17:00"
                                        :invalid="Boolean(formErrors.shift_end)"
                                        clearable
                                    />
                                    <p v-if="formErrors.shift_end" class="field-error">{{ formErrors.shift_end }}</p>
                                </div>
                            </div>
                            <p class="hint">Set both times or leave both empty. Shifts are used to flag late arrivals; they never block timing in or out.</p>

                            <div class="mt-5">
                                <label for="settings-timezone" class="label">Time zone</label>
                                <UiSelect
                                    id="settings-timezone"
                                    v-model="form.timezone"
                                    :options="timezoneOptions"
                                    searchable
                                    search-placeholder="Search time zones…"
                                    placeholder="Choose a time zone"
                                    :invalid="Boolean(formErrors.timezone)"
                                />
                                <p v-if="formErrors.timezone" class="field-error">{{ formErrors.timezone }}</p>
                                <p v-else class="hint">All displayed times, business dates and reports follow this time zone. Stored timestamps remain UTC.</p>
                            </div>
                        </section>

                        <section class="card card-pad">
                            <h2 class="card-title">Breaks, grace &amp; rounding</h2>
                            <p class="mt-1 text-xs leading-relaxed text-sub">Rules applied by the server when a session is timed out.</p>

                            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <fieldset>
                                        <legend class="label">Break policy</legend>
                                        <UiRadioGroup
                                            v-model="form.break_policy"
                                            name="break_policy"
                                            :options="BREAK_POLICIES"
                                            aria-label="Break policy"
                                            :invalid="Boolean(formErrors.break_policy)"
                                        />
                                    </fieldset>
                                    <p v-if="formErrors.break_policy" class="field-error">{{ formErrors.break_policy }}</p>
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

                            <label class="mt-4 flex cursor-pointer items-start gap-3 rounded-2xl border border-line bg-surface/30 px-4 py-3.5 transition duration-200 hover:bg-surface/50">
                                <input v-model="form.breaks_deductible" type="checkbox" class="mt-0.5 size-4 shrink-0 rounded" />
                                <span>
                                    <span class="block text-sm font-medium text-fg">Breaks reduce rendered duty hours</span>
                                    <span class="mt-1 block text-xs leading-relaxed text-sub">Uncheck only if break time should still count as duty time.</span>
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
                                    <UiSelect
                                        id="settings-rounding-mode"
                                        v-model="form.rounding_mode"
                                        :options="ROUNDING_MODES"
                                        :invalid="Boolean(formErrors.rounding_mode)"
                                    />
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

                            <label class="mt-5 flex cursor-pointer items-start gap-3 rounded-2xl border border-line bg-surface/30 px-4 py-3.5 transition duration-200 hover:bg-surface/50">
                                <input v-model="form.overtime_enabled" type="checkbox" class="mt-0.5 size-4 shrink-0 rounded" />
                                <span>
                                    <span class="block text-sm font-medium text-fg">Track overtime separately</span>
                                    <span class="mt-1 block text-xs leading-relaxed text-sub">When disabled, all rendered minutes count toward your regular required hours.</span>
                                </span>
                            </label>
                        </section>
                    </div>

                    <!-- Right: summary + actions -->
                    <div class="space-y-4 sm:space-y-5">
                        <section class="card card-pad xl:sticky xl:top-6">
                            <div>
                                <p class="eyebrow">Active policy</p>
                                <h2 class="mt-2 text-xl leading-none font-medium tracking-[-0.035em] text-fg">
                                    Version v{{ active.version }}
                                </h2>
                            </div>
                            <p class="mt-2 text-xs text-sub">Saved {{ formatDateTime(active.created_at, tz) }}</p>

                            <dl class="mt-5 divide-y divide-line border-t border-line text-sm">
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-sub">Required hours</dt>
                                    <dd class="font-medium text-fg tabular-nums">{{ minutesToHM(active.required_minutes) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-sub">Prior rendered</dt>
                                    <dd class="font-medium text-fg tabular-nums">
                                        {{ active.prior_rendered_minutes > 0 ? minutesToHM(active.prior_rendered_minutes) : 'None' }}
                                    </dd>
                                </div>
                                <div class="flex items-start justify-between gap-3 py-2.5">
                                    <dt class="shrink-0 text-sub">Period</dt>
                                    <dd class="text-right font-medium text-fg">
                                        {{ formatDate(active.start_date) }}
                                        <template v-if="active.target_end_date"> → {{ formatDate(active.target_end_date) }}</template>
                                    </dd>
                                </div>
                                <div class="flex items-start justify-between gap-3 py-2.5">
                                    <dt class="shrink-0 text-sub">Workdays</dt>
                                    <dd class="text-right font-medium text-fg">{{ workdaySummary(active.workdays) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-sub">Shift</dt>
                                    <dd class="font-medium text-fg tabular-nums">{{ shiftSummary(active) }}</dd>
                                </div>
                                <div class="flex items-start justify-between gap-3 py-2.5">
                                    <dt class="shrink-0 text-sub">Time zone</dt>
                                    <dd class="text-right font-medium break-all text-fg">{{ active.timezone }}</dd>
                                </div>
                                <div class="flex items-start justify-between gap-3 py-2.5">
                                    <dt class="shrink-0 text-sub">Breaks</dt>
                                    <dd class="text-right font-medium text-fg">{{ breakSummary(active) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-sub">Late grace</dt>
                                    <dd class="font-medium text-fg tabular-nums">{{ active.grace_minutes }} min</dd>
                                </div>
                                <div class="flex items-start justify-between gap-3 py-2.5">
                                    <dt class="shrink-0 text-sub">Rounding</dt>
                                    <dd class="text-right font-medium text-fg">{{ roundingSummary(active) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-sub">Daily regular</dt>
                                    <dd class="font-medium text-fg tabular-nums">{{ minutesToHM(active.daily_regular_minutes) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-sub">Overtime tracking</dt>
                                    <dd class="font-medium text-fg">{{ active.overtime_enabled ? 'Enabled' : 'Disabled' }}</dd>
                                </div>
                            </dl>

                            <div class="mt-6 flex flex-col gap-2.5 border-t border-line pt-5">
                                <button
                                    type="submit"
                                    class="btn btn-primary w-full"
                                    :disabled="saving || loading || ojt.isViewingArchived"
                                >
                                    <Spinner v-if="saving" />
                                    {{ ojt.isViewingArchived ? 'Archived term is read-only' : saving ? 'Saving…' : 'Save as new policy version' }}
                                </button>
                                <button type="button" class="btn btn-secondary w-full" :disabled="saving" @click="requestReset">
                                    Reset form to active policy
                                </button>
                                <p class="mt-1 text-xs leading-relaxed text-sub">
                                    If nothing changed, no new version is created. Past sessions keep the policy they were recorded under.
                                </p>
                            </div>
                        </section>
                    </div>
                </div>
            </form>

            <!-- Version history -->
            <section class="card overflow-hidden">
                <div class="px-5 py-4 sm:px-6">
                    <h2 class="card-title">Policy version history</h2>
                    <p class="mt-1 text-xs leading-relaxed text-sub">
                        Immutable snapshots, newest first. {{ history.length }} version{{ history.length === 1 ? '' : 's' }}.
                    </p>
                </div>

                <div class="overflow-x-auto border-t border-line">
                    <table class="w-full min-w-245">
                        <thead class="border-b border-line bg-surface/40">
                            <tr>
                                <th class="th">Version</th>
                                <th class="th">Saved</th>
                                <th class="th text-right">Required</th>
                                <th class="th text-right">Prior</th>
                                <th class="th">Period</th>
                                <th class="th">Workdays</th>
                                <th class="th">Shift</th>
                                <th class="th">Breaks</th>
                                <th class="th text-right">Grace</th>
                                <th class="th">Rounding</th>
                                <th class="th text-right">Daily regular</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr
                                v-for="policy in history"
                                :key="policy.id"
                                class="transition hover:bg-surface/25"
                                :class="policy.id === active.id ? 'bg-accent-soft/40' : ''"
                            >
                                <td class="td whitespace-nowrap">
                                    <span class="font-medium text-fg">v{{ policy.version }}</span>
                                    <span v-if="policy.id === active.id" class="badge badge-indigo ml-2">Active</span>
                                </td>
                                <td class="td text-xs whitespace-nowrap">{{ formatDateTime(policy.created_at, policy.timezone || tz) }}</td>
                                <td class="td text-right font-medium text-fg tabular-nums">{{ minutesToHM(policy.required_minutes) }}</td>
                                <td class="td text-right text-xs text-sub tabular-nums">
                                    {{ policy.prior_rendered_minutes > 0 ? minutesToShort(policy.prior_rendered_minutes) : '—' }}
                                </td>
                                <td class="td text-xs whitespace-nowrap">
                                    {{ formatDate(policy.start_date) }}
                                    <template v-if="policy.target_end_date"><br />→ {{ formatDate(policy.target_end_date) }}</template>
                                </td>
                                <td class="td text-xs">{{ workdaySummary(policy.workdays) }}</td>
                                <td class="td text-xs whitespace-nowrap tabular-nums">
                                    {{ shiftSummary(policy) }}<br /><span class="text-mute">{{ policy.timezone }}</span>
                                </td>
                                <td class="td text-xs">{{ breakSummary(policy) }}</td>
                                <td class="td text-right tabular-nums">{{ policy.grace_minutes }} min</td>
                                <td class="td text-xs">
                                    {{ roundingSummary(policy) }}<br /><span class="text-mute">OT {{ policy.overtime_enabled ? 'on' : 'off' }}</span>
                                </td>
                                <td class="td text-right tabular-nums">{{ minutesToShort(policy.daily_regular_minutes) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <ConfirmDialog
            v-model="resetConfirmOpen"
            title="Reset the policy form?"
            :message="
                active
                    ? `Your unsaved edits will be discarded and the form will be restored to active policy v${active.version}. No new policy version has been saved.`
                    : ''
            "
            confirm-label="Reset form"
            cancel-label="Keep editing"
            tone="danger"
            @confirm="confirmReset"
        />

        <ConfirmDialog
            :model-value="Boolean(confirmArchiveTarget)"
            @update:model-value="(val) => { if (!val) confirmArchiveTarget = null; }"
            title="Archive this OJT term?"
            :message="
                confirmArchiveTarget
                    ? `${confirmArchiveTarget.name} will become read-only so its hours, calendar overrides, and reports remain preserved cleanly. You can reopen it later if needed.`
                    : ''
            "
            confirm-label="Archive term"
            tone="primary"
            :loading="Boolean(termActingId)"
            @confirm="confirmArchive"
        />

        <UiModal
            v-model="termModalOpen"
            :title="editingTerm ? 'Edit OJT term' : 'Create new OJT term'"
            :subtitle="
                editingTerm
                    ? 'Update the label, company, or supervisor for this practicum term.'
                    : 'Start a fresh practicum placement without mixing hours from previous terms.'
            "
        >
            <form class="space-y-4" novalidate @submit.prevent="saveTerm">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="term-name" class="label">Term name</label>
                        <input
                            id="term-name"
                            v-model.trim="termForm.name"
                            type="text"
                            maxlength="120"
                            required
                            class="input"
                            :class="{ 'input-error': termErrors.name }"
                            placeholder="e.g. Practicum 2"
                        />
                        <p v-if="termErrors.name" class="field-error">{{ termErrors.name }}</p>
                    </div>
                    <div>
                        <label for="term-code" class="label">Code <span class="font-normal text-mute">optional</span></label>
                        <input
                            id="term-code"
                            v-model.trim="termForm.code"
                            type="text"
                            maxlength="40"
                            class="input"
                            :class="{ 'input-error': termErrors.code }"
                            placeholder="e.g. OJT-2"
                        />
                        <p v-if="termErrors.code" class="field-error">{{ termErrors.code }}</p>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="term-company" class="label">Company / host <span class="font-normal text-mute">optional</span></label>
                        <input
                            id="term-company"
                            v-model.trim="termForm.company"
                            type="text"
                            maxlength="160"
                            class="input"
                            placeholder="e.g. Acme Engineering"
                        />
                    </div>
                    <div>
                        <label for="term-supervisor" class="label">Supervisor <span class="font-normal text-mute">optional</span></label>
                        <input
                            id="term-supervisor"
                            v-model.trim="termForm.supervisor_name"
                            type="text"
                            maxlength="160"
                            class="input"
                            placeholder="e.g. Maria Santos"
                        />
                    </div>
                </div>

                <template v-if="!editingTerm">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="term-required-hours" class="label">Required hours</label>
                            <input
                                id="term-required-hours"
                                v-model="termForm.required_hours"
                                type="number"
                                step="0.5"
                                min="1"
                                class="input"
                                required
                            />
                        </div>
                        <div>
                            <label for="term-start-date" class="label">Start date</label>
                            <UiDatePicker id="term-start-date" v-model="termForm.start_date" />
                        </div>
                    </div>
                    <div>
                        <label for="term-prior-hours" class="label">Prior hours already logged <span class="font-normal text-mute">optional</span></label>
                        <div class="grid max-w-65 grid-cols-2 gap-3">
                            <div class="relative">
                                <input
                                    id="term-prior-hours"
                                    v-model.number="termForm.prior_hours"
                                    type="number"
                                    min="0"
                                    max="10000"
                                    step="1"
                                    inputmode="numeric"
                                    class="input pr-10 tabular-nums"
                                    :class="{ 'input-error': termErrors.prior_rendered_minutes }"
                                />
                                <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-sub">hrs</span>
                            </div>
                            <div class="relative">
                                <input
                                    id="term-prior-minutes"
                                    v-model.number="termForm.prior_minutes"
                                    type="number"
                                    min="0"
                                    max="59"
                                    step="1"
                                    inputmode="numeric"
                                    aria-label="Prior rendered minutes"
                                    class="input pr-10 tabular-nums"
                                    :class="{ 'input-error': termErrors.prior_rendered_minutes }"
                                />
                                <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-sub">min</span>
                            </div>
                        </div>
                        <p v-if="termErrors.prior_rendered_minutes" class="field-error">{{ termErrors.prior_rendered_minutes }}</p>
                    </div>
                    <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-line bg-surface/40 px-4 py-3 text-sm">
                        <input v-model="termForm.make_active" type="checkbox" class="mt-0.5 size-4 rounded border-line" />
                        <span>
                            <span class="block font-medium text-fg">Switch to this term as active</span>
                            <span class="mt-0.5 block text-xs text-sub">New Time In entries and daily logs will record under this term.</span>
                        </span>
                    </label>
                </template>

                <div class="flex flex-col-reverse gap-2 border-t border-line pt-4 sm:flex-row sm:justify-end">
                    <button type="button" class="btn btn-secondary" :disabled="termSaving" @click="termModalOpen = false">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary" :disabled="termSaving">
                        <Spinner v-if="termSaving" />
                        {{ editingTerm ? 'Save changes' : 'Create term' }}
                    </button>
                </div>
            </form>
        </UiModal>
    </div>
</template>
