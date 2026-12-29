<script setup>
import { computed, onMounted, ref } from 'vue';
import { ChevronLeft, ChevronRight, FileSearch, RefreshCw, ShieldCheck } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PageHeader from '@/components/PageHeader.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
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
    'auth.google_registered': { label: 'Registered with Google', tone: 'badge-emerald' },
    'auth.google_linked': { label: 'Google account linked', tone: 'badge-sky' },
    'auth.google_login': { label: 'Signed in with Google', tone: 'badge-slate' },
    'auth.password_set': { label: 'Local password set', tone: 'badge-amber' },
    'auth.password_changed': { label: 'Password changed', tone: 'badge-amber' },
    'auth.password_reset_requested': { label: 'Password reset requested', tone: 'badge-amber' },
    'auth.password_reset': { label: 'Password reset', tone: 'badge-amber' },
    'auth.verification_sent': { label: 'Verification email sent', tone: 'badge-slate' },
    'auth.email_verified': { label: 'Email verified', tone: 'badge-emerald' },
    'auth.two_factor_enabled': { label: 'Two-factor enabled', tone: 'badge-emerald' },
    'auth.two_factor_recovery_regenerated': { label: 'Recovery codes regenerated', tone: 'badge-amber' },
    'auth.two_factor_disabled': { label: 'Two-factor disabled', tone: 'badge-rose' },
    'profile.updated': { label: 'Account details updated', tone: 'badge-amber' },
    'profile.avatar_updated': { label: 'Profile photo updated', tone: 'badge-amber' },
    'profile.avatar_removed': { label: 'Profile photo removed', tone: 'badge-amber' },
    'profile.student_updated': { label: 'Student profile updated', tone: 'badge-amber' },
    'profile.reminders_updated': { label: 'Reminder preferences updated', tone: 'badge-amber' },
    'profile.onboarding_completed': { label: 'Onboarding completed', tone: 'badge-emerald' },
    'profile.data_exported': { label: 'Personal archive downloaded', tone: 'badge-sky' },
    'review.submitted': { label: 'Review submitted', tone: 'badge-indigo' },
    'review.updated': { label: 'Review updated', tone: 'badge-indigo' },
    'review.deleted': { label: 'Review deleted', tone: 'badge-rose' },
    'admin.role_updated': { label: 'Admin role updated', tone: 'badge-amber' },
    'admin.review_approved': { label: 'Review approved (Admin)', tone: 'badge-emerald' },
    'admin.review_rejected': { label: 'Review hidden (Admin)', tone: 'badge-amber' },
    'admin.review_updated': { label: 'Review metadata updated (Admin)', tone: 'badge-indigo' },
    'admin.review_deleted': { label: 'Review deleted (Admin)', tone: 'badge-rose' },
    'admin.user_email_verified': { label: 'User email verified (Admin)', tone: 'badge-emerald' },
    'admin.user_verification_resent': { label: 'Verification link resent (Admin)', tone: 'badge-sky' },
    'admin.user_two_factor_reset': { label: 'User 2FA reset (Admin)', tone: 'badge-amber' },
    'admin.user_suspended': { label: 'User account suspended (Admin)', tone: 'badge-rose' },
    'admin.user_reactivated': { label: 'User account reactivated (Admin)', tone: 'badge-emerald' },
    'admin.user_deleted': { label: 'User account deleted (Admin)', tone: 'badge-rose' },
    'admin.failed_job_retried': { label: 'Failed job retried (Admin)', tone: 'badge-sky' },
    'admin.failed_jobs_retried_all': { label: 'All failed jobs retried (Admin)', tone: 'badge-sky' },
    'admin.failed_job_deleted': { label: 'Failed job deleted (Admin)', tone: 'badge-amber' },
    'admin.failed_jobs_flushed': { label: 'Failed jobs flushed (Admin)', tone: 'badge-rose' },
    'admin.announcement_created': { label: 'Announcement created (Admin)', tone: 'badge-emerald' },
    'admin.announcement_updated': { label: 'Announcement updated (Admin)', tone: 'badge-indigo' },
    'admin.announcement_deleted': { label: 'Announcement deleted (Admin)', tone: 'badge-rose' },
    'term.created': { label: 'OJT term created', tone: 'badge-indigo' },
    'term.updated': { label: 'OJT term updated', tone: 'badge-indigo' },
    'term.activated': { label: 'OJT term activated', tone: 'badge-emerald' },
    'term.archived': { label: 'OJT term archived', tone: 'badge-amber' },
    'term.reopened': { label: 'OJT term reopened', tone: 'badge-sky' },
    'calendar.override_saved': { label: 'Calendar override saved', tone: 'badge-violet' },
    'calendar.override_deleted': { label: 'Calendar override removed', tone: 'badge-rose' },
    'settings.policy_version_created': { label: 'Policy version created', tone: 'badge-indigo' },
    'attendance.time_in': { label: 'Timed in', tone: 'badge-emerald' },
    'attendance.time_out': { label: 'Timed out', tone: 'badge-emerald' },
    'attendance.break_started': { label: 'Break started', tone: 'badge-emerald' },
    'attendance.break_ended': { label: 'Break ended', tone: 'badge-emerald' },
    'attendance.remarks_updated': { label: 'Remarks updated', tone: 'badge-emerald' },
    'attendance.reminder_sent': { label: 'Time Out reminder sent', tone: 'badge-amber' },
    'correction.requested': { label: 'Correction requested', tone: 'badge-sky' },
    'correction.applied': { label: 'Correction applied', tone: 'badge-sky' },
    'correction.rejected': { label: 'Correction rejected', tone: 'badge-rose' },
    'activity.created': { label: 'Activity logged', tone: 'badge-violet' },
    'activity.updated': { label: 'Activity updated', tone: 'badge-violet' },
    'activity.deleted': { label: 'Activity deleted', tone: 'badge-violet' },
    'reports.exported': { label: 'Report exported', tone: 'badge-slate' },
    'verification.link_created': { label: 'Supervisor verification link created', tone: 'badge-sky' },
    'verification.link_revoked': { label: 'Supervisor verification link revoked', tone: 'badge-slate' },
    'verification.approved': { label: 'DTR verified by supervisor', tone: 'badge-emerald' },
    'verification.rejected': { label: 'DTR returned by supervisor', tone: 'badge-amber' },
};

