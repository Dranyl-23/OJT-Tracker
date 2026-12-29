<script setup>
import { ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { AlertCircle, KeyRound, ShieldCheck } from '@lucide/vue';
import Spinner from '@/components/Spinner.vue';
import { errorMessage, fieldErrors } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ui = useUiStore();

const useRecovery = ref(false);
const code = ref('');
const recoveryCode = ref('');
const errors = ref({});
const generalError = ref('');
const submitting = ref(false);

function switchMode() {
    useRecovery.value = !useRecovery.value;
    errors.value = {};
    generalError.value = '';
}

async function submit() {
    if (submitting.value) return;
    submitting.value = true;
    errors.value = {};
    generalError.value = '';

    try {
        const payload = useRecovery.value
            ? { recovery_code: recoveryCode.value.trim() }
            : { code: code.value.trim() };

        const result = await auth.verifyTwoFactor(payload);

        if (auth.mustVerifyEmail) {
            ui.info('Please verify your email address to access your dashboard.');
            router.replace({ name: 'verify-email' });
            return;
        }

        ui.success('Welcome back!');
        const queryRedirect =
            typeof route.query.redirect === 'string' &&
            route.query.redirect.startsWith('/') &&
            !route.query.redirect.startsWith('//')
                ? route.query.redirect
                : null;

        router.replace(result.redirect || queryRedirect || { name: auth.isAdmin ? 'admin' : 'dashboard' });
    } catch (error) {
        errors.value = fieldErrors(error);
        if (Object.keys(errors.value).length === 0) {
            generalError.value = errorMessage(error, 'Verification failed. Please sign in again.');
        }
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <div class="card p-7 sm:p-9">
        <div class="mb-4 flex size-10 items-center justify-center rounded-full bg-accent-soft text-accent">
            <ShieldCheck class="size-5" :stroke-width="1.75" aria-hidden="true" />
        </div>

        <h1 class="text-[2rem] leading-[1.08] font-medium tracking-[-0.045em] text-fg">Two-factor check.</h1>
        <p class="mt-2.5 text-sm leading-relaxed text-sub">
            {{
                useRecovery
                    ? 'Enter one of your 8-character backup recovery codes.'
                    : 'Enter the 6-digit code from your authenticator app to finish signing in.'
            }}
        </p>

        <div
            v-if="generalError"
            class="mt-6 flex items-start gap-2.5 rounded-[16px] border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger"
            role="alert"
        >
            <AlertCircle class="mt-0.5 size-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
            <span>{{ generalError }}</span>
        </div>

        <form class="mt-6 space-y-5" novalidate @submit.prevent="submit">
            <div v-if="!useRecovery">
                <label for="two-factor-totp" class="label">Authenticator code</label>
                <input
                    id="two-factor-totp"
                    v-model.trim="code"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="12"
                    class="input text-center text-lg tracking-[0.28em] tabular-nums"
                    :class="{ 'input-error': errors.code }"
                    placeholder="000000"
                    required
                />
                <p v-if="errors.code" class="field-error">{{ errors.code }}</p>
            </div>

            <div v-else>
                <label for="two-factor-recovery" class="label">Recovery code</label>
                <div class="relative">
                    <KeyRound
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-mute"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                    <input
                        id="two-factor-recovery"
                        v-model.trim="recoveryCode"
                        type="text"
                        autocomplete="off"
                        maxlength="32"
                        class="input pl-10 font-mono uppercase"
                        :class="{ 'input-error': errors.recovery_code }"
                        placeholder="ABCD-EFGH"
                        required
                    />
                </div>
                <p v-if="errors.recovery_code" class="field-error">{{ errors.recovery_code }}</p>
                <p v-else class="hint">Each recovery code works once and is retired immediately after use.</p>
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-full" :disabled="submitting">
                <Spinner v-if="submitting" />
                {{ submitting ? 'Verifying…' : 'Verify & sign in' }}
            </button>
        </form>

        <div class="mt-6 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-5 text-xs">
            <button type="button" class="font-medium text-fg underline decoration-line underline-offset-4 hover:decoration-fg" @click="switchMode">
                {{ useRecovery ? 'Use authenticator code' : 'Use a recovery code instead' }}
            </button>
            <RouterLink :to="{ name: 'login' }" class="text-sub transition hover:text-fg">
                Back to sign in
            </RouterLink>
        </div>
    </div>
</template>
