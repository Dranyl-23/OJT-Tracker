<script setup>
import { computed, onMounted, ref } from 'vue';
import {
    AlertTriangle,
    Ban,
    CheckCircle2,
    KeyRound,
    Mail,
    RotateCcw,
    Search,
    Shield,
    ShieldOff,
    Trash2,
    Users,
} from '@lucide/vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import Spinner from '@/components/Spinner.vue';
import UiModal from '@/components/UiModal.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import { errorMessage } from '@/services/api';
import { adminApi } from '@/services/endpoints';
import { useUiStore } from '@/stores/ui';
import { formatDate, minutesToHM } from '@/utils/format';

const emit = defineEmits(['changed']);

const ui = useUiStore();

const users = ref([]);
const counts = ref({ total: 0, admins: 0, students: 0, suspended: 0, unverified: 0 });
const meta = ref({ current_page: 1, last_page: 1, total: 0 });

const roleFilter = ref('all');
const statusFilter = ref('all');
const searchQuery = ref('');
const page = ref(1);

const loading = ref(true);
const loadError = ref('');
const actingKey = ref(null);

// Suspend modal state
const suspendTarget = ref(null);
const suspendReason = ref('');
const suspending = ref(false);

// Reset 2FA confirm state
const reset2faTarget = ref(null);
const resetting2fa = ref(false);

// Role toggle confirm state
const roleTarget = ref(null);
const roleBusy = ref(false);

// Delete user modal state (typed DELETE confirmation)
const deleteTarget = ref(null);
const deleteConfirmText = ref('');
const deletingUser = ref(false);

const ROLE_TABS = computed(() => [
    { value: 'all', label: 'All roles', count: counts.value.total },
    { value: 'student', label: 'Students', count: counts.value.students },
    { value: 'admin', label: 'Admins', count: counts.value.admins },
]);

const STATUS_FILTERS = computed(() => [
    { value: 'all', label: 'Any status' },
    { value: 'active', label: 'Active' },
    { value: 'suspended', label: `Suspended (${counts.value.suspended})` },
    { value: 'unverified', label: `Unverified (${counts.value.unverified})` },
]);

const suspendModalOpen = computed({
    get: () => suspendTarget.value !== null,
    set: (v) => {
        if (!v) {
            suspendTarget.value = null;
            suspendReason.value = '';
        }
    },
});

const reset2faOpen = computed({
    get: () => reset2faTarget.value !== null,
    set: (v) => {
        if (!v) reset2faTarget.value = null;
    },
});

const roleConfirmOpen = computed({
    get: () => roleTarget.value !== null,
    set: (v) => {
        if (!v) roleTarget.value = null;
    },
});

const deleteModalOpen = computed({
    get: () => deleteTarget.value !== null,
    set: (v) => {
        if (!v) {
            deleteTarget.value = null;
            deleteConfirmText.value = '';
        }
    },
});

function formatIsoDate(iso) {
    if (!iso) return '—';
    return formatDate(String(iso).slice(0, 10), { month: 'short', day: 'numeric', year: 'numeric' });
}

async function fetchUsers(targetPage = page.value) {
    loading.value = true;
    loadError.value = '';
    try {
        const params = {
            role: roleFilter.value,
            status: statusFilter.value,
            page: targetPage,
            per_page: 15,
        };
        if (searchQuery.value.trim() !== '') {
            params.q = searchQuery.value.trim();
        }
        const response = await adminApi.users(params);
        users.value = Array.isArray(response.data?.data) ? response.data.data : [];
        const responseMeta = response.data?.meta || {};
        meta.value = {
            current_page: responseMeta.current_page ?? 1,
            last_page: responseMeta.last_page ?? 1,
            total: responseMeta.total ?? users.value.length,
        };
        page.value = meta.value.current_page;
        if (responseMeta.counts) {
            counts.value = responseMeta.counts;
        }
    } catch (requestError) {
        loadError.value = errorMessage(requestError, 'Unable to load users directory.');
    } finally {
        loading.value = false;
    }
}

function selectRole(role) {
    if (roleFilter.value === role) return;
    roleFilter.value = role;
    page.value = 1;
    fetchUsers(1);
}

function selectStatus(status) {
    if (statusFilter.value === status) return;
    statusFilter.value = status;
    page.value = 1;
    fetchUsers(1);
}

function submitSearch() {
    page.value = 1;
    fetchUsers(1);
}

