<script setup>
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import {
    AlertTriangle,
    CalendarDays,
    CheckCircle2,
    Clock,
    FileCheck2,
    Info,
    Moon,
    NotebookPen,
    Printer,
    RotateCcw,
    ShieldAlert,
    ShieldCheck,
    Sun,
    XCircle,
} from '@lucide/vue';
import BrandMark from '@/components/BrandMark.vue';
import ErrorState from '@/components/ErrorState.vue';
import OfflineBanner from '@/components/OfflineBanner.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import Spinner from '@/components/Spinner.vue';
import TurnstileWidget from '@/components/TurnstileWidget.vue';
import { ensureCsrfCookie, errorMessage, fieldErrors } from '@/services/api';
import { verificationsApi } from '@/services/endpoints';
import { useUiStore } from '@/stores/ui';
import { formatDate, formatDateTime, minutesToHM } from '@/utils/format';

const route = useRoute();
const ui = useUiStore();

const loading = ref(true);
const notFound = ref(false);
const loadError = ref('');
const data = ref(null);
const showAllDays = ref(false);

const turnstileRef = ref(null);
const turnstileToken = ref('');
const form = ref({
    reviewer_name: '',
    reviewer_title: '',
    reviewer_email: '',
    reviewer_remarks: '',
    attested: false,
});
const formErrors = ref({});
const generalError = ref('');
const submittingDecision = ref(null); // 'approve' | 'reject' | null

const token = computed(() => String(route.params.token || '').trim());
const tz = computed(() => data.value?.packet?.timezone || 'Asia/Manila');

const dtrRows = computed(() => {
    const days = data.value?.packet?.dtr_days || [];
    if (showAllDays.value) return days;
    const active = days.filter((d) => d.has_sessions || d.has_override);
    return active.length > 0 ? active : days;
});

const hiddenBlankDaysCount = computed(() => {
    const days = data.value?.packet?.dtr_days || [];
    const active = days.filter((d) => d.has_sessions || d.has_override);
    return Math.max(0, days.length - active.length);
});

const canSubmit = computed(
    () => Boolean(data.value && data.value.effective_status === 'pending' && !data.value.is_stale),
);

async function load() {
    if (!token.value) {
        notFound.value = true;
        loading.value = false;
        return;
    }

    loading.value = true;
    notFound.value = false;
    loadError.value = '';
    try {
        const response = await verificationsApi.inspectPublic(token.value);
        data.value = response.data?.data || null;
        if (data.value?.expected_supervisor_name && !form.value.reviewer_name) {
            form.value.reviewer_name = data.value.expected_supervisor_name;
        }
    } catch (requestError) {
        if (requestError?.response?.status === 404) {
            notFound.value = true;
        } else {
            loadError.value = errorMessage(requestError, 'Unable to load this verification record.');
        }
    } finally {
        loading.value = false;
    }
}

async function submit(decision) {
    if (submittingDecision.value !== null || !canSubmit.value) return;
    formErrors.value = {};
    generalError.value = '';

    if (decision === 'reject' && form.value.reviewer_remarks.trim() === '') {
        formErrors.value = {
            reviewer_remarks: 'Please include remarks explaining what needs to be revised before returning this DTR.',
        };
        return;
    }

    submittingDecision.value = decision;
    try {
        await ensureCsrfCookie();
        const payload = {
            decision,
            reviewer_name: form.value.reviewer_name.trim(),
            reviewer_title: form.value.reviewer_title.trim(),
            reviewer_email: form.value.reviewer_email.trim() || null,
            reviewer_remarks: form.value.reviewer_remarks.trim() || null,
            attested: Boolean(form.value.attested),
        };
        if (turnstileToken.value) {
            payload.turnstile_token = turnstileToken.value;
        }

        const response = await verificationsApi.submitDecision(token.value, payload);
        data.value = response.data?.data || data.value;
        ui.success(
            response.data?.message ||
                (decision === 'approve'
                    ? 'DTR verified and signed off successfully.'
                    : 'DTR returned to the intern with your remarks.'),
        );
        window.scrollTo({ top: 0, behavior: 'smooth' });
    } catch (requestError) {
        formErrors.value = fieldErrors(requestError);
        if (Object.keys(formErrors.value).length === 0) {
            generalError.value = errorMessage(requestError, 'Unable to record your verification decision.');
        }
        turnstileRef.value?.reset?.();
        if (requestError?.response?.status === 409) {
            await load();
        }
    } finally {
        submittingDecision.value = null;
    }
}

