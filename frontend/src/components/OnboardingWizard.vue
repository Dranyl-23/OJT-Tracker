<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { Check } from '@lucide/vue';
import Spinner from '@/components/Spinner.vue';
import UiSelect from '@/components/UiSelect.vue';
import { errorMessage, fieldErrors } from '@/services/api';
import { authApi, settingsApi } from '@/services/endpoints';
import { usePwa } from '@/services/pwa';
import {
    enableBrowserNotifications,
    isBrowserNotificationSupported,
    isBrowserReminderEnabled,
    setBrowserReminderEnabled,
} from '@/services/reminders';
import { useAuthStore } from '@/stores/auth';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import { hoursToMinutes, minutesToHM } from '@/utils/format';

const emit = defineEmits(['completed', 'policy-saved']);

const auth = useAuthStore();
const ojt = useOjtStore();
const ui = useUiStore();
const pwa = usePwa();

const WEEKDAYS = [
    { value: 1, short: 'Mon' },
    { value: 2, short: 'Tue' },
    { value: 3, short: 'Wed' },
    { value: 4, short: 'Thu' },
    { value: 5, short: 'Fri' },
    { value: 6, short: 'Sat' },
    { value: 7, short: 'Sun' },
];

const HOUR_PRESETS = [486, 500, 600];

const BREAK_OPTIONS = [
    { value: 'fixed', label: 'Fixed break', hint: 'Automatically deducts a fixed break duration on Time Out.' },
    { value: 'manual', label: 'Manual breaks', hint: 'Start and end breaks manually on the Attendance page.' },
    { value: 'none', label: 'No break deduction', hint: 'Gross elapsed time counts directly without break deduction.' },
];

const REMINDER_OPTIONS = [
    { value: 15, label: '15 minutes after shift end' },
    { value: 30, label: '30 minutes after shift end' },
    { value: 60, label: '1 hour after shift end' },
];

const step = ref(1);
const loadingSettings = ref(true);
const saving = ref(false);
const skipping = ref(false);
const stepErrors = ref({});
const loadedPolicy = ref(null);

const policyForm = reactive({
    required_hours: '',
    prior_hours: 0,
    prior_minutes: 0,
    workdays: [],
    shift_start: '',
    shift_end: '',
    break_policy: '',
    fixed_break_minutes: 0,
    breaks_deductible: false,
});

const studentForm = reactive({
    school: '',
    course: '',
    company: '',
    supervisor_name: '',
});

const reminderForm = reactive({
    open_session_reminder_enabled: true,
    open_session_reminder_minutes: 30,
});

const browserSupported = isBrowserNotificationSupported();
const browserAlertsOn = ref(isBrowserReminderEnabled());

const stepMeta = computed(() => [
    { num: 1, label: 'Hours & prior log' },
    { num: 2, label: 'OJT info' },
    { num: 3, label: 'Reminders & app' },
]);

const previewRequiredMinutes = computed(() => Math.max(0, hoursToMinutes(policyForm.required_hours)));

const previewPriorMinutes = computed(() => {
    const h = Number(policyForm.prior_hours);
    const m = Number(policyForm.prior_minutes);
    if (!Number.isFinite(h) || !Number.isFinite(m) || h < 0 || m < 0) return 0;
    return Math.round(h) * 60 + Math.round(m);
});

function toggleWorkday(day) {
    const idx = policyForm.workdays.indexOf(day);
    if (idx >= 0) {
        if (policyForm.workdays.length === 1) return;
        policyForm.workdays.splice(idx, 1);
    } else {
        policyForm.workdays.push(day);
        policyForm.workdays.sort((a, b) => a - b);
    }
}