function clearSearch() {
    searchQuery.value = '';
    page.value = 1;
    fetchUsers(1);
}

function patchUserRow(updated) {
    if (!updated?.id) return;
    const index = users.value.findIndex((item) => item.id === updated.id);
    if (index >= 0) {
        users.value[index] = updated;
    }
}

async function verifyEmail(user) {
    if (actingKey.value !== null) return;
    actingKey.value = `${user.id}:verify`;
    try {
        const response = await adminApi.verifyUserEmail(user.id);
        patchUserRow(response.data?.data);
        if (response.data?.meta?.counts) counts.value = response.data.meta.counts;
        ui.success(response.data?.message || 'Email marked as verified.');
        emit('changed');
        if (statusFilter.value === 'unverified') await fetchUsers(page.value);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not verify user email.'));
    } finally {
        actingKey.value = null;
    }
}

async function resendVerification(user) {
    if (actingKey.value !== null) return;
    actingKey.value = `${user.id}:resend`;
    try {
        const response = await adminApi.resendUserVerification(user.id);
        ui.success(response.data?.message || 'Verification email sent.');
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not resend verification email.'));
    } finally {
        actingKey.value = null;
    }
}

async function confirmResetTwoFactor() {
    if (!reset2faTarget.value || resetting2fa.value) return;
    resetting2fa.value = true;
    try {
        const response = await adminApi.resetUserTwoFactor(reset2faTarget.value.id);
        patchUserRow(response.data?.data);
        if (response.data?.meta?.counts) counts.value = response.data.meta.counts;
        reset2faTarget.value = null;
        ui.success(response.data?.message || 'Two-factor authentication reset.');
        emit('changed');
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not reset two-factor authentication.'));
    } finally {
        resetting2fa.value = false;
    }
}

function openSuspendModal(user) {
    suspendTarget.value = user;
    suspendReason.value = '';
}

async function submitSuspend() {
    if (!suspendTarget.value || suspending.value) return;
    suspending.value = true;
    try {
        const response = await adminApi.suspendUser(
            suspendTarget.value.id,
            suspendReason.value.trim() || null,
        );
        patchUserRow(response.data?.data);
        if (response.data?.meta?.counts) counts.value = response.data.meta.counts;
        suspendTarget.value = null;
        suspendReason.value = '';
        ui.success(response.data?.message || 'Account suspended.');
        emit('changed');
        if (statusFilter.value === 'active') await fetchUsers(page.value);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not suspend account.'));
    } finally {
        suspending.value = false;
    }
}

async function reactivate(user) {
    if (actingKey.value !== null) return;
    actingKey.value = `${user.id}:reactivate`;
    try {
        const response = await adminApi.reactivateUser(user.id);
        patchUserRow(response.data?.data);
        if (response.data?.meta?.counts) counts.value = response.data.meta.counts;
        ui.success(response.data?.message || 'Account reactivated.');
        emit('changed');
        if (statusFilter.value === 'suspended') await fetchUsers(page.value);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not reactivate account.'));
    } finally {
        actingKey.value = null;
    }
}

function openRoleConfirm(user) {
    roleTarget.value = {
        user,
        nextRole: user.role === 'admin' ? 'student' : 'admin',
    };
}

async function confirmRoleUpdate() {
    if (!roleTarget.value || roleBusy.value) return;
    roleBusy.value = true;
    try {
        const { user, nextRole } = roleTarget.value;
        const response = await adminApi.updateUserRole(user.id, nextRole);
        patchUserRow(response.data?.data);
        if (response.data?.meta?.counts) counts.value = response.data.meta.counts;
        roleTarget.value = null;
        ui.success(response.data?.message || 'Account role updated.');
        emit('changed');
        if (roleFilter.value !== 'all') await fetchUsers(page.value);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not update account role.'));
    } finally {
        roleBusy.value = false;
    }
}

function openDeleteModal(user) {
    deleteTarget.value = user;
    deleteConfirmText.value = '';
}

async function submitDeleteUser() {
    if (!deleteTarget.value || deletingUser.value || deleteConfirmText.value !== 'DELETE') return;
    deletingUser.value = true;
    try {
        const response = await adminApi.deleteUser(deleteTarget.value.id);
        deleteTarget.value = null;
        deleteConfirmText.value = '';
        if (response.data?.meta?.counts) counts.value = response.data.meta.counts;
        ui.success(response.data?.message || 'Account deleted.');
        emit('changed');
        await fetchUsers(page.value);
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Could not delete account.'));
    } finally {
        deletingUser.value = false;
    }
}

