<script setup>
import { computed, onMounted, ref } from 'vue';
import { CalendarClock, Download, FileSpreadsheet, FileText, Info, Search } from '@lucide/vue';
import AnalyticsCharts from '@/components/AnalyticsCharts.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PageHeader from '@/components/PageHeader.vue';
import SavedPresetsBar from '@/components/SavedPresetsBar.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import Spinner from '@/components/Spinner.vue';
import UiDatePicker from '@/components/UiDatePicker.vue';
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

function applyPresetRange(range) {
    if (!range.from || !range.to) {
        const today = todayInZone(ojt.timezone);
        from.value = ojt.policy?.start_date || `${today.slice(0, 7)}-01`;
        to.value = today;
    } else {
        from.value = range.from;
        to.value = range.to;
    }
    generate();
}

function applySavedPreset(saved) {
    from.value = saved.from || '';
    to.value = saved.to || '';
    generate();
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
        <PageHeader
            title="Reports"
            subtitle="Review and export your completed duty sessions. Open sessions are never included."
        />

        <!-- Range controls -->
        <section class="card card-pad mb-5">
            <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto] lg:items-end" novalidate @submit.prevent="generate">
                <div>
                    <label for="report-from" class="label">From date</label>
                    <UiDatePicker id="report-from" v-model="from" clearable placeholder="Choose a start date" />
                </div>
                <div>
                    <label for="report-to" class="label">To date</label>
                    <UiDatePicker id="report-to" v-model="to" clearable placeholder="Choose an end date" />
                </div>
                <button type="submit" class="btn btn-primary w-full lg:w-auto" :disabled="loading">
                    <Search class="size-4" aria-hidden="true" />
                    Generate report
                </button>
            </form>
            <p v-if="rangeError" class="field-error mt-2">{{ rangeError }}</p>

            <SavedPresetsBar
                scope="reports"
                :current-filters="{ from, to }"
                :has-active-filters="Boolean(from && to)"
                :include-all-dates="false"
                @apply-preset="applyPresetRange"
                @apply-saved="applySavedPreset"
            />

            <div
                class="mt-5 flex flex-col gap-4 border-t border-line pt-5 sm:flex-row sm:items-center sm:justify-between"
            >
                <p class="max-w-3xl text-xs leading-relaxed text-sub">
                    Exports use the same range and totals as the preview. Times are shown in
                    <strong class="font-medium text-fg">{{ tz }}</strong>. CSV opens directly in Excel with correct
                    encoding; PDF is ready for printing or submission.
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

        <SkeletonLoader v-if="loading && !report" variant="reports" :rows="5" label="Building report…" />

        <div v-else-if="error && !report" class="card">
            <ErrorState :message="error" @retry="generate" />
        </div>

        <div v-else-if="report" class="space-y-4 sm:space-y-5">
            <div
                v-if="error"
                class="flex items-center justify-between gap-3 rounded-[18px] border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger"
                role="alert"
            >
                <span>{{ error }}</span>
                <button type="button" class="btn btn-secondary btn-sm" @click="generate">Retry</button>
            </div>

            <!-- Summary ledger -->
            <section
                class="overflow-hidden rounded-[22px] border border-line bg-line shadow-[var(--card-shadow)]"
                aria-label="Report totals"
            >
                <div class="grid grid-cols-2 gap-px xl:grid-cols-4">
                    <div class="bg-card p-4 sm:p-5">
                        <p class="stat-label">Period</p>
                        <p class="mt-3 flex items-center gap-2 text-base leading-snug font-medium tracking-[-0.025em] text-fg">
                            <CalendarClock class="size-4 shrink-0 text-mute" :stroke-width="1.75" aria-hidden="true" />
                            {{ formatDate(report.from, { month: 'short', day: 'numeric' }) }} – {{ formatDate(report.to) }}
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            {{ report.totals.sessions }} completed session{{ report.totals.sessions === 1 ? '' : 's' }}
                            <span class="text-mute">·</span> {{ report.totals.activities_logged }}
                            activit{{ report.totals.activities_logged === 1 ? 'y' : 'ies' }} logged
                        </p>
                    </div>
                    <div class="bg-card p-4 sm:p-5">
                        <p class="stat-label">Rendered</p>
                        <p class="mt-3 text-[clamp(1.45rem,2vw,1.95rem)] leading-none font-medium tracking-[-0.045em] text-accent tabular-nums">
                            {{ minutesToHM(report.totals.rendered_minutes) }}
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            Regular {{ minutesToHM(report.totals.regular_minutes) }}
                            <span class="text-mute">·</span> Overtime {{ minutesToHM(report.totals.overtime_minutes) }}
                        </p>
                    </div>
                    <div class="bg-card p-4 sm:p-5">
                        <p class="stat-label">Gross &amp; breaks</p>
                        <p class="mt-3 text-[clamp(1.45rem,2vw,1.95rem)] leading-none font-medium tracking-[-0.045em] text-fg tabular-nums">
                            {{ minutesToHM(report.totals.gross_minutes) }}
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            Gross elapsed <span class="text-mute">·</span>
                            {{ minutesToHM(report.totals.break_minutes) }} break deducted
                        </p>
                    </div>
                    <div class="bg-card p-4 sm:p-5">
                        <p class="stat-label">Flags</p>
                        <p class="mt-3 text-[clamp(1.45rem,2vw,1.95rem)] leading-none font-medium tracking-[-0.045em] text-fg tabular-nums">
                            {{ report.totals.late_sessions }} late
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            {{ report.totals.self_corrected_sessions }} self-corrected
                            record{{ report.totals.self_corrected_sessions === 1 ? '' : 's' }}
                        </p>
                    </div>
                </div>
            </section>

            <!-- Interactive analytics charts -->
            <AnalyticsCharts v-if="report.analytics" :analytics="report.analytics" context="reports" />

            <!-- Preview -->
            <section class="card overflow-hidden">
                <div class="flex items-center justify-between gap-3 px-5 py-4 sm:px-6">
                    <div>
                        <h2 class="card-title">Session detail</h2>
                        <p class="mt-1 text-xs leading-relaxed text-sub">
                            Times shown in {{ tz }}. Generated {{ formatDate(report.generated_at.slice(0, 10)) }}
                            (UTC {{ report.generated_at.slice(11, 16) }}).
                        </p>
                    </div>
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-surface/70 text-sub">
                        <Download class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                    </span>
                </div>

                <EmptyState
                    v-if="report.rows.length === 0"
                    title="No completed sessions in this period"
                    description="Adjust the date range, or time out an open session so it can be included."
                >
                    <template #icon><FileText class="size-6" aria-hidden="true" /></template>
                </EmptyState>

                <template v-else>
                    <div class="hidden overflow-x-auto border-t border-line md:block">
                        <table class="w-full min-w-[820px]">
                            <thead class="border-b border-line bg-surface/40">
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
                            <tbody class="divide-y divide-line">
                                <tr v-for="row in report.rows" :key="row.id" class="transition hover:bg-surface/25">
                                    <td class="td font-medium text-fg">{{ formatDate(row.date) }}</td>
                                    <td class="td tabular-nums">{{ row.time_in }} – {{ row.time_out }}</td>
                                    <td class="td text-right tabular-nums">{{ minutesToShort(row.gross_minutes) }}</td>
                                    <td class="td text-right tabular-nums">{{ minutesToShort(row.break_minutes) }}</td>
                                    <td class="td text-right font-medium text-fg tabular-nums">{{ minutesToShort(row.rendered_minutes) }}</td>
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

                    <ul class="divide-y divide-line border-t border-line md:hidden">
                        <li v-for="row in report.rows" :key="row.id" class="p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-medium text-fg">{{ formatDate(row.date) }}</p>
                                    <p class="mt-1 text-xs text-sub tabular-nums">{{ row.time_in }} – {{ row.time_out }}</p>
                                </div>
                                <p class="text-sm font-medium text-fg tabular-nums">{{ minutesToHM(row.rendered_minutes) }}</p>
                            </div>
                            <p class="mt-2 text-xs leading-relaxed text-sub">
                                Gross {{ minutesToShort(row.gross_minutes) }} <span class="text-mute">·</span> break
                                {{ minutesToShort(row.break_minutes) }} <span class="text-mute">·</span> OT
                                {{ minutesToShort(row.overtime_minutes) }}
                            </p>
                            <div class="mt-2.5 flex flex-wrap gap-1.5">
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

                <div class="flex items-start gap-2.5 border-t border-line px-5 py-3.5 text-xs leading-relaxed text-sub sm:px-6">
                    <Info class="mt-0.5 size-4 shrink-0 text-mute" :stroke-width="1.75" aria-hidden="true" />
                    <span>
                        Rendered minutes are the server-authoritative total after break deduction and the policy's
                        rounding, calculated with the policy version that was active when each session occurred.
                        Unverified records are personal entries awaiting supervisor review.
                    </span>
                </div>
            </section>
        </div>
    </div>
</template>
