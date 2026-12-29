<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import {
    AlertTriangle,
    BellRing,
    Camera,
    Check,
    CircleCheck,
    Copy,
    Download,
    GraduationCap,
    KeyRound,
    RefreshCw,
    Save,
    ShieldCheck,
    Trash2,
    Upload,
    UserRound,
    ZoomIn,
} from '@lucide/vue';
import AvatarPreviewModal from '@/components/AvatarPreviewModal.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import ErrorState from '@/components/ErrorState.vue';
import GoogleMark from '@/components/GoogleMark.vue';
import PageHeader from '@/components/PageHeader.vue';
import ReviewSectionCard from '@/components/ReviewSectionCard.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import Spinner from '@/components/Spinner.vue';
import UiModal from '@/components/UiModal.vue';
import UiSelect from '@/components/UiSelect.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import { getRuntimeConfig } from '@/services/config';
import { authApi, googleAuthUrl, twoFactorApi } from '@/services/endpoints';
import { errorMessage, fieldErrors } from '@/services/api';
import {
    enableBrowserNotifications,
    isBrowserNotificationSupported,
    isBrowserReminderEnabled,
    setBrowserReminderEnabled,
} from '@/services/reminders';
import { useAuthStore } from '@/stores/auth';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import { detectInAppBrowser } from '@/utils/browser';
import { formatDate } from '@/utils/format';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ojt = useOjtStore();
const ui = useUiStore();

const MAX_AVATAR_BYTES = 5 * 1024 * 1024;
const ACCEPTED_AVATAR_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const ACCEPTED_AVATAR_EXT = /\.(jpe?g|png|webp)$/i;

const fileInputRef = ref(null);
const avatarPreview = ref(null);
const avatarError = ref('');
const uploadingAvatar = ref(false);
const removingAvatar = ref(false);
const confirmRemoveOpen = ref(false);
const avatarPreviewOpen = ref(false);
const avatarDragActive = ref(false);
const avatarJustSaved = ref(false);
let savedFeedbackTimer = null;

const displayedAvatarSrc = computed(() => avatarPreview.value || auth.user?.avatar_url || null);
const avatarBusy = computed(() => uploadingAvatar.value || removingAvatar.value);

function clearSavedFeedback() {
    if (savedFeedbackTimer !== null) {
        clearTimeout(savedFeedbackTimer);
        savedFeedbackTimer = null;
    }
    avatarJustSaved.value = false;
}

async function triggerAvatarSavedFeedback() {
    clearSavedFeedback();
    await nextTick();
    avatarJustSaved.value = true;
    savedFeedbackTimer = setTimeout(() => {
        avatarJustSaved.value = false;
        savedFeedbackTimer = null;
    }, 3600);
}

function triggerAvatarPicker() {
    if (avatarBusy.value) return;
    avatarError.value = '';
    fileInputRef.value?.click();
}

function handleAvatarClick() {
    if (avatarBusy.value) return;
    if (auth.user?.avatar_url || avatarPreview.value) {
        avatarPreviewOpen.value = true;
        return;
    }
    triggerAvatarPicker();
}

function readFilePreview(file) {
    return new Promise((resolve) => {
        const reader = new FileReader();
        reader.onload = () => resolve(typeof reader.result === 'string' ? reader.result : null);
        reader.onerror = () => resolve(null);
        reader.readAsDataURL(file);
    });
}

async function uploadSelectedFile(file) {
    if (!file || avatarBusy.value) return;
    avatarError.value = '';
    clearSavedFeedback();

    const validType = file.type
        ? ACCEPTED_AVATAR_TYPES.includes(file.type)
        : ACCEPTED_AVATAR_EXT.test(file.name);

    if (!validType) {
        avatarError.value = 'Profile photo must be a JPEG, PNG, or WebP image.';
        ui.error(avatarError.value);
        return;
    }

    if (file.size > MAX_AVATAR_BYTES) {
        avatarError.value = 'Profile photo must be 5 MB or smaller.';
        ui.error(avatarError.value);
        return;
    }

    avatarPreview.value = await readFilePreview(file);
    uploadingAvatar.value = true;

    try {
        const response = await authApi.uploadAvatar(file);
        auth.setUser(response.data.data);
        avatarPreview.value = null;
        await triggerAvatarSavedFeedback();
        ui.success('Profile photo saved.');
    } catch (requestError) {
        avatarPreview.value = null;
        const mapped = fieldErrors(requestError);
        avatarError.value = mapped.avatar?.[0] || errorMessage(requestError, 'Unable to upload profile photo.');
        ui.error(avatarError.value);
    } finally {
        uploadingAvatar.value = false;
    }
}

function onAvatarFileChange(event) {
    const input = event.target;
    const [file] = input.files || [];
    input.value = '';
    if (file) {
        uploadSelectedFile(file);
    }
}

function onAvatarDrop(event) {
    avatarDragActive.value = false;
    if (avatarBusy.value) return;
    const [file] = event.dataTransfer?.files || [];
    if (file) {
        uploadSelectedFile(file);
    }
}

async function removeAvatar() {
    if (avatarBusy.value) return;
    removingAvatar.value = true;
    avatarError.value = '';
    clearSavedFeedback();

    try {
        const response = await authApi.removeAvatar();
        auth.setUser(response.data.data);
        avatarPreview.value = null;
        confirmRemoveOpen.value = false;
        avatarPreviewOpen.value = false;
        ui.success('Profile photo removed.');
    } catch (requestError) {
        avatarError.value = errorMessage(requestError, 'Unable to remove profile photo.');
        ui.error(avatarError.value);
    } finally {
        removingAvatar.value = false;
    }
}

onBeforeUnmount(clearSavedFeedback);

const loading = ref(false);
const loadError = ref('');

const accountForm = reactive({ name: '', email: '' });
const accountErrors = ref({});
const savingAccount = ref(false);

const passwordForm = reactive({ current_password: '', password: '', password_confirmation: '' });
const passwordErrors = ref({});
const savingPassword = ref(false);

const studentForm = reactive({
    student_no: '',
    school: '',
    course: '',
    company: '',
    supervisor_name: '',
    contact_number: '',
});
const studentErrors = ref({});
const savingStudent = ref(false);

const reminderForm = reactive({
    open_session_reminder_enabled: true,
    open_session_reminder_minutes: 30,
});
const savingReminders = ref(false);
const browserAlertsOn = ref(isBrowserReminderEnabled());
const browserNotifySupported = isBrowserNotificationSupported();
const browserNotifyPermission = ref(
    typeof Notification !== 'undefined' ? Notification.permission : 'unsupported',
);

const REMINDER_DELAY_OPTIONS = [
    { value: 15, label: '15 minutes after shift end' },
    { value: 30, label: '30 minutes after shift end' },
    { value: 60, label: '1 hour after shift end' },
    { value: 120, label: '2 hours after shift end' },
];

