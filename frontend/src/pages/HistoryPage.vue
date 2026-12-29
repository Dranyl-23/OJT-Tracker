<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import {
    CalendarClock,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    Pencil,
    Plus,
    Search,
    ShieldCheck,
    Trash2,
} from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import LoadingState from '@/components/LoadingState.vue';
import PageHeader from '@/components/PageHeader.vue';
import SavedPresetsBar from '@/components/SavedPresetsBar.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import Spinner from '@/components/Spinner.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import UiDatePicker from '@/components/UiDatePicker.vue';
import UiModal from '@/components/UiModal.vue';
import UiSelect from '@/components/UiSelect.vue';
import { attendanceApi, correctionsApi } from '@/services/endpoints';
import { errorMessage, fieldErrors } from '@/services/api';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import {
    formatDate,
    formatDateTime,
    formatTime,
    minutesToHM,
    minutesToShort,
    utcIsoToZonedInput,
    zonedInputToUtcIso,
} from '@/utils/format';

const ojt = useOjtStore();
const ui = useUiStore();
const route = useRoute();

const tz = computed(() => ojt.timezone);

/* ------------------------------ List state ------------------------------ */
const filters = reactive({ from: '', to: '', status: '', flag: '', q: '' });
const statusOptions = [
    { value: '', label: 'All statuses', hint: 'Show completed and active sessions.' },
    { value: 'completed', label: 'Completed', hint: 'Sessions that have been timed out.' },
    { value: 'open', label: 'Active / open', hint: 'Sessions still on duty.' },
];
const flagOptions = [
    { value: '', label: 'All flags', hint: 'Show every record regardless of flag.' },
    { value: 'late', label: 'Late arrivals', hint: 'Clocked in past policy grace period.' },
    { value: 'self_corrected', label: 'Self-corrected', hint: 'Adjusted through self-approved correction.' },
    { value: 'verified', label: 'Verified', hint: 'Approved by coordinator or supervisor.' },
    { value: 'unverified', label: 'Unverified', hint: 'Pending supervisor review.' },
];
const records = ref([]);
const meta = ref(null);
const loading = ref(true);
const error = ref('');

const hasActiveFilters = computed(() => Boolean(filters.from || filters.to || filters.status || filters.flag || filters.q.trim()));

async function load(page = 1, { silent = false } = {}) {
    if (!silent) loading.value = true;
    error.value = '';
    try {
        const params = { page, per_page: 10 };
        if (filters.from) params.from = filters.from;
        if (filters.to) params.to = filters.to;
        if (filters.status) params.status = filters.status;
        if (filters.flag) params.flag = filters.flag;
        if (filters.q.trim()) params.q = filters.q.trim();
        const response = await attendanceApi.list(params);
        records.value = response.data.data;
        meta.value = response.data.meta;
    } catch (requestError) {
        error.value = errorMessage(requestError, 'Unable to load attendance history.');
    } finally {
        if (!silent) loading.value = false;
    }
}

function clearFilters() {
    filters.from = '';
    filters.to = '';
    filters.status = '';
    filters.flag = '';
    filters.q = '';
    load(1);
}

function applyDatePreset({ from, to }) {
    filters.from = from;
    filters.to = to;
    load(1);
}

function applySavedPreset(saved) {
    filters.from = saved.from || '';
    filters.to = saved.to || '';
    filters.status = saved.status || '';
    filters.flag = saved.flag || '';
    filters.q = saved.q || '';
    load(1);
}

function statusLabel(record) {
    return record.status === 'open' ? 'Active' : 'Completed';
}

/* ------------------------------ Detail state ----------------------------- */
const detailOpen = ref(false);
const detailLoading = ref(false);
const detailError = ref('');
const detail = ref(null);
const detailMeta = ref({ corrections: [], audit_logs: [] });
const detailId = ref(null);

async function openDetail(id) {
    detailId.value = id;
    detailOpen.value = true;
    detail.value = null;
    detailMeta.value = { corrections: [], audit_logs: [] };
    await loadDetail();
}

