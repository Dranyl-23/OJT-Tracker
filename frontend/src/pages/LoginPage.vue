<script setup>
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { AlertCircle, Eye, EyeOff, Lock, Mail } from '@lucide/vue';
import GoogleSignInButton from '@/components/GoogleSignInButton.vue';
import Spinner from '@/components/Spinner.vue';
import { errorMessage, fieldErrors } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ui = useUiStore();

const form = ref({ email: '', password: '', remember: false });
const errors = ref({});
const generalError = ref('');
const submitting = ref(false);
const showPassword = ref(false);

const redirectTarget = computed(() =>
    typeof route.query.redirect === 'string' &&
    route.query.redirect.startsWith('/') &&
    !route.query.redirect.startsWith('//')
        ? route.query.redirect
        : null,
);

onMounted(() => {
    if (typeof route.query.oauth_error === 'string' && route.query.oauth_error.trim() !== '') {
        generalError.value = route.query.oauth_error.trim();
        router.replace({ name: 'login', query: redirectTarget.value ? { redirect: redirectTarget.value } : {} });
    }
});

async function submit() {
    if (submitting.value) return;
    submitting.value = true;
    errors.value = {};
    generalError.value = '';

    try {
        const result = await auth.login({ ...form.value });
        if (result?.two_factor) {
            router.push({
                name: 'two-factor',
                query: redirectTarget.value ? { redirect: redirectTarget.value } : {},
            });
            return;
        }
        if (auth.mustVerifyEmail) {
            ui.info('Please verify your email address to access your dashboard.');
            router.replace({ name: 'verify-email' });
            return;
        }
        ui.success('Welcome back!');
        router.replace(redirectTarget.value || { name: auth.isAdmin ? 'admin' : 'dashboard' });
    } catch (error) {
        errors.value = fieldErrors(error);
        if (Object.keys(errors.value).length === 0) {
            generalError.value = errorMessage(error, 'Unable to sign in. Please try again.');
        }
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <div class="card vp-auth-card p-6 sm:p-8">
        <h1 class="vp-auth-card-title text-[1.9rem] leading-[1.08] font-medium tracking-[-0.045em] text-fg">Welcome back.</h1>
        <p class="vp-auth-card-sub mt-2 text-sm leading-relaxed text-sub">
            Sign in to record duty time and track your rendered hours.
        </p>

        <div
            v-if="generalError"
            class="mt-6 flex items-start gap-2.5 rounded-[16px] border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger"
            role="alert"
        >
            <AlertCircle class="mt-0.5 size-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
            <span>{{ generalError }}</span>
        </div>

        <GoogleSignInButton :redirect="redirectTarget" label="Continue with Google" />

        <form class="vp-auth-form mt-5 space-y-4" novalidate @submit.prevent="submit">
            <div>
                <label for="login-email" class="label">Email address</label>
                <div class="relative">
                    <Mail
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-mute"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                    <input
                        id="login-email"
                        v-model.trim="form.email"
                        type="email"
                        name="email"
                        autocomplete="email"
                        required
                        class="input pl-10"
                        :class="{ 'input-error': errors.email }"
                        placeholder="you@example.com"
                        :aria-invalid="Boolean(errors.email)"
                        :aria-describedby="errors.email ? 'login-email-error' : undefined"
                    />
                </div>
                <p v-if="errors.email" id="login-email-error" class="field-error">{{ errors.email }}</p>
            </div>

            <div>
                <div class="mb-1.5 flex items-center justify-between gap-2">
                    <label for="login-password" class="label !mb-0">Password</label>
                    <RouterLink :to="{ name: 'forgot-password' }" class="text-xs font-medium text-sub transition hover:text-fg">
                        Forgot password?
                    </RouterLink>
                </div>
                <div class="relative">
                    <Lock
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-mute"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                    <input
                        id="login-password"
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        name="password"
                        autocomplete="current-password"
                        required
                        class="input pr-11 pl-10"
                        :class="{ 'input-error': errors.password }"
                        placeholder="Your password"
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

            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-sub">
                <input
                    v-model="form.remember"
                    type="checkbox"
                    class="size-4 rounded border-line"
                />
                Keep me signed in on this device
            </label>

            <button type="submit" class="btn btn-primary btn-lg w-full" :disabled="submitting">
                <Spinner v-if="submitting" />
                {{ submitting ? 'Signing in…' : 'Sign in' }}
            </button>
        </form>

        <p class="vp-auth-card-footer mt-6 border-t border-line pt-5 text-center text-sm text-sub">
            New to the tracker?
            <RouterLink :to="{ name: 'register' }" class="text-link ml-0.5">Create an account</RouterLink>
        </p>
    </div>
</template>
