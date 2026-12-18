<script setup>
import { computed, onMounted, ref } from 'vue';
import { ChevronLeft, ChevronRight, FileSearch, RefreshCw, ShieldCheck } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import LoadingState from '@/components/LoadingState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Spinner from '@/components/Spinner.vue';
import { auditApi } from '@/services/endpoints';
import { errorMessage } from '@/services/api';
import { useOjtStore } from '@/stores/ojt';
import { formatDateTime, prettyJson } from '@/utils/format';

const ojt = useOjtStore();

const PER_PAGE = 15;

const logs = ref([]);
const meta = ref(null);
const loading = ref(true);
const error = ref('');

const tz = computed(() => ojt.timezone);

const ACTION_META = {
    'auth.registered': { label: 'Account registered', tone: 'badge-slate' },
    'auth.login': { label: 'Signed in', tone: 'badge-slate' },
    'auth.logout': { label: 'Signed out', tone: 'badge-slate' },
    'auth.password_changed': { label: 'Password changed', tone: 'badge-amber' },
    'profile.updated': { label: 'Account details updated', tone: 'badge-amber' },
    'profile.student_updated': { label: 'Student profile updated', tone: 'badge-amber' },
    'settings.policy_version_created': { label: 'Policy version created', tone: 'badge-indigo' },
    'attendance.time_in': { label: 'Timed in', tone: 'badge-emerald' },
    'attendance.time_out': { label: 'Timed out', tone: 'badge-emerald' },
    'attendance.break_started': { label: 'Break started', tone: 'badge-emerald' },
    'attendance.break_ended': { label: 'Break ended', tone: 'badge-emerald' },
    'attendance.remarks_updated': { label: 'Remarks updated', tone: 'badge-emerald' },
    'correction.requested': { label: 'Correction requested', tone: 'badge-sky' },
    'correction.applied': { label: 'Correction applied', tone: 'badge-sky' },
    'correction.rejected': { label: 'Correction rejected', tone: 'badge-rose' },
    'activity.created': { label: 'Activity logged', tone: 'badge-violet' },
    'activity.updated': { label: 'Activity updated', tone: 'badge-violet' },
    'activity.deleted': { label: 'Activity deleted', tone: 'badge-violet' },
    'reports.exported': { label: 'Report exported', tone: 'badge-slate' },
};

const TONES_BY_PREFIX = {
    auth: 'badge-slate',
    profile: 'badge-amber',
    settings: 'badge-indigo',
    attendance: 'badge-emerald',
    correction: 'badge-sky',
    activity: 'badge-violet',
    reports: 'badge-slate',
};

function actionMeta(action) {
    if (ACTION_META[action]) return ACTION_META[action];
    const prefix = String(action || '').split('.')[0];
    return {
        label: String(action || 'event').replace(/[._]/g, ' '),
        tone: TONES_BY_PREFIX[prefix] || 'badge-slate',
    };
}

function hasSnapshot(log) {
    return log.before !== null || log.after !== null;
}

async function load(page = 1) {
    loading.value = true;
    error.value = '';
    try {
        const response = await auditApi.list({ page, per_page: PER_PAGE });
        logs.value = response.data.data;
        meta.value = response.data.meta;
    } catch (requestError) {
        error.value = errorMessage(requestError, 'Unable to load your audit trail.');
    } finally {
        loading.value = false;
    }
}

onMounted(() => {
    load(1);
});
</script>

