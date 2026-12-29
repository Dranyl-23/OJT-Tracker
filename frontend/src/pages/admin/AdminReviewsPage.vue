<script setup>
import { computed, onMounted, ref } from 'vue';
import {
    Check,
    EyeOff,
    Info,
    Pin,
    PinOff,
    RefreshCw,
    Save,
    Search,
    ShieldCheck,
    Star,
    StickyNote,
    Trash2,
} from '@lucide/vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Spinner from '@/components/Spinner.vue';
import { errorMessage } from '@/services/api';
import { adminApi } from '@/services/endpoints';
import { useUiStore } from '@/stores/ui';
import { formatDate } from '@/utils/format';

const ui = useUiStore();

const reviews = ref([]);
const counts = ref({ pending: 0, approved: 0, rejected: 0, total: 0 });
const meta = ref({ current_page: 1, last_page: 1, total: 0 });

const activeStatus = ref('pending');
const searchQuery = ref('');
const page = ref(1);

const loading = ref(true);
const loadError = ref('');
const actingKey = ref(null);
const deleteTarget = ref(null);
const deleting = ref(false);

// Per-review expandable internal note editor state
const openNoteIds = ref(new Set());
const noteDrafts = ref({});

const STATUS_TABS = computed(() => [
    { value: 'pending', label: 'Pending', count: counts.value.pending },
    { value: 'approved', label: 'Published', count: counts.value.approved },
    { value: 'rejected', label: 'Hidden', count: counts.value.rejected },
    { value: 'all', label: 'All', count: counts.value.total },
]);

const deleteDialogOpen = computed({
    get: () => deleteTarget.value !== null,
    set: (value) => {
        if (!value) deleteTarget.value = null;
    },
});

function notifyPendingCountChanged() {
    window.dispatchEvent(
        new CustomEvent('ojt:admin-reviews-changed', {
            detail: { pending: counts.value.pending },
        }),
    );
}

function statusPill(status) {
    if (status === 'approved') return { label: 'Published', tone: 'badge-emerald' };
    if (status === 'rejected') return { label: 'Hidden', tone: 'badge-rose' };
    return { label: 'Pending approval', tone: 'badge-amber' };
}

function formatIsoDate(iso) {
    if (!iso) return '—';
    return formatDate(String(iso).slice(0, 10), { month: 'short', day: 'numeric', year: 'numeric' });
}

function toggleNoteEditor(review) {
    const next = new Set(openNoteIds.value);
    if (next.has(review.id)) {
        next.delete(review.id);
    } else {
        next.add(review.id);
        noteDrafts.value = {
            ...noteDrafts.value,
            [review.id]: review.admin_notes || '',
        };
    }
    openNoteIds.value = next;
}

async function fetchReviews(targetPage = page.value) {
    loading.value = true;
    loadError.value = '';
    try {
        const params = {
            status: activeStatus.value,
            page: targetPage,
            per_page: 15,
        };
        if (searchQuery.value.trim() !== '') {
            params.q = searchQuery.value.trim();
        }
        const response = await adminApi.reviews(params);
        reviews.value = Array.isArray(response.data?.data) ? response.data.data : [];
        const responseMeta = response.data?.meta || {};
        meta.value = {
            current_page: responseMeta.current_page ?? 1,
            last_page: responseMeta.last_page ?? 1,
            total: responseMeta.total ?? reviews.value.length,
        };
        page.value = meta.value.current_page;
        if (responseMeta.counts) {
            counts.value = responseMeta.counts;
            notifyPendingCountChanged();
        }
    } catch (requestError) {
        loadError.value = errorMessage(requestError, 'Unable to load user reviews.');
    } finally {
        loading.value = false;
    }
}

function selectStatus(status) {
    if (activeStatus.value === status) return;
    activeStatus.value = status;
    page.value = 1;
    fetchReviews(1);
}

function submitSearch() {
    page.value = 1;
    fetchReviews(1);
}

