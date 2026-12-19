<script setup>
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRouter, useRoute } from 'vue-router';
import { AlertCircle, CheckCircle2, LogOut, MailCheck, RefreshCw, Send } from '@lucide/vue';
import Spinner from '@/components/Spinner.vue';
import { authApi } from '@/services/endpoints';
import { errorMessage } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ojt = useOjtStore();
const ui = useUiStore();

const linkParams = computed(() => {
    const id = typeof route.query.id === 'string' ? route.query.id : '';
    const hash = typeof route.query.hash === 'string' ? route.query.hash : '';
    const expires = typeof route.query.expires === 'string' ? route.query.expires : '';
    const signature = typeof route.query.signature === 'string' ? route.query.signature : '';

    if (id && hash && expires && signature) {
        return { id, hash, expires, signature };
    }
    return null;
});

const verifying = ref(false);
const verified = ref(false);
const verifyError = ref('');
const resending = ref(false);
const checking = ref(false);
const signingOut = ref(false);
const resendMessage = ref('');

async function runVerificationLink() {
    if (!linkParams.value) return;
    verifying.value = true;
    verifyError.value = '';

    try {
        await authApi.verifyEmail(linkParams.value);
        verified.value = true;
        if (auth.isAuthenticated) {
            await auth.fetchUser();
        }
    } catch (error) {
        verifyError.value = errorMessage(error, 'This verification link is invalid or has expired.');
    } finally {
        verifying.value = false;
    }
}

async function resend() {
    if (resending.value) return;
    resending.value = true;
    resendMessage.value = '';
    verifyError.value = '';

    try {
        const response = await auth.resendVerification();
        resendMessage.value = response.data?.message || 'Verification link sent. Please check your inbox.';
        ui.success('Verification email sent.');
    } catch (error) {
        const msg = errorMessage(error, 'Unable to send verification email right now.');
        verifyError.value = msg;
        ui.error(msg);
    } finally {
        resending.value = false;
    }
}

async function checkStatus() {
    if (checking.value) return;
    checking.value = true;
    verifyError.value = '';

    try {
        await auth.fetchUser();
        if (!auth.isAuthenticated) {
            router.replace({ name: 'login' });
            return;
        }
        if (!auth.mustVerifyEmail) {
            ui.success('Email verified!');
            router.replace({ name: 'dashboard' });
        } else {
            verifyError.value = 'Your email is not verified yet. Open the link from your inbox and try again.';
        }
    } finally {
        checking.value = false;
    }
}

async function signOut() {
    if (signingOut.value) return;
    signingOut.value = true;
    try {
        await auth.logout();
        ojt.clear();
        router.replace({ name: 'login' });
    } finally {
        signingOut.value = false;
    }
}

onMounted(async () => {
    if (linkParams.value) {
        await runVerificationLink();
        return;
    }

    if (auth.isAuthenticated && !auth.mustVerifyEmail) {
        router.replace({ name: 'dashboard' });
    }
});
</script>