async function init() {
    const profile = auth.user?.student_profile;
    studentForm.school = profile?.school || '';
    studentForm.course = profile?.course || '';
    studentForm.company = profile?.company || '';
    studentForm.supervisor_name = profile?.supervisor_name || '';

    reminderForm.open_session_reminder_enabled = auth.user?.open_session_reminder_enabled ?? true;
    reminderForm.open_session_reminder_minutes = auth.user?.open_session_reminder_minutes ?? 30;

    loadingSettings.value = true;
    try {
        const response = await settingsApi.get();
        const active = response.data?.data?.active || ojt.policy;
        if (active) {
            loadedPolicy.value = active;
            policyForm.required_hours = String(Number((active.required_minutes / 60).toFixed(2)));
            const priorTotal = Number(active.prior_rendered_minutes || 0);
            policyForm.prior_hours = Math.floor(priorTotal / 60);
            policyForm.prior_minutes = priorTotal % 60;
            policyForm.workdays = [...(active.workdays || [])];
            policyForm.shift_start = active.shift_start ? active.shift_start.slice(0, 5) : '';
            policyForm.shift_end = active.shift_end ? active.shift_end.slice(0, 5) : '';
            policyForm.break_policy = active.break_policy;
            policyForm.fixed_break_minutes = Number(active.fixed_break_minutes);
            policyForm.breaks_deductible = Boolean(active.breaks_deductible);
        }
    } catch {
        // Policy form will fall back to already-fetched store policy if available.
    } finally {
        loadingSettings.value = false;
    }
}

async function saveHoursAndNext() {
    if (saving.value) return;
    stepErrors.value = {};

    const requiredMinutes = hoursToMinutes(policyForm.required_hours);
    if (!requiredMinutes || requiredMinutes < 60) {
        stepErrors.value = { required_hours: 'Enter your required OJT hours (at least 1 hour).' };
        return;
    }

    const rawPriorHours = policyForm.prior_hours === '' || policyForm.prior_hours === null ? 0 : Number(policyForm.prior_hours);
    const rawPriorMins = policyForm.prior_minutes === '' || policyForm.prior_minutes === null ? 0 : Number(policyForm.prior_minutes);
    if (!Number.isInteger(rawPriorHours) || rawPriorHours < 0 || rawPriorHours > 10000) {
        stepErrors.value = { prior_rendered_minutes: 'Enter whole prior hours (0 or more).' };
        return;
    }
    if (!Number.isInteger(rawPriorMins) || rawPriorMins < 0 || rawPriorMins > 59) {
        stepErrors.value = { prior_rendered_minutes: 'Prior minutes must be between 0 and 59.' };
        return;
    }
    const priorMinutes = rawPriorHours * 60 + rawPriorMins;
    if (priorMinutes > 600000) {
        stepErrors.value = { prior_rendered_minutes: 'Prior rendered hours exceed the maximum allowed.' };
        return;
    }

    if ((policyForm.shift_start && !policyForm.shift_end) || (!policyForm.shift_start && policyForm.shift_end)) {
        const msg = 'Set both shift start and shift end, or leave both blank.';
        stepErrors.value = { shift_start: msg, shift_end: msg };
        return;
    }

    const base = loadedPolicy.value || ojt.policy;
    if (!base) {
        step.value = 2;
        return;
    }

    const normalizedWorkdays = [...policyForm.workdays].map(Number).sort((a, b) => a - b);
    const normalizedShiftStart = policyForm.shift_start ? policyForm.shift_start.slice(0, 5) : null;
    const normalizedShiftEnd = policyForm.shift_end ? policyForm.shift_end.slice(0, 5) : null;
    const normalizedFixedBreak = policyForm.break_policy === 'fixed' ? Number(policyForm.fixed_break_minutes || 0) : 0;
    const normalizedDeductible = policyForm.break_policy !== 'none' ? Boolean(policyForm.breaks_deductible) : false;

    const baseWorkdays = [...(base.workdays || [])].map(Number).sort((a, b) => a - b);
    const baseShiftStart = base.shift_start ? base.shift_start.slice(0, 5) : null;
    const baseShiftEnd = base.shift_end ? base.shift_end.slice(0, 5) : null;

    const unchanged =
        requiredMinutes === Number(base.required_minutes) &&
        priorMinutes === Number(base.prior_rendered_minutes ?? 0) &&
        JSON.stringify(normalizedWorkdays) === JSON.stringify(baseWorkdays) &&
        normalizedShiftStart === baseShiftStart &&
        normalizedShiftEnd === baseShiftEnd &&
        policyForm.break_policy === base.break_policy &&
        normalizedFixedBreak === Number(base.fixed_break_minutes) &&
        normalizedDeductible === Boolean(base.breaks_deductible);

    if (unchanged) {
        step.value = 2;
        return;
    }

    const payload = {
        required_minutes: requiredMinutes,
        prior_rendered_minutes: priorMinutes,
        start_date: base.start_date,
        target_end_date: base.target_end_date || null,
        workdays: normalizedWorkdays,
        shift_start: normalizedShiftStart,
        shift_end: normalizedShiftEnd,
        timezone: base.timezone,
        break_policy: policyForm.break_policy,
        fixed_break_minutes: normalizedFixedBreak,
        breaks_deductible: normalizedDeductible,
        grace_minutes: Number(base.grace_minutes),
        rounding_mode: base.rounding_mode,
        rounding_increment_minutes: Number(base.rounding_increment_minutes),
        daily_regular_minutes: Number(base.daily_regular_minutes),
        overtime_enabled: Boolean(base.overtime_enabled),
    };

    saving.value = true;
    try {
        const response = await settingsApi.save(payload);
        const savedPolicy = response.data?.data?.active || response.data?.data;
        if (savedPolicy?.id) {
            ojt.setPolicy(savedPolicy);
            loadedPolicy.value = savedPolicy;
        }
        emit('policy-saved');
        step.value = 2;
    } catch (requestError) {
        stepErrors.value = fieldErrors(requestError);
        if (Object.keys(stepErrors.value).length === 0) {
            ui.error(errorMessage(requestError, 'Could not update your OJT schedule.'));
        }
    } finally {
        saving.value = false;
    }
}

