<script setup>
import { ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { AlertCircle, Eye, EyeOff, Lock, Mail } from '@lucide/vue';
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

async function submit() {
    if (submitting.value) return;
    submitting.value = true;
    errors.value = {};
    generalError.value = '';

    try {
        await auth.login({ ...form.value });
        ui.success('Welcome back!');
        const redirect =
            typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/')
                ? route.query.redirect
                : '/';
        router.replace(redirect);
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
    <div class="card card-pad sm:p-8">
        <h1 class="text-xl font-bold tracking-tight">Welcome back</h1>
        <p class="muted mt-1">Sign in to record duty time and track your rendered hours.</p>

        <div
            v-if="generalError"
            class="mt-5 flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-sm text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200"
            role="alert"
        >
            <AlertCircle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>{{ generalError }}</span>
        </div>

        <form class="mt-6 space-y-4" novalidate @submit.prevent="submit">
            <div>
                <label for="login-email" class="label">Email address</label>
                <div class="relative">
                    <Mail class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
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
                <label for="login-password" class="label">Password</label>
                <div class="relative">
                    <Lock class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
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
                        class="absolute top-1/2 right-2 -translate-y-1/2 rounded-lg p-2 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200"
                        :aria-label="showPassword ? 'Hide password' : 'Show password'"
                        @click="showPassword = !showPassword"
                    >
                        <EyeOff v-if="showPassword" class="size-4" aria-hidden="true" />
                        <Eye v-else class="size-4" aria-hidden="true" />
                    </button>
                </div>
                <p v-if="errors.password" class="field-error">{{ errors.password }}</p>
            </div>

            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-slate-600 dark:text-slate-300">
                <input
                    v-model="form.remember"
                    type="checkbox"
                    class="size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-800"
                />
                Keep me signed in on this device
            </label>

            <button type="submit" class="btn btn-primary w-full" :disabled="submitting">
                <Spinner v-if="submitting" />
                {{ submitting ? 'Signing in…' : 'Sign in' }}
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-slate-500 dark:text-slate-400">
            New to the tracker?
            <RouterLink :to="{ name: 'register' }" class="font-semibold text-indigo-600 hover:text-indigo-500 dark:text-indigo-400">
                Create an account
            </RouterLink>
        </p>
    </div>
</template>
