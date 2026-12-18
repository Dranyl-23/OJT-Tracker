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
import Spinner from '@/components/Spinner.vue';
import UiModal from '@/components/UiModal.vue';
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
const filters = reactive({ from: '', to: '', status: '' });
const records = ref([]);
const meta = ref(null);
const loading = ref(true);
const error = ref('');

async function load(page = 1) {
    loading.value = true;
    error.value = '';
    try {
        const params = { page, per_page: 10 };
        if (filters.from) params.from = filters.from;
        if (filters.to) params.to = filters.to;
        if (filters.status) params.status = filters.status;
        const response = await attendanceApi.list(params);
        records.value = response.data.data;
        meta.value = response.data.meta;
    } catch (requestError) {
        error.value = errorMessage(requestError, 'Unable to load attendance history.');
    } finally {
        loading.value = false;
    }
}

function clearFilters() {
    filters.from = '';
    filters.to = '';
    filters.status = '';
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
    await load(meta.value?.current_page || 1);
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

async function submitCorrection() {
    if (!detail.value || submittingCorrection.value) return;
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
        <section class="card card-pad mb-6" aria-label="Filter attendance history">
            <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_auto]" @submit.prevent="load(1)">
                <div>
                    <label for="filter-from" class="label">From date</label>
                    <input id="filter-from" v-model="filters.from" type="date" class="input" />
                </div>
                <div>
                    <label for="filter-to" class="label">To date</label>
                    <input id="filter-to" v-model="filters.to" type="date" class="input" />
                </div>
                <div>
                    <label for="filter-status" class="label">Status</label>
                    <select id="filter-status" v-model="filters.status" class="input">
                        <option value="">All records</option>
                        <option value="completed">Completed</option>
                        <option value="open">Active / open</option>
                    </select>
                </div>
                <div class="flex items-end gap-2">
                    <button type="submit" class="btn btn-primary flex-1 lg:flex-none">
                        <Search class="size-4" aria-hidden="true" />
                        Apply
                    </button>
                    <button type="button" class="btn btn-secondary" @click="clearFilters">Clear</button>
                </div>
            </form>
        </section>

        <section class="card overflow-hidden">
            <LoadingState v-if="loading" label="Loading attendance history…" />

            <ErrorState v-else-if="error" :message="error" @retry="load(meta?.current_page || 1)" />

            <EmptyState
                v-else-if="records.length === 0"
                title="No attendance records found"
                :description="filters.from || filters.to || filters.status ? 'Try widening or clearing your filters.' : 'Completed duty sessions will appear here after you time in and time out.'"
            >
                <template #icon><CalendarClock class="size-8" aria-hidden="true" /></template>
            </EmptyState>

            <template v-else>
                <!-- Desktop table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full min-w-[720px]">
                        <thead class="border-b border-slate-200 bg-slate-50/70 dark:border-slate-800 dark:bg-slate-950/40">
                            <tr>
                                <th class="th">Date</th>
                                <th class="th">Time in – time out ({{ tz }})</th>
                                <th class="th">Status</th>
                                <th class="th text-right">Break</th>
                                <th class="th text-right">Rendered</th>
                                <th class="th text-right">Details</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <tr v-for="record in records" :key="record.id" class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <td class="td font-semibold text-slate-900 dark:text-slate-100">
                                    {{ formatDate(record.attendance_date) }}
                                    <p class="text-xs font-normal text-slate-500 dark:text-slate-400">Policy v{{ record.policy_version ?? '—' }}</p>
                                </td>
                                <td class="td tabular-nums">
                                    {{ formatTime(record.time_in_at, tz) }}
                                    <template v-if="record.time_out_at"> – {{ formatTime(record.time_out_at, tz) }}</template>
                                    <template v-else> – in progress</template>
                                </td>
                                <td class="td">
                                    <div class="flex flex-wrap gap-1.5">
                                        <span class="badge" :class="record.status === 'open' ? 'badge-emerald' : 'badge-slate'">{{ statusLabel(record) }}</span>
                                        <span v-if="record.is_late" class="badge badge-amber">Late</span>
                                        <span v-if="record.is_self_corrected" class="badge badge-sky">Self-corrected</span>
                                    </div>
                                </td>
                                <td class="td text-right tabular-nums">{{ record.status === 'completed' ? minutesToShort(record.break_minutes) : '—' }}</td>
                                <td class="td text-right font-semibold text-slate-900 tabular-nums dark:text-slate-100">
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
                <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                    <li v-for="record in records" :key="record.id" class="p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ formatDate(record.attendance_date) }}</p>
                                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                    {{ formatTime(record.time_in_at, tz) }}
                                    <template v-if="record.time_out_at">– {{ formatTime(record.time_out_at, tz) }}</template>
                                    <template v-else>· in progress</template>
                                </p>
                            </div>
                            <p v-if="record.status === 'completed'" class="text-sm font-semibold text-slate-900 tabular-nums dark:text-slate-100">
                                {{ minutesToHM(record.rendered_minutes) }}
                            </p>
                        </div>
                        <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                            <span class="badge" :class="record.status === 'open' ? 'badge-emerald' : 'badge-slate'">{{ statusLabel(record) }}</span>
                            <span v-if="record.is_late" class="badge badge-amber">Late</span>
                            <span v-if="record.is_self_corrected" class="badge badge-sky">Self-corrected</span>
                            <button type="button" class="btn btn-secondary btn-sm ml-auto" @click="openDetail(record.id)">View details</button>
                        </div>
                    </li>
                </ul>

                <!-- Pagination -->
                <div v-if="meta && meta.last_page > 1" class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 px-5 py-4 sm:flex-row dark:border-slate-800">
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Page {{ meta.current_page }} of {{ meta.last_page }} · {{ meta.total }} record{{ meta.total === 1 ? '' : 's' }}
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

                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <div class="rounded-xl border border-slate-200 px-4 py-3 dark:border-slate-800">
                            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Business date</p>
                            <p class="mt-0.5 text-sm font-semibold text-slate-900 dark:text-slate-100">{{ formatDate(detail.attendance_date, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }) }}</p>
                        </div>
                        <div class="rounded-xl border border-slate-200 px-4 py-3 dark:border-slate-800">
                            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Time in – time out ({{ tz }})</p>
                            <p class="mt-0.5 text-sm font-semibold text-slate-900 dark:text-slate-100">
                                {{ formatTime(detail.time_in_at, tz) }}
                                <template v-if="detail.time_out_at"> – {{ formatTime(detail.time_out_at, tz) }}</template>
                                <template v-else> – in progress</template>
                            </p>
                        </div>
                    </div>

                    <!-- Breakdown -->
                    <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl bg-slate-50 p-4 text-sm sm:grid-cols-4 dark:bg-slate-950/50">
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Gross elapsed</dt>
                            <dd class="mt-0.5 font-semibold text-slate-900 dark:text-slate-100">{{ minutesToHM(detail.gross_minutes) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Break deducted</dt>
                            <dd class="mt-0.5 font-semibold text-slate-900 dark:text-slate-100">{{ minutesToHM(detail.break_minutes) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Net (before rounding)</dt>
                            <dd class="mt-0.5 font-semibold text-slate-900 dark:text-slate-100">{{ minutesToHM(detail.net_minutes) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Rendered (authoritative)</dt>
                            <dd class="mt-0.5 font-bold text-indigo-600 dark:text-indigo-400">{{ minutesToHM(detail.rendered_minutes) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Regular</dt>
                            <dd class="mt-0.5 font-semibold text-slate-900 dark:text-slate-100">{{ minutesToHM(detail.regular_minutes) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Overtime</dt>
                            <dd class="mt-0.5 font-semibold text-slate-900 dark:text-slate-100">{{ minutesToHM(detail.overtime_minutes) }}</dd>
                        </div>
                        <div class="col-span-2">
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Policy snapshot</dt>
                            <dd class="mt-0.5 text-xs text-slate-600 dark:text-slate-300">
                                <template v-if="detail.policy">
                                    Break: {{ detail.policy.break_policy }}{{ detail.policy.break_policy === 'fixed' ? ` (${detail.policy.fixed_break_minutes}m, ${detail.policy.breaks_deductible ? 'deducted' : 'not deducted'})` : detail.policy.break_policy === 'manual' ? ` (${detail.policy.breaks_deductible ? 'deducted' : 'not deducted'})` : '' }}<br />
                                    Rounding: {{ detail.policy.rounding_mode }} · Overtime: {{ detail.policy.overtime_enabled ? `over ${minutesToShort(detail.policy.daily_regular_minutes)}/day` : 'disabled' }}
                                </template>
                            </dd>
                        </div>
                    </dl>

                    <div v-if="detail.breaks?.length" class="mt-4">
                        <h3 class="text-sm font-semibold text-slate-800 dark:text-slate-200">Breaks</h3>
                        <ul class="mt-1.5 divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                            <li v-for="item in detail.breaks" :key="item.id" class="flex justify-between gap-3 px-3.5 py-2">
                                <span class="text-slate-600 dark:text-slate-300">
                                    {{ formatTime(item.break_start_at, tz) }} – {{ item.break_end_at ? formatTime(item.break_end_at, tz) : 'in progress' }}
                                </span>
                                <span class="font-medium text-slate-800 dark:text-slate-100">{{ item.is_open ? '—' : minutesToShort(item.minutes) }}</span>
                            </li>
                        </ul>
                    </div>
                </section>

                <!-- Remarks -->
                <section>
                    <label for="detail-remarks" class="label">Remarks</label>
                    <textarea id="detail-remarks" v-model="remarksDraft" rows="2" maxlength="1000" class="input" placeholder="Optional notes about this duty session…"></textarea>
                    <div class="mt-2 flex justify-end">
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="savingRemarks || remarksDraft === (detail.remarks || '')" @click="saveRemarks">
                            <Spinner v-if="savingRemarks" />
                            Save remarks
                        </button>
                    </div>
                </section>

                <!-- Corrections -->
                <section class="border-t border-slate-200 pt-5 dark:border-slate-800">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="card-title">Corrections</h3>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                Original values are snapshotted before any correction. Records keep their original policy.
                            </p>
                        </div>
                        <button
                            v-if="detail.status === 'completed' && !showCorrectionForm"
                            type="button"
                            class="btn btn-secondary btn-sm"
                            @click="openCorrectionForm"
                        >
                            <Pencil class="size-3.5" aria-hidden="true" />
                            Request correction
                        </button>
                    </div>

                    <!-- Request form -->
                    <form v-if="showCorrectionForm" class="mt-4 space-y-4 rounded-xl border border-indigo-200 bg-indigo-50/50 p-4 dark:border-indigo-500/30 dark:bg-indigo-500/5" @submit.prevent="submitCorrection">
                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">New correction request</p>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label for="correction-in" class="label">Corrected time in ({{ tz }})</label>
                                <input id="correction-in" v-model="correctionForm.time_in" type="datetime-local" class="input" required />
                                <p v-if="correctionErrors.time_in_at" class="field-error">{{ correctionErrors.time_in_at }}</p>
                            </div>
                            <div>
                                <label for="correction-out" class="label">Corrected time out ({{ tz }})</label>
                                <input id="correction-out" v-model="correctionForm.time_out" type="datetime-local" class="input" required />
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
                                <input v-model="row.start" type="datetime-local" class="input" aria-label="Break start" />
                                <input v-model="row.end" type="datetime-local" class="input" aria-label="Break end" />
                                <button type="button" class="btn btn-ghost" aria-label="Remove break" @click="removeBreakRow(index)">
                                    <Trash2 class="size-4" aria-hidden="true" />
                                </button>
                            </div>
                            <p v-if="correctionErrors.breaks" class="field-error">{{ correctionErrors.breaks }}</p>
                        </div>

                        <div>
                            <label for="correction-reason" class="label">Reason for correction</label>
                            <textarea id="correction-reason" v-model="correctionForm.reason" rows="2" class="input" required minlength="5" maxlength="2000" placeholder="e.g. Forgot to time out when I left the office at 5:30 PM."></textarea>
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
                        <li v-for="correction in detailMeta.corrections" :key="correction.id" class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="badge" :class="correctionTone(correction.status)">{{ correction.status }}</span>
                                <span class="text-xs text-slate-500 dark:text-slate-400">Requested {{ formatDateTime(correction.created_at, tz) }}</span>
                            </div>
                            <p class="mt-2.5 text-sm text-slate-700 dark:text-slate-200">{{ correction.reason }}</p>
                            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                Proposed ({{ tz }}): <strong class="text-slate-700 dark:text-slate-200">{{ formatTime(correction.proposed_time_in_at, tz) }}</strong>
                                → <strong class="text-slate-700 dark:text-slate-200">{{ formatTime(correction.proposed_time_out_at, tz) }}</strong>
                                on {{ formatDate(correction.proposed_time_in_at, { month: 'short', day: 'numeric' }) }}
                                <template v-if="correction.proposed_breaks?.length"> · {{ correction.proposed_breaks.length }} break(s)</template>
                            </p>
                            <p v-if="correction.original_snapshot" class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                Original snapshot: {{ formatTime(correction.original_snapshot.time_in_at, tz) }} → {{ formatTime(correction.original_snapshot.time_out_at, tz) }}
                                · rendered {{ minutesToHM(correction.original_snapshot.rendered_minutes) }}
                            </p>
                            <p v-if="correction.review_notes" class="mt-1.5 text-xs text-slate-600 dark:text-slate-300">
                                Review note: {{ correction.review_notes }}
                            </p>
                            <p v-if="correction.status === 'applied'" class="mt-1.5 text-xs text-sky-700 dark:text-sky-300">
                                Applied {{ formatDateTime(correction.applied_at, tz) }} · self-approved without a supervisor · record reset to unverified.
                            </p>

                            <div v-if="correction.status === 'pending'" class="mt-3 rounded-xl bg-slate-50 p-3 dark:bg-slate-950/50">
                                <p class="flex items-start gap-2 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                                    <ShieldCheck class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                                    <span>No supervisor account is assigned yet, so applying is <strong>self-approved</strong>. The record will be marked self-corrected and unverified.</span>
                                </p>
                                <div class="mt-3 flex flex-wrap justify-end gap-2">
                                    <button type="button" class="btn btn-secondary btn-sm" @click="askReview(correction, 'reject')">Reject</button>
                                    <button type="button" class="btn btn-primary btn-sm" @click="askReview(correction, 'apply')">Apply correction</button>
                                </div>
                            </div>
                        </li>
                    </ul>
                </section>

                <!-- Audit trail -->
                <section class="border-t border-slate-200 pt-5 dark:border-slate-800">
                    <h3 class="card-title flex items-center gap-2">
                        <ClipboardList class="size-4 text-slate-400" aria-hidden="true" />
                        Audit trail for this record
                    </h3>
                    <EmptyState v-if="detailMeta.audit_logs.length === 0" title="No audit entries" />
                    <ol v-else class="mt-3 space-y-2.5">
                        <li v-for="entry in detailMeta.audit_logs" :key="entry.id" class="rounded-xl border border-slate-200 px-4 py-3 dark:border-slate-800">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ actionLabel(entry.action) }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ formatDateTime(entry.created_at, tz) }} · IP {{ entry.ip || '—' }}</p>
                            </div>
                            <details class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                                <summary class="cursor-pointer font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400">Before / after values</summary>
                                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                    <div>
                                        <p class="mb-1 font-semibold">Before</p>
                                        <pre class="code-block">{{ entry.before ? JSON.stringify(entry.before, null, 2) : '—' }}</pre>
                                    </div>
                                    <div>
                                        <p class="mb-1 font-semibold">After</p>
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
        <UiModal v-model="reviewOpen" :title="reviewTarget?.action === 'apply' ? 'Apply correction' : 'Reject correction'" size="sm">
            <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                <template v-if="reviewTarget?.action === 'apply'">
                    This recalculates the session using its original policy version and keeps the original values in the correction snapshot and audit log.
                </template>
                <template v-else>
                    The correction request is marked rejected. The attendance record is not changed.
                </template>
            </p>
            <div class="mt-4">
                <label for="review-notes" class="label">Review note <span class="font-normal text-slate-400">(optional)</span></label>
                <textarea id="review-notes" v-model="reviewNotes" rows="2" maxlength="1000" class="input" placeholder="Optional note for the audit trail"></textarea>
            </div>
            <template #footer>
                <button type="button" class="btn btn-secondary" :disabled="reviewing" @click="reviewOpen = false">Cancel</button>
                <button
                    type="button"
                    class="btn"
                    :class="reviewTarget?.action === 'apply' ? 'btn-primary' : 'btn-danger'"
                    :disabled="reviewing"
                    @click="confirmReview"
                >
                    <Spinner v-if="reviewing" />
                    {{ reviewTarget?.action === 'apply' ? 'Apply correction' : 'Reject request' }}
                </button>
            </template>
        </UiModal>
    </div>
</template>