async function saveStudentInfoAndNext() {
    if (saving.value) return;
    stepErrors.value = {};

    const hasAnyInput = [studentForm.school, studentForm.course, studentForm.company, studentForm.supervisor_name]
        .some((v) => String(v || '').trim() !== '');

    if (!hasAnyInput) {
        step.value = 3;
        return;
    }

    saving.value = true;
    try {
        const existing = auth.user?.student_profile || {};
        await authApi.updateStudentProfile({
            student_no: existing.student_no || null,
            school: studentForm.school.trim() || null,
            course: studentForm.course.trim() || null,
            company: studentForm.company.trim() || null,
            supervisor_name: studentForm.supervisor_name.trim() || null,
            contact_number: existing.contact_number || null,
        });
        await auth.fetchUser();
        step.value = 3;
    } catch (requestError) {
        stepErrors.value = fieldErrors(requestError);
        if (Object.keys(stepErrors.value).length === 0) {
            ui.error(errorMessage(requestError, 'Could not save your student info.'));
        }
    } finally {
        saving.value = false;
    }
}

async function toggleBrowserAlerts() {
    if (browserAlertsOn.value) {
        setBrowserReminderEnabled(false);
        browserAlertsOn.value = false;
        ui.info('Browser notifications paused.');
        return;
    }
    const result = await enableBrowserNotifications();
    if (result === 'granted') {
        browserAlertsOn.value = true;
        ui.success('Browser reminders enabled on this device.');
    } else if (result === 'denied') {
        browserAlertsOn.value = false;
        ui.info('Browser notifications are blocked in your browser settings.');
    } else {
        browserAlertsOn.value = false;
        ui.info('Browser notifications are not available in this browser.');
    }
}

async function finishWizard() {
    if (saving.value) return;
    saving.value = true;
    try {
        await authApi.updateReminders({
            open_session_reminder_enabled: Boolean(reminderForm.open_session_reminder_enabled),
            open_session_reminder_minutes: Number(reminderForm.open_session_reminder_minutes || 30),
        });
        const response = await authApi.completeOnboarding();
        if (response.data?.data) {
            auth.setUser(response.data.data);
        }
        ui.success('Setup complete! You are ready to track your OJT hours.');
        emit('completed');
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not finish setup. You can adjust settings anytime.'));
    } finally {
        saving.value = false;
    }
}

async function skipWizard() {
    if (skipping.value || saving.value) return;
    skipping.value = true;
    try {
        const response = await authApi.completeOnboarding();
        if (response.data?.data) {
            auth.setUser(response.data.data);
        }
        emit('completed');
    } catch {
        emit('completed');
    } finally {
        skipping.value = false;
    }
}

onMounted(init);
</script>