const STUDENT_FIELDS = [
    { key: 'student_no', label: 'Student number', placeholder: 'e.g. 2021-00123', autocomplete: 'off' },
    { key: 'school', label: 'School / University', placeholder: 'e.g. Polytechnic University of the Philippines', autocomplete: 'organization' },
    { key: 'course', label: 'Course / Program', placeholder: 'e.g. BS Information Technology', autocomplete: 'off' },
    { key: 'company', label: 'Company / Host training establishment', placeholder: 'e.g. Acme Software Solutions Inc.', autocomplete: 'organization' },
    { key: 'supervisor_name', label: 'Supervisor', placeholder: 'e.g. Jane Dela Cruz', autocomplete: 'off' },
    { key: 'contact_number', label: 'Contact number', placeholder: 'e.g. 0917 123 4567', autocomplete: 'tel' },
];

const profile = computed(() => auth.user?.student_profile || null);

const completedFields = computed(() => {
    const source = profile.value || {};
    return STUDENT_FIELDS.filter((field) => String(source[field.key] ?? '').trim() !== '').length;
});

function fillForms() {
    accountForm.name = auth.user?.name || '';
    accountForm.email = auth.user?.email || '';
    reminderForm.open_session_reminder_enabled = auth.user?.open_session_reminder_enabled ?? true;
    reminderForm.open_session_reminder_minutes = auth.user?.open_session_reminder_minutes ?? 30;
    const source = auth.user?.student_profile || {};
    for (const field of STUDENT_FIELDS) {
        studentForm[field.key] = source[field.key] || '';
    }
}

async function saveReminders() {
    if (savingReminders.value) return;
    savingReminders.value = true;
    try {
        const response = await authApi.updateReminders({
            open_session_reminder_enabled: Boolean(reminderForm.open_session_reminder_enabled),
            open_session_reminder_minutes: Number(reminderForm.open_session_reminder_minutes || 30),
        });
        auth.setUser(response.data.data);
        ui.success('Open-session reminder preferences saved.');
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Unable to update reminder preferences.'));
    } finally {
        savingReminders.value = false;
    }
}

async function toggleBrowserAlerts() {
    if (browserAlertsOn.value) {
        setBrowserReminderEnabled(false);
        browserAlertsOn.value = false;
        ui.info('Browser notifications paused.');
        return;
    }
    const result = await enableBrowserNotifications();
    browserNotifyPermission.value = typeof Notification !== 'undefined' ? Notification.permission : result;
    if (result === 'granted') {
        browserAlertsOn.value = true;
        ui.success('Browser reminders enabled on this device.');
    } else if (result === 'denied') {
        ui.error('Browser notifications are blocked for this site. Allow them in your browser site settings.');
    } else {
        ui.info('Browser notifications are not available in this browser.');
    }
}

async function load() {
    loading.value = true;
    loadError.value = '';
    try {
        if (!auth.user) {
            await auth.fetchUser();
        }
        if (!auth.user) {
            loadError.value = 'Your session has expired. Please sign in again.';
            return;
        }
        fillForms();
    } catch (requestError) {
        loadError.value = errorMessage(requestError, 'Unable to load your profile.');
    } finally {
        loading.value = false;
    }
}

async function saveAccount() {
    if (savingAccount.value) return;
    savingAccount.value = true;
    accountErrors.value = {};
    try {
        const response = await authApi.updateProfile({ name: accountForm.name, email: accountForm.email });
        auth.setUser(response.data.data);
        fillForms();
        if (auth.mustVerifyEmail) {
            ui.info('Please verify your new email address to continue.');
            router.replace({ name: 'verify-email' });
            return;
        }
        ui.success('Account details updated.');
    } catch (requestError) {
        const errors = fieldErrors(requestError);
        accountErrors.value = errors;
        if (Object.keys(errors).length === 0) {
            ui.error(errorMessage(requestError, 'Unable to update your account details.'));
        }
    } finally {
        savingAccount.value = false;
    }
}

async function savePassword() {
    if (savingPassword.value) return;
    savingPassword.value = true;
    passwordErrors.value = {};
    try {
        const payload = {
            password: passwordForm.password,
            password_confirmation: passwordForm.password_confirmation,
        };
        if (auth.user?.has_password !== false) {
            payload.current_password = passwordForm.current_password;
        }
        const response = await authApi.updatePassword(payload);
        if (response.data?.data) {
            auth.setUser(response.data.data);
        }
        passwordForm.current_password = '';
        passwordForm.password = '';
        passwordForm.password_confirmation = '';
        ui.notifyDialog({
            tone: 'success',
            title: 'Password saved',
            message: response.data.message || 'Your password was updated and recorded in your audit trail.',
            confirmLabel: 'Done',
        });
    } catch (requestError) {
        const errors = fieldErrors(requestError);
        passwordErrors.value = errors;
        if (Object.keys(errors).length === 0) {
            ui.error(errorMessage(requestError, 'Unable to update your password.'));
        }
    } finally {
        savingPassword.value = false;
    }
}

async function saveStudent() {
    if (savingStudent.value) return;
    savingStudent.value = true;
    studentErrors.value = {};
    const payload = {};
    for (const field of STUDENT_FIELDS) {
        const value = String(studentForm[field.key] ?? '').trim();
        payload[field.key] = value === '' ? null : value;
    }
    try {
        const response = await authApi.updateStudentProfile(payload);
        if (auth.user) {
            auth.setUser({ ...auth.user, student_profile: response.data.data });
        }
        fillForms();
        ui.success('Student profile saved.');
    } catch (requestError) {
        const errors = fieldErrors(requestError);
        studentErrors.value = errors;
        if (Object.keys(errors).length === 0) {
            ui.error(errorMessage(requestError, 'Unable to save your student profile.'));
        }
    } finally {
        savingStudent.value = false;
    }
}

/* ------------------------------ Google OAuth & 2FA ------------------------------ */
const googleOAuthEnabled = ref(false);
const googleLinkHref = computed(() => googleAuthUrl({ mode: 'link' }));
const inAppBrowser = ref({ isInApp: false, name: '' });
const twoFactorSetup = ref(null);
const startingTwoFactor = ref(false);
const confirmingTwoFactor = ref(false);
const twoFactorConfirmCode = ref('');
const twoFactorConfirmError = ref('');
const recoveryCodesShown = ref([]);
const twoFactorActionModalOpen = ref(false);
const twoFactorActionType = ref('disable'); // 'disable' | 'regenerate'
const twoFactorActionForm = reactive({ current_password: '', code: '' });
const twoFactorActionErrors = ref({});
const twoFactorActionBusy = ref(false);

async function copyText(text, label) {
    try {
        await navigator.clipboard.writeText(text);
        ui.success(`${label} copied.`);
    } catch {
        ui.info('Copy manually from the box above.');
    }
}