<template>
    <div>
        <PageHeader
            title="Audit trail"
            subtitle="A chronological record of security-relevant actions on your account: sign-ins, attendance changes, policy versions, corrections and exports."
        >
            <button type="button" class="btn btn-secondary" :disabled="loading" @click="load(meta?.current_page || 1)">
                <Spinner v-if="loading" />
                <RefreshCw v-else class="size-4" aria-hidden="true" />
                Refresh
            </button>
        </PageHeader>

        <div class="mb-6 flex items-start gap-2.5 rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs leading-relaxed text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300">
            <ShieldCheck class="mt-0.5 size-4 shrink-0 text-slate-400" aria-hidden="true" />
            <span>
                Entries are append-only and shown in <strong class="font-semibold text-slate-700 dark:text-slate-200">{{ tz }}</strong>.
                The “before” and “after” snapshots let you see exactly what changed — they never include passwords.
            </span>
        </div>

        <section class="card overflow-hidden">
            <LoadingState v-if="loading && logs.length === 0" label="Loading audit trail…" />

            <ErrorState
                v-else-if="error && logs.length === 0"
                :message="error"
                @retry="load(meta?.current_page || 1)"
            />

            <EmptyState
                v-else-if="logs.length === 0"
                title="No recorded events yet"
                description="Actions like timing in, saving settings, or requesting a correction will appear here."
            >
                <template #icon><FileSearch class="size-8" aria-hidden="true" /></template>
            </EmptyState>

            <template v-else>
                <div
                    v-if="error"
                    class="flex items-center justify-between gap-3 border-b border-rose-200 bg-rose-50 px-5 py-3 text-sm text-rose-800 sm:px-6 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200"
                    role="alert"
                >
                    <span>{{ error }}</span>
                    <button type="button" class="btn btn-secondary btn-sm" @click="load(meta?.current_page || 1)">Retry</button>
                </div>

                <ol class="divide-y divide-slate-100 dark:divide-slate-800" :class="{ 'opacity-60': loading }">
                    <li v-for="log in logs" :key="log.id" class="px-5 py-4 sm:px-6">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="badge" :class="actionMeta(log.action).tone">{{ actionMeta(log.action).label }}</span>
                                    <code class="text-[11px] text-slate-400 dark:text-slate-500">{{ log.action }}</code>
                                </div>
                                <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                                    <template v-if="log.auditable_type">
                                        {{ log.auditable_type }} <span class="tabular-nums">#{{ log.auditable_id }}</span>
                                    </template>
                                    <template v-else>Account-level event</template>
                                    <template v-if="log.ip"> · IP {{ log.ip }}</template>
                                </p>
                            </div>
                            <p class="shrink-0 text-xs font-medium text-slate-500 tabular-nums sm:text-right dark:text-slate-400">
                                {{ formatDateTime(log.created_at, tz) }}
                            </p>
                        </div>

                        <details v-if="hasSnapshot(log)" class="group mt-3">
                            <summary class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-semibold text-indigo-600 transition select-none hover:bg-indigo-50 dark:text-indigo-400 dark:hover:bg-indigo-500/10">
                                <span class="transition group-open:rotate-90" aria-hidden="true">▸</span>
                                Before / after snapshot
                            </summary>
                            <div class="mt-2 grid gap-3 md:grid-cols-2">
                                <div>
                                    <p class="mb-1 text-[11px] font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">Before</p>
                                    <pre class="code-block">{{ prettyJson(log.before) }}</pre>
                                </div>
                                <div>
                                    <p class="mb-1 text-[11px] font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">After</p>
                                    <pre class="code-block">{{ prettyJson(log.after) }}</pre>
                                </div>
                            </div>
                        </details>
                    </li>
                </ol>

                <div
                    v-if="meta"
                    class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 px-5 py-4 sm:flex-row sm:px-6 dark:border-slate-800"
                >
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Page {{ meta.current_page }} of {{ meta.last_page }} · {{ meta.total }} event{{ meta.total === 1 ? '' : 's' }}
                        <template v-if="meta.from && meta.to"> · showing {{ meta.from }}–{{ meta.to }}</template>
                    </p>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm"
                            :disabled="meta.current_page <= 1 || loading"
                            @click="load(meta.current_page - 1)"
                        >
                            <ChevronLeft class="size-4" aria-hidden="true" />
                            Newer
                        </button>
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm"
                            :disabled="meta.current_page >= meta.last_page || loading"
                            @click="load(meta.current_page + 1)"
                        >
                            Older
                            <ChevronRight class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </template>
        </section>
    </div>
</template>
