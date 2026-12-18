<script setup>
import { computed, onMounted, ref } from 'vue';
import { CalendarClock, Download, FileSpreadsheet, FileText, Info, Search } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import LoadingState from '@/components/LoadingState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Spinner from '@/components/Spinner.vue';
import { reportsApi } from '@/services/endpoints';
import { errorMessage } from '@/services/api';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import { formatDate, minutesToHM, minutesToShort, todayInZone } from '@/utils/format';

const ojt = useOjtStore();
const ui = useUiStore();

const from = ref('');
const to = ref('');
const report = ref(null);
const loading = ref(true);
const error = ref('');
const exporting = ref('');
const rangeError = ref('');

const tz = computed(() => report.value?.timezone || ojt.timezone);

function validateRange() {
    if (!from.value || !to.value) {
        rangeError.value = 'Choose both a start and end date.';
        return false;
    }
    if (to.value < from.value) {
        rangeError.value = 'The end date must be on or after the start date.';
        return false;
    }
    rangeError.value = '';
    return true;
}

async function generate() {
    if (!validateRange()) return;
    loading.value = true;
    error.value = '';
    try {
        const response = await reportsApi.summary({ from: from.value, to: to.value });
        report.value = response.data.data;
    } catch (requestError) {
        error.value = errorMessage(requestError, 'Unable to build the report.');
    } finally {
        loading.value = false;
    }
}

async function exportFile(format) {
    if (exporting.value || !validateRange()) return;
    exporting.value = format;
    try {
        const response = await reportsApi.exportFile({ format, from: from.value, to: to.value });
        const blob = response.data instanceof Blob ? response.data : new Blob([response.data]);
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `ojt-attendance-report-${from.value}-to-${to.value}.${format}`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1500);
        ui.success(`${format.toUpperCase()} report downloaded.`);
    } catch (requestError) {
        let message = errorMessage(requestError, `Unable to export the ${format.toUpperCase()} report.`);
        const data = requestError?.response?.data;
        if (data instanceof Blob && data.type?.includes('json')) {
            try {
                const parsed = JSON.parse(await data.text());
                if (parsed?.message) message = parsed.message;
            } catch {
                // Keep the generic message.
            }
        }
        ui.error(message);
    } finally {
        exporting.value = '';
    }
}

function flags(row) {
    const result = [];
    if (row.is_late) result.push('Late');
    if (row.is_self_corrected) result.push('Self-corrected');
    if (result.length === 0) result.push(row.verification_status === 'verified' ? 'Verified' : 'Unverified');
    return result;
}

onMounted(async () => {
    await ojt.fetchPolicy();
    const today = todayInZone(ojt.timezone);
    from.value = ojt.policy?.start_date || `${today.slice(0, 7)}-01`;
    to.value = today;
    await generate();
});
</script>