async function loadDetail() {
    if (!detailId.value) return;
    detailLoading.value = true;
    detailError.value = '';
    try {
        const response = await attendanceApi.get(detailId.value);
        detail.value = response.data.data;
        detailMeta.value = response.data.meta || { corrections: [], audit_logs: [] };
        remarksDraft.value = detail.value.remarks || '';
        resetCorrectionForm();
    } catch (requestError) {
        detailError.value = errorMessage(requestError, 'Unable to load this record.');
    } finally {
        detailLoading.value = false;
    }
}

async function refreshAll() {
    await loadDetail();
    await load(meta.value?.current_page || 1, { silent: true });
}

/* ------------------------------ Remarks ----------------------------- */
const remarksDraft = ref('');
const savingRemarks = ref(false);

async function saveRemarks() {
    if (!detail.value) return;
    savingRemarks.value = true;
    try {
        const response = await attendanceApi.updateRemarks(detail.value.id, remarksDraft.value || null);
        detail.value = { ...detail.value, ...response.data.data };
        remarksDraft.value = detail.value.remarks || '';
        ui.success('Remarks saved.');
        await load(meta.value?.current_page || 1);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Unable to save remarks.'));
    } finally {
        savingRemarks.value = false;
    }
}

/* ------------------------------ Correction request ---------------------------- */
const showCorrectionForm = ref(false);
const correctionForm = reactive({ time_in: '', time_out: '', reason: '', breaks: [] });
const correctionErrors = ref({});
const submittingCorrection = ref(false);

function resetCorrectionForm() {
    correctionErrors.value = {};
    showCorrectionForm.value = false;
    if (!detail.value) return;
    correctionForm.time_in = utcIsoToZonedInput(detail.value.time_in_at, tz.value);
    correctionForm.time_out = utcIsoToZonedInput(detail.value.time_out_at, tz.value);
    correctionForm.reason = '';
    correctionForm.breaks = (detail.value.breaks || []).map((item) => ({
        start: utcIsoToZonedInput(item.break_start_at, tz.value),
        end: utcIsoToZonedInput(item.break_end_at || item.break_start_at, tz.value),
    }));
}

function openCorrectionForm() {
    resetCorrectionForm();
    showCorrectionForm.value = true;
}

function addBreakRow() {
    if (correctionForm.breaks.length >= 10) return;
    correctionForm.breaks.push({ start: '', end: '' });
}

function removeBreakRow(index) {
    correctionForm.breaks.splice(index, 1);
}

function validateCorrection() {
    const errors = {};
    if (!correctionForm.time_in) errors.time_in_at = 'Choose the corrected time in.';
    if (!correctionForm.time_out) errors.time_out_at = 'Choose the corrected time out.';
    if (!correctionForm.reason || correctionForm.reason.trim().length < 5) {
        errors.reason = 'Explain the correction in at least 5 characters.';
    }
    correctionErrors.value = errors;
    return Object.keys(errors).length === 0;
}

async function submitCorrection() {
    if (!detail.value || submittingCorrection.value) return;
    if (!validateCorrection()) return;
    submittingCorrection.value = true;
    correctionErrors.value = {};

    const payload = {
        time_in_at: zonedInputToUtcIso(correctionForm.time_in, tz.value),
        time_out_at: zonedInputToUtcIso(correctionForm.time_out, tz.value),
        reason: correctionForm.reason,
    };

    if (detail.value.policy?.break_policy === 'manual') {
        payload.breaks = correctionForm.breaks
            .filter((row) => row.start && row.end)
            .map((row) => ({
                start_at: zonedInputToUtcIso(row.start, tz.value),
                end_at: zonedInputToUtcIso(row.end, tz.value),
            }));
    }

    try {
        await correctionsApi.create(detail.value.id, payload);
        ui.success('Correction request recorded as pending. Review it below.');
        await refreshAll();
    } catch (requestError) {
        correctionErrors.value = fieldErrors(requestError);
        if (Object.keys(correctionErrors.value).length === 0) {
            ui.error(errorMessage(requestError, 'Unable to submit the correction request.'));
        }
    } finally {
        submittingCorrection.value = false;
    }
}

/* ------------------------------ Review correction ----------------------------- */
const reviewOpen = ref(false);
const reviewTarget = ref(null);
const reviewNotes = ref('');
const reviewing = ref(false);