function clearSearch() {
    searchQuery.value = '';
    page.value = 1;
    fetchReviews(1);
}

async function moderate(review, decision) {
    if (actingKey.value !== null) return;
    actingKey.value = `${review.id}:${decision}`;
    try {
        const response = await adminApi.moderateReview(review.id, decision);
        if (response.data?.meta?.counts) {
            counts.value = response.data.meta.counts;
            notifyPendingCountChanged();
        }
        ui.success(
            response.data?.message ||
                (decision === 'approve' ? 'Review published to the homepage.' : 'Review hidden from the homepage.'),
        );
        await fetchReviews(page.value);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not update review status.'));
    } finally {
        actingKey.value = null;
    }
}

async function toggleFeatured(review) {
    if (actingKey.value !== null) return;
    actingKey.value = `${review.id}:feature`;
    try {
        const nextFeatured = !review.is_featured;
        const response = await adminApi.updateReviewMeta(review.id, { is_featured: nextFeatured });
        const updated = response.data?.data;
        if (updated) {
            const idx = reviews.value.findIndex((item) => item.id === review.id);
            if (idx !== -1) reviews.value[idx] = updated;
        }
        ui.success(
            response.data?.message ||
                (nextFeatured ? 'Review pinned to the top of the homepage.' : 'Review unpinned.'),
        );
        if (activeStatus.value === 'approved') {
            await fetchReviews(page.value);
        }
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not update featured status.'));
    } finally {
        actingKey.value = null;
    }
}

async function saveNote(review) {
    if (actingKey.value !== null) return;
    actingKey.value = `${review.id}:note`;
    try {
        const draft = String(noteDrafts.value[review.id] ?? '').trim();
        const response = await adminApi.updateReviewMeta(review.id, {
            admin_notes: draft === '' ? null : draft,
        });
        const updated = response.data?.data;
        if (updated) {
            const idx = reviews.value.findIndex((item) => item.id === review.id);
            if (idx !== -1) reviews.value[idx] = updated;
        }
        const next = new Set(openNoteIds.value);
        next.delete(review.id);
        openNoteIds.value = next;
        ui.success('Internal moderation note saved.');
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not save moderation note.'));
    } finally {
        actingKey.value = null;
    }
}

async function confirmDelete() {
    if (!deleteTarget.value || deleting.value) return;
    deleting.value = true;
    try {
        const response = await adminApi.deleteReview(deleteTarget.value.id);
        deleteTarget.value = null;
        if (response.data?.meta?.counts) {
            counts.value = response.data.meta.counts;
            notifyPendingCountChanged();
        }
        ui.success('Review permanently deleted.');
        await fetchReviews(page.value);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not delete review.'));
    } finally {
        deleting.value = false;
    }
}

onMounted(() => {
    fetchReviews(1);
});
</script>

