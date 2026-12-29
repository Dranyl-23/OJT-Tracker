<script setup>
import { computed, nextTick, onMounted, reactive, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { ArrowRight, Heart, MessageSquareHeart, Pencil, Save, Sparkles, Star, Trash2 } from '@lucide/vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Spinner from '@/components/Spinner.vue';
import { errorMessage, fieldErrors } from '@/services/api';
import { reviewsApi } from '@/services/endpoints';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';

const auth = useAuthStore();
const ui = useUiStore();

const loading = ref(true);
const saving = ref(false);
const deleting = ref(false);
const confirmDeleteOpen = ref(false);
const existingReview = ref(null);
const errors = ref({});
const showThankYou = ref(false);
const wasUpdateSubmission = ref(false);
const celebrationKey = ref(0);
const sectionRef = ref(null);

const form = reactive({
    rating: 5,
    headline: '',
    body: '',
    display_name: '',
    display_context: '',
});

const statusBadge = computed(() => {
    const status = existingReview.value?.status;
    if (status === 'approved') return { label: 'Published on homepage', tone: 'badge-emerald' };
    if (status === 'rejected') return { label: 'Hidden from homepage', tone: 'badge-rose' };
    if (status === 'pending') return { label: 'Pending review', tone: 'badge-amber' };
    return null;
});

const thankYouName = computed(() => {
    const name = String(existingReview.value?.display_name || form.display_name || '').trim();
    return name || 'friend';
});

function defaultDisplayName() {
    const full = String(auth.user?.name || '').trim();
    if (!full) return 'OJT Intern';
    const parts = full.split(/\s+/);
    if (parts.length === 1) return parts[0];
    return `${parts[0]} ${parts[parts.length - 1][0]}.`;
}

function defaultDisplayContext() {
    const profile = auth.user?.student_profile;
    const pieces = [profile?.course, profile?.school].map((v) => String(v || '').trim()).filter(Boolean);
    return pieces.join(' · ').slice(0, 120);
}

function hydrateForm(review) {
    if (review) {
        form.rating = Number(review.rating || 5);
        form.headline = review.headline || '';
        form.body = review.body || '';
        form.display_name = review.display_name || defaultDisplayName();
        form.display_context = review.display_context || '';
    } else {
        form.rating = 5;
        form.headline = '';
        form.body = '';
        form.display_name = defaultDisplayName();
        form.display_context = defaultDisplayContext();
    }
}

async function loadReview() {
    loading.value = true;
    try {
        const response = await reviewsApi.mine();
        existingReview.value = response.data?.data || null;
        hydrateForm(existingReview.value);
    } catch {
        hydrateForm(null);
    } finally {
        loading.value = false;
    }
}

async function submitReview() {
    if (saving.value) return;
    errors.value = {};
    saving.value = true;
    const hadReview = Boolean(existingReview.value);
    try {
        const response = await reviewsApi.save({
            rating: Number(form.rating),
            headline: form.headline.trim() || null,
            body: form.body.trim(),
            display_name: form.display_name.trim(),
            display_context: form.display_context.trim() || null,
        });
        existingReview.value = response.data?.data || null;
        hydrateForm(existingReview.value);
        wasUpdateSubmission.value = hadReview;
        celebrationKey.value += 1;
        showThankYou.value = true;
        ui.success(response.data?.message || 'Review submitted for approval.');
        await nextTick();
        sectionRef.value?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } catch (requestError) {
        errors.value = fieldErrors(requestError);
        if (Object.keys(errors.value).length === 0) {
            ui.error(errorMessage(requestError, 'Unable to save your review.'));
        }
    } finally {
        saving.value = false;
    }
}

async function confirmDelete() {
    if (deleting.value) return;
    deleting.value = true;
    try {
        await reviewsApi.remove();
        existingReview.value = null;
        confirmDeleteOpen.value = false;
        showThankYou.value = false;
        hydrateForm(null);
        ui.success('Your review was deleted.');
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Unable to delete your review.'));
    } finally {
        deleting.value = false;
    }
}

onMounted(loadReview);
</script>

<template>
    <section
        id="review"
        ref="sectionRef"
        class="card card-pad relative overflow-hidden scroll-mt-24 transition-colors duration-500 xl:col-span-2"
        :class="showThankYou ? 'border-accent/40' : ''"
        aria-labelledby="user-review-heading"
    >
        <div class="relative z-10 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex items-start gap-3">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-accent-soft text-accent">
                    <MessageSquareHeart class="size-4" :stroke-width="1.75" aria-hidden="true" />
                </span>
                <div>
                    <h2 id="user-review-heading" class="card-title">Share your review</h2>
                    <p class="mt-1 text-xs leading-relaxed text-sub">
                        Tell future OJT interns how OJT Duty Hours Tracker works for you. Approved reviews appear on the
                        public landing page — your email and private records are never shown.
                    </p>
                </div>
            </div>
            <span v-if="statusBadge" class="badge self-start sm:self-auto" :class="statusBadge.tone">
                {{ statusBadge.label }}
            </span>
        </div>

        <p v-if="loading" class="mt-5 text-xs text-sub">Loading your review…</p>

        <Transition v-else name="review-swap" mode="out-in">
            <!-- Celebratory Thank-You Stage -->
            <div
                v-if="showThankYou && existingReview"
                :key="`thanks-${celebrationKey}`"
                role="status"
                aria-live="polite"
                data-review-thank-you
                class="review-thanks relative mt-6 overflow-hidden rounded-[22px] border border-line bg-surface/45 px-5 py-9 text-center sm:px-8 sm:py-11"
            >
                <!-- Ambient warm celebration glow -->
                <div class="review-thanks-halo pointer-events-none absolute top-[88px] left-1/2" aria-hidden="true"></div>

                <!-- Animated centerpiece medallion + radial particle burst -->
                <div class="relative mx-auto flex size-24 items-center justify-center">
                    <!-- Concentric ripples -->
                    <span class="review-ring review-ring-1 pointer-events-none absolute inset-0 rounded-full" aria-hidden="true"></span>
                    <span class="review-ring review-ring-2 pointer-events-none absolute inset-0 rounded-full" aria-hidden="true"></span>

                    <!-- 12 radial celebration particles (pure CSS, strict-CSP safe) -->
                    <span class="review-burst burst-p1" aria-hidden="true"></span>
                    <span class="review-burst burst-p2" aria-hidden="true"></span>
                    <span class="review-burst burst-p3" aria-hidden="true"></span>
                    <span class="review-burst burst-p4" aria-hidden="true"></span>
                    <span class="review-burst burst-p5" aria-hidden="true"></span>
                    <span class="review-burst burst-p6" aria-hidden="true"></span>
                    <span class="review-burst burst-p7" aria-hidden="true"></span>
                    <span class="review-burst burst-p8" aria-hidden="true"></span>
                    <span class="review-burst burst-p9" aria-hidden="true"></span>
                    <span class="review-burst burst-p10" aria-hidden="true"></span>
                    <span class="review-burst burst-p11" aria-hidden="true"></span>
                    <span class="review-burst burst-p12" aria-hidden="true"></span>

                    <!-- Centerpiece SVG badge -->
                    <div class="review-medallion relative z-10 flex size-[74px] items-center justify-center rounded-full border border-accent/35 bg-card shadow-[var(--float-shadow)]">
                        <svg
                            viewBox="0 0 64 64"
                            class="size-12 text-accent"
                            fill="none"
                            aria-hidden="true"
                        >
                            <circle
                                cx="32"
                                cy="32"
                                r="27"
                                stroke="currentColor"
                                stroke-width="2.5"
                                stroke-linecap="round"
                                class="review-svg-circle"
                            />
                            <path
                                d="M21 33.5L28.5 41L44 24.5"
                                stroke="currentColor"
                                stroke-width="3.2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                class="review-svg-check"
                            />
                        </svg>
                        <span class="review-heart-chip absolute -top-1 -right-1 flex size-7 items-center justify-center rounded-full border-2 border-card bg-accent text-white shadow-sm">
                            <Heart class="size-3.5 fill-current" aria-hidden="true" />
                        </span>
                    </div>
                </div>

                <!-- Elastic star cascade -->
                <div
                    class="relative z-10 mt-6 flex items-center justify-center gap-1.5"
                    :aria-label="`You rated ${existingReview.rating} out of 5 stars`"
                >
                    <span
                        v-for="n in 5"
                        :key="n"
                        class="review-star-cascade inline-flex size-8 items-center justify-center rounded-full border"
                        :class="[
                            `star-pop-${n}`,
                            n <= existingReview.rating
                                ? 'border-accent/35 bg-accent-soft text-accent'
                                : 'border-line bg-card/70 text-line-strong',
                        ]"
                    >
                        <Star
                            class="size-4"
                            :class="n <= existingReview.rating ? 'fill-current' : ''"
                            :stroke-width="1.8"
                            aria-hidden="true"
                        />
                    </span>
                </div>

                <!-- Appreciation headline & message -->
                <div class="relative z-10 mx-auto mt-5 max-w-xl">
                    <span class="review-stagger-1 inline-flex items-center gap-1.5 rounded-full border border-accent/25 bg-accent-soft/80 px-3 py-1 text-[11px] font-medium text-accent">
                        <Sparkles class="size-3.5" aria-hidden="true" />
                        {{ wasUpdateSubmission ? 'Review updated' : 'Thank you for sharing' }}
                    </span>

                    <h3 class="review-stagger-2 mt-3.5 text-2xl font-medium tracking-[-0.035em] text-fg sm:text-[1.75rem]">
                        {{ wasUpdateSubmission ? `Thanks for updating your review, ${thankYouName}!` : `Thank you so much, ${thankYouName}!` }}
                    </h3>

                    <p class="review-stagger-3 mt-2.5 text-sm leading-relaxed text-sub">
                        We truly appreciate you taking a moment to share your internship experience. Your review is
                        queued for quick approval and will appear on the public homepage once published.
                    </p>

                    <!-- Submitted snippet card -->
                    <div class="review-stagger-3 mx-auto mt-5 max-w-lg rounded-[16px] border border-line bg-card/85 px-4 py-3.5 text-left">
                        <p v-if="existingReview.headline" class="text-sm font-medium text-fg">
                            {{ existingReview.headline }}
                        </p>
                        <p class="mt-1 text-xs leading-relaxed whitespace-pre-line text-sub">
                            “{{ existingReview.body }}”
                        </p>
                        <p class="mt-2.5 text-[11px] font-medium text-mute">
                            — {{ existingReview.display_name }}
                            <template v-if="existingReview.display_context"> · {{ existingReview.display_context }}</template>
                        </p>
                    </div>

                    <!-- Actions -->
                    <div class="review-stagger-4 mt-6 flex flex-wrap items-center justify-center gap-2.5">
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm"
                            @click="showThankYou = false"
                        >
                            <Pencil class="size-3.5" aria-hidden="true" />
                            Edit my review
                        </button>
                        <RouterLink :to="{ name: 'dashboard' }" class="btn btn-primary btn-sm">
                            Back to dashboard
                            <ArrowRight class="size-3.5" aria-hidden="true" />
                        </RouterLink>
                    </div>
                </div>
            </div>

            <!-- Review Editor Form -->
            <form v-else key="editor" class="mt-6 space-y-4" novalidate @submit.prevent="submitReview">
                <!-- Star rating -->
                <div>
                    <p class="label">Rating</p>
                    <div class="flex flex-wrap items-center gap-1.5" role="radiogroup" aria-label="Star rating">
                        <button
                            v-for="star in 5"
                            :key="star"
                            type="button"
                            role="radio"
                            :aria-checked="form.rating === star"
                            :aria-label="`${star} star${star === 1 ? '' : 's'}`"
                            class="review-star-btn inline-flex size-10 cursor-pointer items-center justify-center rounded-full border transition"
                            :class="
                                star <= form.rating
                                    ? 'border-accent/40 bg-accent-soft text-accent'
                                    : 'border-line bg-surface/50 text-mute hover:text-fg'
                            "
                            @click="form.rating = star"
                        >
                            <Star
                                class="size-4"
                                :class="star <= form.rating ? 'fill-current' : ''"
                                :stroke-width="1.8"
                                aria-hidden="true"
                            />
                        </button>
                        <span class="ml-2 text-xs font-medium text-sub tabular-nums">{{ form.rating }} / 5</span>
                    </div>
                    <p v-if="errors.rating" class="field-error">{{ errors.rating }}</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <div class="mb-1.5 flex items-center justify-between gap-2">
                            <label for="review-display-name" class="label !mb-0">Display name</label>
                            <button
                                type="button"
                                class="text-[11px] font-medium text-sub underline decoration-line underline-offset-4 transition hover:text-fg"
                                @click="form.display_name = 'OJT Intern'"
                            >
                                Use “OJT Intern”
                            </button>
                        </div>
                        <input
                            id="review-display-name"
                            v-model="form.display_name"
                            type="text"
                            maxlength="80"
                            required
                            class="input"
                            :class="{ 'input-error': errors.display_name }"
                            placeholder="e.g. Alfie P. or OJT Intern"
                        />
                        <p v-if="errors.display_name" class="field-error">{{ errors.display_name }}</p>
                    </div>

                    <div>
                        <div class="mb-1.5 flex items-center justify-between gap-2">
                            <label for="review-display-context" class="label !mb-0">Course / school <span class="font-normal text-sub">(optional)</span></label>
                            <button
                                v-if="form.display_context"
                                type="button"
                                class="text-[11px] font-medium text-sub underline decoration-line underline-offset-4 transition hover:text-fg"
                                @click="form.display_context = ''"
                            >
                                Hide school
                            </button>
                        </div>
                        <input
                            id="review-display-context"
                            v-model="form.display_context"
                            type="text"
                            maxlength="120"
                            class="input"
                            :class="{ 'input-error': errors.display_context }"
                            placeholder="e.g. BSIT · State University"
                        />
                        <p v-if="errors.display_context" class="field-error">{{ errors.display_context }}</p>
                    </div>
                </div>

                <div>
                    <label for="review-headline" class="label">Short summary <span class="font-normal text-sub">(optional)</span></label>
                    <input
                        id="review-headline"
                        v-model="form.headline"
                        type="text"
                        maxlength="120"
                        class="input"
                        :class="{ 'input-error': errors.headline }"
                        placeholder="e.g. Way cleaner than tracking OJT hours in a spreadsheet"
                    />
                    <p v-if="errors.headline" class="field-error">{{ errors.headline }}</p>
                </div>

                <div>
                    <div class="mb-1.5 flex items-center justify-between gap-2">
                        <label for="review-body" class="label !mb-0">Your experience</label>
                        <span class="text-[11px] text-sub tabular-nums">{{ form.body.length }} / 600</span>
                    </div>
                    <textarea
                        id="review-body"
                        v-model="form.body"
                        rows="3"
                        maxlength="600"
                        required
                        class="input"
                        :class="{ 'input-error': errors.body }"
                        placeholder="What helped you most (DTR exports, Time In/Out, break tracking, mobile install, etc.)?"
                    ></textarea>
                    <p v-if="errors.body" class="field-error">{{ errors.body }}</p>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                    <p class="text-xs text-sub">
                        Edits return to pending until re-approved. You can delete your review anytime.
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            v-if="existingReview"
                            type="button"
                            class="btn btn-secondary btn-sm text-danger hover:border-danger/40"
                            :disabled="saving || deleting"
                            @click="confirmDeleteOpen = true"
                        >
                            <Trash2 class="size-3.5" aria-hidden="true" />
                            Delete review
                        </button>
                        <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                            <Spinner v-if="saving" />
                            <Save v-else class="size-3.5" aria-hidden="true" />
                            {{ existingReview ? 'Update review' : 'Submit review' }}
                        </button>
                    </div>
                </div>
            </form>
        </Transition>

        <ConfirmDialog
            v-model="confirmDeleteOpen"
            title="Delete your review?"
            message="This removes your review immediately from your account and from the public landing page if published."
            confirm-label="Delete review"
            tone="danger"
            :loading="deleting"
            @confirm="confirmDelete"
        />
    </section>