<template>
    <section
        class="card relative overflow-hidden border-line-strong/70"
        aria-labelledby="onboarding-wizard-heading"
    >
        <div
            class="glow-warm pointer-events-none absolute -top-24 -right-24 size-72 rounded-full opacity-75 blur-3xl"
            aria-hidden="true"
        ></div>

        <div class="relative p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <span class="badge badge-indigo">
                        Quick start · Step {{ step }} of 3
                    </span>
                    <h2 id="onboarding-wizard-heading" class="mt-3 text-xl font-medium tracking-[-0.03em] text-fg sm:text-2xl">
                        Pick up right where your OJT hours stand.
                    </h2>
                    <p class="mt-1 max-w-2xl text-xs leading-relaxed text-sub sm:text-sm">
                        Set your required hours and bring over any hours you already logged elsewhere so your progress
                        and completion estimate start accurately from day one.
                    </p>
                </div>

                <button
                    type="button"
                    class="btn btn-ghost btn-sm shrink-0"
                    :disabled="skipping || saving"
                    @click="skipWizard"
                >
                    Skip for now
                </button>
            </div>

            <!-- Step indicator pills -->
            <div class="mt-5 flex flex-wrap items-center gap-2" role="tablist" aria-label="Onboarding steps">
                <button
                    v-for="item in stepMeta"
                    :key="item.num"
                    type="button"
                    role="tab"
                    :aria-selected="step === item.num"
                    class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-medium transition"
                    :class="
                        step === item.num
                            ? 'border-fg bg-btn text-btn-fg'
                            : step > item.num
                              ? 'border-success/35 bg-success-soft/60 text-success'
                              : 'border-line bg-surface/50 text-sub hover:text-fg'
                    "
                    @click="step = item.num"
                >
                    <Check v-if="step > item.num" class="size-3.5" aria-hidden="true" />
                    <span>{{ item.num }}. {{ item.label }}</span>
                </button>
            </div>

            <!-- Step 1: Required hours, prior carried-over hours, workdays & break rule -->
            <form v-if="step === 1" class="mt-5 space-y-4" novalidate @submit.prevent="saveHoursAndNext">
                <p v-if="loadingSettings" class="text-xs text-sub">Loading your current OJT policy…</p>
                <template v-else>
                    <!-- Prior hours highlight card for mid-term switchers -->
                    <div class="rounded-[18px] border border-line-strong/70 bg-surface/45 p-4">
                        <div class="grid gap-4 lg:grid-cols-2">
                            <div>
                                <label for="onboard-hours" class="label">Required OJT hours</label>
                                <div class="flex flex-wrap items-center gap-2">
                                    <input
                                        id="onboard-hours"
                                        v-model="policyForm.required_hours"
                                        type="number"
                                        min="1"
                                        max="5000"
                                        step="0.5"
                                        class="input max-w-33 tabular-nums"
                                        :class="{ 'input-error': stepErrors.required_hours || stepErrors.required_minutes }"
                                    />
                                    <button
                                        v-for="preset in HOUR_PRESETS"
                                        :key="preset"
                                        type="button"
                                        class="rounded-full border px-3 py-1.5 text-xs font-medium transition tabular-nums"
                                        :class="
                                            Number(policyForm.required_hours) === preset
                                                ? 'border-fg bg-btn text-btn-fg'
                                                : 'border-line bg-card text-sub hover:text-fg'
                                        "
                                        @click="policyForm.required_hours = String(preset)"
                                    >
                                        {{ preset }}h
                                    </button>
                                </div>
                                <p v-if="stepErrors.required_hours || stepErrors.required_minutes" class="field-error">
                                    {{ stepErrors.required_hours || stepErrors.required_minutes }}
                                </p>
                            </div>

                            <div>
                                <label for="onboard-prior-hours" class="label">
                                    Already logged before joining?
                                    <span class="font-normal text-sub">(optional)</span>
                                </label>
                                <div class="grid max-w-65 grid-cols-2 gap-2.5">
                                    <div class="relative">
                                        <input
                                            id="onboard-prior-hours"
                                            v-model.number="policyForm.prior_hours"
                                            type="number"
                                            min="0"
                                            max="10000"
                                            step="1"
                                            inputmode="numeric"
                                            class="input pr-10 tabular-nums"
                                            :class="{ 'input-error': stepErrors.prior_rendered_minutes }"
                                            placeholder="0"
                                        />
                                        <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-sub">hrs</span>
                                    </div>
                                    <div class="relative">
                                        <input
                                            id="onboard-prior-minutes"
                                            v-model.number="policyForm.prior_minutes"
                                            type="number"
                                            min="0"
                                            max="59"
                                            step="1"
                                            inputmode="numeric"
                                            aria-label="Prior rendered minutes"
                                            class="input pr-10 tabular-nums"
                                            :class="{ 'input-error': stepErrors.prior_rendered_minutes }"
                                            placeholder="0"
                                        />
                                        <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-sub">min</span>
                                    </div>
                                </div>
                                <p v-if="stepErrors.prior_rendered_minutes" class="field-error">
                                    {{ stepErrors.prior_rendered_minutes }}
                                </p>
                                <p v-else class="mt-1.5 text-xs leading-relaxed text-sub">
                                    Switching mid-term from a spreadsheet or logbook? Add prior hours here — kept separate
                                    from server-timestamped DTR records.
                                </p>
                            </div>
                        </div>

                        <p
                            v-if="previewPriorMinutes > 0 && previewRequiredMinutes > 0"
                            class="mt-3 border-t border-line pt-2.5 text-xs font-medium text-accent tabular-nums"
                        >
                            Starting at {{ minutesToHM(previewPriorMinutes) }} of {{ minutesToHM(previewRequiredMinutes) }}
                            <span class="font-normal text-sub">
                                · {{ minutesToHM(Math.max(0, previewRequiredMinutes - previewPriorMinutes)) }} remaining
                            </span>
                        </p>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-2">
                        <div>
                            <p class="label">Scheduled duty days</p>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="day in WEEKDAYS"
                                    :key="day.value"
                                    type="button"
                                    class="rounded-full border px-3 py-1.5 text-xs font-medium transition"
                                    :class="
                                        policyForm.workdays.includes(day.value)
                                            ? 'border-fg bg-btn text-btn-fg'
                                            : 'border-line bg-surface/50 text-sub hover:text-fg'
                                    "
                                    @click="toggleWorkday(day.value)"
                                >
                                    {{ day.short }}
                                </button>
                            </div>
                        </div>

                        <div>
                            <label for="onboard-break-policy" class="label">Break rule</label>
                            <UiSelect
                                id="onboard-break-policy"
                                v-model="policyForm.break_policy"
                                :options="BREAK_OPTIONS"
                                :searchable="false"
                            />
                        </div>

                        <div v-if="policyForm.break_policy === 'fixed'">
                            <label for="onboard-fixed-break" class="label">Fixed break minutes per shift</label>
                            <input
                                id="onboard-fixed-break"
                                v-model.number="policyForm.fixed_break_minutes"
                                type="number"
                                min="0"
                                max="240"
                                class="input tabular-nums"
                            />
                        </div>

                        <div class="grid grid-cols-2 gap-3" :class="policyForm.break_policy === 'fixed' ? '' : 'lg:col-span-2'">
                            <div>
                                <label for="onboard-shift-start" class="label">Shift start <span class="font-normal text-sub">(optional)</span></label>
                                <input
                                    id="onboard-shift-start"
                                    v-model="policyForm.shift_start"
                                    type="time"
                                    class="input"
                                    :class="{ 'input-error': stepErrors.shift_start }"
                                />
                                <p v-if="stepErrors.shift_start" class="field-error">{{ stepErrors.shift_start }}</p>
                            </div>
                            <div>
                                <label for="onboard-shift-end" class="label">Shift end <span class="font-normal text-sub">(optional)</span></label>
                                <input
                                    id="onboard-shift-end"
                                    v-model="policyForm.shift_end"
                                    type="time"
                                    class="input"
                                    :class="{ 'input-error': stepErrors.shift_end }"
                                />
                            </div>
                        </div>
                    </div>
                </template>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-4">
                    <span class="text-xs text-sub">You can adjust prior hours or policy rules anytime in OJT Settings.</span>
                    <button type="submit" class="btn btn-primary btn-sm" :disabled="saving || loadingSettings">
                        <Spinner v-if="saving" />
                        <span>Save &amp; continue</span>
                    </button>
                </div>
            </form>

            <!-- Step 2: Student & OJT details -->
            <form v-else-if="step === 2" class="mt-5 space-y-4" novalidate @submit.prevent="saveStudentInfoAndNext">
                <div class="grid gap-3.5 sm:grid-cols-2">
                    <div>
                        <label for="onboard-school" class="label">School / university <span class="font-normal text-sub">(optional)</span></label>
                        <input
                            id="onboard-school"
                            v-model="studentForm.school"
                            type="text"
                            maxlength="160"
                            class="input"
                            placeholder="e.g. Cor Jesu College"
                        />
                        <p v-if="stepErrors.school" class="field-error">{{ stepErrors.school }}</p>
                    </div>
                    <div>
                        <label for="onboard-course" class="label">Course / program <span class="font-normal text-sub">(optional)</span></label>
                        <input
                            id="onboard-course"
                            v-model="studentForm.course"
                            type="text"
                            maxlength="160"
                            class="input"
                            placeholder="e.g. BS Information Technology"
                        />
                        <p v-if="stepErrors.course" class="field-error">{{ stepErrors.course }}</p>
                    </div>
                    <div>
                        <label for="onboard-company" class="label">Host company / agency <span class="font-normal text-sub">(optional)</span></label>
                        <input
                            id="onboard-company"
                            v-model="studentForm.company"
                            type="text"
                            maxlength="160"
                            class="input"
                            placeholder="Where you render OJT hours"
                        />
                        <p v-if="stepErrors.company" class="field-error">{{ stepErrors.company }}</p>
                    </div>
                    <div>
                        <label for="onboard-supervisor" class="label">Supervisor name <span class="font-normal text-sub">(optional)</span></label>
                        <input
                            id="onboard-supervisor"
                            v-model="studentForm.supervisor_name"
                            type="text"
                            maxlength="160"
                            class="input"
                            placeholder="Printed on DTR signature blocks"
                        />
                        <p v-if="stepErrors.supervisor_name" class="field-error">{{ stepErrors.supervisor_name }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-4">
                    <button type="button" class="btn btn-secondary btn-sm" @click="step = 1">
                        Back
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                        <Spinner v-if="saving" />
                        <span>Continue to reminders</span>
                    </button>
                </div>
            </form>

            <!-- Step 3: Reminders & PWA install -->
            <div v-else class="mt-5 space-y-4">
                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="rounded-[18px] border border-line bg-surface/40 p-4">
                        <label class="flex cursor-pointer items-start gap-3">
                            <input
                                v-model="reminderForm.open_session_reminder_enabled"
                                type="checkbox"
                                class="mt-0.5 size-4 rounded border-line"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium text-fg">Email reminder if I forget to Time Out</span>
                                <span class="mt-0.5 block text-xs leading-relaxed text-sub">
                                    Sends one email if a duty session stays open past your scheduled shift end.
                                </span>
                            </span>
                        </label>

                        <div class="mt-3">
                            <label for="onboard-reminder-delay" class="label">Send reminder</label>
                            <UiSelect
                                id="onboard-reminder-delay"
                                v-model="reminderForm.open_session_reminder_minutes"
                                :options="REMINDER_OPTIONS"
                                :searchable="false"
                                :disabled="!reminderForm.open_session_reminder_enabled"
                            />
                        </div>
                    </div>

                    <div class="flex flex-col justify-between gap-3 rounded-[18px] border border-line bg-surface/40 p-4">
                        <div>
                            <p class="text-sm font-medium text-fg">Pin to home screen &amp; alerts</p>
                            <p class="mt-1 text-xs leading-relaxed text-sub">
                                Install OJT Tracker as an app for one-tap Time In / Time Out (server timestamps stay
                                live and authoritative).
                            </p>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button
                                v-if="pwa.canInstall"
                                type="button"
                                class="btn btn-primary btn-sm"
                                :disabled="pwa.installing"
                                @click="pwa.promptInstall()"
                            >
                                Install app
                            </button>
                            <button
                                v-if="browserSupported"
                                type="button"
                                class="btn btn-secondary btn-sm"
                                @click="toggleBrowserAlerts"
                            >
                                {{ browserAlertsOn ? 'Browser alerts enabled' : 'Enable browser alerts' }}
                            </button>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-4">
                    <button type="button" class="btn btn-secondary btn-sm" @click="step = 2">
                        Back
                    </button>
                    <button type="button" class="btn btn-primary btn-sm" :disabled="saving" @click="finishWizard">
                        <Spinner v-if="saving" />
                        Finish setup
                    </button>
                </div>
            </div>
        </div>
    </section>
</template>