function askReview(correction, action) {
    reviewTarget.value = { correction, action };
    reviewNotes.value = '';
    reviewOpen.value = true;
}

async function confirmReview() {
    if (!reviewTarget.value || reviewing.value) return;
    reviewing.value = true;
    const { correction, action } = reviewTarget.value;
    try {
        if (action === 'apply') {
            const response = await correctionsApi.apply(correction.id, reviewNotes.value || null);
            ui.success(`Correction applied. Updated rendered time: ${minutesToHM(response.data.data.rendered_minutes)}.`);
        } else {
            await correctionsApi.reject(correction.id, reviewNotes.value || null);
            ui.success('Correction request rejected. The original record was kept.');
        }
        reviewOpen.value = false;
        await refreshAll();
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Unable to review this correction.'));
    } finally {
        reviewing.value = false;
    }
}

function correctionTone(status) {
    return { pending: 'badge-amber', applied: 'badge-emerald', rejected: 'badge-rose' }[status] || 'badge-slate';
}

function actionLabel(action) {
    const labels = {
        'attendance.time_in': 'Timed in',
        'attendance.time_out': 'Timed out',
        'attendance.break_started': 'Break started',
        'attendance.break_ended': 'Break ended',
        'attendance.remarks_updated': 'Remarks updated',
        'attendance.reminder_sent': 'Time Out reminder sent',
        'correction.requested': 'Correction requested',
        'correction.applied': 'Correction applied (self-approved)',
        'correction.rejected': 'Correction rejected',
    };
    return labels[action] || action;
}

onMounted(async () => {
    await load(1);
    const requested = Number(route.query.record);
    if (Number.isInteger(requested) && requested > 0) {
        openDetail(requested);
    }
});
</script>

