<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { GraduationCap, KeyRound, Save, ShieldCheck, UserRound } from '@lucide/vue';
import ErrorState from '@/components/ErrorState.vue';
import LoadingState from '@/components/LoadingState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Spinner from '@/components/Spinner.vue';
import { authApi } from '@/services/endpoints';
import { errorMessage, fieldErrors } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import { formatDate } from '@/utils/format';

const auth = useAuthStore();
const ojt = useOjtStore();
const ui = useUiStore();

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
    const source = auth.user?.student_profile || {};
    for (const field of STUDENT_FIELDS) {
        studentForm[field.key] = source[field.key] || '';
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
        const response = await authApi.updatePassword({
            current_password: passwordForm.current_password,
            password: passwordForm.password,
            password_confirmation: passwordForm.password_confirmation,
        });
        passwordForm.current_password = '';
        passwordForm.password = '';
        passwordForm.password_confirmation = '';
        ui.notifyDialog({
            tone: 'success',
            title: 'Password updated',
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

onMounted(load);
</script>

<template>
    <div>
        <PageHeader
            title="Profile &amp; account"
            subtitle="Manage your sign-in details, password, and OJT student information."
        />

        <LoadingState v-if="loading && !auth.user" label="Loading your profile…" />

        <div v-else-if="loadError" class="card">
            <ErrorState :message="loadError" :show-retry="false" />
        </div>

        <div v-else class="grid gap-4 sm:gap-5 xl:grid-cols-2">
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
                        <label for="profile-email" class="label">Email address</label>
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
                        <h2 class="card-title">Change password</h2>
                        <p class="mt-1 text-xs leading-relaxed text-sub">
                            At least 8 characters with letters and numbers.
                        </p>
                    </div>
                </div>

                <form class="mt-6 space-y-4" novalidate @submit.prevent="savePassword">
                    <div>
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
                        <span>Your current password is required. Changing it is recorded in your audit trail.</span>
                    </p>

                    <div class="flex justify-end pt-1">
                        <button type="submit" class="btn btn-primary" :aria-disabled="savingPassword">
                            <Spinner v-if="savingPassword" />
                            <KeyRound v-else class="size-4" :stroke-width="1.75" aria-hidden="true" />
                            Update password
                        </button>
                    </div>
                </form>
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
        </div>
    </div>
</template>