</template>

<style scoped>
.review-star-btn:hover {
    transform: scale(1.08);
}

.review-star-btn:active {
    transform: scale(0.94);
}

/* Form <-> Thank-you view transition */
.review-swap-enter-active {
    transition: opacity 0.35s cubic-bezier(0.22, 1, 0.36, 1), transform 0.42s cubic-bezier(0.22, 1, 0.36, 1);
}

.review-swap-leave-active {
    transition: opacity 0.2s ease, transform 0.22s ease;
}

.review-swap-enter-from {
    opacity: 0;
    transform: translateY(10px) scale(0.985);
}

.review-swap-leave-to {
    opacity: 0;
    transform: translateY(-6px) scale(0.99);
}

/* Warm ambient halo behind medallion */
.review-thanks-halo {
    width: 340px;
    height: 340px;
    border-radius: 9999px;
    background: radial-gradient(circle, var(--accent-soft) 0%, transparent 70%);
    opacity: 0;
    animation: review-halo-bloom 1.2s cubic-bezier(0.22, 1, 0.36, 1) 0.08s forwards;
}

/* Concentric pulse ripples */
.review-ring {
    border: 2px solid var(--accent);
    opacity: 0;
}

.review-ring-1 {
    animation: review-ring-expand 1.05s cubic-bezier(0.16, 1, 0.3, 1) 0.14s forwards;
}

