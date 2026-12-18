<script setup>
import { RouterLink } from 'vue-router';
import { Compass } from '@lucide/vue';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-slate-50 px-6 dark:bg-slate-950">
        <div class="w-full max-w-md text-center">
            <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-600 dark:bg-indigo-500/10 dark:text-indigo-300">
                <Compass class="size-7" aria-hidden="true" />
            </div>
            <p class="mt-6 text-sm font-semibold tracking-wider text-indigo-600 uppercase dark:text-indigo-400">404</p>
            <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">This page doesn't exist</h1>
            <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">
                The link may be outdated, or the page may have been moved.
            </p>
            <RouterLink
                :to="auth.isAuthenticated ? { name: 'dashboard' } : { name: 'login' }"
                class="btn btn-primary mt-6"
            >
                {{ auth.isAuthenticated ? 'Back to dashboard' : 'Go to sign in' }}
            </RouterLink>
        </div>
    </div>
</template>