<template>
    <div>
        <PageHeader title="Attendance history" subtitle="Every duty session, its calculation breakdown, corrections, and audit trail." />

        <!-- Filters -->
        <section class="card card-pad mb-5" aria-label="Filter attendance history">
            <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-[1.45fr_1fr_1fr_0.9fr_0.9fr_auto]" @submit.prevent="load(1)">
                <div class="min-w-0">
                    <label for="filter-search" class="label">Search remarks or date</label>
                    <div class="relative">
                        <Search class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-mute" aria-hidden="true" />
                        <input
                            id="filter-search"
                            v-model="filters.q"
                            type="search"
                            maxlength="100"
                            class="input pl-10"
                            placeholder="Keyword or YYYY-MM-DD"
                        />
                    </div>
                </div>
                <div class="min-w-0">
                    <label for="filter-from" class="label">From date</label>
                    <UiDatePicker id="filter-from" v-model="filters.from" clearable placeholder="Any start date" />
                </div>
                <div class="min-w-0">
                    <label for="filter-to" class="label">To date</label>
                    <UiDatePicker id="filter-to" v-model="filters.to" clearable placeholder="Any end date" />
                </div>
                <div class="min-w-0">
                    <label for="filter-status" class="label">Status</label>
                    <UiSelect
                        id="filter-status"
                        v-model="filters.status"
                        :options="statusOptions"
                        placeholder="All statuses"
                    />
                </div>
                <div class="min-w-0">
                    <label for="filter-flag" class="label">Flag</label>
                    <UiSelect
                        id="filter-flag"
                        v-model="filters.flag"
                        :options="flagOptions"
                        placeholder="All flags"
                    />
                </div>
                <div class="flex min-w-0 items-end gap-2">
                    <button type="submit" class="btn btn-primary flex-1 2xl:flex-none">
                        <Search class="size-4" :stroke-width="1.75" aria-hidden="true" />
                        Apply
                    </button>
                    <button type="button" class="btn btn-secondary" @click="clearFilters">Clear</button>
                </div>
            </form>

            <SavedPresetsBar
                scope="history"
                :current-filters="filters"
                :has-active-filters="hasActiveFilters"
                @apply-preset="applyDatePreset"
                @apply-saved="applySavedPreset"
            />
        </section>

        <section class="card overflow-hidden">
            <SkeletonLoader v-if="loading" variant="table" :rows="6" label="Loading attendance history…" />

            <ErrorState v-else-if="error" :message="error" @retry="load(meta?.current_page || 1)" />

            <EmptyState
                v-else-if="records.length === 0"
                title="No attendance records found"
                :description="hasActiveFilters ? 'Try widening or clearing your search and filters.' : 'Completed duty sessions will appear here after you time in and time out.'"
            >
                <template #icon><CalendarClock class="size-6" aria-hidden="true" /></template>
            </EmptyState>

            <template v-else>
                <!-- Desktop table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full min-w-[760px]">
                        <thead class="border-b border-line bg-surface/40">
                            <tr>
                                <th class="th">Date</th>
                                <th class="th">Time in – time out ({{ tz }})</th>
                                <th class="th">Status</th>
                                <th class="th text-right">Break</th>
                                <th class="th text-right">Rendered</th>
                                <th class="th text-right">Details</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr v-for="record in records" :key="record.id" class="transition hover:bg-surface/25">
                                <td class="td">
                                    <p class="font-medium text-fg">{{ formatDate(record.attendance_date) }}</p>
                                    <p class="mt-1 text-xs text-sub">Policy v{{ record.policy_version ?? '—' }}</p>
                                </td>
                                <td class="td tabular-nums">
                                    {{ formatTime(record.time_in_at, tz) }}
                                    <template v-if="record.time_out_at"> – {{ formatTime(record.time_out_at, tz) }}</template>
                                    <template v-else><span class="text-mute"> – in progress</span></template>
                                </td>
                                <td class="td">
                                    <div class="flex flex-wrap gap-1.5">
                                        <span class="badge" :class="record.status === 'open' ? 'badge-emerald' : 'badge-slate'">{{ statusLabel(record) }}</span>
                                        <span v-if="record.verification_status === 'verified'" class="badge badge-emerald">Verified</span>
                                        <span v-if="record.is_late" class="badge badge-amber">Late</span>
                                        <span v-if="record.is_self_corrected" class="badge badge-sky">Self-corrected</span>
                                    </div>
                                </td>
                                <td class="td text-right tabular-nums">{{ record.status === 'completed' ? minutesToShort(record.break_minutes) : '—' }}</td>
                                <td class="td text-right font-medium text-fg tabular-nums">
                                    {{ record.status === 'completed' ? minutesToHM(record.rendered_minutes) : '—' }}
                                </td>
                                <td class="td text-right">
                                    <button type="button" class="btn btn-secondary btn-sm" @click="openDetail(record.id)">View</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile cards -->
                <ul class="divide-y divide-line md:hidden">
                    <li v-for="record in records" :key="record.id" class="p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-medium text-fg">{{ formatDate(record.attendance_date) }}</p>
                                <p class="mt-1 text-xs text-sub tabular-nums">
                                    {{ formatTime(record.time_in_at, tz) }}
                                    <template v-if="record.time_out_at">– {{ formatTime(record.time_out_at, tz) }}</template>
                                    <template v-else><span class="text-mute">· in progress</span></template>
                                </p>
                            </div>
                            <p v-if="record.status === 'completed'" class="text-sm font-medium text-fg tabular-nums">
                                {{ minutesToHM(record.rendered_minutes) }}
                            </p>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-1.5">
                            <span class="badge" :class="record.status === 'open' ? 'badge-emerald' : 'badge-slate'">{{ statusLabel(record) }}</span>
                            <span v-if="record.verification_status === 'verified'" class="badge badge-emerald">Verified</span>
                            <span v-if="record.is_late" class="badge badge-amber">Late</span>
                            <span v-if="record.is_self_corrected" class="badge badge-sky">Self-corrected</span>
                            <button type="button" class="btn btn-secondary btn-sm ml-auto" @click="openDetail(record.id)">View details</button>
                        </div>
                    </li>
                </ul>

                <!-- Pagination -->
                <div v-if="meta && meta.last_page > 1" class="flex flex-col items-center justify-between gap-3 border-t border-line px-5 py-3.5 sm:flex-row sm:px-6">
                    <p class="text-xs text-sub">
                        Page {{ meta.current_page }} of {{ meta.last_page }} <span class="text-mute">·</span> {{ meta.total }} record{{ meta.total === 1 ? '' : 's' }}
                    </p>
                    <div class="flex items-center gap-2">
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="meta.current_page <= 1 || loading" @click="load(meta.current_page - 1)">
                            <ChevronLeft class="size-4" aria-hidden="true" />
                            Previous
                        </button>
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="meta.current_page >= meta.last_page || loading" @click="load(meta.current_page + 1)">
                            Next
                            <ChevronRight class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </template>
        </section>

        <!-- Detail modal -->
        <UiModal v-model="detailOpen" title="Attendance record" size="xl">
            <LoadingState v-if="detailLoading" label="Loading record…" />
            <ErrorState v-else-if="detailError" :message="detailError" @retry="loadDetail" />

            <div v-else-if="detail" class="space-y-6">
                <!-- Summary -->
                <section>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="badge" :class="detail.status === 'open' ? 'badge-emerald' : 'badge-slate'">{{ statusLabel(detail) }}</span>
                        <span class="badge" :class="detail.verification_status === 'verified' ? 'badge-emerald' : 'badge-slate'">
                            {{ detail.verification_status === 'verified' ? 'Supervisor verified' : detail.verification_status === 'pending' ? 'Verification pending' : detail.verification_status === 'rejected' ? 'Verification rejected' : 'Personal · unverified' }}
                        </span>
                        <span v-if="detail.is_late" class="badge badge-amber">Late arrival</span>
                        <span v-if="detail.is_self_corrected" class="badge badge-sky">Self-corrected</span>
                        <span class="badge badge-indigo">Policy v{{ detail.policy_version }}</span>
                    </div>

                    <div
                        v-if="detail.verification_status === 'verified' && detail.verification"
                        class="mt-3 flex items-start gap-2.5 rounded-[14px] border border-success/30 bg-success-soft/75 px-3.5 py-2.5 text-xs text-fg"
                    >
                        <ShieldCheck class="mt-0.5 size-4 shrink-0 text-success" aria-hidden="true" />
                        <span>
                            Digitally verified by <strong class="font-medium">{{ detail.verification.reviewer_name }}</strong>
                            <template v-if="detail.verification.reviewer_title"> ({{ detail.verification.reviewer_title }})</template>
                            · Ref <span class="font-mono font-medium">{{ detail.verification.reference_code }}</span>
                            <template v-if="detail.verification.reviewed_at"> · {{ formatDateTime(detail.verification.reviewed_at, tz) }}</template>.
                        </span>
                    </div>

                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <div class="rounded-[16px] border border-line bg-surface/35 px-4 py-3.5">
                            <p class="text-xs text-sub">Business date</p>
                            <p class="mt-1 text-sm font-medium text-fg">{{ formatDate(detail.attendance_date, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }) }}</p>
                        </div>
                        <div class="rounded-[16px] border border-line bg-surface/35 px-4 py-3.5">
                            <p class="text-xs text-sub">Time in – time out ({{ tz }})</p>
                            <p class="mt-1 text-sm font-medium text-fg tabular-nums">
                                {{ formatTime(detail.time_in_at, tz) }}
                                <template v-if="detail.time_out_at"> – {{ formatTime(detail.time_out_at, tz) }}</template>
                                <template v-else><span class="text-mute"> – in progress</span></template>
                            </p>
                        </div>
                    </div>

                    <!-- Breakdown -->
                    <dl class="mt-4 grid grid-cols-2 gap-x-5 gap-y-4 rounded-[18px] border border-line bg-surface/40 p-5 text-sm sm:grid-cols-4">
                        <div>
                            <dt class="text-xs text-sub">Gross elapsed</dt>
                            <dd class="mt-1 font-medium text-fg tabular-nums">{{ minutesToHM(detail.gross_minutes) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-sub">Break deducted</dt>
                            <dd class="mt-1 font-medium text-fg tabular-nums">{{ minutesToHM(detail.break_minutes) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-sub">Net (before rounding)</dt>
                            <dd class="mt-1 font-medium text-fg tabular-nums">{{ minutesToHM(detail.net_minutes) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-sub">Rendered (authoritative)</dt>
                            <dd class="mt-1 font-semibold text-accent tabular-nums">{{ minutesToHM(detail.rendered_minutes) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-sub">Regular</dt>
                            <dd class="mt-1 font-medium text-fg tabular-nums">{{ minutesToHM(detail.regular_minutes) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-sub">Overtime</dt>
                            <dd class="mt-1 font-medium text-fg tabular-nums">{{ minutesToHM(detail.overtime_minutes) }}</dd>
                        </div>
                        <div class="col-span-2">
                            <dt class="text-xs text-sub">Policy snapshot</dt>
                            <dd class="mt-1 text-xs leading-relaxed text-sub">
                                <template v-if="detail.policy">
                                    Break: {{ detail.policy.break_policy }}{{ detail.policy.break_policy === 'fixed' ? ` (${detail.policy.fixed_break_minutes}m, ${detail.policy.breaks_deductible ? 'deducted' : 'not deducted'})` : detail.policy.break_policy === 'manual' ? ` (${detail.policy.breaks_deductible ? 'deducted' : 'not deducted'})` : '' }}<br />
                                    Rounding: {{ detail.policy.rounding_mode }} · Overtime: {{ detail.policy.overtime_enabled ? `over ${minutesToShort(detail.policy.daily_regular_minutes)}/day` : 'disabled' }}
                                </template>
                            </dd>
                        </div>
                    </dl>

                    <div v-if="detail.breaks?.length" class="mt-4">
                        <h3 class="text-sm font-medium text-fg">Breaks</h3>
                        <ul class="mt-2 divide-y divide-line rounded-[16px] border border-line text-sm">
                            <li v-for="item in detail.breaks" :key="item.id" class="flex justify-between gap-3 px-4 py-2.5">
                                <span class="text-sub tabular-nums">
                                    {{ formatTime(item.break_start_at, tz) }} – {{ item.break_end_at ? formatTime(item.break_end_at, tz) : 'in progress' }}
                                </span>
                                <span class="font-medium text-fg tabular-nums">{{ item.is_open ? '—' : minutesToShort(item.minutes) }}</span>
                            </li>
                        </ul>
                    </div>
                </section>

                <!-- Remarks -->
                <section class="border-t border-line pt-5">
                    <label for="detail-remarks" class="label">Remarks</label>
                    <textarea id="detail-remarks" v-model="remarksDraft" rows="2" maxlength="1000" class="input" :disabled="ojt.isViewingArchived" placeholder="Optional notes about this duty session…"></textarea>
                    <div class="mt-2.5 flex justify-end">
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="savingRemarks || ojt.isViewingArchived || remarksDraft === (detail.remarks || '')" @click="saveRemarks">
                            <Spinner v-if="savingRemarks" />
                            Save remarks
                        </button>
                    </div>
                </section>

                <!-- Corrections -->
                <section class="border-t border-line pt-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="card-title">Corrections</h3>
                            <p class="mt-1 text-xs leading-relaxed text-sub">
                                Original values are snapshotted before any correction. Records keep their original policy.
                            </p>
                        </div>
                        <button
                            v-if="detail.status === 'completed' && !showCorrectionForm && !ojt.isViewingArchived"
                            type="button"
                            class="btn btn-secondary btn-sm"
                            @click="openCorrectionForm"
                        >
                            <Pencil class="size-3.5" :stroke-width="1.75" aria-hidden="true" />
                            Request correction
                        </button>
                    </div>

                    <!-- Request form -->
                    <form v-if="showCorrectionForm" class="mt-4 space-y-4 rounded-[18px] border border-line bg-surface/40 p-4 sm:p-5" novalidate @submit.prevent="submitCorrection">
                        <p class="text-sm font-medium text-fg">New correction request</p>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label for="correction-in" class="label">Corrected time in ({{ tz }})</label>
                                <UiDatePicker
                                    id="correction-in"
                                    v-model="correctionForm.time_in"
                                    with-time
                                    :invalid="Boolean(correctionErrors.time_in_at)"
                                />
                                <p v-if="correctionErrors.time_in_at" class="field-error">{{ correctionErrors.time_in_at }}</p>
                            </div>
                            <div>
                                <label for="correction-out" class="label">Corrected time out ({{ tz }})</label>
                                <UiDatePicker
                                    id="correction-out"
                                    v-model="correctionForm.time_out"
                                    with-time
                                    :invalid="Boolean(correctionErrors.time_out_at)"
                                />
                                <p v-if="correctionErrors.time_out_at" class="field-error">{{ correctionErrors.time_out_at }}</p>
                            </div>
                        </div>

                        <div v-if="detail.policy?.break_policy === 'manual'">
                            <div class="flex items-center justify-between gap-2">
                                <span class="label mb-0">Breaks ({{ tz }})</span>
                                <button type="button" class="btn btn-ghost btn-sm" @click="addBreakRow">
                                    <Plus class="size-3.5" aria-hidden="true" />
                                    Add break
                                </button>
                            </div>
                            <div v-for="(row, index) in correctionForm.breaks" :key="index" class="mt-2 grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                                <UiDatePicker v-model="row.start" with-time aria-label="Break start" />
                                <UiDatePicker v-model="row.end" with-time aria-label="Break end" />
                                <button type="button" class="btn btn-ghost" aria-label="Remove break" @click="removeBreakRow(index)">
                                    <Trash2 class="size-4" :stroke-width="1.75" aria-hidden="true" />
                                </button>
                            </div>
                            <p v-if="correctionErrors.breaks" class="field-error">{{ correctionErrors.breaks }}</p>
                        </div>

                        <div>
                            <label for="correction-reason" class="label">Reason for correction</label>
                            <textarea
                                id="correction-reason"
                                v-model="correctionForm.reason"
                                rows="2"
                                class="input"
                                :class="{ 'input-error': correctionErrors.reason }"
                                required
                                minlength="5"
                                maxlength="2000"
                                placeholder="e.g. Forgot to time out when I left the office at 5:30 PM."
                            ></textarea>
                            <p v-if="correctionErrors.reason" class="field-error">{{ correctionErrors.reason }}</p>
                        </div>

                        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <button type="button" class="btn btn-secondary btn-sm" :disabled="submittingCorrection" @click="showCorrectionForm = false">Cancel</button>
                            <button type="submit" class="btn btn-primary btn-sm" :disabled="submittingCorrection">
                                <Spinner v-if="submittingCorrection" />
                                Submit correction request
                            </button>
                        </div>
                    </form>

                    <EmptyState
                        v-if="detailMeta.corrections.length === 0 && !showCorrectionForm"
                        title="No corrections requested"
                        description="If a time is wrong, request a correction instead of editing history — the original values stay preserved."
                    />

                    <ul v-else class="mt-4 space-y-3">
                        <li v-for="correction in detailMeta.corrections" :key="correction.id" class="rounded-[18px] border border-line bg-card p-4 sm:p-5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="badge capitalize" :class="correctionTone(correction.status)">{{ correction.status }}</span>
                                <span class="text-xs text-sub">Requested {{ formatDateTime(correction.created_at, tz) }}</span>
                            </div>
                            <p class="mt-3 text-sm leading-relaxed text-fg">{{ correction.reason }}</p>
                            <p class="mt-2 text-xs leading-relaxed text-sub">
                                Proposed ({{ tz }}): <strong class="font-medium text-fg tabular-nums">{{ formatTime(correction.proposed_time_in_at, tz) }}</strong>
                                → <strong class="font-medium text-fg tabular-nums">{{ formatTime(correction.proposed_time_out_at, tz) }}</strong>
                                on {{ formatTime(correction.proposed_time_in_at, tz, { month: 'short', day: 'numeric' }) }}
                                <template v-if="correction.proposed_breaks?.length"> <span class="text-mute">·</span> {{ correction.proposed_breaks.length }} break(s)</template>
                            </p>
                            <p v-if="correction.original_snapshot" class="mt-1 text-xs leading-relaxed text-sub">
                                Original snapshot: {{ formatTime(correction.original_snapshot.time_in_at, tz) }} → {{ formatTime(correction.original_snapshot.time_out_at, tz) }}
                                <span class="text-mute">·</span> rendered {{ minutesToHM(correction.original_snapshot.rendered_minutes) }}
                            </p>
                            <p v-if="correction.review_notes" class="mt-1.5 text-xs leading-relaxed text-sub">
                                Review note: {{ correction.review_notes }}
                            </p>
                            <p v-if="correction.status === 'applied'" class="mt-2 text-xs leading-relaxed text-info">
                                Applied {{ formatDateTime(correction.applied_at, tz) }} <span class="text-mute">·</span> self-approved without a supervisor <span class="text-mute">·</span> record reset to unverified.
                            </p>

                            <div v-if="correction.status === 'pending' && !ojt.isViewingArchived" class="mt-3.5 rounded-[14px] border border-line bg-surface/50 p-3.5">
                                <p class="flex items-start gap-2.5 text-xs leading-relaxed text-sub">
                                    <ShieldCheck class="mt-0.5 size-3.5 shrink-0 text-accent" :stroke-width="1.75" aria-hidden="true" />
                                    <span>No supervisor account is assigned yet, so applying is <strong class="font-medium text-fg">self-approved</strong>. The record will be marked self-corrected and unverified.</span>
                                </p>
                                <div class="mt-3.5 flex flex-wrap justify-end gap-2">
                                    <button type="button" class="btn btn-secondary btn-sm" @click="askReview(correction, 'reject')">Reject</button>
                                    <button type="button" class="btn btn-primary btn-sm" @click="askReview(correction, 'apply')">Apply correction</button>
                                </div>
                            </div>
                        </li>
                    </ul>
                </section>

                <!-- Audit trail -->
                <section class="border-t border-line pt-5">
                    <h3 class="card-title flex items-center gap-2">
                        <ClipboardList class="size-4 text-sub" :stroke-width="1.75" aria-hidden="true" />
                        Audit trail for this record
                    </h3>
                    <EmptyState v-if="detailMeta.audit_logs.length === 0" title="No audit entries" />
                    <ol v-else class="mt-4 space-y-3">
                        <li v-for="entry in detailMeta.audit_logs" :key="entry.id" class="rounded-[16px] border border-line bg-card px-4 py-3.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-medium text-fg">{{ actionLabel(entry.action) }}</p>
                                <p class="text-xs text-sub tabular-nums">{{ formatDateTime(entry.created_at, tz) }} <span class="text-mute">·</span> IP {{ entry.ip || '—' }}</p>
                            </div>
                            <details class="group mt-2 text-xs text-sub">
                                <summary class="inline-flex cursor-pointer list-none items-center gap-2 font-medium text-fg underline decoration-line underline-offset-4 transition select-none hover:decoration-fg [&::-webkit-details-marker]:hidden">
                                    <span class="text-[10px] text-sub transition group-open:rotate-90" aria-hidden="true">▸</span>
                                    Before / after values
                                </summary>
                                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <p class="eyebrow mb-1.5">Before</p>
                                        <pre class="code-block">{{ entry.before ? JSON.stringify(entry.before, null, 2) : '—' }}</pre>
                                    </div>
                                    <div>
                                        <p class="eyebrow mb-1.5">After</p>
                                        <pre class="code-block">{{ entry.after ? JSON.stringify(entry.after, null, 2) : '—' }}</pre>
                                    </div>
                                </div>
                            </details>
                        </li>
                    </ol>
                </section>
            </div>
        </UiModal>

        <!-- Review correction dialog -->
        <ConfirmDialog
            v-model="reviewOpen"
            :title="reviewTarget?.action === 'apply' ? 'Apply correction' : 'Reject correction'"
            :confirm-label="reviewTarget?.action === 'apply' ? 'Apply correction' : 'Reject request'"
            cancel-label="Cancel"
            :tone="reviewTarget?.action === 'apply' ? 'primary' : 'danger'"
            :loading="reviewing"
            @confirm="confirmReview"
        >
            <p class="text-sm leading-relaxed text-sub">
                <template v-if="reviewTarget?.action === 'apply'">
                    This recalculates the session using its original policy version and keeps the original values in the correction snapshot and audit log.
                </template>
                <template v-else>
                    The correction request is marked rejected. The attendance record is not changed.
                </template>
            </p>
            <div class="mt-4">
                <label for="review-notes" class="label">Review note <span class="font-normal text-mute">(optional)</span></label>
                <textarea id="review-notes" v-model="reviewNotes" rows="2" maxlength="1000" class="input" placeholder="Optional note for the audit trail"></textarea>
            </div>
        </ConfirmDialog>
    </div>
</template>
