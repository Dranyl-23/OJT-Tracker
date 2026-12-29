<script setup>
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { RefreshCw } from '@lucide/vue';
import AdminGrowthCharts from '@/components/AdminGrowthCharts.vue';
import ErrorState from '@/components/ErrorState.vue';
import PageHeader from '@/components/PageHeader.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { errorMessage } from '@/services/api';
import { adminApi } from '@/services/endpoints';

const overview = ref(null);
const loading = ref(true);
const loadError = ref('');

function syncLayoutBadges(data) {
    if (!data) return;
    window.dispatchEvent(
        new CustomEvent('ojt:admin-reviews-changed', {
            detail: { pending: Number(data.reviews?.pending ?? 0) },
        }),
    );
    window.dispatchEvent(
        new CustomEvent('ojt:admin-system-changed', {
            detail: { failedJobs: Number(data.system?.failed_jobs ?? 0) },
        }),
    );
}

async function loadOverview() {
    loading.value = true;
    loadError.value = '';
    try {
        const response = await adminApi.overview();
        overview.value = response.data?.data || null;
        syncLayoutBadges(overview.value);
    } catch (requestError) {
        loadError.value = errorMessage(requestError, 'Unable to load admin overview.');
    } finally {
        loading.value = false;
    }
}

onMounted(loadOverview);
</script>

