<script setup>
import { ref } from 'vue';
import { RouterLink } from 'vue-router';
import { AlertCircle, ArrowLeft, CheckCircle2, Mail } from '@lucide/vue';
import Spinner from '@/components/Spinner.vue';
import TurnstileWidget from '@/components/TurnstileWidget.vue';
import { errorMessage, fieldErrors } from '@/services/api';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();

const email = ref('');
const turnstileToken = ref('');
const turnstileRef = ref(null);
const errors = ref({});
const generalError = ref('');
const sentMessage = ref('');
const submitting = ref(false);

async function submit() {
    if (submitting.value) return;
    submitting.value = true;
    errors.value = {};
    generalError.value = '';
    sentMessage.value = '';

    try {
        const payload = { email: email.value };
        if (turnstileToken.value) {
            payload.turnstile_token = turnstileToken.value;
        }
        const response = await auth.forgotPassword(payload);
        sentMessage.value =
            response.data?.message ||
            'If an account exists for that email address, we have sent a password reset link.';
    } catch (error) {
        errors.value = fieldErrors(error);
        if (Object.keys(errors.value).length === 0) {
            generalError.value = errorMessage(error, 'Unable to send reset instructions right now.');
        }
    } finally {
        turnstileRef.value?.reset();
        submitting.value = false;
    }
}
</script>

<template>
    <div class="card p-7 sm:p-9">
        <h1 class="text-[2rem] leading-[1.08] font-medium tracking-[-0.045em] text-fg">Reset password.</h1>
        <p class="mt-2.5 text-sm leading-relaxed text-sub">
            Enter your account email and we will send you a link to choose a new password.
        </p>

        <div
            v-if="sentMessage"
            class="mt-6 flex items-start gap-2.5 rounded-[16px] border border-success/25 bg-success-soft px-4 py-3.5 text-sm leading-relaxed text-success"
            role="status"
        >
            <CheckCircle2 class="mt-0.5 size-4 shrink-0" :stroke-width="1.9" aria-hidden="true" />
            <span>{{ sentMessage }}</span>
        </div>

        <div
            v-if="generalError"
            class="mt-6 flex items-start gap-2.5 rounded-[16px] border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger"
            role="alert"
        >
            <AlertCircle class="mt-0.5 size-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
            <span>{{ generalError }}</span>
        </div>

        <form class="mt-7 space-y-5" novalidate @submit.prevent="submit">
            <div>
                <label for="forgot-email" class="label">Email address</label>
                <div class="relative">
                    <Mail
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-mute"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                    <input
                        id="forgot-email"
                        v-model.trim="email"
                        type="email"
                        name="email"
                        autocomplete="email"
                        required
                        class="input pl-10"
                        :class="{ 'input-error': errors.email }"
                        placeholder="you@example.com"
                        :aria-invalid="Boolean(errors.email)"
                        :aria-describedby="errors.email ? 'forgot-email-error' : undefined"
                    />
                </div>
                <p v-if="errors.email" id="forgot-email-error" class="field-error">{{ errors.email }}</p>
            </div>

            <TurnstileWidget
                ref="turnstileRef"
                v-model="turnstileToken"
                action="forgot_password"
                :error="errors.turnstile_token"
            />

            <button type="submit" class="btn btn-primary btn-lg w-full" :disabled="submitting">
                <Spinner v-if="submitting" />
                {{ submitting ? 'Sending link…' : 'Send reset link' }}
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
