<script setup>
import { computed, onMounted, ref } from 'vue';
import {
    AlertTriangle,
    Check,
    Copy,
    ExternalLink,
    Link2,
    ShieldCheck,
    XCircle,
} from '@lucide/vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Spinner from '@/components/Spinner.vue';
import UiModal from '@/components/UiModal.vue';
import { errorMessage, fieldErrors } from '@/services/api';
import { verificationsApi } from '@/services/endpoints';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';
import { formatDate, formatDateTime, minutesToHM } from '@/utils/format';

const props = defineProps({
    from: { type: String, default: '' },
    to: { type: String, default: '' },
    sessionsCount: { type: Number, default: 0 },
    timezone: { type: String, default: 'Asia/Manila' },
    disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['changed']);

const auth = useAuthStore();
const ui = useUiStore();

const items = ref([]);
const loading = ref(true);
const loadError = ref('');

// Create modal state
const modalOpen = ref(false);
const creating = ref(false);
const formErrors = ref({});
const form = ref({
    expires_in_days: 7,
    expected_supervisor_name: '',
    expected_supervisor_email: '',
    send_email: false,
});
const createdResult = ref(null); // { request, verification_url, email_dispatched }
const copied = ref(false);

// Revoke confirm state
const revokeTarget = ref(null);
const actingKey = ref(null);

const revokeDialogOpen = computed({
    get: () => revokeTarget.value !== null,
    set: (val) => {
        if (!val) revokeTarget.value = null;
    },
});

const canCreate = computed(() => !props.disabled && Boolean(props.from && props.to) && props.sessionsCount > 0);

function statusPill(item) {
    const status = item.effective_status || item.status;
    if (status === 'approved') return { label: 'Verified', tone: 'badge-emerald' };
    if (status === 'rejected') return { label: 'Returned', tone: 'badge-amber' };
    if (status === 'revoked') return { label: 'Revoked', tone: 'badge-slate' };
    if (status === 'expired') return { label: 'Expired', tone: 'badge-slate' };
    if (item.is_stale) return { label: 'Outdated', tone: 'badge-rose' };
    return { label: 'Pending sign-off', tone: 'badge-sky' };
}

async function fetchList() {
    loading.value = true;
    loadError.value = '';
    try {
        const response = await verificationsApi.list();
        items.value = Array.isArray(response.data?.data) ? response.data.data : [];
    } catch (requestError) {
        loadError.value = errorMessage(requestError, 'Unable to load verification links.');
    } finally {
        loading.value = false;
    }
}

function openCreateModal() {
    if (!canCreate.value) return;
    createdResult.value = null;
    copied.value = false;
    formErrors.value = {};
    form.value = {
        expires_in_days: 7,
        expected_supervisor_name: auth.user?.student_profile?.supervisor_name || '',
        expected_supervisor_email: '',
        send_email: false,
    };
    modalOpen.value = true;
}

async function createLink() {
    if (creating.value || !canCreate.value) return;
    creating.value = true;
    formErrors.value = {};
    try {
        const payload = {
            from: props.from,
            to: props.to,
            expires_in_days: Number(form.value.expires_in_days || 7),
            expected_supervisor_name: form.value.expected_supervisor_name.trim() || null,
            expected_supervisor_email: form.value.expected_supervisor_email.trim() || null,
            send_email: Boolean(form.value.send_email),
        };
        const response = await verificationsApi.create(payload);
        createdResult.value = {
            request: response.data?.data,
            verification_url: response.data?.verification_url || '',
            email_dispatched: Boolean(response.data?.email_dispatched),
        };
        ui.success(response.data?.message || 'Supervisor verification link created.');
        await fetchList();
        emit('changed');
    } catch (requestError) {
        formErrors.value = fieldErrors(requestError);
        if (Object.keys(formErrors.value).length === 0) {
            ui.error(errorMessage(requestError, 'Could not create verification link.'));
        }
    } finally {
        creating.value = false;
    }
}

async function copyUrl() {
    const url = createdResult.value?.verification_url;
    if (!url) return;
    try {
        await navigator.clipboard.writeText(url);
        copied.value = true;
        ui.success('Verification link copied to clipboard.');
        window.setTimeout(() => {
            copied.value = false;
        }, 2500);
    } catch {
        ui.info('Select the link box to copy it manually.');
    }
}

async function confirmRevoke() {
    if (!revokeTarget.value || actingKey.value !== null) return;
    const target = revokeTarget.value;
    actingKey.value = `revoke:${target.id}`;
    try {
        await verificationsApi.revoke(target.id);
        revokeTarget.value = null;
        ui.success('Verification link revoked.');
        await fetchList();
        emit('changed');
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not revoke verification link.'));
    } finally {
        actingKey.value = null;
    }
}

onMounted(fetchList);
</script>

<template>
    <section class="card overflow-hidden" aria-labelledby="supervisor-verification-heading">
        <div class="flex flex-col gap-3 border-b border-line px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <div class="flex items-center gap-2">
                    <ShieldCheck class="size-4 text-accent" :stroke-width="1.75" aria-hidden="true" />
                    <h2 id="supervisor-verification-heading" class="card-title">Supervisor DTR verification</h2>
                </div>
                <p class="mt-1 text-xs leading-relaxed text-sub">
                    Generate a revocable, no-login link for the selected period so your supervisor or OJT adviser can review and digitally sign off your DTR.
                </p>
            </div>
            <button
                type="button"
                class="btn btn-primary btn-sm shrink-0"
                :disabled="!canCreate"
                @click="openCreateModal"
            >
                <Link2 class="size-3.5" aria-hidden="true" />
                Request supervisor sign-off
            </button>
        </div>

        <div v-if="disabled" class="px-5 py-3 text-xs text-sub sm:px-6">
            Archived terms are read-only — switch to an active term to generate new verification links.
        </div>

        <div v-if="loadError" class="px-5 py-4 text-xs text-danger sm:px-6">
            {{ loadError }}
        </div>

        <div v-else-if="loading && items.length === 0" class="px-5 py-4 text-xs text-sub sm:px-6">
            Loading verification requests…
        </div>

        <div v-else-if="items.length === 0" class="px-5 py-4 text-xs text-sub sm:px-6">
            No verification links generated for this term yet. Choose a 15-day cutoff above and click
            <strong class="font-medium text-fg">Request supervisor sign-off</strong> to share a review link.
        </div>

        <ul v-else class="divide-y divide-line">
            <li v-for="item in items" :key="item.id" class="px-5 py-4 sm:px-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="badge" :class="statusPill(item).tone">{{ statusPill(item).label }}</span>
                            <span class="font-mono text-xs font-medium text-fg">{{ item.reference_code }}</span>
                            <span class="text-xs text-sub tabular-nums">
                                {{ formatDate(item.from_date, { month: 'short', day: 'numeric' }) }} – {{ formatDate(item.to_date) }}
                            </span>
                            <span class="text-xs text-mute tabular-nums">
                                · {{ item.sessions_count }} {{ item.sessions_count === 1 ? 'session' : 'sessions' }}
                                · {{ minutesToHM(item.rendered_minutes) }}
                            </span>
                        </div>

                        <p v-if="item.effective_status === 'approved' && item.reviewer_name" class="mt-1.5 text-xs text-fg">
                            Signed off by <strong class="font-medium">{{ item.reviewer_name }}</strong>
                            <template v-if="item.reviewer_title"> ({{ item.reviewer_title }})</template>
                            <template v-if="item.reviewed_at"> · {{ formatDateTime(item.reviewed_at, timezone) }}</template>
                        </p>

                        <p v-else-if="item.effective_status === 'rejected' && item.reviewer_name" class="mt-1.5 text-xs text-warning">
                            Returned by <strong class="font-medium">{{ item.reviewer_name }}</strong>
                            <template v-if="item.reviewer_title"> ({{ item.reviewer_title }})</template>
                            <template v-if="item.reviewed_at"> · {{ formatDateTime(item.reviewed_at, timezone) }}</template>
                        </p>

                        <p v-else-if="item.effective_status === 'pending'" class="mt-1.5 text-xs text-sub">
                            <template v-if="item.is_stale">
                                <span class="inline-flex items-center gap-1 font-medium text-danger">
                                    <AlertTriangle class="size-3" aria-hidden="true" />
                                    Covered records were edited after this link was created — revoke and generate a fresh link.
                                </span>
                            </template>
                            <template v-else>
                                <template v-if="item.expected_supervisor_name">For {{ item.expected_supervisor_name }} · </template>
                                Expires {{ formatDateTime(item.expires_at, timezone) }}
                            </template>
                        </p>

                        <p
                            v-if="item.reviewer_remarks"
                            class="mt-2 rounded-[12px] border border-line bg-surface/45 px-3 py-2 text-xs leading-relaxed whitespace-pre-line text-sub"
                        >
                            Supervisor remarks: “{{ item.reviewer_remarks }}”
                        </p>
                    </div>

                    <div v-if="item.effective_status === 'pending'" class="flex shrink-0 items-center gap-2">
                        <button
                            type="button"
                            class="btn btn-ghost btn-sm text-danger hover:bg-danger-soft/50"
                            :disabled="actingKey !== null"
                            @click="revokeTarget = item"
                        >
                            <Spinner v-if="actingKey === `revoke:${item.id}`" />
                            <XCircle v-else class="size-3.5" aria-hidden="true" />
                            Revoke
                        </button>
                    </div>
                </div>
            </li>
        </ul>

        <!-- Create / Share Verification Link Modal -->
        <UiModal
            v-model="modalOpen"
            :title="createdResult ? 'Verification link ready' : 'Request supervisor sign-off'"
            :subtitle="
                createdResult
                    ? 'Copy and share this link with your host supervisor or OJT adviser. No login is required.'
                    : `Covers ${sessionsCount} completed ${sessionsCount === 1 ? 'session' : 'sessions'} from ${from} to ${to}.`
            "
            size="md"
        >
            <!-- Step 2: Created link copy box -->
            <div v-if="createdResult" class="space-y-4">
                <div class="rounded-[16px] border border-success/30 bg-success-soft/75 p-4 text-xs text-fg">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-medium text-success">Link active · Ref {{ createdResult.request?.reference_code }}</span>
                        <span v-if="createdResult.email_dispatched" class="badge badge-emerald">Emailed to supervisor</span>
                    </div>
                    <p class="mt-1 leading-relaxed text-sub">
                        For security, this exact URL is only displayed once. Copy it now and send it via Messenger, Viber, or email.
                    </p>
                </div>

                <div>
                    <label for="created-verify-url" class="label">Shareable verification URL</label>
                    <div class="flex items-center gap-2">
                        <input
                            id="created-verify-url"
                            :value="createdResult.verification_url"
                            type="text"
                            readonly
                            class="input font-mono text-xs"
                            @focus="$event.target.select()"
                        />
                        <button type="button" class="btn btn-primary btn-sm shrink-0" @click="copyUrl">
                            <Check v-if="copied" class="size-3.5" aria-hidden="true" />
                            <Copy v-else class="size-3.5" aria-hidden="true" />
                            {{ copied ? 'Copied' : 'Copy' }}
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-4">
                    <a
                        :href="createdResult.verification_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="btn btn-secondary btn-sm"
                    >
                        <ExternalLink class="size-3.5" aria-hidden="true" />
                        Preview supervisor view
                    </a>
                    <button type="button" class="btn btn-primary btn-sm" @click="modalOpen = false">
                        Done
                    </button>
                </div>
            </div>

            <!-- Step 1: Configuration form -->
            <form v-else class="space-y-4" @submit.prevent="createLink">
                <div>
                    <label for="sup-name" class="label">Supervisor or adviser name (optional)</label>
                    <input
                        id="sup-name"
                        v-model="form.expected_supervisor_name"
                        type="text"
                        maxlength="120"
                        class="input"
                        :class="{ 'input-error': formErrors.expected_supervisor_name }"
                        placeholder="e.g., Engr. Maria Santos"
                    />
                    <p v-if="formErrors.expected_supervisor_name" class="field-error">
                        {{ formErrors.expected_supervisor_name }}
                    </p>
                </div>

                <div>
                    <p class="label">Link expires in</p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="days in [3, 7, 14]"
                            :key="days"
                            type="button"
                            class="cursor-pointer rounded-full border px-3.5 py-1.5 text-xs font-medium transition"
                            :class="
                                form.expires_in_days === days
                                    ? 'border-fg bg-btn text-btn-fg'
                                    : 'border-line bg-surface/50 text-sub hover:text-fg'
                            "
                            @click="form.expires_in_days = days"
                        >
                            {{ days }} days
                        </button>
                    </div>
                </div>

                <div>
                    <label for="sup-email" class="label">Supervisor email (optional)</label>
                    <input
                        id="sup-email"
                        v-model="form.expected_supervisor_email"
                        type="email"
                        maxlength="190"
                        class="input"
                        :class="{ 'input-error': formErrors.expected_supervisor_email }"
                        placeholder="supervisor@company.com"
                    />
                    <p v-if="formErrors.expected_supervisor_email" class="field-error">
                        {{ formErrors.expected_supervisor_email }}
                    </p>
                </div>

                <label
                    v-if="form.expected_supervisor_email.trim() !== ''"
                    class="flex cursor-pointer items-center gap-2.5 text-xs text-fg"
                >
                    <input v-model="form.send_email" type="checkbox" class="size-4 rounded border-line" />
                    Also email this review link directly to my supervisor
                </label>

                <div class="flex items-center justify-end gap-2 border-t border-line pt-4">
                    <button type="button" class="btn btn-secondary btn-sm" :disabled="creating" @click="modalOpen = false">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm" :disabled="creating">
                        <Spinner v-if="creating" />
                        <Link2 v-else class="size-3.5" aria-hidden="true" />
                        Generate verification link
                    </button>
                </div>
            </form>
        </UiModal>

        <ConfirmDialog
            v-model="revokeDialogOpen"
            title="Revoke this verification link?"
            :message="revokeTarget ? `Link ${revokeTarget.reference_code} will stop working immediately so nobody can sign off with it.` : ''"
            confirm-label="Revoke link"
            tone="danger"
            :loading="actingKey !== null && actingKey.startsWith('revoke:')"
            @confirm="confirmRevoke"
        />
    </section>
</template>