const TONES_BY_PREFIX = {
    auth: 'badge-slate',
    profile: 'badge-amber',
    term: 'badge-indigo',
    calendar: 'badge-violet',
    settings: 'badge-indigo',
    attendance: 'badge-emerald',
    correction: 'badge-sky',
    activity: 'badge-violet',
    review: 'badge-indigo',
    admin: 'badge-amber',
    reports: 'badge-slate',
    verification: 'badge-emerald',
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

        <div class="notice mb-5">
            <ShieldCheck class="mt-0.5 size-4 shrink-0 text-mute" :stroke-width="1.75" aria-hidden="true" />
            <span>
                Entries are append-only and shown in <strong class="font-medium text-fg">{{ tz }}</strong>.
                The “before” and “after” snapshots let you see exactly what changed — they never include passwords.
            </span>
        </div>

        <section class="card overflow-hidden">
            <SkeletonLoader v-if="loading && logs.length === 0" variant="list" :rows="6" label="Loading audit trail…" />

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
                <template #icon><FileSearch class="size-6" aria-hidden="true" /></template>
            </EmptyState>

            <template v-else>
                <div
                    v-if="error"
                    class="flex items-center justify-between gap-3 border-b border-danger/25 bg-danger-soft px-5 py-3 text-sm text-danger sm:px-7"
                    role="alert"
                >
                    <span>{{ error }}</span>
                    <button type="button" class="btn btn-secondary btn-sm" @click="load(meta?.current_page || 1)">Retry</button>
                </div>

                <ol class="divide-y divide-line" :class="{ 'opacity-60': loading }">
                    <li v-for="log in logs" :key="log.id" class="px-5 py-4 sm:px-6">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between sm:gap-6">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="badge" :class="actionMeta(log.action).tone">{{ actionMeta(log.action).label }}</span>
                                    <code class="font-mono text-[11px] text-mute">{{ log.action }}</code>
                                </div>
                                <p class="mt-2 text-xs leading-relaxed text-sub">
                                    <template v-if="log.auditable_type">
                                        {{ log.auditable_type }} <span class="tabular-nums">#{{ log.auditable_id }}</span>
                                    </template>
                                    <template v-else>Account-level event</template>
                                    <template v-if="log.ip"> <span class="text-mute">·</span> IP {{ log.ip }}</template>
                                </p>
                            </div>
                            <p class="shrink-0 text-xs text-sub tabular-nums sm:text-right">
                                {{ formatDateTime(log.created_at, tz) }}
                            </p>
                        </div>

                        <details v-if="hasSnapshot(log)" class="group mt-3">
                            <summary
                                class="inline-flex cursor-pointer list-none items-center gap-2 rounded-full border border-line bg-surface/50 px-3 py-1.5 text-xs font-medium text-fg transition select-none hover:bg-surface [&::-webkit-details-marker]:hidden"
                            >
                                <span class="text-[10px] text-sub transition group-open:rotate-90" aria-hidden="true">▸</span>
                                Before / after snapshot
                            </summary>
                            <div class="mt-3 grid gap-3 md:grid-cols-2">
                                <div>
                                    <p class="eyebrow mb-1.5">Before</p>
                                    <pre class="code-block">{{ prettyJson(log.before) }}</pre>
                                </div>
                                <div>
                                    <p class="eyebrow mb-1.5">After</p>
                                    <pre class="code-block">{{ prettyJson(log.after) }}</pre>
                                </div>
                            </div>
                        </details>
                    </li>
                </ol>

                <div
                    v-if="meta"
                    class="flex flex-col items-center justify-between gap-3 border-t border-line px-5 py-3.5 sm:flex-row sm:px-6"
                >
                    <p class="text-xs text-sub">
                        Page {{ meta.current_page }} of {{ meta.last_page }} <span class="text-mute">·</span>
                        {{ meta.total }} event{{ meta.total === 1 ? '' : 's' }}
                        <template v-if="meta.from && meta.to"> <span class="text-mute">·</span> showing {{ meta.from }}–{{ meta.to }}</template>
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