.review-ring-2 {
    border-color: var(--success);
    animation: review-ring-expand 1.25s cubic-bezier(0.16, 1, 0.3, 1) 0.3s forwards;
}

/* Centerpiece medallion spring entrance */
.review-medallion {
    animation: review-medallion-pop 0.62s cubic-bezier(0.34, 1.56, 0.64, 1) 0.06s both;
}

/* SVG stroke draw */
.review-svg-circle {
    stroke-dasharray: 170;
    stroke-dashoffset: 170;
    transform-origin: center;
    transform: rotate(-90deg);
    animation: review-stroke-draw 0.68s cubic-bezier(0.22, 1, 0.36, 1) 0.16s forwards;
}

.review-svg-check {
    stroke-dasharray: 42;
    stroke-dashoffset: 42;
    animation: review-stroke-draw 0.44s cubic-bezier(0.22, 1, 0.36, 1) 0.52s forwards;
}

/* Floating heart corner badge */
.review-heart-chip {
    animation:
        review-heart-pop 0.55s cubic-bezier(0.34, 1.56, 0.64, 1) 0.68s both,
        review-heart-beat 1.8s ease-in-out 1.35s infinite;
}

/* Radial celebration confetti burst (12 pure CSS dots & diamonds, zero inline styles) */
.review-burst {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 7px;
    height: 7px;
    margin-top: -3.5px;
    margin-left: -3.5px;
    border-radius: 9999px;
    opacity: 0;
    pointer-events: none;
}