<template>
    <div>
        <PageHeader title="Reports" subtitle="Review and export your completed duty sessions. Open sessions are never included." />

        <!-- Range controls -->
        <section class="card card-pad mb-6">
            <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto]" novalidate @submit.prevent="generate">
                <div>
                    <label for="report-from" class="label">From date</label>
                    <input id="report-from" v-model="from" type="date" class="input" required />
                </div>
                <div>
                    <label for="report-to" class="label">To date</label>
                    <input id="report-to" v-model="to" type="date" class="input" required />
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn btn-primary w-full lg:w-auto" :disabled="loading">
                        <Search class="size-4" aria-hidden="true" />
                        Generate report
                    </button>
                </div>
            </form>
            <p v-if="rangeError" class="field-error mt-2">{{ rangeError }}</p>

            <div class="mt-5 flex flex-col gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                    Exports use the same range and totals as the preview. Times are shown in
                    <strong class="text-slate-700 dark:text-slate-200">{{ tz }}</strong>.
                    CSV opens directly in Excel with correct encoding; PDF is ready for printing or submission.
                </p>
                <div class="flex shrink-0 flex-wrap gap-2">
                    <button type="button" class="btn btn-secondary" :disabled="exporting !== ''" @click="exportFile('csv')">
                        <Spinner v-if="exporting === 'csv'" />
                        <FileSpreadsheet v-else class="size-4" aria-hidden="true" />
                        Export CSV
                    </button>
                    <button type="button" class="btn btn-secondary" :disabled="exporting !== ''" @click="exportFile('pdf')">
                        <Spinner v-if="exporting === 'pdf'" />
                        <FileText v-else class="size-4" aria-hidden="true" />
                        Export PDF
                    </button>
                </div>
            </div>
        </section>

        <LoadingState v-if="loading && !report" label="Building report…" />

        <div v-else-if="error && !report" class="card">
            <ErrorState :message="error" @retry="generate" />
        </div>

        <div v-else-if="report" class="space-y-6">
            <div v-if="error" class="flex items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200" role="alert">
                <span>{{ error }}</span>
                <button type="button" class="btn btn-secondary btn-sm" @click="generate">Retry</button>
            </div>

            <!-- Summary -->
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Report totals">
                <div class="card p-5">
                    <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">Period</p>
                    <p class="mt-2 flex items-center gap-2 text-base font-bold tracking-tight text-slate-900 dark:text-white">
                        <CalendarClock class="size-4 text-slate-400" aria-hidden="true" />
                        {{ formatDate(report.from, { month: 'short', day: 'numeric' }) }} – {{ formatDate(report.to) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        {{ report.totals.sessions }} completed session{{ report.totals.sessions === 1 ? '' : 's' }} · {{ report.totals.activities_logged }} activit{{ report.totals.activities_logged === 1 ? 'y' : 'ies' }} logged
                    </p>
                </div>
                <div class="card p-5">
                    <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">Rendered</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-indigo-600 dark:text-indigo-400">{{ minutesToHM(report.totals.rendered_minutes) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        Regular {{ minutesToHM(report.totals.regular_minutes) }} · Overtime {{ minutesToHM(report.totals.overtime_minutes) }}
                    </p>
                </div>
                <div class="card p-5">
                    <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">Gross &amp; breaks</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">{{ minutesToHM(report.totals.gross_minutes) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        Gross elapsed · {{ minutesToHM(report.totals.break_minutes) }} break deducted
                    </p>
                </div>
                <div class="card p-5">
                    <p class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">Flags</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">{{ report.totals.late_sessions }} late</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        {{ report.totals.self_corrected_sessions }} self-corrected record{{ report.totals.self_corrected_sessions === 1 ? '' : 's' }}
                    </p>
                </div>
            </section>

            <!-- Preview -->
            <section class="card overflow-hidden">
                <div class="flex items-center justify-between gap-3 px-5 py-4 sm:px-6">
                    <div>
                        <h2 class="card-title">Session detail</h2>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            Times shown in {{ tz }}. Generated {{ formatDate(report.generated_at.slice(0, 10)) }} (UTC {{ report.generated_at.slice(11, 16) }}).
                        </p>
                    </div>
                    <Download class="size-5 text-slate-400" aria-hidden="true" />
                </div>

                <EmptyState
                    v-if="report.rows.length === 0"
                    title="No completed sessions in this period"
                    description="Adjust the date range, or time out an open session so it can be included."
                >
                    <template #icon><FileText class="size-8" aria-hidden="true" /></template>
                </EmptyState>

                <template v-else>
                    <div class="hidden overflow-x-auto md:block">
                        <table class="w-full min-w-[820px]">
                            <thead class="border-y border-slate-200 bg-slate-50/70 dark:border-slate-800 dark:bg-slate-950/40">
                                <tr>
                                    <th class="th">Date</th>
                                    <th class="th">Time in – time out</th>
                                    <th class="th text-right">Gross</th>
                                    <th class="th text-right">Break</th>
                                    <th class="th text-right">Rendered</th>
                                    <th class="th text-right">Regular</th>
                                    <th class="th text-right">Overtime</th>
                                    <th class="th">Flags</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                <tr v-for="row in report.rows" :key="row.id">
                                    <td class="td font-semibold text-slate-900 dark:text-slate-100">{{ formatDate(row.date) }}</td>
                                    <td class="td tabular-nums">{{ row.time_in }} – {{ row.time_out }}</td>
                                    <td class="td text-right tabular-nums">{{ minutesToShort(row.gross_minutes) }}</td>
                                    <td class="td text-right tabular-nums">{{ minutesToShort(row.break_minutes) }}</td>
                                    <td class="td text-right font-semibold text-slate-900 tabular-nums dark:text-slate-100">{{ minutesToShort(row.rendered_minutes) }}</td>
                                    <td class="td text-right tabular-nums">{{ minutesToShort(row.regular_minutes) }}</td>
                                    <td class="td text-right tabular-nums">{{ minutesToShort(row.overtime_minutes) }}</td>
                                    <td class="td">
                                        <div class="flex flex-wrap gap-1.5">
                                            <span
                                                v-for="flag in flags(row)"
                                                :key="flag"
                                                class="badge"
                                                :class="flag === 'Late' ? 'badge-amber' : flag === 'Self-corrected' ? 'badge-sky' : flag === 'Verified' ? 'badge-emerald' : 'badge-slate'"
                                            >
                                                {{ flag }}
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                        <li v-for="row in report.rows" :key="row.id" class="p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ formatDate(row.date) }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500 tabular-nums dark:text-slate-400">{{ row.time_in }} – {{ row.time_out }}</p>
                                </div>
                                <p class="text-sm font-bold text-slate-900 tabular-nums dark:text-white">{{ minutesToHM(row.rendered_minutes) }}</p>
                            </div>
                            <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                                Gross {{ minutesToShort(row.gross_minutes) }} · break {{ minutesToShort(row.break_minutes) }} · OT {{ minutesToShort(row.overtime_minutes) }}
                            </p>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                <span
                                    v-for="flag in flags(row)"
                                    :key="flag"
                                    class="badge"
                                    :class="flag === 'Late' ? 'badge-amber' : flag === 'Self-corrected' ? 'badge-sky' : flag === 'Verified' ? 'badge-emerald' : 'badge-slate'"
                                >
                                    {{ flag }}
                                </span>
                            </div>
                        </li>
                    </ul>
                </template>

                <div class="flex items-start gap-2.5 border-t border-slate-200 px-5 py-3.5 text-xs leading-relaxed text-slate-500 sm:px-6 dark:border-slate-800 dark:text-slate-400">
                    <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <span>Rendered minutes are the server-authoritative total after break deduction and the policy's rounding, calculated with the policy version that was active when each session occurred. Unverified records are personal entries awaiting supervisor review.</span>
                </div>
            </section>
        </div>
    </div>
</template>