function downloadRecoveryCodes() {
    if (!recoveryCodesShown.value.length) return;
    const content = [
        'OJT Duty Hours Tracker — Two-Factor Recovery Codes',
        `Generated: ${new Date().toISOString()}`,
        'Keep these single-use backup codes in a safe password manager.',
        '',
        ...recoveryCodesShown.value,
        '',
    ].join('\n');
    const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = 'ojt-tracker-recovery-codes.txt';
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1500);
}

async function beginTwoFactorSetup() {
    if (startingTwoFactor.value) return;
    startingTwoFactor.value = true;
    twoFactorConfirmError.value = '';
    twoFactorConfirmCode.value = '';
    try {
        const response = await twoFactorApi.setup();
        twoFactorSetup.value = response.data.data;
    } catch (requestError) {
        ui.error(errorMessage(requestError, 'Unable to start two-factor setup.'));
    } finally {
        startingTwoFactor.value = false;
    }
}

async function confirmTwoFactorSetup() {
    if (confirmingTwoFactor.value) return;
    confirmingTwoFactor.value = true;
    twoFactorConfirmError.value = '';
    try {
        const response = await twoFactorApi.confirm(twoFactorConfirmCode.value.trim());
        auth.setUser(response.data.data);
        twoFactorSetup.value = null;
        twoFactorConfirmCode.value = '';
        recoveryCodesShown.value = response.data.recovery_codes || [];
        ui.success('Two-factor authentication is now active. Save your recovery codes.');
    } catch (requestError) {
        const mapped = fieldErrors(requestError);
        twoFactorConfirmError.value = mapped.code?.[0] || errorMessage(requestError, 'Unable to verify code.');
    } finally {
        confirmingTwoFactor.value = false;
    }
}

function openTwoFactorAction(type) {
    twoFactorActionType.value = type;
    twoFactorActionForm.current_password = '';
    twoFactorActionForm.code = '';
    twoFactorActionErrors.value = {};
    twoFactorActionModalOpen.value = true;
}

async function submitTwoFactorAction() {
    if (twoFactorActionBusy.value) return;
    twoFactorActionBusy.value = true;
    twoFactorActionErrors.value = {};

    const payload =
        auth.user?.has_password !== false
            ? { current_password: twoFactorActionForm.current_password }
            : { code: twoFactorActionForm.code.trim() };

    try {
        if (twoFactorActionType.value === 'regenerate') {
            const response = await twoFactorApi.regenerateRecoveryCodes(payload);
            recoveryCodesShown.value = response.data.recovery_codes || [];
            twoFactorActionModalOpen.value = false;
            ui.success('New recovery codes generated. Previous codes are no longer valid.');
        } else {
            const response = await twoFactorApi.disable(payload);
            auth.setUser(response.data.data);
            recoveryCodesShown.value = [];
            twoFactorSetup.value = null;
            twoFactorActionModalOpen.value = false;
            ui.success('Two-factor authentication disabled.');
        }
    } catch (requestError) {
        const mapped = fieldErrors(requestError);
        twoFactorActionErrors.value = mapped;
        if (Object.keys(mapped).length === 0) {
            ui.error(errorMessage(requestError, 'Unable to complete two-factor action.'));
        }
    } finally {
        twoFactorActionBusy.value = false;
    }
}

/* ------------------------------ Archive export & account deletion ----------------------------- */
const exportingArchive = ref(false);
const deleteModalOpen = ref(false);
const deletingAccount = ref(false);
const deleteForm = reactive({ current_password: '', two_factor_code: '', confirmation: '' });
const deleteErrors = ref({});

async function downloadArchive() {
    if (exportingArchive.value) return;
    exportingArchive.value = true;
    try {
        const response = await authApi.exportArchive();
        const blob = response.data instanceof Blob ? response.data : new Blob([response.data]);
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `ojt-tracker-archive-${new Date().toISOString().slice(0, 10)}.zip`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1500);
        ui.success('Complete personal archive (.zip) downloaded.');
    } catch (requestError) {
        let message = errorMessage(requestError, 'Unable to download your personal archive.');
        const data = requestError?.response?.data;
        if (data instanceof Blob && data.type?.includes('json')) {
            try {
                const parsed = JSON.parse(await data.text());
                if (parsed?.message) message = parsed.message;
            } catch {
                // Keep generic message.
            }
        }
        ui.error(message);
    } finally {
        exportingArchive.value = false;
    }
}

function openDeleteModal() {
    deleteForm.current_password = '';
    deleteForm.two_factor_code = '';
    deleteForm.confirmation = '';
    deleteErrors.value = {};
    deleteModalOpen.value = true;
}

async function submitDeleteAccount() {
    if (deletingAccount.value) return;
    deletingAccount.value = true;
    deleteErrors.value = {};
    try {
        const payload = { confirmation: deleteForm.confirmation };
        if (auth.user?.has_password !== false) {
            payload.current_password = deleteForm.current_password;
        } else if (auth.user?.two_factor_enabled) {
            payload.two_factor_code = deleteForm.two_factor_code.trim();
        }
        await authApi.deleteAccount(payload);
        deleteModalOpen.value = false;
        auth.clear();
        ui.success('Your account and all associated OJT records have been permanently deleted.');
        router.replace({ name: 'landing' });
    } catch (requestError) {
        const mapped = fieldErrors(requestError);
        deleteErrors.value = mapped;
        if (Object.keys(mapped).length === 0) {
            ui.error(errorMessage(requestError, 'Unable to delete your account.'));
        }
    } finally {
        deletingAccount.value = false;
    }
}

