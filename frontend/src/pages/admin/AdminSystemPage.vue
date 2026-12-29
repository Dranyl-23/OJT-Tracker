<script setup>
import { computed, onMounted, ref } from 'vue';
import {
    Activity,
    AlertTriangle,
    CheckCircle2,
    Database,
    HardDrive,
    Megaphone,
    Pencil,
    Play,
    Plus,
    Pause,
    RefreshCw,
    RotateCcw,
    Server,
    Trash2,
} from '@lucide/vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PageHeader from '@/components/PageHeader.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import Spinner from '@/components/Spinner.vue';
import UiModal from '@/components/UiModal.vue';
import { errorMessage, fieldErrors } from '@/services/api';
import { adminApi } from '@/services/endpoints';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import { formatDateTime } from '@/utils/format';

const ui = useUiStore();
const ojt = useOjtStore();

const system = ref(null);
const announcements = ref([]);
const loadingSystem = ref(true);
const loadingAnnouncements = ref(true);
const systemError = ref('');
const announcementsError = ref('');
const failedPage = ref(1);
const actingKey = ref(null);

// Flush failed jobs confirm
const flushConfirmOpen = ref(false);

// Announcement modal state
const modalOpen = ref(false);
const editingAnnouncement = ref(null);
const savingAnnouncement = ref(false);
const formErrors = ref({});
const form = ref({
    title: '',
    body: '',
    tone: 'info',
    audience: 'authenticated',
    is_active: true,
    starts_at: '',
    ends_at: '',
});

// Delete announcement confirm
const deleteAnnouncementTarget = ref(null);
const deletingAnnouncement = ref(false);

const tz = computed(() => ojt.timezone || 'UTC');
const failedJobs = computed(() => system.value?.failed_jobs?.data || []);
const failedMeta = computed(
    () => system.value?.failed_jobs?.meta || { current_page: 1, last_page: 1, total: 0 },
);

const deleteAnnouncementOpen = computed({
    get: () => deleteAnnouncementTarget.value !== null,
    set: (val) => {
        if (!val) deleteAnnouncementTarget.value = null;
    },
});

function notifySystemChanged() {
    window.dispatchEvent(
        new CustomEvent('ojt:admin-system-changed', {
            detail: { failedJobs: Number(system.value?.counts?.failed_jobs ?? 0) },
        }),
    );
}

function notifyAnnouncementsChanged() {
    window.dispatchEvent(new CustomEvent('ojt:announcements-changed'));
}

function probePill(status) {
    if (status === 'ok') return { label: 'Healthy', tone: 'badge-emerald' };
    if (status === 'skipped') return { label: 'Not configured', tone: 'badge-slate' };
    return { label: 'Unavailable', tone: 'badge-rose' };
}

function announcementStatusPill(item) {
    if (!item.is_active) return { label: 'Paused', tone: 'badge-amber' };
    if (item.is_live_now) return { label: 'Live now', tone: 'badge-emerald' };
    const now = Date.now();
    if (item.starts_at && new Date(item.starts_at).getTime() > now) {
        return { label: 'Scheduled', tone: 'badge-sky' };
    }
    return { label: 'Expired', tone: 'badge-slate' };
}

function tonePill(tone) {
    if (tone === 'warning') return { label: 'Warning', tone: 'badge-amber' };
    if (tone === 'success') return { label: 'Success', tone: 'badge-emerald' };
    return { label: 'Info', tone: 'badge-sky' };
}