.burst-p1 {
    background: var(--accent);
    animation: burst-1 0.95s cubic-bezier(0.16, 1, 0.3, 1) 0.24s forwards;
}
.burst-p2 {
    width: 6px;
    height: 6px;
    border-radius: 2px;
    background: var(--warning);
    animation: burst-2 1.02s cubic-bezier(0.16, 1, 0.3, 1) 0.28s forwards;
}
.burst-p3 {
    background: var(--success);
    animation: burst-3 0.92s cubic-bezier(0.16, 1, 0.3, 1) 0.22s forwards;
}
.burst-p4 {
    width: 8px;
    height: 8px;
    border-radius: 2px;
    background: var(--accent);
    animation: burst-4 1.05s cubic-bezier(0.16, 1, 0.3, 1) 0.3s forwards;
}
.burst-p5 {
    width: 5px;
    height: 5px;
    background: var(--warning);
    animation: burst-5 0.96s cubic-bezier(0.16, 1, 0.3, 1) 0.26s forwards;
}
.burst-p6 {
    width: 7px;
    height: 7px;
    border-radius: 2px;
    background: var(--success);
    animation: burst-6 1s cubic-bezier(0.16, 1, 0.3, 1) 0.25s forwards;
}
.burst-p7 {
    background: var(--accent);
    animation: burst-7 0.94s cubic-bezier(0.16, 1, 0.3, 1) 0.27s forwards;
}
.burst-p8 {
    width: 6px;
    height: 6px;
    border-radius: 2px;
    background: var(--warning);
    animation: burst-8 1.04s cubic-bezier(0.16, 1, 0.3, 1) 0.23s forwards;
}
.burst-p9 {
    width: 5px;
    height: 5px;
    background: var(--success);
    animation: burst-9 0.98s cubic-bezier(0.16, 1, 0.3, 1) 0.29s forwards;
}
.burst-p10 {
    width: 8px;
    height: 8px;
    border-radius: 2px;
    background: var(--accent);
    animation: burst-10 1.02s cubic-bezier(0.16, 1, 0.3, 1) 0.24s forwards;
}
.burst-p11 {
    background: var(--warning);
    animation: burst-11 0.95s cubic-bezier(0.16, 1, 0.3, 1) 0.31s forwards;
}
.burst-p12 {
    width: 6px;
    height: 6px;
    border-radius: 2px;
    background: var(--success);
    animation: burst-12 0.99s cubic-bezier(0.16, 1, 0.3, 1) 0.26s forwards;
}