onMounted(async () => {
    inAppBrowser.value = detectInAppBrowser();
    await load();
    const cfg = await getRuntimeConfig();
    googleOAuthEnabled.value = Boolean(cfg?.oauth?.google);
    if (route.query.google_linked === '1') {
        await auth.fetchUser();
        ui.success('Google account linked to your profile.');
        router.replace({ name: 'profile' });
    } else if (typeof route.query.oauth_error === 'string' && route.query.oauth_error.trim() !== '') {
        ui.error(route.query.oauth_error.trim());
        router.replace({ name: 'profile' });
    }
    if (route.hash === '#review') {
        await nextTick();
        document.getElementById('review')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
});
</script>

<template>
    <div>
        <PageHeader
            title="Profile &amp; account"
            subtitle="Manage your sign-in details, password, and OJT student information."
        />

        <SkeletonLoader v-if="loading && !auth.user" variant="profile" label="Loading your profile…" />

        <div v-else-if="loadError" class="card">
            <ErrorState :message="loadError" :show-retry="false" />
        </div>

        <div v-else class="grid gap-4 sm:gap-5 xl:grid-cols-2">
            <!-- Profile photo -->
            <section
                class="card card-pad xl:col-span-2 transition-colors duration-300"
                :class="[
                    avatarDragActive ? 'border-accent bg-accent-soft/30' : '',
                    avatarJustSaved ? 'border-success/50' : '',
                ]"
                @dragover.prevent="avatarDragActive = true"
                @dragleave.prevent="avatarDragActive = false"
                @drop.prevent="onAvatarDrop"
            >
                <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-center gap-4 min-w-0">
                        <div class="relative shrink-0">
                            <span
                                v-if="avatarJustSaved"
                                class="avatar-save-ring pointer-events-none absolute inset-0 rounded-full"
                                aria-hidden="true"
                            ></span>
                            <button
                                type="button"
                                class="group relative block size-20 overflow-hidden rounded-full transition focus-visible:outline-none disabled:cursor-not-allowed"
                                :class="[
                                    displayedAvatarSrc && !avatarBusy ? 'cursor-zoom-in' : 'cursor-pointer',
                                    avatarJustSaved ? 'ring-2 ring-success ring-offset-2 ring-offset-card' : '',
                                ]"
                                :disabled="avatarBusy"
                                :aria-label="displayedAvatarSrc ? 'View larger profile photo' : 'Choose profile photo'"
                                @click="handleAvatarClick"
                            >
                                <UserAvatar
                                    :src="displayedAvatarSrc"
                                    :name="auth.user?.name"
                                    class="size-20 text-xl"
                                />
                                <span
                                    v-if="displayedAvatarSrc && !avatarBusy"
                                    class="pointer-events-none absolute inset-0 flex items-center justify-center rounded-full bg-black/45 text-white opacity-0 transition-opacity duration-200 group-hover:opacity-100 group-focus-visible:opacity-100"
                                    aria-hidden="true"
                                >
                                    <ZoomIn class="size-5" :stroke-width="1.9" />
                                </span>
                            </button>
                            <span
                                v-if="avatarBusy"
                                class="pointer-events-none absolute inset-0 flex items-center justify-center rounded-full bg-black/45 text-white"
                                aria-hidden="true"
                            >
                                <Spinner />
                            </span>
                            <span
                                v-if="avatarJustSaved && !avatarBusy"
                                class="avatar-check-pop pointer-events-none absolute -top-0.5 -right-0.5 flex size-6 items-center justify-center rounded-full border-2 border-card bg-success text-white shadow-sm"
                                aria-hidden="true"
                            >
                                <Check class="size-3.5" :stroke-width="2.5" />
                            </span>
                            <button
                                type="button"
                                class="absolute -bottom-0.5 -right-0.5 flex size-7 cursor-pointer items-center justify-center rounded-full border border-line bg-card text-fg shadow-sm transition hover:bg-surface disabled:cursor-not-allowed disabled:opacity-50"
                                :disabled="avatarBusy"
                                aria-label="Choose profile photo"
                                @click="triggerAvatarPicker"
                            >
                                <Camera class="size-3.5" :stroke-width="1.75" aria-hidden="true" />
                            </button>
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="card-title">Profile photo</h2>
                                <span
                                    v-if="auth.user?.role"
                                    class="rounded-full border border-line bg-surface px-2 py-0.5 text-[11px] font-medium capitalize text-sub"
                                >
                                    {{ auth.user.role }}
                                </span>
                                <Transition name="saved-pill">
                                    <span
                                        v-if="avatarJustSaved"
                                        role="status"
                                        aria-live="polite"
                                        data-avatar-saved
                                        class="inline-flex items-center gap-1 rounded-full border border-success/25 bg-success-soft px-2.5 py-0.5 text-[11px] font-medium text-success"
                                    >
                                        <CircleCheck class="size-3.5" :stroke-width="2" aria-hidden="true" />
                                        Photo saved
                                    </span>
                                </Transition>
                            </div>
                            <p class="mt-1 truncate text-sm font-medium text-fg">{{ auth.user?.name }}</p>
                            <p class="mt-0.5 text-xs leading-relaxed text-sub">
                                JPEG, PNG, or WebP up to 5 MB (at least 32×32 px). Click your photo to preview it larger, drag and drop a file, or use the upload button.
                            </p>
                            <p v-if="avatarError" class="field-error mt-2" role="alert">{{ avatarError }}</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                        <input
                            ref="fileInputRef"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="sr-only"
                            aria-label="Choose profile photo"
                            @change="onAvatarFileChange"
                        />
                        <button
                            type="button"
                            class="btn btn-primary"
                            :disabled="avatarBusy"
                            @click="triggerAvatarPicker"
                        >
                            <Spinner v-if="uploadingAvatar" />
                            <Upload v-else class="size-4" :stroke-width="1.75" aria-hidden="true" />
                            {{ auth.user?.avatar_url ? 'Change photo' : 'Upload photo' }}
                        </button>
                        <button
                            v-if="auth.user?.avatar_url"
                            type="button"
                            class="btn btn-secondary text-danger hover:border-danger/40"
                            :disabled="avatarBusy"
                            @click="confirmRemoveOpen = true"
                        >
                            <Trash2 class="size-4" :stroke-width="1.75" aria-hidden="true" />
                            Remove
                        </button>
                    </div>
                </div>
            </section>

            <!-- Account -->
            <section class="card card-pad">
                <div class="flex items-start gap-3">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-accent-soft text-accent">
                        <UserRound class="size-4" :stroke-width="1.75" aria-hidden="true" />
                    </span>
                    <div>
                        <h2 class="card-title">Account details</h2>
                        <p class="mt-1 text-xs leading-relaxed text-sub">
                            Used to sign in and shown across your dashboard.
                        </p>
                    </div>
                </div>

                <form class="mt-6 space-y-4" novalidate @submit.prevent="saveAccount">
                    <div>
                        <label for="profile-name" class="label">Full name</label>
                        <input
                            id="profile-name"
                            v-model.trim="accountForm.name"
                            type="text"
                            maxlength="120"
                            class="input"
                            :class="{ 'input-error': accountErrors.name }"
                            autocomplete="name"
                            required
                        />
                        <p v-if="accountErrors.name" class="field-error">{{ accountErrors.name }}</p>
                    </div>
                    <div>
                        <div class="mb-1.5 flex items-center justify-between gap-2">
                            <label for="profile-email" class="label !mb-0">Email address</label>
                            <span
                                v-if="auth.user?.email_verified"
                                class="rounded-full bg-success-soft px-2 py-0.5 text-[11px] font-medium text-success"
                            >
                                Verified
                            </span>
                            <span
                                v-else-if="auth.user?.verification_required"
                                class="rounded-full bg-warning-soft px-2 py-0.5 text-[11px] font-medium text-warning"
                            >
                                Verification required
                            </span>
                        </div>
                        <input
                            id="profile-email"
                            v-model.trim="accountForm.email"
                            type="email"
                            maxlength="190"
                            class="input"
                            :class="{ 'input-error': accountErrors.email }"
                            autocomplete="email"
                            required
                        />
                        <p v-if="accountErrors.email" class="field-error">{{ accountErrors.email }}</p>
                    </div>

                    <div v-if="auth.user?.created_at" class="rounded-[14px] border border-line bg-surface/40 px-4 py-3 text-xs text-sub">
                        Member since {{ formatDate(auth.user.created_at.slice(0, 10)) }}
                        <template v-if="auth.user?.role"> <span class="text-mute">·</span> Role: {{ auth.user.role }}</template>
                    </div>

                    <div class="flex justify-end pt-1">
                        <button type="submit" class="btn btn-primary" :aria-disabled="savingAccount">
                            <Spinner v-if="savingAccount" />
                            <Save v-else class="size-4" :stroke-width="1.75" aria-hidden="true" />
                            Save account details
                        </button>
                    </div>
                </form>
            </section>

            <!-- Password -->
            <section class="card card-pad">
                <div class="flex items-start gap-3">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-warning-soft text-warning">
                        <KeyRound class="size-4" :stroke-width="1.75" aria-hidden="true" />
                    </span>
                    <div>
                        <h2 class="card-title">{{ auth.user?.has_password === false ? 'Set a local password' : 'Change password' }}</h2>
                        <p class="mt-1 text-xs leading-relaxed text-sub">
                            {{
                                auth.user?.has_password === false
                                    ? 'Optional: set a password to sign in with email as well as Google.'
                                    : 'At least 8 characters with letters and numbers.'
                            }}
                        </p>
                    </div>
                </div>

                <form class="mt-6 space-y-4" novalidate @submit.prevent="savePassword">
                    <div v-if="auth.user?.has_password !== false">
                        <label for="profile-current-password" class="label">Current password</label>
                        <input
                            id="profile-current-password"
                            v-model="passwordForm.current_password"
                            type="password"
                            class="input"
                            :class="{ 'input-error': passwordErrors.current_password }"
                            autocomplete="current-password"
                            required
                        />
                        <p v-if="passwordErrors.current_password" class="field-error">{{ passwordErrors.current_password }}</p>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="profile-password" class="label">New password</label>
                            <input
                                id="profile-password"
                                v-model="passwordForm.password"
                                type="password"
                                class="input"
                                :class="{ 'input-error': passwordErrors.password }"
                                autocomplete="new-password"
                                minlength="8"
                                required
                            />
                            <p v-if="passwordErrors.password" class="field-error">{{ passwordErrors.password }}</p>
                        </div>
                        <div>
                            <label for="profile-password-confirmation" class="label">Confirm new password</label>
                            <input
                                id="profile-password-confirmation"
                                v-model="passwordForm.password_confirmation"
                                type="password"
                                class="input"
                                autocomplete="new-password"
                                minlength="8"
                                required
                            />
                        </div>
                    </div>

                    <p class="flex items-start gap-2.5 rounded-[14px] border border-line bg-surface/30 px-4 py-3 text-xs leading-relaxed text-sub">
                        <ShieldCheck class="mt-0.5 size-3.5 shrink-0 text-accent" :stroke-width="1.75" aria-hidden="true" />
                        <span>
                            {{
                                auth.user?.has_password === false
                                    ? 'You currently sign in with Google. Setting a password is recorded in your audit trail.'
                                    : 'Your current password is required. Changing it is recorded in your audit trail.'
                            }}
                        </span>
                    </p>

                    <div class="flex justify-end pt-1">
                        <button type="submit" class="btn btn-primary" :aria-disabled="savingPassword">
                            <Spinner v-if="savingPassword" />
                            <KeyRound v-else class="size-4" :stroke-width="1.75" aria-hidden="true" />
                            {{ auth.user?.has_password === false ? 'Set password' : 'Update password' }}
                        </button>
                    </div>
                </form>
            </section>

            <!-- Security: 2FA & Google Sign-In -->
            <section class="card card-pad xl:col-span-2" aria-labelledby="security-auth-heading">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex items-start gap-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-success-soft text-success">
                            <ShieldCheck class="size-4" :stroke-width="1.75" aria-hidden="true" />
                        </span>
                        <div>
                            <h2 id="security-auth-heading" class="card-title">Two-factor authentication &amp; Google Sign-In</h2>
                            <p class="mt-1 text-xs leading-relaxed text-sub">
                                Protect your account with a TOTP authenticator app and manage your Google Sign-In link.
                            </p>
                        </div>
                    </div>
                    <span
                        class="badge self-start sm:mt-1 sm:self-auto"
                        :class="auth.user?.two_factor_enabled ? 'badge-emerald' : 'badge-slate'"
                    >
                        {{ auth.user?.two_factor_enabled ? '2FA active' : '2FA optional' }}
                    </span>
                </div>

                <div class="mt-6 grid gap-5 lg:grid-cols-12">
                    <!-- TOTP 2FA -->
                    <div class="rounded-[18px] border border-line bg-surface/35 p-4 sm:p-5 lg:col-span-7">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="text-sm font-medium text-fg">Authenticator app (TOTP)</p>
                                <p class="mt-1 text-xs leading-relaxed text-sub">
                                    Works offline with Google Authenticator, Authy, 1Password, or Apple Passwords.
                                </p>
                            </div>
                            <span
                                v-if="auth.user?.two_factor_enabled"
                                class="badge badge-emerald"
                            >
                                Enabled
                            </span>
                        </div>

                        <!-- Enrollment setup -->
                        <div v-if="twoFactorSetup && !auth.user?.two_factor_enabled" class="mt-4 space-y-4 border-t border-line pt-4">
                            <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                                <div class="w-fit shrink-0 rounded-[14px] border border-line bg-white p-2.5">
                                    <img
                                        :src="twoFactorSetup.qr_data_uri"
                                        alt="Authenticator QR code"
                                        class="size-40 block"
                                    />
                                </div>
                                <div class="min-w-0 flex-1 space-y-2.5">
                                    <p class="text-xs leading-relaxed text-sub">
                                        1. Scan this QR code in your authenticator app, or enter the setup key manually:
                                    </p>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <code class="rounded-[10px] border border-line bg-card px-2.5 py-1.5 font-mono text-xs text-fg break-all">
                                            {{ twoFactorSetup.secret }}
                                        </code>
                                        <button
                                            type="button"
                                            class="btn btn-ghost btn-sm"
                                            @click="copyText(twoFactorSetup.secret, 'Setup key')"
                                        >
                                            <Copy class="size-3.5" aria-hidden="true" />
                                            Copy key
                                        </button>
                                    </div>
                                    <form class="flex flex-wrap items-end gap-2 pt-1" novalidate @submit.prevent="confirmTwoFactorSetup">
                                        <div class="min-w-[160px] flex-1">
                                            <label for="two-factor-code" class="label">2. Enter 6-digit code</label>
                                            <input
                                                id="two-factor-code"
                                                v-model.trim="twoFactorConfirmCode"
                                                type="text"
                                                inputmode="numeric"
                                                maxlength="12"
                                                class="input tracking-[0.2em] tabular-nums"
                                                :class="{ 'input-error': twoFactorConfirmError }"
                                                placeholder="123456"
                                                required
                                            />
                                        </div>
                                        <button type="submit" class="btn btn-primary" :disabled="confirmingTwoFactor">
                                            <Spinner v-if="confirmingTwoFactor" />
                                            Verify &amp; enable
                                        </button>
                                        <button type="button" class="btn btn-secondary" @click="twoFactorSetup = null">
                                            Cancel
                                        </button>
                                    </form>
                                    <p v-if="twoFactorConfirmError" class="field-error">{{ twoFactorConfirmError }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- Enabled state & recovery actions -->
                        <div v-else-if="auth.user?.two_factor_enabled" class="mt-4 space-y-4 border-t border-line pt-4">
                            <p v-if="auth.user.two_factor_confirmed_at" class="text-xs text-sub">
                                Activated on {{ formatDate(auth.user.two_factor_confirmed_at.slice(0, 10)) }}.
                            </p>

                            <div v-if="recoveryCodesShown.length > 0" class="rounded-[14px] border border-warning/35 bg-card p-3.5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-xs font-medium text-fg">Single-use recovery codes (save these now)</p>
                                    <div class="flex gap-1.5">
                                        <button
                                            type="button"
                                            class="btn btn-ghost btn-sm"
                                            @click="copyText(recoveryCodesShown.join('\n'), 'Recovery codes')"
                                        >
                                            <Copy class="size-3.5" aria-hidden="true" />
                                            Copy
                                        </button>
                                        <button type="button" class="btn btn-ghost btn-sm" @click="downloadRecoveryCodes">
                                            <Download class="size-3.5" aria-hidden="true" />
                                            Save .txt
                                        </button>
                                    </div>
                                </div>
                                <div class="mt-2.5 grid grid-cols-2 gap-1.5 sm:grid-cols-4">
                                    <code
                                        v-for="item in recoveryCodesShown"
                                        :key="item"
                                        class="rounded-lg border border-line bg-surface/60 px-2 py-1 text-center font-mono text-xs text-fg"
                                    >
                                        {{ item }}
                                    </code>
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button type="button" class="btn btn-secondary btn-sm" @click="openTwoFactorAction('regenerate')">
                                    <RefreshCw class="size-3.5" aria-hidden="true" />
                                    Regenerate recovery codes
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-secondary btn-sm text-danger hover:border-danger/40"
                                    @click="openTwoFactorAction('disable')"
                                >
                                    Disable 2FA
                                </button>
                            </div>
                        </div>

                        <!-- Disabled initial prompt -->
                        <div v-else class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                            <span class="text-xs text-sub">
                                Adds a 6-digit authenticator verification step on every sign-in (email or Google).
                            </span>
                            <button type="button" class="btn btn-primary btn-sm" :disabled="startingTwoFactor" @click="beginTwoFactorSetup">
                                <Spinner v-if="startingTwoFactor" />
                                <ShieldCheck v-else class="size-3.5" aria-hidden="true" />
                                Set up 2FA
                            </button>
                        </div>
                    </div>

                    <!-- Google Sign-In Status -->
                    <div class="flex flex-col justify-between gap-4 rounded-[18px] border border-line bg-card p-4 sm:p-5 lg:col-span-5">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <GoogleMark class="size-4" />
                                    <p class="text-sm font-medium text-fg">Google Sign-In</p>
                                </div>
                                <span
                                    class="badge"
                                    :class="auth.user?.google_connected ? 'badge-emerald' : 'badge-slate'"
                                >
                                    {{ auth.user?.google_connected ? 'Connected' : 'Not linked' }}
                                </span>
                            </div>
                            <p class="mt-1.5 text-xs leading-relaxed text-sub">
                                {{
                                    auth.user?.google_connected
                                        ? 'Your Google account can sign straight into this tracker (subject to 2FA if enabled).'
                                        : googleOAuthEnabled
                                          ? 'Link a Google account with one click for faster sign-in without typing your password.'
                                          : 'Google OAuth is available once GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET are set on the server.'
                                }}
                            </p>
                        </div>

                        <div
                            v-if="inAppBrowser.isInApp && !auth.user?.google_connected && googleOAuthEnabled"
                            class="rounded-[14px] border border-warning/35 bg-warning-soft/75 px-3 py-2.5 text-xs leading-relaxed text-fg"
                            role="status"
                        >
                            Opened inside <strong class="font-medium">{{ inAppBrowser.name }}</strong>. Open this page in
                            Chrome or Safari to link your Google account cleanly.
                        </div>

                        <div class="flex items-center justify-end border-t border-line pt-4">
                            <a
                                v-if="!auth.user?.google_connected && googleOAuthEnabled"
                                :href="googleLinkHref"
                                class="btn btn-secondary btn-sm gap-2"
                            >
                                <GoogleMark class="size-3.5" />
                                <span>Connect Google account</span>
                            </a>
                            <span v-else class="text-xs text-sub">
                                {{ auth.user?.google_connected ? 'Active via Google OAuth' : 'Configured via server env' }}
                            </span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Student profile -->
            <section class="card card-pad xl:col-span-2">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex items-start gap-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-info-soft text-info">
                            <GraduationCap class="size-4" :stroke-width="1.75" aria-hidden="true" />
                        </span>
                        <div>
                            <h2 class="card-title">Student &amp; OJT information</h2>
                            <p class="mt-1 text-xs leading-relaxed text-sub">
                                Details printed on report headers and kept for your records. All fields are optional.
                            </p>
                        </div>
                    </div>
                    <span class="badge badge-slate self-start sm:mt-1 sm:self-auto">
                        {{ completedFields }} of {{ STUDENT_FIELDS.length }} fields completed
                    </span>
                </div>

                <form class="mt-6" novalidate @submit.prevent="saveStudent">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="field in STUDENT_FIELDS" :key="field.key">
                            <label :for="`student-${field.key}`" class="label">{{ field.label }}</label>
                            <input
                                :id="`student-${field.key}`"
                                v-model="studentForm[field.key]"
                                type="text"
                                class="input"
                                :class="{ 'input-error': studentErrors[field.key] }"
                                :placeholder="field.placeholder"
                                :autocomplete="field.autocomplete"
                                maxlength="160"
                            />
                            <p v-if="studentErrors[field.key]" class="field-error">{{ studentErrors[field.key] }}</p>
                        </div>
                    </div>

                    <div class="mt-6 flex flex-col-reverse items-stretch justify-end gap-3 border-t border-line pt-5 sm:flex-row sm:items-center">
                        <p class="flex-1 text-xs leading-relaxed text-sub">
                            Time zone for all records:
                            <strong class="font-medium text-fg">{{ ojt.policy?.timezone || 'Asia/Manila' }}</strong>
                            <span class="text-mute">·</span> Change it in
                            <RouterLink :to="{ name: 'settings' }" class="text-link">Settings</RouterLink>.
                        </p>
                        <button type="submit" class="btn btn-primary" :aria-disabled="savingStudent">
                            <Spinner v-if="savingStudent" />
                            <Save v-else class="size-4" :stroke-width="1.75" aria-hidden="true" />
                            Save student profile
                        </button>
                    </div>
                </form>
            </section>

            <!-- Duty session reminders -->
            <section class="card card-pad xl:col-span-2">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex items-start gap-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-warning-soft text-warning">
                            <BellRing class="size-4" :stroke-width="1.75" aria-hidden="true" />
                        </span>
                        <div>
                            <h2 class="card-title">Open-session Time Out reminders</h2>
                            <p class="mt-1 text-xs leading-relaxed text-sub">
                                Get notified if an open duty session is still running past your scheduled shift end in Settings.
                            </p>
                        </div>
                    </div>
                </div>

                <form class="mt-6 grid gap-5 lg:grid-cols-2" novalidate @submit.prevent="saveReminders">
                    <div class="space-y-4 rounded-[18px] border border-line bg-surface/35 p-4 sm:p-5">
                        <label class="flex cursor-pointer items-start gap-3">
                            <input
                                v-model="reminderForm.open_session_reminder_enabled"
                                type="checkbox"
                                class="mt-0.5 size-4 rounded border-line"
                            />
                            <span>
                                <span class="block text-sm font-medium text-fg">Email reminders</span>
                                <span class="mt-0.5 block text-xs leading-relaxed text-sub">
                                    Send one email per open session after the delay below if you forget to Time Out.
                                </span>
                            </span>
                        </label>

                        <div>
                            <label for="reminder-delay" class="label">Delay after scheduled shift end</label>
                            <UiSelect
                                id="reminder-delay"
                                v-model="reminderForm.open_session_reminder_minutes"
                                :options="REMINDER_DELAY_OPTIONS"
                                :disabled="!reminderForm.open_session_reminder_enabled"
                            />
                        </div>

                        <div class="flex justify-end pt-1">
                            <button type="submit" class="btn btn-primary btn-sm" :disabled="savingReminders">
                                <Spinner v-if="savingReminders" />
                                <Save v-else class="size-3.5" aria-hidden="true" />
                                Save email preference
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-col justify-between gap-4 rounded-[18px] border border-line bg-card p-4 sm:p-5">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-sm font-medium text-fg">Browser alerts on this device</p>
                                <span
                                    class="badge"
                                    :class="
                                        browserAlertsOn && browserNotifyPermission === 'granted'
                                            ? 'badge-emerald'
                                            : 'badge-slate'
                                    "
                                >
                                    {{ browserAlertsOn && browserNotifyPermission === 'granted' ? 'Enabled' : 'Off' }}
                                </span>
                            </div>
                            <p class="mt-1.5 text-xs leading-relaxed text-sub">
                                When OJT Tracker is open in your browser, trigger a desktop alert as soon as your active session passes your scheduled shift end.
                            </p>
                        </div>
                        <div class="flex items-center justify-between gap-3 border-t border-line pt-4">
                            <span class="text-xs text-sub">
                                {{
                                    ojt.policy?.shift_end
                                        ? `Current shift ends at ${ojt.policy.shift_end}`
                                        : 'Set shift start/end in Settings to activate'
                                }}
                            </span>
                            <button
                                v-if="browserNotifySupported"
                                type="button"
                                class="btn btn-secondary btn-sm shrink-0"
                                @click="toggleBrowserAlerts"
                            >
                                {{ browserAlertsOn && browserNotifyPermission === 'granted' ? 'Disable alerts' : 'Enable browser alerts' }}
                            </button>
                        </div>
                    </div>
                </form>
            </section>

            <!-- User review -->
            <ReviewSectionCard />

            <!-- Data export & account deletion -->
            <section class="card card-pad xl:col-span-2" aria-labelledby="account-data-heading">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex items-start gap-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface text-fg">
                            <Download class="size-4" :stroke-width="1.75" aria-hidden="true" />
                        </span>
                        <div>
                            <h2 id="account-data-heading" class="card-title">Personal archive &amp; account deletion</h2>
                            <p class="mt-1 text-xs leading-relaxed text-sub">
                                Download a complete ZIP archive of all your terms, policies, attendance sessions,
                                activity diary, calendar overrides, corrections, audit history, and profile photo — or
                                permanently erase your account.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="mt-6 grid gap-4 lg:grid-cols-2">
                    <div class="flex flex-col justify-between gap-4 rounded-[18px] border border-line bg-surface/35 p-4 sm:p-5">
                        <div>
                            <p class="text-sm font-medium text-fg">Download all my data (.zip)</p>
                            <p class="mt-1.5 text-xs leading-relaxed text-sub">
                                Includes machine-readable JSON files plus UTF-8 CSV spreadsheets for attendance and
                                activity logs across every term.
                            </p>
                        </div>
                        <div class="flex justify-end border-t border-line pt-4">
                            <button
                                type="button"
                                class="btn btn-secondary btn-sm"
                                :disabled="exportingArchive"
                                @click="downloadArchive"
                            >
                                <Spinner v-if="exportingArchive" />
                                <Download v-else class="size-3.5" aria-hidden="true" />
                                {{ exportingArchive ? 'Preparing archive…' : 'Download archive (.zip)' }}
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-col justify-between gap-4 rounded-[18px] border border-danger/30 bg-danger-soft/35 p-4 sm:p-5">
                        <div>
                            <div class="flex items-center gap-2">
                                <AlertTriangle class="size-4 text-danger" aria-hidden="true" />
                                <p class="text-sm font-medium text-fg">Delete account permanently</p>
                            </div>
                            <p class="mt-1.5 text-xs leading-relaxed text-sub">
                                Permanently deletes your login, student profile, avatar file, terms, policies,
                                attendance logs, activities, corrections, and audit history. This cannot be undone.
                            </p>
                        </div>
                        <div class="flex justify-end border-t border-danger/20 pt-4">
                            <button type="button" class="btn btn-danger btn-sm" @click="openDeleteModal">
                                <Trash2 class="size-3.5" aria-hidden="true" />
                                Delete my account
                            </button>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <UiModal v-model="deleteModalOpen" title="Permanently delete your account?" size="md">
            <form id="delete-account-form" class="space-y-4" novalidate @submit.prevent="submitDeleteAccount">
                <div class="rounded-[14px] border border-danger/30 bg-danger-soft/60 px-3.5 py-2.5 text-xs leading-relaxed text-danger">
                    All attendance records, activity logs, OJT terms, policies, audit entries, and your uploaded photo
                    will be permanently erased immediately. Download your archive first if you want a copy.
                </div>

                <div v-if="auth.user?.has_password !== false">
                    <label for="delete-password" class="label">Current password</label>
                    <input
                        id="delete-password"
                        v-model="deleteForm.current_password"
                        type="password"
                        autocomplete="current-password"
                        class="input"
                        :class="{ 'input-error': deleteErrors.current_password }"
                        placeholder="Enter your password"
                        required
                    />
                    <p v-if="deleteErrors.current_password" class="field-error">{{ deleteErrors.current_password }}</p>
                </div>

                <div v-else-if="auth.user?.two_factor_enabled">
                    <label for="delete-two-factor" class="label">Authenticator or recovery code</label>
                    <input
                        id="delete-two-factor"
                        v-model.trim="deleteForm.two_factor_code"
                        type="text"
                        autocomplete="one-time-code"
                        class="input"
                        :class="{ 'input-error': deleteErrors.two_factor_code }"
                        placeholder="123456 or ABCD-EFGH"
                        required
                    />
                    <p v-if="deleteErrors.two_factor_code" class="field-error">{{ deleteErrors.two_factor_code }}</p>
                </div>

                <div>
                    <label for="delete-confirm" class="label">Type <code>DELETE</code> to confirm</label>
                    <input
                        id="delete-confirm"
                        v-model.trim="deleteForm.confirmation"
                        type="text"
                        autocomplete="off"
                        class="input"
                        :class="{ 'input-error': deleteErrors.confirmation }"
                        placeholder="DELETE"
                        required
                    />
                    <p v-if="deleteErrors.confirmation" class="field-error">{{ deleteErrors.confirmation }}</p>
                </div>
            </form>

            <template #footer>
                <button type="button" class="btn btn-secondary" :disabled="deletingAccount" @click="deleteModalOpen = false">
                    Cancel
                </button>
                <button
                    type="submit"
                    form="delete-account-form"
                    class="btn btn-danger"
                    :disabled="
                        deletingAccount ||
                        deleteForm.confirmation !== 'DELETE' ||
                        (auth.user?.has_password !== false && !deleteForm.current_password) ||
                        (auth.user?.has_password === false && auth.user?.two_factor_enabled && !deleteForm.two_factor_code)
                    "
                >
                    <Spinner v-if="deletingAccount" />
                    Delete permanently
                </button>
            </template>
        </UiModal>

        <UiModal
            v-model="twoFactorActionModalOpen"
            :title="twoFactorActionType === 'regenerate' ? 'Regenerate recovery codes?' : 'Disable two-factor authentication?'"
            size="md"
        >
            <form id="two-factor-action-form" class="space-y-4" novalidate @submit.prevent="submitTwoFactorAction">
                <p class="text-xs leading-relaxed text-sub">
                    {{
                        twoFactorActionType === 'regenerate'
                            ? 'Generating fresh recovery codes immediately invalidates any old backup codes.'
                            : 'Turning off 2FA removes the authenticator requirement from sign-in.'
                    }}
                </p>

                <div v-if="auth.user?.has_password !== false">
                    <label for="tfa-action-password" class="label">Confirm current password</label>
                    <input
                        id="tfa-action-password"
                        v-model="twoFactorActionForm.current_password"
                        type="password"
                        autocomplete="current-password"
                        class="input"
                        :class="{ 'input-error': twoFactorActionErrors.current_password }"
                        placeholder="Current password"
                        required
                    />
                    <p v-if="twoFactorActionErrors.current_password" class="field-error">{{ twoFactorActionErrors.current_password }}</p>
                </div>

                <div v-else>
                    <label for="tfa-action-code" class="label">Authenticator or recovery code</label>
                    <input
                        id="tfa-action-code"
                        v-model.trim="twoFactorActionForm.code"
                        type="text"
                        autocomplete="one-time-code"
                        class="input"
                        :class="{ 'input-error': twoFactorActionErrors.code }"
                        placeholder="123456 or ABCD-EFGH"
                        required
                    />
                    <p v-if="twoFactorActionErrors.code" class="field-error">{{ twoFactorActionErrors.code }}</p>
                </div>
            </form>

            <template #footer>
                <button type="button" class="btn btn-secondary" :disabled="twoFactorActionBusy" @click="twoFactorActionModalOpen = false">
                    Cancel
                </button>
                <button
                    type="submit"
                    form="two-factor-action-form"
                    class="btn"
                    :class="twoFactorActionType === 'disable' ? 'btn-danger' : 'btn-primary'"
                    :disabled="twoFactorActionBusy"
                >
                    <Spinner v-if="twoFactorActionBusy" />
                    {{ twoFactorActionType === 'regenerate' ? 'Regenerate codes' : 'Disable 2FA' }}
                </button>
            </template>
        </UiModal>

        <ConfirmDialog
            v-model="confirmRemoveOpen"
            title="Remove profile photo?"
            message="Your profile photo will be deleted and your avatar will fall back to your initials."
            confirm-label="Remove photo"
            tone="danger"
            :loading="removingAvatar"
            @confirm="removeAvatar"
        />

        <AvatarPreviewModal
            v-model="avatarPreviewOpen"
            :src="displayedAvatarSrc"
            :name="auth.user?.name"
            :email="auth.user?.email"
            :can-change="true"
            @change="triggerAvatarPicker"
        />
    </div>
</template>

<style scoped>
.avatar-save-ring {
    border: 2px solid var(--success);
    animation: avatar-ring-pulse 0.85s cubic-bezier(0.22, 1, 0.36, 1) forwards;
}

.avatar-check-pop {
    animation: avatar-badge-pop 0.42s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}

.saved-pill-enter-active {
    transition: opacity 0.25s ease, transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
}

.saved-pill-leave-active {
    transition: opacity 0.25s ease, transform 0.25s ease;
}

.saved-pill-enter-from {
    opacity: 0;
    transform: translateY(-4px) scale(0.92);
}

.saved-pill-leave-to {
    opacity: 0;
    transform: translateY(2px) scale(0.96);
}

@keyframes avatar-ring-pulse {
    0% {
        transform: scale(1);
        opacity: 0.75;
    }
    100% {
        transform: scale(1.26);
        opacity: 0;
    }
}

@keyframes avatar-badge-pop {
    0% {
        transform: scale(0.4);
        opacity: 0;
    }
    100% {
        transform: scale(1);
        opacity: 1;
    }
}
</style>