defineExpose({ refresh: () => fetchUsers(page.value) });

onMounted(() => fetchUsers(1));
</script>

<template>
    <section class="card overflow-hidden" aria-labelledby="users-directory-heading">
        <div class="border-b border-line px-5 py-4 sm:px-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h2 id="users-directory-heading" class="card-title">Users directory &amp; support</h2>
                    <p class="mt-1 text-xs leading-relaxed text-sub">
                        Inspect account status, active-term hour progress, and run audited support actions without accessing private logs.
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
                            class="input !pl-9 !py-2 text-xs"
                            placeholder="Search name or email…"
                            aria-label="Search users"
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

            <!-- Role + status filter pills -->
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter users by role">
                    <button
                        v-for="tab in ROLE_TABS"
                        :key="tab.value"
                        type="button"
                        role="tab"
                        :aria-selected="roleFilter === tab.value"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium transition"
                        :class="
                            roleFilter === tab.value
                                ? 'border-fg bg-btn text-btn-fg'
                                : 'border-line bg-surface/50 text-sub hover:border-line-strong hover:text-fg'
                        "
                        @click="selectRole(tab.value)"
                    >
                        <span>{{ tab.label }}</span>
                        <span
                            class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[10.5px] leading-none font-semibold tabular-nums"
                            :class="roleFilter === tab.value ? 'bg-current/15' : 'bg-surface text-sub'"
                        >
                            {{ tab.count }}
                        </span>
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter users by status">
                    <button
                        v-for="item in STATUS_FILTERS"
                        :key="item.value"
                        type="button"
                        class="cursor-pointer rounded-full border px-2.5 py-1 text-[11px] font-medium transition"
                        :class="
                            statusFilter === item.value
                                ? 'border-accent/50 bg-accent-soft text-accent'
                                : 'border-line bg-surface/40 text-sub hover:border-line-strong hover:text-fg'
                        "
                        @click="selectStatus(item.value)"
                    >
                        {{ item.label }}
                    </button>
                </div>
            </div>
        </div>

        <div v-if="loading" class="p-5 sm:p-6">
            <p class="text-xs text-sub">Loading users…</p>
        </div>

        <div v-else-if="loadError" class="p-5 sm:p-6">
            <ErrorState :message="loadError" @retry="fetchUsers(page)" />
        </div>

        <EmptyState
            v-else-if="users.length === 0"
            title="No matching accounts"
            description="Adjust your search keyword or role/status filters to see accounts."
        >
            <template #icon>
                <Users class="size-6" aria-hidden="true" />
            </template>
        </EmptyState>

        <ul v-else class="divide-y divide-line">
            <li
                v-for="user in users"
                :key="user.id"
                class="p-5 transition hover:bg-surface/20 sm:p-6"
            >
                <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                    <!-- User identity, badges & aggregate OJT summary -->
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start gap-3.5">
                            <UserAvatar :name="user.name" class="mt-0.5 size-10 shrink-0 text-xs" />
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="truncate text-sm font-medium text-fg">{{ user.name }}</p>
                                    <span
                                        v-if="user.is_self"
                                        class="rounded-full border border-line bg-surface px-2 py-0.5 text-[10.5px] font-medium text-sub"
                                    >
                                        You
                                    </span>
                                    <span
                                        class="badge"
                                        :class="user.is_admin ? 'badge-indigo' : 'badge-slate'"
                                    >
                                        {{ user.is_admin ? 'Admin' : 'Student' }}
                                    </span>
                                    <span v-if="user.is_suspended" class="badge badge-rose">Suspended</span>
                                    <span
                                        class="badge"
                                        :class="user.email_verified ? 'badge-emerald' : 'badge-amber'"
                                    >
                                        {{ user.email_verified ? 'Verified' : 'Unverified' }}
                                    </span>
                                    <span v-if="user.google_connected" class="badge badge-sky">Google</span>
                                    <span v-if="user.two_factor_enabled" class="badge badge-violet">2FA</span>
                                </div>

                                <p class="mt-1 truncate text-xs text-sub">
                                    {{ user.email }}
                                    <span class="text-mute">·</span>
                                    Joined {{ formatIsoDate(user.created_at) }}
                                    <span class="text-mute">·</span>
                                    Last active {{ user.last_active_at ? formatIsoDate(user.last_active_at) : 'Never' }}
                                </p>

                                <p
                                    v-if="user.is_suspended && user.suspended_reason"
                                    class="mt-2 rounded-[12px] border border-danger/25 bg-danger-soft/50 px-3 py-1.5 text-xs text-danger"
                                >
                                    Suspension reason: {{ user.suspended_reason }}
                                </p>

                                <!-- Active term aggregate progress -->
                                <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-sub">
                                    <template v-if="user.active_term">
                                        <span>
                                            {{ user.active_term.name }}:
                                            <strong class="font-medium text-fg tabular-nums">
                                                {{ minutesToHM(user.active_term.rendered_minutes) }} / {{ minutesToHM(user.active_term.required_minutes) }}
                                            </strong>
                                            <span class="ml-1 text-accent tabular-nums">
                                                ({{ Number(user.active_term.progress_percent).toFixed(1) }}%)
                                            </span>
                                        </span>
                                    </template>
                                    <span v-else class="text-mute">No OJT policy initialized</span>

                                    <span class="text-mute">|</span>
                                    <span class="tabular-nums">
                                        <strong class="font-medium text-fg">{{ user.completed_sessions }}</strong>
                                        completed {{ user.completed_sessions === 1 ? 'session' : 'sessions' }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Support & safety action buttons -->
                    <div class="flex shrink-0 flex-wrap items-center gap-2 xl:max-w-[380px] xl:justify-end">
                        <template v-if="!user.email_verified">
                            <button
                                type="button"
                                class="btn btn-success btn-sm"
                                :disabled="actingKey !== null"
                                @click="verifyEmail(user)"
                            >
                                <Spinner v-if="actingKey === `${user.id}:verify`" />
                                <CheckCircle2 v-else class="size-3.5" aria-hidden="true" />
                                Verify email
                            </button>
                            <button
                                type="button"
                                class="btn btn-secondary btn-sm"
                                :disabled="actingKey !== null"
                                @click="resendVerification(user)"
                            >
                                <Spinner v-if="actingKey === `${user.id}:resend`" />
                                <Mail v-else class="size-3.5" aria-hidden="true" />
                                Resend link
                            </button>
                        </template>

                        <button
                            v-if="user.two_factor_enabled"
                            type="button"
                            class="btn btn-secondary btn-sm"
                            :disabled="actingKey !== null"
                            @click="reset2faTarget = user"
                        >
                            <KeyRound class="size-3.5" aria-hidden="true" />
                            Reset 2FA
                        </button>

                        <template v-if="!user.is_self">
                            <button
                                v-if="!user.is_suspended"
                                type="button"
                                class="btn btn-secondary btn-sm text-danger hover:border-danger/40"
                                :disabled="actingKey !== null"
                                @click="openSuspendModal(user)"
                            >
                                <Ban class="size-3.5" aria-hidden="true" />
                                Suspend
                            </button>
                            <button
                                v-else
                                type="button"
                                class="btn btn-success btn-sm"
                                :disabled="actingKey !== null"
                                @click="reactivate(user)"
                            >
                                <Spinner v-if="actingKey === `${user.id}:reactivate`" />
                                <RotateCcw v-else class="size-3.5" aria-hidden="true" />
                                Reactivate
                            </button>

                            <button
                                type="button"
                                class="btn btn-secondary btn-sm"
                                :disabled="actingKey !== null"
                                @click="openRoleConfirm(user)"
                            >
                                <ShieldOff v-if="user.role === 'admin'" class="size-3.5" aria-hidden="true" />
                                <Shield v-else class="size-3.5" aria-hidden="true" />
                                {{ user.role === 'admin' ? 'Revoke admin' : 'Make admin' }}
                            </button>

                            <button
                                type="button"
                                class="btn btn-ghost btn-sm text-danger hover:bg-danger-soft/50"
                                :disabled="actingKey !== null"
                                @click="openDeleteModal(user)"
                            >
                                <Trash2 class="size-3.5" aria-hidden="true" />
                                Delete
                            </button>
                        </template>
                    </div>
                </div>
            </li>
        </ul>

        <!-- Pagination -->
        <div
            v-if="meta.last_page > 1"
            class="flex items-center justify-between gap-3 border-t border-line px-5 py-3.5 text-xs text-sub sm:px-6"
        >
            <span>Page {{ meta.current_page }} of {{ meta.last_page }} · {{ meta.total }} accounts</span>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="btn btn-secondary btn-sm"
                    :disabled="meta.current_page <= 1 || loading"
                    @click="fetchUsers(meta.current_page - 1)"
                >
                    Previous
                </button>
                <button
                    type="button"
                    class="btn btn-secondary btn-sm"
                    :disabled="meta.current_page >= meta.last_page || loading"
                    @click="fetchUsers(meta.current_page + 1)"
                >
                    Next
                </button>
            </div>
        </div>

        <!-- Suspend Account Modal -->
        <UiModal v-model="suspendModalOpen" title="Suspend user account?" size="md">
            <form id="admin-suspend-form" class="space-y-4" @submit.prevent="submitSuspend">
                <p class="text-sm leading-relaxed text-sub">
                    Suspending <strong class="font-medium text-fg">{{ suspendTarget?.email }}</strong> immediately signs
                    them out and blocks email/Google sign-in without deleting any records. You can reactivate them anytime.
                </p>

                <div>
                    <label for="admin-suspend-reason" class="label">
                        Internal reason <span class="font-normal text-sub">(optional)</span>
                    </label>
                    <input
                        id="admin-suspend-reason"
                        v-model="suspendReason"
                        type="text"
                        maxlength="255"
                        class="input"
                        placeholder="e.g. Spam reviews or duplicate test account"
                    />
                </div>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" :disabled="suspending" @click="suspendModalOpen = false">
                    Cancel
                </button>
                <button type="submit" form="admin-suspend-form" class="btn btn-danger" :disabled="suspending">
                    <Spinner v-if="suspending" />
                    <Ban v-else class="size-4" aria-hidden="true" />
                    Suspend account
                </button>
            </template>
        </UiModal>

        <!-- Reset 2FA Confirmation -->
        <ConfirmDialog
            v-model="reset2faOpen"
            title="Reset two-factor authentication?"
            :message="reset2faTarget ? `This removes TOTP 2FA and all recovery codes for ${reset2faTarget.email} so they can sign in with email/password or Google again. This action is audited.` : ''"
            confirm-label="Reset 2FA"
            tone="danger"
            :loading="resetting2fa"
            @confirm="confirmResetTwoFactor"
        />

        <!-- Role Toggle Confirmation -->
        <ConfirmDialog
            v-model="roleConfirmOpen"
            :title="roleTarget?.nextRole === 'admin' ? 'Grant Admin Dashboard access?' : 'Revoke Admin role?'"
            :message="
                roleTarget?.nextRole === 'admin'
                    ? `Promote ${roleTarget.user.email} to Admin? They will be able to moderate reviews and manage user accounts.`
                    : `Restore ${roleTarget?.user?.email} to the standard Student role?`
            "
            :confirm-label="roleTarget?.nextRole === 'admin' ? 'Promote to Admin' : 'Revoke Admin'"
            :tone="roleTarget?.nextRole === 'admin' ? 'primary' : 'danger'"
            :loading="roleBusy"
            @confirm="confirmRoleUpdate"
        />

        <!-- Permanent Account Deletion Modal -->
        <UiModal v-model="deleteModalOpen" title="Permanently delete user account?" size="md">
            <form id="admin-delete-user-form" class="space-y-4" @submit.prevent="submitDeleteUser">
                <div class="flex items-start gap-2.5 rounded-[14px] border border-danger/30 bg-danger-soft/60 px-3.5 py-2.5 text-xs leading-relaxed text-danger">
                    <AlertTriangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <span>
                        This permanently erases <strong>{{ deleteTarget?.email }}</strong> along with all their OJT terms,
                        attendance logs, activities, corrections, review, and uploaded avatar. This cannot be undone.
                    </span>
                </div>

                <div>
                    <label for="admin-delete-confirm" class="label">Type <code>DELETE</code> to confirm</label>
                    <input
                        id="admin-delete-confirm"
                        v-model.trim="deleteConfirmText"
                        type="text"
                        autocomplete="off"
                        class="input"
                        placeholder="DELETE"
                        required
                    />
                </div>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" :disabled="deletingUser" @click="deleteModalOpen = false">
                    Cancel
                </button>
                <button
                    type="submit"
                    form="admin-delete-user-form"
                    class="btn btn-danger"
                    :disabled="deletingUser || deleteConfirmText !== 'DELETE'"
                >
                    <Spinner v-if="deletingUser" />
                    <Trash2 v-else class="size-4" aria-hidden="true" />
                    Delete permanently
                </button>
            </template>
        </UiModal>
    </section>
</template>