/* Staggered elastic star cascade */
.review-star-cascade {
    animation: review-star-pop 0.52s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
.star-pop-1 { animation-delay: 0.38s; }
.star-pop-2 { animation-delay: 0.46s; }
.star-pop-3 { animation-delay: 0.54s; }
.star-pop-4 { animation-delay: 0.62s; }
.star-pop-5 { animation-delay: 0.7s; }

/* Staggered copy & button rise */
.review-stagger-1 { animation: review-rise 0.5s cubic-bezier(0.22, 1, 0.36, 1) 0.45s both; }
.review-stagger-2 { animation: review-rise 0.55s cubic-bezier(0.22, 1, 0.36, 1) 0.55s both; }
.review-stagger-3 { animation: review-rise 0.55s cubic-bezier(0.22, 1, 0.36, 1) 0.66s both; }
.review-stagger-4 { animation: review-rise 0.55s cubic-bezier(0.22, 1, 0.36, 1) 0.78s both; }

@keyframes review-halo-bloom {
    0% { opacity: 0; transform: translate(-50%, -50%) scale(0.45); }
    65% { opacity: 0.85; transform: translate(-50%, -50%) scale(1.06); }
    100% { opacity: 0.6; transform: translate(-50%, -50%) scale(1); }
}

@keyframes review-ring-expand {
    0% { transform: scale(0.72); opacity: 0.75; }
    100% { transform: scale(1.85); opacity: 0; }
}

@keyframes review-medallion-pop {
    0% { transform: scale(0.45) rotate(-10deg); opacity: 0; }
    100% { transform: scale(1) rotate(0deg); opacity: 1; }
}

@keyframes review-stroke-draw {
    to { stroke-dashoffset: 0; }
}

@keyframes review-heart-pop {
    0% { transform: scale(0); opacity: 0; }
    100% { transform: scale(1); opacity: 1; }
}

@keyframes review-heart-beat {
    0%, 100% { transform: scale(1); }
    18% { transform: scale(1.16); }
    34% { transform: scale(0.98); }
    50% { transform: scale(1.1); }
    68% { transform: scale(1); }
}

@keyframes review-star-pop {
    0% { transform: translateY(10px) scale(0.35) rotate(-18deg); opacity: 0; }
    100% { transform: translateY(0) scale(1) rotate(0deg); opacity: 1; }
}

@keyframes review-rise {
    0% { transform: translateY(12px); opacity: 0; }
    100% { transform: translateY(0); opacity: 1; }
}

@keyframes burst-1 {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    25% { opacity: 1; }
    100% { opacity: 0; transform: translate(0px, -68px) scale(1.05) rotate(60deg); }
}
@keyframes burst-2 {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    25% { opacity: 1; }
    100% { opacity: 0; transform: translate(38px, -58px) scale(1) rotate(120deg); }
}
@keyframes burst-3 {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    25% { opacity: 1; }
    100% { opacity: 0; transform: translate(64px, -32px) scale(1.1) rotate(-45deg); }
}
@keyframes burst-4 {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    25% { opacity: 1; }
    100% { opacity: 0; transform: translate(74px, 4px) scale(0.95) rotate(145deg); }
}
@keyframes burst-5 {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    25% { opacity: 1; }
    100% { opacity: 0; transform: translate(60px, 38px) scale(1.1) rotate(80deg); }
}
@keyframes burst-6 {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    25% { opacity: 1; }
    100% { opacity: 0; transform: translate(32px, 60px) scale(1) rotate(-110deg); }
}
@keyframes burst-7 {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    25% { opacity: 1; }
    100% { opacity: 0; transform: translate(-2px, 66px) scale(1.05) rotate(50deg); }
}
@keyframes burst-8 {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    25% { opacity: 1; }
    100% { opacity: 0; transform: translate(-36px, 58px) scale(1) rotate(-130deg); }
}
@keyframes burst-9 {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    25% { opacity: 1; }
    100% { opacity: 0; transform: translate(-62px, 34px) scale(1.1) rotate(90deg); }
}
@keyframes burst-10 {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    25% { opacity: 1; }
    100% { opacity: 0; transform: translate(-74px, -2px) scale(0.95) rotate(-150deg); }
}
@keyframes burst-11 {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    25% { opacity: 1; }
    100% { opacity: 0; transform: translate(-60px, -36px) scale(1.1) rotate(75deg); }
}
@keyframes burst-12 {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    25% { opacity: 1; }
    100% { opacity: 0; transform: translate(-34px, -60px) scale(1) rotate(-95deg); }
}

@media (prefers-reduced-motion: reduce) {
    .review-thanks-halo,
    .review-ring,
    .review-medallion,
    .review-svg-circle,
    .review-svg-check,
    .review-heart-chip,
    .review-burst,
    .review-star-cascade,
    .review-stagger-1,
    .review-stagger-2,
    .review-stagger-3,
    .review-stagger-4 {
        animation: none !important;
        transition: none !important;
    }

    .review-svg-circle,
    .review-svg-check {
        stroke-dashoffset: 0;
    }

    .review-thanks-halo {
        opacity: 0.55;
        transform: translate(-50%, -50%);
    }

    .review-ring,
    .review-burst {
        opacity: 0;
    }
}
</style>