<template>
    <div>
        <PageHeader
            title="Review moderation"
            subtitle="Read intern testimonials, verify account activity, pin standout reviews to the homepage, and leave internal notes."
        >
            <template #actions>
                <button
                    type="button"
                    class="btn btn-secondary btn-sm"
                    :disabled="loading"
                    @click="fetchReviews(page)"
                >
                    <RefreshCw class="size-3.5" :class="loading ? 'animate-spin' : ''" aria-hidden="true" />
                    Refresh
                </button>
            </template>
        </PageHeader>

        <section class="card overflow-hidden" aria-labelledby="moderation-queue-heading">
            <div class="border-b border-line px-5 py-4 sm:px-6">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h2 id="moderation-queue-heading" class="card-title">Moderation queue</h2>
                        <p class="mt-1 text-xs leading-relaxed text-sub">
                            Pinned reviews appear first on the landing page. Internal notes stay private to operators.
                        </p>
                    </div>

                    <form class="flex w-full items-center gap-2 sm:w-auto" @submit.prevent="submitSearch">
                        <div class="relative flex-1 sm:w-64">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-mute"
                                aria-hidden="true"
                            />
                            <input
                                v-model="searchQuery"
                                type="search"
                                maxlength="100"
                                class="input !py-2 !pl-9 text-xs"
                                placeholder="Search name, school, text, email…"
                                aria-label="Search reviews"
                            />
                        </div>
                        <button type="submit" class="btn btn-secondary btn-sm shrink-0">Search</button>
                        <button
                            v-if="searchQuery"
                            type="button"
                            class="btn btn-ghost btn-sm shrink-0"
                            @click="clearSearch"
                        >
                            Clear
                        </button>
                    </form>
                </div>

                <!-- Status filter tabs -->
                <div class="mt-4 flex flex-wrap items-center gap-2" role="tablist" aria-label="Review status filter">
                    <button
                        v-for="tab in STATUS_TABS"
                        :key="tab.value"
                        type="button"
                        role="tab"
                        :aria-selected="activeStatus === tab.value"
                        class="inline-flex cursor-pointer items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-medium transition"
                        :class="
                            activeStatus === tab.value
                                ? 'border-fg bg-btn text-btn-fg'
                                : 'border-line bg-surface/50 text-sub hover:border-line-strong hover:text-fg'
                        "
                        @click="selectStatus(tab.value)"
                    >
                        <span>{{ tab.label }}</span>
                        <span
                            class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[10.5px] leading-none font-semibold tabular-nums"
                            :class="
                                activeStatus === tab.value
                                    ? 'bg-current/15'
                                    : tab.value === 'pending' && tab.count > 0
                                      ? 'bg-warning-soft text-warning'
                                      : 'bg-surface text-sub'
                            "
                        >
                            {{ tab.count }}
                        </span>
                    </button>
                </div>
            </div>

            <div v-if="loading && reviews.length === 0" class="p-5 sm:p-6">
                <p class="text-xs text-sub">Loading reviews…</p>
            </div>

            <div v-else-if="loadError" class="p-5 sm:p-6">
                <ErrorState :message="loadError" @retry="fetchReviews(page)" />
            </div>

            <EmptyState
                v-else-if="reviews.length === 0"
                :title="
                    activeStatus === 'pending'
                        ? 'No pending reviews'
                        : activeStatus === 'approved'
                          ? 'No published reviews yet'
                          : activeStatus === 'rejected'
                            ? 'No hidden reviews'
                            : 'No matching reviews found'
                "
                :description="
                    searchQuery
                        ? 'Try a different keyword or clear the search filter.'
                        : activeStatus === 'pending'
                          ? 'You are all caught up. New intern reviews will appear here as soon as students submit them.'
                          : 'Reviews in this category will appear here once moderated.'
                "
            >
                <template #icon>
                    <ShieldCheck class="size-6" aria-hidden="true" />
                </template>
            </EmptyState>

            <ul v-else class="divide-y divide-line" :class="{ 'opacity-60': loading }">
                <li
                    v-for="review in reviews"
                    :key="review.id"
                    class="p-5 transition hover:bg-surface/20 sm:p-6"
                >
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                        <!-- Left: review content & trust context -->
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="flex items-center gap-0.5 text-accent" :aria-label="`${review.rating} out of 5 stars`">
                                    <Star
                                        v-for="n in 5"
                                        :key="n"
                                        class="size-4"
                                        :class="n <= review.rating ? 'fill-current text-accent' : 'text-line-strong'"
                                        :stroke-width="1.75"
                                        aria-hidden="true"
                                    />
                                </div>
                                <span class="text-xs font-medium text-fg tabular-nums">{{ review.rating }} / 5</span>
                                <span class="badge" :class="statusPill(review.status).tone">
                                    {{ statusPill(review.status).label }}
                                </span>
                                <span
                                    v-if="review.is_featured"
                                    class="badge badge-indigo inline-flex items-center gap-1"
                                >
                                    <Pin class="size-3" aria-hidden="true" />
                                    Featured
                                </span>
                                <span class="text-xs text-mute">
                                    #{{ review.id }} · Updated {{ formatIsoDate(review.updated_at) }}
                                </span>
                            </div>

                            <h3 v-if="review.headline" class="mt-3 text-base font-medium tracking-[-0.02em] text-fg">
                                {{ review.headline }}
                            </h3>

                            <p class="mt-2 rounded-[16px] border border-line bg-surface/40 px-4 py-3 text-sm leading-relaxed whitespace-pre-line text-fg">
                                “{{ review.body }}”
                            </p>

                            <!-- Public display + verification context -->
                            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-sub">
                                <span>
                                    Public attribution:
                                    <strong class="font-medium text-fg">{{ review.display_name }}</strong>
                                    <template v-if="review.display_context"> · {{ review.display_context }}</template>
                                </span>
                                <template v-if="review.author">
                                    <span class="text-mute">|</span>
                                    <span>
                                        Account: <strong class="font-medium text-fg">{{ review.author.name }}</strong>
                                        ({{ review.author.email }})
                                    </span>
                                    <span
                                        class="rounded-full border px-2 py-0.5 text-[11px] font-medium tabular-nums"
                                        :class="
                                            review.author.completed_sessions > 0
                                                ? 'border-success/30 bg-success-soft/70 text-success'
                                                : 'border-line bg-surface text-sub'
                                        "
                                    >
                                        {{ review.author.completed_sessions }} completed
                                        {{ review.author.completed_sessions === 1 ? 'session' : 'sessions' }}
                                    </span>
                                    <span
                                        v-if="review.author.email_verified"
                                        class="rounded-full border border-success/25 bg-success-soft/60 px-2 py-0.5 text-[11px] font-medium text-success"
                                    >
                                        Verified email
                                    </span>
                                </template>
                            </div>

                            <!-- Saved internal note display -->
                            <div
                                v-if="review.admin_notes && !openNoteIds.has(review.id)"
                                class="mt-3 flex items-start justify-between gap-3 rounded-[14px] border border-line bg-surface/50 px-3.5 py-2.5 text-xs"
                            >
                                <div class="flex min-w-0 items-start gap-2">
                                    <StickyNote class="mt-0.5 size-3.5 shrink-0 text-mute" aria-hidden="true" />
                                    <div class="min-w-0">
                                        <span class="font-medium text-fg">Internal note:</span>
                                        <span class="ml-1 whitespace-pre-line text-sub">{{ review.admin_notes }}</span>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    class="shrink-0 text-xs font-medium text-fg underline decoration-line underline-offset-4 hover:decoration-fg"
                                    @click="toggleNoteEditor(review)"
                                >
                                    Edit
                                </button>
                            </div>

                            <!-- Inline internal note editor -->
                            <div
                                v-if="openNoteIds.has(review.id)"
                                class="mt-3 rounded-[16px] border border-line bg-surface/50 p-3.5"
                            >
                                <label :for="`review-note-${review.id}`" class="label !mb-1 text-xs">
                                    Internal moderation note (admin-only, never public)
                                </label>
                                <textarea
                                    :id="`review-note-${review.id}`"
                                    v-model="noteDrafts[review.id]"
                                    rows="2"
                                    maxlength="500"
                                    class="input text-xs"
                                    placeholder="Optional context (e.g., why hidden, verified student cohort, featured pick)…"
                                ></textarea>
                                <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-[11px] text-mute tabular-nums">
                                        {{ (noteDrafts[review.id] || '').length }} / 500
                                    </span>
                                    <div class="flex items-center gap-2">
                                        <button
                                            type="button"
                                            class="btn btn-ghost btn-sm"
                                            :disabled="actingKey !== null"
                                            @click="toggleNoteEditor(review)"
                                        >
                                            Cancel
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-primary btn-sm"
                                            :disabled="actingKey !== null"
                                            @click="saveNote(review)"
                                        >
                                            <Spinner v-if="actingKey === `${review.id}:note`" />
                                            <Save v-else class="size-3.5" aria-hidden="true" />
                                            Save note
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Right: independent moderation controls -->
                        <div class="flex shrink-0 flex-wrap items-center gap-2 lg:min-w-[178px] lg:flex-col lg:items-stretch">
                            <button
                                v-if="review.status !== 'approved'"
                                type="button"
                                class="btn btn-success btn-sm"
                                :disabled="actingKey !== null"
                                @click="moderate(review, 'approve')"
                            >
                                <Spinner v-if="actingKey === `${review.id}:approve`" />
                                <Check v-else class="size-3.5" aria-hidden="true" />
                                Approve &amp; publish
                            </button>

                            <button
                                v-if="review.status !== 'rejected'"
                                type="button"
                                class="btn btn-secondary btn-sm"
                                :disabled="actingKey !== null"
                                @click="moderate(review, 'reject')"
                            >
                                <Spinner v-if="actingKey === `${review.id}:reject`" />
                                <EyeOff v-else class="size-3.5" aria-hidden="true" />
                                {{ review.status === 'approved' ? 'Unpublish / hide' : 'Reject & hide' }}
                            </button>

                            <button
                                type="button"
                                class="btn btn-secondary btn-sm"
                                :disabled="actingKey !== null"
                                @click="toggleFeatured(review)"
                            >
                                <Spinner v-if="actingKey === `${review.id}:feature`" />
                                <PinOff v-else-if="review.is_featured" class="size-3.5" aria-hidden="true" />
                                <Pin v-else class="size-3.5" aria-hidden="true" />
                                {{ review.is_featured ? 'Unpin review' : 'Pin to top' }}
                            </button>

                            <button
                                type="button"
                                class="btn btn-ghost btn-sm"
                                :disabled="actingKey !== null"
                                @click="toggleNoteEditor(review)"
                            >
                                <StickyNote class="size-3.5" aria-hidden="true" />
                                {{ review.admin_notes ? 'Edit note' : 'Add note' }}
                            </button>

                            <button
                                type="button"
                                class="btn btn-ghost btn-sm text-danger hover:bg-danger-soft/50"
                                :disabled="actingKey !== null"
                                @click="deleteTarget = review"
                            >
                                <Trash2 class="size-3.5" aria-hidden="true" />
                                Delete
                            </button>
                        </div>
                    </div>
                </li>
            </ul>

            <!-- Pagination -->
            <div
                v-if="meta.last_page > 1"
                class="flex items-center justify-between gap-3 border-t border-line px-5 py-3.5 text-xs text-sub sm:px-6"
            >
                <span>Page {{ meta.current_page }} of {{ meta.last_page }} · {{ meta.total }} total</span>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="btn btn-secondary btn-sm"
                        :disabled="meta.current_page <= 1 || loading"
                        @click="fetchReviews(meta.current_page - 1)"
                    >
                        Previous
                    </button>
                    <button
                        type="button"
                        class="btn btn-secondary btn-sm"
                        :disabled="meta.current_page >= meta.last_page || loading"
                        @click="fetchReviews(meta.current_page + 1)"
                    >
                        Next
                    </button>
                </div>
            </div>
        </section>

        <p class="mt-4 flex items-start gap-2.5 px-1 text-xs leading-relaxed text-sub">
            <Info class="mt-0.5 size-3.5 shrink-0 text-mute" :stroke-width="1.75" aria-hidden="true" />
            <span>
                Every approval, hide, feature toggle, note update, and deletion is logged in the Global Audit Log.
            </span>
        </p>

        <ConfirmDialog
            v-model="deleteDialogOpen"
            title="Permanently delete this review?"
            :message="deleteTarget ? `Delete review #${deleteTarget.id} by ${deleteTarget.display_name}? If it is published on the homepage, it will be removed immediately.` : ''"
            confirm-label="Delete review"
            tone="danger"
            :loading="deleting"
            @confirm="confirmDelete"
        />
    </div>
</template>