function printPage() {
    window.print();
}

onMounted(load);
</script>

<template>
    <div class="relative min-h-screen bg-bg text-fg">
        <!-- Ambient background glow -->
        <div class="pointer-events-none fixed inset-0 z-0 overflow-hidden print:hidden" aria-hidden="true">
            <div class="glow-warm absolute -top-40 right-[-8%] size-[480px] rounded-full opacity-60 blur-3xl"></div>
            <div class="glow-cool absolute bottom-[-18%] left-[-6%] size-[460px] rounded-full opacity-55 blur-3xl"></div>
        </div>

        <!-- Sticky top header -->
        <header class="sticky top-0 z-20 border-b border-line bg-bg/85 backdrop-blur-xl print:static print:border-b print:bg-white">
            <div class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3.5 sm:px-6">
                <RouterLink :to="{ name: 'landing' }" class="flex min-w-0 items-center gap-2.5">
                    <BrandMark class="size-8 shrink-0" />
                    <div class="min-w-0">
                        <span class="block truncate text-sm font-medium tracking-[-0.02em] text-fg">
                            Supervisor DTR Verification
                        </span>
                        <span class="block truncate text-[11px] text-sub">
                            OJT Duty Hours Tracker · Zero-login review
                        </span>
                    </div>
                </RouterLink>

                <div class="flex shrink-0 items-center gap-2 print:hidden">
                    <span
                        v-if="data?.reference_code"
                        class="hidden rounded-full border border-line bg-surface/60 px-3 py-1 font-mono text-[11px] font-medium text-fg sm:inline-flex"
                    >
                        {{ data.reference_code }}
                    </span>
                    <button
                        type="button"
                        class="icon-btn"
                        :aria-label="ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                        @click="ui.toggleTheme($event)"
                    >
                        <Sun v-if="ui.theme === 'dark'" class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                        <Moon v-else class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </header>

        <main class="relative z-10 mx-auto w-full max-w-5xl px-4 py-6 sm:px-6 sm:py-8">
            <OfflineBanner variant="public" class="mb-4 print:hidden" />

            <!-- Loading -->
            <SkeletonLoader v-if="loading" variant="reports" :rows="5" label="Loading DTR verification packet…" />

            <!-- Invalid / not found -->
            <section v-else-if="notFound" class="card card-pad mx-auto max-w-xl text-center">
                <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-danger-soft text-danger">
                    <ShieldAlert class="size-6" aria-hidden="true" />
                </div>
                <h1 class="mt-4 text-xl font-medium tracking-[-0.03em] text-fg">Verification link not found</h1>
                <p class="mt-2 text-sm leading-relaxed text-sub">
                    This link may have been mistyped, truncated, or removed. Ask the OJT intern to share a fresh
                    verification link from their Reports page.
                </p>
                <div class="mt-6">
                    <RouterLink :to="{ name: 'landing' }" class="btn btn-secondary btn-sm">
                        Go to OJT Duty Hours Tracker
                    </RouterLink>
                </div>
            </section>

            <!-- Transient load error -->
            <div v-else-if="loadError" class="card">
                <ErrorState :message="loadError" @retry="load" />
            </div>

            <!-- Loaded verification packet -->
            <div v-else-if="data" class="space-y-5">
                <!-- Status banner: Approved certificate -->
                <section
                    v-if="data.effective_status === 'approved' && data.review"
                    class="rounded-[22px] border border-success/35 bg-success-soft/80 p-5 shadow-[var(--card-shadow)] sm:p-6"
                    role="status"
                >
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex min-w-0 items-start gap-3.5">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-success/15 text-success">
                                <ShieldCheck class="size-5" aria-hidden="true" />
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h1 class="text-lg font-medium tracking-[-0.025em] text-fg">
                                        DTR Digitally Verified &amp; Signed Off
                                    </h1>
                                    <span class="badge badge-emerald font-mono">{{ data.reference_code }}</span>
                                </div>
                                <p class="mt-1.5 text-sm text-fg">
                                    Signed off by
                                    <strong class="font-medium">{{ data.review.reviewer_name }}</strong>
                                    ({{ data.review.reviewer_title }}) on
                                    <strong class="font-medium tabular-nums">{{ formatDateTime(data.review.reviewed_at, tz) }}</strong>
                                </p>
                                <p
                                    v-if="data.review.reviewer_remarks"
                                    class="mt-2 rounded-[14px] border border-success/25 bg-card/70 px-3.5 py-2.5 text-xs leading-relaxed whitespace-pre-line text-fg"
                                >
                                    Supervisor remarks: “{{ data.review.reviewer_remarks }}”
                                </p>
                                <p class="mt-2 text-xs text-sub">
                                    Covered attendance rows are marked Verified and this sign-off stamp prints automatically on the trainee's exported PH DTR PDF.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm shrink-0 print:hidden"
                            @click="printPage"
                        >
                            <Printer class="size-3.5" aria-hidden="true" />
                            Print receipt
                        </button>
                    </div>
                </section>

                <!-- Status banner: Returned / rejected -->
                <section
                    v-else-if="data.effective_status === 'rejected' && data.review"
                    class="rounded-[22px] border border-warning/35 bg-warning-soft/80 p-5 sm:p-6"
                    role="status"
                >
                    <div class="flex items-start gap-3.5">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-warning/15 text-warning">
                            <RotateCcw class="size-5" aria-hidden="true" />
                        </span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h1 class="text-lg font-medium tracking-[-0.025em] text-fg">Returned for Revision</h1>
                                <span class="badge badge-amber font-mono">{{ data.reference_code }}</span>
                            </div>
                            <p class="mt-1.5 text-sm text-fg">
                                Reviewed by <strong class="font-medium">{{ data.review.reviewer_name }}</strong>
                                ({{ data.review.reviewer_title }}) on
                                <strong class="font-medium tabular-nums">{{ formatDateTime(data.review.reviewed_at, tz) }}</strong>
                            </p>
                            <p
                                v-if="data.review.reviewer_remarks"
                                class="mt-2 rounded-[14px] border border-warning/30 bg-card/70 px-3.5 py-2.5 text-xs leading-relaxed whitespace-pre-line text-fg"
                            >
                                Remarks: “{{ data.review.reviewer_remarks }}”
                            </p>
                            <p class="mt-2 text-xs text-sub">
                                Attendance records remain unverified until the intern resolves these notes and shares a fresh link.
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Status banner: Revoked -->
                <section
                    v-else-if="data.effective_status === 'revoked'"
                    class="rounded-[22px] border border-line-strong bg-surface/70 p-5 sm:p-6"
                    role="status"
                >
                    <div class="flex items-start gap-3">
                        <XCircle class="mt-0.5 size-5 shrink-0 text-sub" aria-hidden="true" />
                        <div>
                            <h1 class="text-base font-medium text-fg">Verification link revoked</h1>
                            <p class="mt-1 text-xs leading-relaxed text-sub">
                                The intern revoked link <span class="font-mono text-fg">{{ data.reference_code }}</span>
                                before sign-off. Request a newly generated link if review is still needed.
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Status banner: Expired -->
                <section
                    v-else-if="data.effective_status === 'expired'"
                    class="rounded-[22px] border border-warning/35 bg-warning-soft/75 p-5 sm:p-6"
                    role="status"
                >
                    <div class="flex items-start gap-3">
                        <Clock class="mt-0.5 size-5 shrink-0 text-warning" aria-hidden="true" />
                        <div>
                            <h1 class="text-base font-medium text-fg">Verification link expired</h1>
                            <p class="mt-1 text-xs leading-relaxed text-sub">
                                Link <span class="font-mono text-fg">{{ data.reference_code }}</span> expired on
                                <strong class="font-medium text-fg">{{ formatDateTime(data.expires_at, tz) }}</strong>.
                                Ask the intern to generate a fresh link from their Reports page.
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Status banner: Stale snapshot warning -->
                <section
                    v-else-if="data.is_stale"
                    class="rounded-[22px] border border-danger/35 bg-danger-soft/80 p-5 sm:p-6"
                    role="alert"
                >
                    <div class="flex items-start gap-3">
                        <AlertTriangle class="mt-0.5 size-5 shrink-0 text-danger" aria-hidden="true" />
                        <div>
                            <h1 class="text-base font-medium text-danger">Records changed after this link was created</h1>
                            <p class="mt-1 text-xs leading-relaxed text-fg">
                                One or more attendance entries covered by <span class="font-mono">{{ data.reference_code }}</span>
                                were modified after this verification link was generated. To protect record integrity,
                                sign-off is disabled — ask the intern to generate a new verification link reflecting the updated rows.
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Pending active heading -->
                <section v-else class="card card-pad">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="badge badge-amber">Awaiting supervisor sign-off</span>
                                <span class="badge badge-slate font-mono">{{ data.reference_code }}</span>
                            </div>
                            <h1 class="mt-3 text-[1.6rem] leading-tight font-medium tracking-[-0.035em] text-fg">
                                Review {{ data.trainee.name }}'s Daily Time Record
                            </h1>
                            <p class="mt-1.5 text-sm leading-relaxed text-sub">
                                Inspect the server-calculated AM/PM attendance, self-correction flags, and daily
                                activities below, then sign off or return with remarks. No login required.
                            </p>
                        </div>
                        <p class="text-xs text-sub">
                            Expires <strong class="font-medium text-fg tabular-nums">{{ formatDateTime(data.expires_at, tz) }}</strong>
                        </p>
                    </div>
                </section>

                <!-- Trainee metadata & period summary -->
                <section class="card overflow-hidden">
                    <div class="grid gap-3 border-b border-line bg-surface/30 p-5 sm:grid-cols-2 lg:grid-cols-4 sm:p-6">
                        <div>
                            <p class="eyebrow">Trainee</p>
                            <p class="mt-1 text-sm font-medium text-fg">{{ data.trainee.name }}</p>
                            <p v-if="data.trainee.student_no" class="text-xs text-sub">ID: {{ data.trainee.student_no }}</p>
                        </div>
                        <div>
                            <p class="eyebrow">School &amp; course</p>
                            <p class="mt-1 text-sm font-medium text-fg">{{ data.trainee.school || '—' }}</p>
                            <p v-if="data.trainee.course" class="text-xs text-sub">{{ data.trainee.course }}</p>
                        </div>
                        <div>
                            <p class="eyebrow">Host company</p>
                            <p class="mt-1 text-sm font-medium text-fg">{{ data.trainee.company || '—' }}</p>
                            <p v-if="data.packet.term_name" class="text-xs text-sub">{{ data.packet.term_name }}</p>
                        </div>
                        <div>
                            <p class="eyebrow">Covered period</p>
                            <p class="mt-1 text-sm font-medium text-fg tabular-nums">
                                {{ formatDate(data.packet.from, { month: 'short', day: 'numeric' }) }} –
                                {{ formatDate(data.packet.to) }}
                            </p>
                            <p class="text-xs text-sub">Times in {{ tz }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-px bg-line lg:grid-cols-4">
                        <div class="bg-card p-4 sm:p-5">
                            <p class="stat-label">Days present</p>
                            <p class="mt-2 text-xl font-medium tracking-[-0.03em] text-fg tabular-nums">
                                {{ data.packet.totals.days_present }}
                            </p>
                            <p class="mt-1 text-xs text-sub">
                                {{ data.packet.totals.sessions }} completed {{ data.packet.totals.sessions === 1 ? 'shift' : 'shifts' }}
                            </p>
                        </div>
                        <div class="bg-card p-4 sm:p-5">
                            <p class="stat-label">Rendered hours</p>
                            <p class="mt-2 text-xl font-medium tracking-[-0.03em] text-accent tabular-nums">
                                {{ minutesToHM(data.packet.totals.rendered_minutes) }}
                            </p>
                            <p class="mt-1 text-xs text-sub">
                                Reg {{ minutesToHM(data.packet.totals.regular_minutes) }} · OT {{ minutesToHM(data.packet.totals.overtime_minutes) }}
                            </p>
                        </div>
                        <div class="bg-card p-4 sm:p-5">
                            <p class="stat-label">Breaks deducted</p>
                            <p class="mt-2 text-xl font-medium tracking-[-0.03em] text-fg tabular-nums">
                                {{ minutesToHM(data.packet.totals.break_minutes) }}
                            </p>
                            <p class="mt-1 text-xs text-sub">Server-calculated per policy</p>
                        </div>
                        <div class="bg-card p-4 sm:p-5">
                            <p class="stat-label">Review flags</p>
                            <p
                                class="mt-2 text-xl font-medium tracking-[-0.03em] tabular-nums"
                                :class="data.packet.totals.self_corrected_sessions > 0 ? 'text-warning' : 'text-fg'"
                            >
                                {{ data.packet.totals.self_corrected_sessions }} self-corrected
                            </p>
                            <p class="mt-1 text-xs text-sub">
                                {{ data.packet.totals.late_sessions }} late · {{ data.packet.totals.activities_logged }} activities
                            </p>
                        </div>
                    </div>
                </section>

                <!-- AM/PM DTR table -->
                <section class="card overflow-hidden" aria-labelledby="verify-dtr-heading">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4 sm:px-6">
                        <div class="flex items-center gap-2">
                            <CalendarDays class="size-4 text-accent" :stroke-width="1.75" aria-hidden="true" />
                            <h2 id="verify-dtr-heading" class="card-title">Daily Time Record (AM / PM)</h2>
                        </div>
                        <button
                            v-if="hiddenBlankDaysCount > 0"
                            type="button"
                            class="btn btn-secondary btn-sm print:hidden"
                            @click="showAllDays = !showAllDays"
                        >
                            {{ showAllDays ? 'Duty days only' : `Show all calendar days (+${hiddenBlankDaysCount})` }}
                        </button>
                    </div>

                    <!-- Desktop table -->
                    <div class="hidden overflow-x-auto md:block">
                        <table class="w-full min-w-[720px]">
                            <thead class="border-b border-line bg-surface/40">
                                <tr>
                                    <th class="th">Date</th>
                                    <th class="th text-center">AM In</th>
                                    <th class="th text-center">AM Out</th>
                                    <th class="th text-center">PM In</th>
                                    <th class="th text-center">PM Out</th>
                                    <th class="th text-right">Rendered</th>
                                    <th class="th">Remarks &amp; flags</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                <tr
                                    v-for="day in dtrRows"
                                    :key="day.date"
                                    :class="!day.has_sessions ? 'bg-surface/20 text-mute' : ''"
                                >
                                    <td class="td whitespace-nowrap font-medium text-fg">
                                        {{ day.day_short }} · {{ formatDate(day.date, { month: 'short', day: 'numeric' }) }}
                                    </td>
                                    <td class="td text-center tabular-nums">{{ day.am_in }}</td>
                                    <td class="td text-center tabular-nums">{{ day.am_out }}</td>
                                    <td class="td text-center tabular-nums">{{ day.pm_in }}</td>
                                    <td class="td text-center tabular-nums">{{ day.pm_out }}</td>
                                    <td class="td text-right font-medium text-fg tabular-nums">
                                        {{ day.has_sessions ? minutesToHM(day.rendered_minutes) : '—' }}
                                    </td>
                                    <td class="td text-xs text-sub">{{ day.remarks || '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Mobile stacked cards -->
                    <ul class="divide-y divide-line md:hidden">
                        <li
                            v-for="day in dtrRows"
                            :key="day.date"
                            class="px-4 py-3.5"
                            :class="!day.has_sessions ? 'bg-surface/20' : ''"
                        >
                            <div class="flex items-center justify-between gap-3">
                                <p class="text-sm font-medium text-fg">
                                    {{ day.day_short }} · {{ formatDate(day.date, { month: 'short', day: 'numeric' }) }}
                                </p>
                                <p class="text-sm font-medium text-fg tabular-nums">
                                    {{ day.has_sessions ? minutesToHM(day.rendered_minutes) : '—' }}
                                </p>
                            </div>
                            <div v-if="day.has_sessions" class="mt-2 grid grid-cols-2 gap-2 text-xs text-sub tabular-nums">
                                <p>AM: <span class="text-fg">{{ day.am_in }} – {{ day.am_out }}</span></p>
                                <p>PM: <span class="text-fg">{{ day.pm_in }} – {{ day.pm_out }}</span></p>
                            </div>
                            <p v-if="day.remarks" class="mt-1.5 text-xs text-sub">{{ day.remarks }}</p>
                        </li>
                    </ul>
                </section>

                <!-- Daily activities / weekly narrative -->
                <section
                    v-if="(data.packet.narrative_weeks || []).length > 0"
                    class="card overflow-hidden"
                    aria-labelledby="verify-activities-heading"
                >
                    <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-4 sm:px-6">
                        <div class="flex items-center gap-2">
                            <NotebookPen class="size-4 text-accent" :stroke-width="1.75" aria-hidden="true" />
                            <h2 id="verify-activities-heading" class="card-title">Logged daily activities</h2>
                        </div>
                        <span class="badge badge-slate tabular-nums">
                            {{ data.packet.totals.activities_logged }}
                            {{ data.packet.totals.activities_logged === 1 ? 'entry' : 'entries' }}
                        </span>
                    </div>

                    <div class="divide-y divide-line">
                        <div
                            v-for="week in data.packet.narrative_weeks"
                            :key="week.number"
                            class="p-5 sm:p-6"
                        >
                            <p class="eyebrow mb-3">
                                Week {{ week.number }} · {{ week.label }}
                            </p>
                            <ul class="space-y-3">
                                <li
                                    v-for="entry in week.entries"
                                    :key="`${entry.date}-${entry.title}-${entry.id || ''}`"
                                    class="rounded-[14px] border border-line bg-surface/35 px-4 py-3"
                                >
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <p class="text-sm font-medium text-fg">{{ entry.title }}</p>
                                        <span class="text-xs text-mute tabular-nums">{{ formatDate(entry.date) }}</span>
                                    </div>
                                    <p v-if="entry.description" class="mt-1 text-xs leading-relaxed whitespace-pre-line text-sub">
                                        {{ entry.description }}
                                    </p>
                                </li>
                            </ul>
                        </div>
                    </div>
                </section>

                <!-- Supervisor Sign-Off Form (active pending & non-stale only) -->
                <section
                    v-if="canSubmit"
                    class="card card-pad print:hidden"
                    aria-labelledby="sign-off-heading"
                >
                    <div class="flex items-start gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-accent-soft text-accent">
                            <FileCheck2 class="size-5" aria-hidden="true" />
                        </span>
                        <div>
                            <h2 id="sign-off-heading" class="text-lg font-medium tracking-[-0.025em] text-fg">
                                Supervisor sign-off
                            </h2>
                            <p class="mt-1 text-xs leading-relaxed text-sub">
                                Approving marks all {{ data.packet.totals.sessions }} completed session(s) above as
                                <strong class="font-medium text-fg">Verified</strong> and prints your name, title,
                                timestamp, and reference ID on the trainee's exported PH DTR PDF.
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="generalError"
                        class="mt-4 flex items-start gap-2.5 rounded-[16px] border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger"
                        role="alert"
                    >
                        <AlertTriangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <span>{{ generalError }}</span>
                    </div>

                    <form class="mt-5 space-y-4" novalidate @submit.prevent="submit('approve')">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="reviewer-name" class="label">Your full name</label>
                                <input
                                    id="reviewer-name"
                                    v-model.trim="form.reviewer_name"
                                    type="text"
                                    maxlength="120"
                                    required
                                    class="input"
                                    :class="{ 'input-error': formErrors.reviewer_name }"
                                    placeholder="e.g., Engr. Maria Santos"
                                />
                                <p v-if="formErrors.reviewer_name" class="field-error">{{ formErrors.reviewer_name }}</p>
                            </div>

                            <div>
                                <label for="reviewer-title" class="label">Position / title</label>
                                <input
                                    id="reviewer-title"
                                    v-model.trim="form.reviewer_title"
                                    type="text"
                                    maxlength="120"
                                    required
                                    class="input"
                                    :class="{ 'input-error': formErrors.reviewer_title }"
                                    placeholder="e.g., IT Supervisor / OJT Adviser"
                                />
                                <p v-if="formErrors.reviewer_title" class="field-error">{{ formErrors.reviewer_title }}</p>
                            </div>
                        </div>

                        <div>
                            <label for="reviewer-email" class="label">Email address (optional — for confirmation receipt)</label>
                            <input
                                id="reviewer-email"
                                v-model.trim="form.reviewer_email"
                                type="email"
                                maxlength="190"
                                class="input"
                                :class="{ 'input-error': formErrors.reviewer_email }"
                                placeholder="supervisor@company.com"
                            />
                            <p v-if="formErrors.reviewer_email" class="field-error">{{ formErrors.reviewer_email }}</p>
                        </div>

                        <div>
                            <label for="reviewer-remarks" class="label">
                                Remarks (optional for approval, required if returning for revision)
                            </label>
                            <textarea
                                id="reviewer-remarks"
                                v-model="form.reviewer_remarks"
                                rows="3"
                                maxlength="1000"
                                class="input"
                                :class="{ 'input-error': formErrors.reviewer_remarks }"
                                placeholder="Optional feedback on attendance, punctuality, or requested edits…"
                            ></textarea>
                            <p v-if="formErrors.reviewer_remarks" class="field-error">{{ formErrors.reviewer_remarks }}</p>
                        </div>

                        <label class="flex cursor-pointer items-start gap-2.5 rounded-[16px] border border-line bg-surface/40 px-4 py-3 text-xs leading-relaxed text-fg">
                            <input
                                v-model="form.attested"
                                type="checkbox"
                                class="mt-0.5 size-4 shrink-0 rounded border-line"
                            />
                            <span>
                                I confirm that I have reviewed {{ data.trainee.name }}'s server-recorded attendance and
                                activity summary for <strong>{{ data.packet.from }} to {{ data.packet.to }}</strong>,
                                and that this sign-off may be logged in the trainee's audit trail.
                            </span>
                        </label>
                        <p v-if="formErrors.attested" class="field-error !mt-1">{{ formErrors.attested }}</p>

                        <TurnstileWidget
                            ref="turnstileRef"
                            v-model="turnstileToken"
                            action="verify_dtr"
                            :error="formErrors.turnstile_token"
                        />

                        <div class="flex flex-col-reverse gap-2.5 border-t border-line pt-4 sm:flex-row sm:items-center sm:justify-end">
                            <button
                                type="button"
                                class="btn btn-secondary"
                                :disabled="submittingDecision !== null"
                                @click="submit('reject')"
                            >
                                <Spinner v-if="submittingDecision === 'reject'" />
                                <RotateCcw v-else class="size-4" aria-hidden="true" />
                                Return for revision
                            </button>
                            <button
                                type="submit"
                                class="btn btn-success"
                                :disabled="submittingDecision !== null"
                            >
                                <Spinner v-if="submittingDecision === 'approve'" />
                                <CheckCircle2 v-else class="size-4" aria-hidden="true" />
                                Approve &amp; Sign Off
                            </button>
                        </div>
                    </form>
                </section>

                <!-- Footer integrity note -->
                <p class="flex items-start gap-2.5 px-1 text-xs leading-relaxed text-sub">
                    <Info class="mt-0.5 size-3.5 shrink-0 text-mute" :stroke-width="1.75" aria-hidden="true" />
                    <span>
                        All hours above are computed server-side in integer minutes using immutable policy snapshots.
                        If any verified session is later edited by the trainee, its verification status automatically resets to unverified.
                    </span>
                </p>
            </div>
        </main>
    </div>
</template>
