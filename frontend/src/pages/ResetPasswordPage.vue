<script setup>
import { computed, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { AlertCircle, ArrowLeft, Eye, EyeOff, Lock, Mail } from '@lucide/vue';
import Spinner from '@/components/Spinner.vue';
import TurnstileWidget from '@/components/TurnstileWidget.vue';
import { errorMessage, fieldErrors } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ui = useUiStore();

const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''));
const form = ref({
    email: typeof route.query.email === 'string' ? route.query.email : '',
    password: '',
    password_confirmation: '',
});
const turnstileToken = ref('');
const turnstileRef = ref(null);

const errors = ref({});
const generalError = ref('');
const submitting = ref(false);
const showPassword = ref(false);

async function submit() {
    if (submitting.value || !token.value) return;
    submitting.value = true;
    errors.value = {};
    generalError.value = '';

    try {
        const payload = {
            token: token.value,
            email: form.value.email,
            password: form.value.password,
            password_confirmation: form.value.password_confirmation,
        };
        if (turnstileToken.value) {
            payload.turnstile_token = turnstileToken.value;
        }
        const response = await auth.resetPassword(payload);
        ui.success(response.data?.message || 'Password reset. You can sign in now.');
        router.replace({ name: 'login' });
    } catch (error) {
        errors.value = fieldErrors(error);
        if (Object.keys(errors.value).length === 0) {
            generalError.value = errorMessage(error, 'Unable to reset your password. Please request a new link.');
        }
        turnstileRef.value?.reset();
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <div class="card p-7 sm:p-9">
        <h1 class="text-[2rem] leading-[1.08] font-medium tracking-[-0.045em] text-fg">Choose new password.</h1>
        <p class="mt-2.5 text-sm leading-relaxed text-sub">
            Enter a fresh password for your OJT Tracker account.
        </p>

        <div
            v-if="!token"
            class="mt-6 flex items-start gap-2.5 rounded-[16px] border border-danger/25 bg-danger-soft px-4 py-3.5 text-sm text-danger"
            role="alert"
        >
            <AlertCircle class="mt-0.5 size-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
            <div>
                <p>This password reset link is missing its token or is incomplete.</p>
                <RouterLink :to="{ name: 'forgot-password' }" class="mt-2 inline-block font-medium underline">
                    Request a new reset link
                </RouterLink>
            </div>
        </div>

        <div
            v-if="generalError"
            class="mt-6 flex items-start gap-2.5 rounded-[16px] border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger"
            role="alert"
        >
            <AlertCircle class="mt-0.5 size-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
            <span>{{ generalError }}</span>
        </div>

        <form v-if="token" class="mt-7 space-y-4" novalidate @submit.prevent="submit">
            <div>
                <label for="reset-email" class="label">Email address</label>
                <div class="relative">
                    <Mail
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-mute"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                    <input
                        id="reset-email"
                        v-model.trim="form.email"
                        type="email"
                        name="email"
                        autocomplete="email"
                        required
                        class="input pl-10"
                        :class="{ 'input-error': errors.email }"
                        placeholder="you@example.com"
                        :aria-invalid="Boolean(errors.email)"
                    />
                </div>
                <p v-if="errors.email" class="field-error">{{ errors.email }}</p>
            </div>

            <div>
                <label for="reset-password" class="label">New password</label>
                <div class="relative">
                    <Lock
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-mute"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                    <input
                        id="reset-password"
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        name="password"
                        autocomplete="new-password"
                        required
                        minlength="8"
                        class="input pr-11 pl-10"
                        :class="{ 'input-error': errors.password }"
                        placeholder="Min. 8 chars with letters & numbers"
                        :aria-invalid="Boolean(errors.password)"
                    />
                    <button
                        type="button"
                        class="absolute top-1/2 right-2.5 -translate-y-1/2 cursor-pointer rounded-full p-2 text-sub transition hover:bg-surface hover:text-fg"
                        :aria-label="showPassword ? 'Hide password' : 'Show password'"
                        @click="showPassword = !showPassword"
                    >
                        <EyeOff v-if="showPassword" class="size-4" :stroke-width="1.75" aria-hidden="true" />
                        <Eye v-else class="size-4" :stroke-width="1.75" aria-hidden="true" />
                    </button>
                </div>
                <p v-if="errors.password" class="field-error">{{ errors.password }}</p>
            </div>

            <div>
                <label for="reset-password-confirmation" class="label">Confirm new password</label>
                <input
                    id="reset-password-confirmation"
                    v-model="form.password_confirmation"
                    :type="showPassword ? 'text' : 'password'"
                    name="password_confirmation"
                    autocomplete="new-password"
                    required
                    minlength="8"
                    class="input"
                    placeholder="Repeat new password"
                />
            </div>

            <TurnstileWidget
                ref="turnstileRef"
                v-model="turnstileToken"
                action="reset_password"
                :error="errors.turnstile_token"
            />

            <button type="submit" class="btn btn-primary btn-lg w-full" :disabled="submitting">
                <Spinner v-if="submitting" />
                {{ submitting ? 'Updating password…' : 'Update password' }}
            </button>
        </form>

        <p class="mt-7 border-t border-line pt-6 text-center text-sm text-sub">
            <RouterLink :to="{ name: 'login' }" class="text-link inline-flex items-center gap-1.5">
                <ArrowLeft class="size-3.5" :stroke-width="1.75" aria-hidden="true" />
                Back to sign in
            </RouterLink>
        </p>
    </div>
</template>
