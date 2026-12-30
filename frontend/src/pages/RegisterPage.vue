<script setup>
import { ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { AlertCircle, Eye, EyeOff, Lock, Mail, UserRound } from '@lucide/vue';
import GoogleSignInButton from '@/components/GoogleSignInButton.vue';
import Spinner from '@/components/Spinner.vue';
import TurnstileWidget from '@/components/TurnstileWidget.vue';
import { errorMessage, fieldErrors } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';

const router = useRouter();
const auth = useAuthStore();
const ojt = useOjtStore();
const ui = useUiStore();

const form = ref({ name: '', email: '', password: '', password_confirmation: '' });
const turnstileToken = ref('');
const turnstileRef = ref(null);
const errors = ref({});
const generalError = ref('');
const submitting = ref(false);
const showPassword = ref(false);

async function submit() {
    if (submitting.value) return;
    submitting.value = true;
    errors.value = {};
    generalError.value = '';

    try {
        const payload = { ...form.value };
        if (turnstileToken.value) {
            payload.turnstile_token = turnstileToken.value;
        }
        await auth.register(payload);
        ojt.clear();
        if (auth.mustVerifyEmail) {
            ui.info('Check your inbox to verify your email address.');
            router.replace({ name: 'verify-email' });
            return;
        }
        ui.notifyDialog({
            tone: 'success',
            title: 'Account created',
            message:
                'Your account is ready. Review your OJT settings so the required hours, schedule, breaks and time zone match your school before you start timing in.',
            action: { label: 'Review settings', to: { name: 'settings' } },
        });
        router.replace({ name: 'dashboard' });
    } catch (error) {
        errors.value = fieldErrors(error);
        if (Object.keys(errors.value).length === 0) {
            generalError.value = errorMessage(error, 'Unable to create your account. Please try again.');
        }
        turnstileRef.value?.reset();
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <div class="card vp-auth-card p-6 sm:p-7">
        <h1 class="vp-auth-card-title text-[1.9rem] leading-[1.08] font-medium tracking-[-0.045em] text-fg">Create your account.</h1>
        <p class="vp-auth-card-sub mt-2 text-sm leading-relaxed text-sub">
            Start tracking your OJT duty hours with a personal, auditable record.
        </p>

        <div
            v-if="generalError"
            class="mt-6 flex items-start gap-2.5 rounded-[16px] border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger"
            role="alert"
        >
            <AlertCircle class="mt-0.5 size-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
            <span>{{ generalError }}</span>
        </div>

        <GoogleSignInButton label="Sign up with Google" divider-label="or register with email" />

        <form class="vp-auth-form mt-5 space-y-3.5" novalidate @submit.prevent="submit">
            <div>
                <label for="register-name" class="label">Full name</label>
                <div class="relative">
                    <UserRound
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-mute"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                    <input
                        id="register-name"
                        v-model.trim="form.name"
                        type="text"
                        name="name"
                        autocomplete="name"
                        required
                        class="input pl-10"
                        :class="{ 'input-error': errors.name }"
                        placeholder="Juan Dela Cruz"
                        :aria-invalid="Boolean(errors.name)"
                    />
                </div>
                <p v-if="errors.name" class="field-error">{{ errors.name }}</p>
            </div>

            <div>
                <label for="register-email" class="label">Email address</label>
                <div class="relative">
                    <Mail
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-mute"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                    <input
                        id="register-email"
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

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="register-password" class="label">Password</label>
                    <div class="relative">
                        <Lock
                            class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-mute"
                            :stroke-width="1.75"
                            aria-hidden="true"
                        />
                        <input
                            id="register-password"
                            v-model="form.password"
                            :type="showPassword ? 'text' : 'password'"
                            name="password"
                            autocomplete="new-password"
                            required
                            class="input pr-10 pl-10"
                            :class="{ 'input-error': errors.password }"
                            placeholder="Min. 8 chars"
                            :aria-invalid="Boolean(errors.password)"
                        />
                        <button
                            type="button"
                            class="absolute top-1/2 right-2 -translate-y-1/2 cursor-pointer rounded-full p-2 text-sub transition hover:bg-surface hover:text-fg"
                            :aria-label="showPassword ? 'Hide password' : 'Show password'"
                            @click="showPassword = !showPassword"
                        >
                            <EyeOff v-if="showPassword" class="size-4" :stroke-width="1.75" aria-hidden="true" />
                            <Eye v-else class="size-4" :stroke-width="1.75" aria-hidden="true" />
                        </button>
                    </div>
                </div>
                <div>
                    <label for="register-password-confirmation" class="label">Confirm password</label>
                    <input
                        id="register-password-confirmation"
                        v-model="form.password_confirmation"
                        :type="showPassword ? 'text' : 'password'"
                        name="password_confirmation"
                        autocomplete="new-password"
                        required
                        class="input"
                        placeholder="Repeat password"
                    />
                </div>
            </div>
            <p v-if="errors.password" class="field-error">{{ errors.password }}</p>
            <p v-else class="hint">Use at least 8 characters with both letters and numbers.</p>

            <TurnstileWidget
                ref="turnstileRef"
                v-model="turnstileToken"
                action="register"
                :error="errors.turnstile_token"
            />

            <button type="submit" class="btn btn-primary btn-lg w-full" :disabled="submitting">
                <Spinner v-if="submitting" />
                {{ submitting ? 'Creating account…' : 'Create account' }}
            </button>
        </form>

        <p class="vp-auth-card-footer mt-6 border-t border-line pt-5 text-center text-sm text-sub">
            Already have an account?
            <RouterLink :to="{ name: 'login' }" class="text-link ml-0.5">Sign in</RouterLink>
        </p>
    </div>
</template>