<template>
    <div>
        <PageHeader
            title="Admin overview"
            subtitle="Platform growth trends, moderation queue status, and operational health at a glance."
        >
            <template #actions>
                <button
                    type="button"
                    class="btn btn-secondary btn-sm"
                    :disabled="loading"
                    @click="loadOverview"
                >
                    <RefreshCw class="size-3.5" :class="loading ? 'animate-spin' : ''" aria-hidden="true" />
                    Refresh
                </button>
            </template>
        </PageHeader>

        <SkeletonLoader v-if="loading && !overview" variant="dashboard" label="Loading admin overview…" />

        <div v-else-if="loadError && !overview" class="card">
            <ErrorState :message="loadError" @retry="loadOverview" />
        </div>

        <div v-else-if="overview" class="space-y-4 sm:space-y-5">
            <!-- Aggregate KPI strip -->
            <section
                class="overflow-hidden rounded-[22px] border border-line bg-line shadow-[var(--card-shadow)]"
                aria-label="Platform metrics"
            >
                <div class="grid grid-cols-2 gap-px xl:grid-cols-4">
                    <div class="bg-card p-4 sm:p-5">
                        <p class="stat-label">Pending reviews</p>
                        <p
                            class="mt-3 text-[clamp(1.5rem,2.1vw,2rem)] leading-none font-medium tracking-[-0.045em] tabular-nums"
                            :class="overview.reviews.pending > 0 ? 'text-warning' : 'text-fg'"
                        >
                            {{ overview.reviews.pending }}
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            {{ overview.reviews.pending === 0 ? 'Moderation queue is clear' : 'Waiting for your review' }}
                        </p>
                    </div>

                    <div class="bg-card p-4 sm:p-5">
                        <p class="stat-label">Published reviews</p>
                        <p class="mt-3 text-[clamp(1.5rem,2.1vw,2rem)] leading-none font-medium tracking-[-0.045em] text-fg tabular-nums">
                            {{ overview.reviews.approved }}
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            <template v-if="overview.reviews.average_approved_rating">
                                Avg {{ Number(overview.reviews.average_approved_rating).toFixed(1) }} / 5 on homepage
                            </template>
                            <template v-else>
                                Homepage section hidden until 1 approved
                            </template>
                        </p>
                    </div>

                    <div class="bg-card p-4 sm:p-5">
                        <p class="stat-label">Registered accounts</p>
                        <p class="mt-3 text-[clamp(1.5rem,2.1vw,2rem)] leading-none font-medium tracking-[-0.045em] text-fg tabular-nums">
                            {{ overview.users.total }}
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            {{ overview.users.active_last_7_days }} active in 7d · {{ overview.users.verified }} verified
                            <template v-if="overview.users.suspended > 0">
                                · <span class="text-danger">{{ overview.users.suspended }} suspended</span>
                            </template>
                        </p>
                    </div>

                    <div class="bg-card p-4 sm:p-5">
                        <p class="stat-label">Duty sessions</p>
                        <p class="mt-3 text-[clamp(1.5rem,2.1vw,2rem)] leading-none font-medium tracking-[-0.045em] text-fg tabular-nums">
                            {{ overview.sessions.total_completed }}
                        </p>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            Completed total · {{ overview.sessions.open_now }} currently on duty
                        </p>
                    </div>
                </div>
            </section>

            <!-- Growth charts -->
            <AdminGrowthCharts v-if="overview.growth" :growth="overview.growth" />

            <!-- Quick operator shortcuts -->
            <section class="grid gap-4 md:grid-cols-3" aria-label="Quick navigation">
                <RouterLink
                    :to="{ name: 'admin-reviews' }"
                    class="card card-pad group flex flex-col justify-between gap-4 transition hover:border-line-strong"
                >
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-base font-medium tracking-[-0.02em] text-fg">Review moderation</h3>
                            <span
                                class="badge tabular-nums"
                                :class="overview.reviews.pending > 0 ? 'badge-amber' : 'badge-emerald'"
                            >
                                {{ overview.reviews.pending }} pending
                            </span>
                        </div>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            Approve, hide, pin featured testimonials to the top of the homepage, or add internal notes.
                        </p>
                    </div>
                    <span class="text-xs font-medium text-fg underline-offset-4 group-hover:underline">
                        Open review queue
                    </span>
                </RouterLink>

                <RouterLink
                    :to="{ name: 'admin-users' }"
                    class="card card-pad group flex flex-col justify-between gap-4 transition hover:border-line-strong"
                >
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-base font-medium tracking-[-0.02em] text-fg">Users directory</h3>
                            <span class="badge badge-slate tabular-nums">
                                {{ overview.users.active_last_30_days }} active (30d)
                            </span>
                        </div>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            Verify blocked school emails, reset lost 2FA, suspend abusive accounts, or manage admin roles.
                        </p>
                    </div>
                    <span class="text-xs font-medium text-fg underline-offset-4 group-hover:underline">
                        Manage accounts
                    </span>
                </RouterLink>

                <RouterLink
                    :to="{ name: 'admin-system' }"
                    class="card card-pad group flex flex-col justify-between gap-4 transition hover:border-line-strong"
                >
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-base font-medium tracking-[-0.02em] text-fg">System &amp; announcements</h3>
                            <span
                                class="badge tabular-nums"
                                :class="(overview.system?.failed_jobs ?? 0) > 0 ? 'badge-rose' : 'badge-emerald'"
                            >
                                {{ overview.system?.failed_jobs ?? 0 }} failed jobs
                            </span>
                        </div>
                        <p class="mt-2 text-xs leading-relaxed text-sub">
                            Inspect live DB/Redis/R2 probes, retry failed queue jobs, and manage
                            <span class="font-medium text-fg">
                                {{ overview.system?.active_announcements ?? 0 }} live
                                {{ (overview.system?.active_announcements ?? 0) === 1 ? 'banner' : 'banners' }}
                            </span>.
                        </p>
                    </div>
                    <span class="text-xs font-medium text-fg underline-offset-4 group-hover:underline">
                        Open system panel
                    </span>
                </RouterLink>
            </section>

            <!-- Privacy boundary notice -->
            <p class="px-1 text-xs leading-relaxed text-sub">
                Privacy boundary: the Admin Console surfaces aggregate metrics, review moderation, account support,
                and system operations only. Individual students' attendance timestamps, breaks, corrections,
                remarks, and daily activity logs remain private.
            </p>
        </div>
    </div>
</template>