function toDatetimeLocalInput(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return '';
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function fromDatetimeLocalInput(val) {
    if (!val || String(val).trim() === '') return null;
    const d = new Date(val);
    return Number.isNaN(d.getTime()) ? null : d.toISOString();
}

async function fetchSystem(targetPage = failedPage.value) {
    loadingSystem.value = true;
    systemError.value = '';
    try {
        const response = await adminApi.system({ page: targetPage, per_page: 20 });
        system.value = response.data?.data || null;
        failedPage.value = system.value?.failed_jobs?.meta?.current_page ?? 1;
        notifySystemChanged();
    } catch (requestError) {
        systemError.value = errorMessage(requestError, 'Unable to load system health status.');
    } finally {
        loadingSystem.value = false;
    }
}

async function fetchAnnouncements() {
    loadingAnnouncements.value = true;
    announcementsError.value = '';
    try {
        const response = await adminApi.announcements();
        announcements.value = Array.isArray(response.data?.data) ? response.data.data : [];
    } catch (requestError) {
        announcementsError.value = errorMessage(requestError, 'Unable to load announcements.');
    } finally {
        loadingAnnouncements.value = false;
    }
}

async function refreshAll() {
    await Promise.all([fetchSystem(failedPage.value), fetchAnnouncements()]);
}

async function retryJob(job) {
    if (actingKey.value !== null) return;
    actingKey.value = `job:${job.uuid}:retry`;
    try {
        const response = await adminApi.retryFailedJob(job.uuid);
        ui.success(response.data?.message || 'Job queued for retry.');
        await fetchSystem(failedPage.value);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not retry job.'));
    } finally {
        actingKey.value = null;
    }
}

async function retryAllJobs() {
    if (actingKey.value !== null) return;
    actingKey.value = 'jobs:retry-all';
    try {
        const response = await adminApi.retryAllFailedJobs();
        ui.success(response.data?.message || 'Failed jobs queued for retry.');
        await fetchSystem(1);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not retry failed jobs.'));
    } finally {
        actingKey.value = null;
    }
}

async function deleteJob(job) {
    if (actingKey.value !== null) return;
    actingKey.value = `job:${job.uuid}:delete`;
    try {
        const response = await adminApi.deleteFailedJob(job.uuid);
        ui.success(response.data?.message || 'Failed job deleted.');
        await fetchSystem(failedPage.value);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not delete failed job.'));
    } finally {
        actingKey.value = null;
    }
}

async function confirmFlushJobs() {
    if (actingKey.value !== null) return;
    actingKey.value = 'jobs:flush';
    try {
        const response = await adminApi.flushFailedJobs();
        flushConfirmOpen.value = false;
        ui.success(response.data?.message || 'Failed jobs cleared.');
        await fetchSystem(1);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not flush failed jobs.'));
    } finally {
        actingKey.value = null;
    }
}

function openCreateModal() {
    editingAnnouncement.value = null;
    formErrors.value = {};
    form.value = {
        title: '',
        body: '',
        tone: 'info',
        audience: 'authenticated',
        is_active: true,
        starts_at: '',
        ends_at: '',
    };
    modalOpen.value = true;
}

function openEditModal(item) {
    editingAnnouncement.value = item;
    formErrors.value = {};
    form.value = {
        title: item.title || '',
        body: item.body || '',
        tone: item.tone || 'info',
        audience: item.audience || 'authenticated',
        is_active: Boolean(item.is_active),
        starts_at: toDatetimeLocalInput(item.starts_at),
        ends_at: toDatetimeLocalInput(item.ends_at),
    };
    modalOpen.value = true;
}

async function saveAnnouncement() {
    if (savingAnnouncement.value) return;
    savingAnnouncement.value = true;
    formErrors.value = {};

    const payload = {
        title: form.value.title.trim(),
        body: form.value.body.trim(),
        tone: form.value.tone,
        audience: form.value.audience,
        is_active: Boolean(form.value.is_active),
        starts_at: fromDatetimeLocalInput(form.value.starts_at),
        ends_at: fromDatetimeLocalInput(form.value.ends_at),
    };

    try {
        if (editingAnnouncement.value) {
            await adminApi.updateAnnouncement(editingAnnouncement.value.id, payload);
            ui.success('Announcement updated.');
        } else {
            await adminApi.createAnnouncement(payload);
            ui.success('Announcement published.');
        }
        modalOpen.value = false;
        notifyAnnouncementsChanged();
        await Promise.all([fetchAnnouncements(), fetchSystem(failedPage.value)]);
    } catch (requestError) {
        formErrors.value = fieldErrors(requestError);
        if (Object.keys(formErrors.value).length === 0) {
            ui.error(errorMessage(requestError, 'Could not save announcement.'));
        }
    } finally {
        savingAnnouncement.value = false;
    }
}

async function toggleAnnouncementActive(item) {
    if (actingKey.value !== null) return;
    actingKey.value = `ann:${item.id}:toggle`;
    try {
        await adminApi.updateAnnouncement(item.id, {
            title: item.title,
            body: item.body,
            tone: item.tone,
            audience: item.audience,
            is_active: !item.is_active,
            starts_at: item.starts_at,
            ends_at: item.ends_at,
        });
        ui.success(item.is_active ? 'Announcement paused.' : 'Announcement activated.');
        notifyAnnouncementsChanged();
        await Promise.all([fetchAnnouncements(), fetchSystem(failedPage.value)]);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not update announcement.'));
    } finally {
        actingKey.value = null;
    }
}

async function confirmDeleteAnnouncement() {
    if (!deleteAnnouncementTarget.value || deletingAnnouncement.value) return;
    deletingAnnouncement.value = true;
    try {
        await adminApi.deleteAnnouncement(deleteAnnouncementTarget.value.id);
        deleteAnnouncementTarget.value = null;
        ui.success('Announcement deleted.');
        notifyAnnouncementsChanged();
        await Promise.all([fetchAnnouncements(), fetchSystem(failedPage.value)]);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not delete announcement.'));
    } finally {
        deletingAnnouncement.value = false;
    }
}

const runtimeRows = computed(() => {
    const r = system.value?.runtime;
    if (!r) return [];
    return [
        { label: 'Environment', value: r.app_env },
        { label: 'Debug mode', value: r.app_debug ? 'Enabled' : 'Off' },
        { label: 'PHP / Laravel', value: `PHP ${r.php_version} · Laravel ${r.laravel_version}` },
        { label: 'Database driver', value: r.database_connection },
        { label: 'Session / Cache', value: `${r.session_driver} / ${r.cache_store}` },
        { label: 'Queue driver', value: r.queue_connection },
        { label: 'Avatar storage', value: r.avatar_disk },
        { label: 'Outbound mail', value: r.mail_mailer },
        { label: 'Email verification', value: r.email_verification_required ? 'Required' : 'Optional' },
        { label: 'Turnstile CAPTCHA', value: r.turnstile_enabled ? 'Enabled' : 'Disabled' },
        { label: 'Google Sign-In', value: r.google_oauth_enabled ? 'Enabled' : 'Disabled' },
        { label: 'Review alert email', value: r.review_moderation_email_configured ? 'Configured' : 'Not set' },
    ];
});

onMounted(refreshAll);
</script>

<template>
    <div>
        <PageHeader
            title="System & announcements"
            subtitle="Live infrastructure probes, dead-letter queue recovery, and site-wide maintenance or feature banners."
        >
            <template #actions>
                <button
                    type="button"
                    class="btn btn-secondary btn-sm"
                    :disabled="loadingSystem || loadingAnnouncements"
                    @click="refreshAll"
                >
                    <RefreshCw
                        class="size-3.5"
                        :class="loadingSystem || loadingAnnouncements ? 'animate-spin' : ''"
                        aria-hidden="true"
                    />
                    Refresh
                </button>
            </template>
        </PageHeader>

        <div class="space-y-5">
            <!-- 1. Infrastructure Health & Runtime -->
            <section class="card overflow-hidden" aria-labelledby="system-health-heading">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4 sm:px-6">
                    <div>
                        <h2 id="system-health-heading" class="card-title">Live infrastructure health</h2>
                        <p class="mt-1 text-xs text-sub">
                            Real-time probes against MySQL, avatar storage, and Redis (zero secrets exposed).
                        </p>
                    </div>
                    <span
                        v-if="system?.health"
                        class="badge"
                        :class="system.health.status === 'ok' ? 'badge-emerald' : 'badge-rose'"
                    >
                        {{ system.health.status === 'ok' ? 'All systems operational' : 'Degraded' }}
                    </span>
                </div>

                <div v-if="loadingSystem && !system" class="p-5 sm:p-6">
                    <SkeletonLoader variant="list" :rows="2" label="Checking system health…" />
                </div>

                <div v-else-if="systemError && !system" class="p-5 sm:p-6">
                    <ErrorState :message="systemError" @retry="fetchSystem(failedPage)" />
                </div>

                <div v-else-if="system" class="space-y-5 p-5 sm:p-6">
                    <!-- 3 live service probe cards -->
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="rounded-[18px] border border-line bg-surface/40 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-2 text-sm font-medium text-fg">
                                    <Database class="size-4 text-sub" aria-hidden="true" />
                                    Database
                                </span>
                                <span class="badge" :class="probePill(system.health.database).tone">
                                    {{ probePill(system.health.database).label }}
                                </span>
                            </div>
                            <p class="mt-2 text-xs text-sub">Driver: {{ system.runtime.database_connection }}</p>
                        </div>

                        <div class="rounded-[18px] border border-line bg-surface/40 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-2 text-sm font-medium text-fg">
                                    <HardDrive class="size-4 text-sub" aria-hidden="true" />
                                    Avatar storage
                                </span>
                                <span class="badge" :class="probePill(system.health.storage).tone">
                                    {{ probePill(system.health.storage).label }}
                                </span>
                            </div>
                            <p class="mt-2 text-xs text-sub">Disk: {{ system.runtime.avatar_disk }}</p>
                        </div>

                        <div class="rounded-[18px] border border-line bg-surface/40 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-2 text-sm font-medium text-fg">
                                    <Server class="size-4 text-sub" aria-hidden="true" />
                                    Redis
                                </span>
                                <span class="badge" :class="probePill(system.health.redis).tone">
                                    {{ probePill(system.health.redis).label }}
                                </span>
                            </div>
                            <p class="mt-2 text-xs text-sub">
                                Session: {{ system.runtime.session_driver }} · Queue: {{ system.runtime.queue_connection }}
                            </p>
                        </div>
                    </div>

                    <!-- Live queue & activity counters -->
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div class="rounded-[16px] border border-line bg-card px-4 py-3">
                            <p class="text-[11px] text-mute uppercase">Open sessions</p>
                            <p class="mt-1 text-xl font-medium tracking-[-0.03em] text-fg tabular-nums">
                                {{ system.counts.open_sessions }}
                            </p>
                        </div>
                        <div class="rounded-[16px] border border-line bg-card px-4 py-3">
                            <p class="text-[11px] text-mute uppercase">Pending jobs</p>
                            <p class="mt-1 text-xl font-medium tracking-[-0.03em] text-fg tabular-nums">
                                {{ system.counts.pending_jobs }}
                            </p>
                        </div>
                        <div class="rounded-[16px] border border-line bg-card px-4 py-3">
                            <p class="text-[11px] text-mute uppercase">Failed jobs</p>
                            <p
                                class="mt-1 text-xl font-medium tracking-[-0.03em] tabular-nums"
                                :class="system.counts.failed_jobs > 0 ? 'text-danger' : 'text-fg'"
                            >
                                {{ system.counts.failed_jobs }}
                            </p>
                        </div>
                        <div class="rounded-[16px] border border-line bg-card px-4 py-3">
                            <p class="text-[11px] text-mute uppercase">Live banners</p>
                            <p class="mt-1 text-xl font-medium tracking-[-0.03em] text-fg tabular-nums">
                                {{ system.counts.active_announcements }}
                            </p>
                        </div>
                    </div>

                    <!-- Safe runtime configuration summary -->
                    <div>
                        <p class="eyebrow mb-2.5">Runtime configuration</p>
                        <dl class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            <div
                                v-for="row in runtimeRows"
                                :key="row.label"
                                class="rounded-[14px] border border-line bg-surface/30 px-3.5 py-2.5"
                            >
                                <dt class="text-[11px] text-mute">{{ row.label }}</dt>
                                <dd class="mt-0.5 truncate text-xs font-medium text-fg">{{ row.value }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </section>

            <!-- 2. Failed Jobs Inspector -->
            <section class="card overflow-hidden" aria-labelledby="failed-jobs-heading">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4 sm:px-6">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 id="failed-jobs-heading" class="card-title">Failed jobs inspector</h2>
                            <span
                                class="badge tabular-nums"
                                :class="failedMeta.total > 0 ? 'badge-rose' : 'badge-emerald'"
                            >
                                {{ failedMeta.total }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-sub">
                            Inspect dead-lettered background jobs (e.g. outbound emails or reminders) and retry or clear them.
                        </p>
                    </div>

                    <div v-if="failedMeta.total > 0" class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm"
                            :disabled="actingKey !== null"
                            @click="retryAllJobs"
                        >
                            <Spinner v-if="actingKey === 'jobs:retry-all'" />
                            <RotateCcw v-else class="size-3.5" aria-hidden="true" />
                            Retry all
                        </button>
                        <button
                            type="button"
                            class="btn btn-ghost btn-sm text-danger hover:bg-danger-soft/50"
                            :disabled="actingKey !== null"
                            @click="flushConfirmOpen = true"
                        >
                            <Trash2 class="size-3.5" aria-hidden="true" />
                            Flush all
                        </button>
                    </div>
                </div>

                <EmptyState
                    v-if="failedJobs.length === 0"
                    title="No failed jobs"
                    description="Your background queue worker has zero dead-lettered jobs right now."
                >
                    <template #icon>
                        <CheckCircle2 class="size-6 text-success" aria-hidden="true" />
                    </template>
                </EmptyState>

                <ul v-else class="divide-y divide-line">
                    <li v-for="job in failedJobs" :key="job.uuid" class="p-5 sm:p-6">
                        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="badge badge-rose">Failed</span>
                                    <span class="badge badge-slate">{{ job.connection }} · {{ job.queue }}</span>
                                    <span class="text-xs text-mute tabular-nums">
                                        {{ job.failed_at ? formatDateTime(job.failed_at, tz) : '—' }}
                                    </span>
                                </div>
                                <p class="mt-2 font-mono text-xs font-medium break-all text-fg">
                                    {{ job.job_name }}
                                </p>
                                <p class="mt-1 text-xs leading-relaxed text-danger">
                                    {{ job.exception_summary }}
                                </p>
                                <p class="mt-1 font-mono text-[11px] text-mute">UUID: {{ job.uuid }}</p>

                                <details v-if="job.exception_excerpt" class="group mt-3">
                                    <summary
                                        class="inline-flex cursor-pointer list-none items-center gap-2 rounded-full border border-line bg-surface/50 px-3 py-1 text-xs font-medium text-fg transition select-none hover:bg-surface [&::-webkit-details-marker]:hidden"
                                    >
                                        <span class="text-[10px] text-sub transition group-open:rotate-90" aria-hidden="true">▸</span>
                                        Stack trace excerpt
                                    </summary>
                                    <pre class="code-block mt-2.5 max-h-60 overflow-auto">{{ job.exception_excerpt }}</pre>
                                </details>
                            </div>

                            <div class="flex shrink-0 flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    class="btn btn-secondary btn-sm"
                                    :disabled="actingKey !== null"
                                    @click="retryJob(job)"
                                >
                                    <Spinner v-if="actingKey === `job:${job.uuid}:retry`" />
                                    <RotateCcw v-else class="size-3.5" aria-hidden="true" />
                                    Retry
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-ghost btn-sm text-danger hover:bg-danger-soft/50"
                                    :disabled="actingKey !== null"
                                    @click="deleteJob(job)"
                                >
                                    <Spinner v-if="actingKey === `job:${job.uuid}:delete`" />
                                    <Trash2 v-else class="size-3.5" aria-hidden="true" />
                                    Delete
                                </button>
                            </div>
                        </div>
                    </li>
                </ul>

                <div
                    v-if="failedMeta.last_page > 1"
                    class="flex items-center justify-between gap-3 border-t border-line px-5 py-3.5 text-xs text-sub sm:px-6"
                >
                    <span>Page {{ failedMeta.current_page }} of {{ failedMeta.last_page }} · {{ failedMeta.total }} total</span>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm"
                            :disabled="failedMeta.current_page <= 1 || loadingSystem"
                            @click="fetchSystem(failedMeta.current_page - 1)"
                        >
                            Previous
                        </button>
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm"
                            :disabled="failedMeta.current_page >= failedMeta.last_page || loadingSystem"
                            @click="fetchSystem(failedMeta.current_page + 1)"
                        >
                            Next
                        </button>
                    </div>
                </div>
            </section>

            <!-- 3. Global Announcements Manager -->
            <section class="card overflow-hidden" aria-labelledby="announcements-heading">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4 sm:px-6">
                    <div>
                        <h2 id="announcements-heading" class="card-title">Global announcements</h2>
                        <p class="mt-1 text-xs text-sub">
                            Publish dismissible banners for scheduled maintenance, new features, or school-wide notices.
                        </p>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" @click="openCreateModal">
                        <Plus class="size-3.5" aria-hidden="true" />
                        New announcement
                    </button>
                </div>

                <div v-if="loadingAnnouncements && announcements.length === 0" class="p-5 sm:p-6">
                    <p class="text-xs text-sub">Loading announcements…</p>
                </div>

                <div v-else-if="announcementsError" class="p-5 sm:p-6">
                    <ErrorState :message="announcementsError" @retry="fetchAnnouncements" />
                </div>

                <EmptyState
                    v-else-if="announcements.length === 0"
                    title="No announcements yet"
                    description="Create a banner whenever you want to notify interns about maintenance windows or new releases."
                >
                    <template #icon>
                        <Megaphone class="size-6" aria-hidden="true" />
                    </template>
                </EmptyState>

                <ul v-else class="divide-y divide-line">
                    <li v-for="item in announcements" :key="item.id" class="p-5 sm:p-6">
                        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="badge" :class="announcementStatusPill(item).tone">
                                        {{ announcementStatusPill(item).label }}
                                    </span>
                                    <span class="badge" :class="tonePill(item.tone).tone">
                                        {{ tonePill(item.tone).label }}
                                    </span>
                                    <span class="badge badge-slate">
                                        {{ item.audience === 'all' ? 'Everyone (incl. homepage)' : 'Signed-in interns' }}
                                    </span>
                                </div>
                                <h3 class="mt-2.5 text-sm font-medium text-fg">{{ item.title }}</h3>
                                <p class="mt-1 text-xs leading-relaxed whitespace-pre-line text-sub">{{ item.body }}</p>
                                <p class="mt-2 text-[11px] text-mute">
                                    <template v-if="item.starts_at || item.ends_at">
                                        Window:
                                        {{ item.starts_at ? formatDateTime(item.starts_at, tz) : 'Immediately' }}
                                        →
                                        {{ item.ends_at ? formatDateTime(item.ends_at, tz) : 'Until paused' }}
                                        ·
                                    </template>
                                    Updated {{ formatDateTime(item.updated_at, tz) }}
                                    <template v-if="item.creator"> · by {{ item.creator.name }}</template>
                                </p>
                            </div>

                            <div class="flex shrink-0 flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    class="btn btn-secondary btn-sm"
                                    :disabled="actingKey !== null"
                                    @click="toggleAnnouncementActive(item)"
                                >
                                    <Spinner v-if="actingKey === `ann:${item.id}:toggle`" />
                                    <Pause v-else-if="item.is_active" class="size-3.5" aria-hidden="true" />
                                    <Play v-else class="size-3.5" aria-hidden="true" />
                                    {{ item.is_active ? 'Pause' : 'Activate' }}
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-secondary btn-sm"
                                    :disabled="actingKey !== null"
                                    @click="openEditModal(item)"
                                >
                                    <Pencil class="size-3.5" aria-hidden="true" />
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-ghost btn-sm text-danger hover:bg-danger-soft/50"
                                    :disabled="actingKey !== null"
                                    @click="deleteAnnouncementTarget = item"
                                >
                                    <Trash2 class="size-3.5" aria-hidden="true" />
                                    Delete
                                </button>
                            </div>
                        </div>
                    </li>
                </ul>
            </section>
        </div>

        <!-- Create / Edit Announcement Modal -->
        <UiModal
            v-model="modalOpen"
            :title="editingAnnouncement ? 'Edit announcement' : 'New global announcement'"
            :subtitle="editingAnnouncement ? 'Updating an announcement re-displays it to users who dismissed an earlier version.' : 'Appears as a calm dismissible banner across the app.'"
            size="md"
        >
            <form class="space-y-4" @submit.prevent="saveAnnouncement">
                <div>
                    <label for="ann-title" class="label">Headline</label>
                    <input
                        id="ann-title"
                        v-model="form.title"
                        type="text"
                        maxlength="120"
                        required
                        class="input"
                        :class="{ 'input-error': formErrors.title }"
                        placeholder="e.g., Scheduled maintenance tonight at 11:00 PM"
                    />
                    <p v-if="formErrors.title" class="field-error">{{ formErrors.title }}</p>
                </div>

                <div>
                    <label for="ann-body" class="label">Message</label>
                    <textarea
                        id="ann-body"
                        v-model="form.body"
                        rows="3"
                        maxlength="600"
                        required
                        class="input"
                        :class="{ 'input-error': formErrors.body }"
                        placeholder="Short, clear details so interns know what to expect."
                    ></textarea>
                    <div class="mt-1 flex items-center justify-between gap-2">
                        <p v-if="formErrors.body" class="field-error !mt-0">{{ formErrors.body }}</p>
                        <span class="ml-auto text-[11px] text-mute tabular-nums">{{ form.body.length }} / 600</span>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <p class="label">Tone</p>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="option in [
                                    { value: 'info', label: 'Info' },
                                    { value: 'warning', label: 'Warning' },
                                    { value: 'success', label: 'Success' },
                                ]"
                                :key="option.value"
                                type="button"
                                class="rounded-full border px-3 py-1.5 text-xs font-medium transition cursor-pointer"
                                :class="
                                    form.tone === option.value
                                        ? 'border-fg bg-btn text-btn-fg'
                                        : 'border-line bg-surface/50 text-sub hover:text-fg'
                                "
                                @click="form.tone = option.value"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                        <p v-if="formErrors.tone" class="field-error">{{ formErrors.tone }}</p>
                    </div>

                    <div>
                        <p class="label">Audience</p>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="option in [
                                    { value: 'authenticated', label: 'Signed-in interns' },
                                    { value: 'all', label: 'Everyone (incl. /)' },
                                ]"
                                :key="option.value"
                                type="button"
                                class="rounded-full border px-3 py-1.5 text-xs font-medium transition cursor-pointer"
                                :class="
                                    form.audience === option.value
                                        ? 'border-fg bg-btn text-btn-fg'
                                        : 'border-line bg-surface/50 text-sub hover:text-fg'
                                "
                                @click="form.audience = option.value"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                        <p v-if="formErrors.audience" class="field-error">{{ formErrors.audience }}</p>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="ann-starts" class="label">Start time (optional)</label>
                        <input
                            id="ann-starts"
                            v-model="form.starts_at"
                            type="datetime-local"
                            class="input text-xs"
                            :class="{ 'input-error': formErrors.starts_at }"
                        />
                        <p v-if="formErrors.starts_at" class="field-error">{{ formErrors.starts_at }}</p>
                    </div>
                    <div>
                        <label for="ann-ends" class="label">End time (optional)</label>
                        <input
                            id="ann-ends"
                            v-model="form.ends_at"
                            type="datetime-local"
                            class="input text-xs"
                            :class="{ 'input-error': formErrors.ends_at }"
                        />
                        <p v-if="formErrors.ends_at" class="field-error">{{ formErrors.ends_at }}</p>
                    </div>
                </div>

                <label class="flex cursor-pointer items-center gap-2.5 text-sm text-fg">
                    <input v-model="form.is_active" type="checkbox" class="size-4 rounded border-line" />
                    Active (display automatically during the scheduled window)
                </label>

                <div class="flex items-center justify-end gap-2 border-t border-line pt-4">
                    <button type="button" class="btn btn-secondary btn-sm" :disabled="savingAnnouncement" @click="modalOpen = false">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm" :disabled="savingAnnouncement">
                        <Spinner v-if="savingAnnouncement" />
                        {{ editingAnnouncement ? 'Save changes' : 'Publish announcement' }}
                    </button>
                </div>
            </form>
        </UiModal>

        <ConfirmDialog
            v-model="flushConfirmOpen"
            title="Flush all failed jobs?"
            :message="`This permanently removes all ${failedMeta.total} dead-lettered jobs from the database without retrying them.`"
            confirm-label="Flush failed jobs"
            tone="danger"
            :icon="AlertTriangle"
            :loading="actingKey === 'jobs:flush'"
            @confirm="confirmFlushJobs"
        />

        <ConfirmDialog
            v-model="deleteAnnouncementOpen"
            title="Delete this announcement?"
            :message="deleteAnnouncementTarget ? `Permanently delete “${deleteAnnouncementTarget.title}”?` : ''"
            confirm-label="Delete announcement"
            tone="danger"
            :loading="deletingAnnouncement"
            @confirm="confirmDeleteAnnouncement"
        />
    </div>
</template>
