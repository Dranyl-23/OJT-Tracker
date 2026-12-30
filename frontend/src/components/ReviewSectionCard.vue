<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { Star } from '@lucide/vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import ReviewThankYouModal from '@/components/ReviewThankYouModal.vue';
import Spinner from '@/components/Spinner.vue';
import UserAvatar from '@/components/UserAvatar.vue';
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
const thankYouOpen = ref(false);
const wasUpdateSubmission = ref(false);

const form = reactive({
    rating: 5,
    headline: '',
    body: '',
    display_name: '',
    display_context: '',
    show_avatar: false,
});

const statusBadge = computed(() => {
    const status = existingReview.value?.status;
    if (status === 'approved') return { label: 'Published on homepage', tone: 'badge-emerald' };
    if (status === 'rejected') return { label: 'Hidden from homepage', tone: 'badge-rose' };
    if (status === 'pending') return { label: 'Pending review', tone: 'badge-amber' };
    return null;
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
        form.show_avatar = Boolean(review.show_avatar);
    } else {
        form.rating = 5;
        form.headline = '';
        form.body = '';
        form.display_name = defaultDisplayName();
        form.display_context = defaultDisplayContext();
        form.show_avatar = Boolean(auth.user?.avatar_url);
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
            show_avatar: Boolean(form.show_avatar),
        });
        existingReview.value = response.data?.data || null;
        hydrateForm(existingReview.value);
        wasUpdateSubmission.value = hadReview;
        thankYouOpen.value = true;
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
        thankYouOpen.value = false;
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
    <section id="review" class="card card-pad scroll-mt-24 xl:col-span-2" aria-labelledby="user-review-heading">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h2 id="user-review-heading" class="card-title">Share your review</h2>
                <p class="mt-1 text-xs leading-relaxed text-sub">
                    Tell future OJT interns how OJT Duty Hours Tracker works for you. Approved reviews appear on the
                    public landing page — your email and private records are never shown.
                </p>
            </div>
            <span v-if="statusBadge" class="badge self-start sm:self-auto" :class="statusBadge.tone">
                {{ statusBadge.label }}
            </span>
        </div>

        <p v-if="loading" class="mt-5 text-xs text-sub">Loading your review…</p>

        <form v-else class="mt-6 space-y-4" novalidate @submit.prevent="submitReview">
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
                        <label for="review-display-name" class="label mb-0!">Display name</label>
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
                        <label for="review-display-context" class="label mb-0!">Course / school <span class="font-normal text-sub">(optional)</span></label>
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
                    <label for="review-body" class="label mb-0!">Your experience</label>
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

            <label class="flex cursor-pointer items-center gap-3.5 rounded-2xl border border-line bg-surface/35 px-4 py-3 transition hover:bg-surface/55">
                <input
                    v-model="form.show_avatar"
                    type="checkbox"
                    class="size-4 shrink-0 rounded border-line"
                />
                <UserAvatar
                    :src="form.show_avatar ? auth.user?.avatar_url : null"
                    :name="form.display_name || auth.user?.name || 'OJT Intern'"
                    class="size-9 text-xs"
                />
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium text-fg">
                        Show my profile photo alongside this review
                    </span>
                    <span class="mt-0.5 block text-xs leading-relaxed text-sub">
                        <template v-if="auth.user?.avatar_url">
                            {{
                                form.show_avatar
                                    ? 'Your uploaded photo will appear next to your review on the homepage once approved.'
                                    : 'Unchecked — your initials will appear instead of your photo.'
                            }}
                        </template>
                        <template v-else>
                            No profile photo uploaded yet — your initials will appear unless you upload one above.
                        </template>
                    </span>
                </span>
            </label>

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
                        Delete review
                    </button>
                    <button
                        v-if="existingReview"
                        type="button"
                        class="btn btn-ghost btn-sm"
                        :disabled="saving || deleting"
                        @click="wasUpdateSubmission = false; thankYouOpen = true"
                    >
                        Preview card
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">
                        <Spinner v-if="saving" />
                        {{ existingReview ? 'Update review' : 'Submit review' }}
                    </button>
                </div>
            </div>
        </form>

        <ReviewThankYouModal
            v-model="thankYouOpen"
            :review="existingReview"
            :avatar-url="existingReview?.show_avatar ? auth.user?.avatar_url : null"
            :is-update="wasUpdateSubmission"
            @edit="thankYouOpen = false"
        />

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
</style>