<template>
    <div class="card p-7 sm:p-9">
        <!-- Verifying via emailed link -->
        <template v-if="linkParams">
            <h1 class="text-[2rem] leading-[1.08] font-medium tracking-[-0.045em] text-fg">Email verification.</h1>

            <div v-if="verifying" class="mt-6 flex items-center gap-3 rounded-[16px] border border-line bg-surface/40 px-4 py-4 text-sm text-sub">
                <Spinner />
                <span>Confirming your verification link…</span>
            </div>

            <div v-else-if="verified" class="mt-6 space-y-5">
                <div
                    class="flex items-start gap-2.5 rounded-[16px] border border-success/25 bg-success-soft px-4 py-3.5 text-sm leading-relaxed text-success"
                    role="status"
                >
                    <CheckCircle2 class="mt-0.5 size-4 shrink-0" :stroke-width="1.9" aria-hidden="true" />
                    <span>Your email address has been verified. Your account is ready to use.</span>
                </div>

                <RouterLink
                    :to="auth.isAuthenticated ? { name: 'dashboard' } : { name: 'login' }"
                    class="btn btn-primary btn-lg w-full"
                >
                    {{ auth.isAuthenticated ? 'Continue to dashboard' : 'Sign in to your account' }}
                </RouterLink>
            </div>

            <div v-else class="mt-6 space-y-5">
                <div
                    class="flex items-start gap-2.5 rounded-[16px] border border-danger/25 bg-danger-soft px-4 py-3.5 text-sm text-danger"
                    role="alert"
                >
                    <AlertCircle class="mt-0.5 size-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
                    <span>{{ verifyError }}</span>
                </div>

                <button
                    v-if="auth.isAuthenticated"
                    type="button"
                    class="btn btn-primary btn-lg w-full"
                    :disabled="resending"
                    @click="resend"
                >
                    <Spinner v-if="resending" />
                    <Send v-else class="size-4" :stroke-width="1.75" aria-hidden="true" />
                    Resend verification email
                </button>
                <RouterLink v-else :to="{ name: 'login' }" class="btn btn-secondary btn-lg w-full">
                    Go to sign in
                </RouterLink>
            </div>
        </template>

        <!-- Pending verification notice for signed-in users -->
        <template v-else-if="auth.isAuthenticated">
            <div class="flex items-center gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-accent-soft text-accent">
                    <MailCheck class="size-5" :stroke-width="1.75" aria-hidden="true" />
                </span>
                <div>
                    <p class="eyebrow">Action needed</p>
                    <h1 class="text-2xl leading-[1.12] font-medium tracking-[-0.035em] text-fg">Verify your email.</h1>
                </div>
            </div>

            <p class="mt-4 text-sm leading-relaxed text-sub">
                We sent a verification link to <strong class="font-medium text-fg">{{ auth.user?.email }}</strong>.
                Click that link to activate your OJT Tracker dashboard.
            </p>

            <div
                v-if="resendMessage"
                class="mt-5 flex items-start gap-2.5 rounded-[16px] border border-success/25 bg-success-soft px-4 py-3 text-sm text-success"
                role="status"
            >
                <CheckCircle2 class="mt-0.5 size-4 shrink-0" :stroke-width="1.9" aria-hidden="true" />
                <span>{{ resendMessage }}</span>
            </div>

            <div
                v-if="verifyError"
                class="mt-5 flex items-start gap-2.5 rounded-[16px] border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-danger"
                role="alert"
            >
                <AlertCircle class="mt-0.5 size-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
                <span>{{ verifyError }}</span>
            </div>

            <div class="mt-6 space-y-3">
                <button
                    type="button"
                    class="btn btn-primary btn-lg w-full"
                    :disabled="checking"
                    @click="checkStatus"
                >
                    <Spinner v-if="checking" />
                    <RefreshCw v-else class="size-4" :stroke-width="1.75" aria-hidden="true" />
                    I&apos;ve verified — continue
                </button>
                <button
                    type="button"
                    class="btn btn-secondary btn-lg w-full"
                    :disabled="resending"
                    @click="resend"
                >
                    <Spinner v-if="resending" />
                    <Send v-else class="size-4" :stroke-width="1.75" aria-hidden="true" />
                    Resend verification email
                </button>
            </div>

            <div class="mt-7 flex items-center justify-between border-t border-line pt-5 text-xs text-sub">
                <span>Signed in as {{ auth.user?.name }}</span>
                <button
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-1.5 font-medium text-fg hover:underline"
                    :disabled="signingOut"
                    @click="signOut"
                >
                    <LogOut class="size-3.5" :stroke-width="1.75" aria-hidden="true" />
                    Sign out
                </button>
            </div>
        </template>

        <!-- Guest visiting /verify-email without link params -->
        <template v-else>
            <h1 class="text-[2rem] leading-[1.08] font-medium tracking-[-0.045em] text-fg">Verify your email.</h1>
            <p class="mt-2.5 text-sm leading-relaxed text-sub">
                Open the verification link from your inbox, or sign in to request a new link.
            </p>
            <div class="mt-7">
                <RouterLink :to="{ name: 'login' }" class="btn btn-primary btn-lg w-full">
                    Sign in
                </RouterLink>
            </div>
        </template>
    </div>
</template>
