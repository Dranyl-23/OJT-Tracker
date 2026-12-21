<script setup>
import { RouterLink } from 'vue-router';
import { Compass } from '@lucide/vue';
import OfflineBanner from '@/components/OfflineBanner.vue';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
</script>

<template>
    <div class="relative flex min-h-screen items-center justify-center overflow-hidden bg-bg px-6 py-16 text-fg">
        <div class="pointer-events-none absolute inset-0" aria-hidden="true">
            <div
                class="glow-warm absolute -top-32 right-[8%] size-[440px] rounded-full opacity-70 blur-3xl"
            ></div>
            <div
                class="glow-cool absolute bottom-[-25%] left-[12%] size-[440px] rounded-full opacity-60 blur-3xl"
            ></div>
        </div>

        <div class="relative w-full max-w-lg text-center">
            <OfflineBanner variant="public" class="mb-6 text-left" />
            <div
                class="mx-auto flex size-14 items-center justify-center rounded-full border border-line bg-card text-accent shadow-[var(--card-shadow)]"
            >
                <Compass class="size-6" :stroke-width="1.75" aria-hidden="true" />
            </div>
            <p class="eyebrow mt-7">Error 404</p>
            <h1 class="display-title mt-3 text-balance">This page doesn't exist.</h1>
            <p class="mx-auto mt-4 max-w-sm text-sm leading-relaxed text-sub">
                The link may be outdated, or the page may have been moved.
            </p>
            <RouterLink
                :to="auth.isAuthenticated ? { name: 'dashboard' } : { name: 'landing' }"
                class="btn btn-primary mt-8"
            >
                {{ auth.isAuthenticated ? 'Back to dashboard' : 'Back to home' }}
            </RouterLink>
        </div>
    </div>
</template>
