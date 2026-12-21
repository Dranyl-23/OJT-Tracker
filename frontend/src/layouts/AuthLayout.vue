<script setup>
import { watch } from 'vue';
import { RouterView, useRoute, useRouter } from 'vue-router';
import { ArrowLeft, ArrowUpRight, Clock, Moon, ShieldCheck, Sun, Timer } from '@lucide/vue';
import BrandMark from '@/components/BrandMark.vue';
import OfflineBanner from '@/components/OfflineBanner.vue';
import { usePwa } from '@/services/pwa';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ui = useUiStore();
const pwa = usePwa();

async function restoreSessionOnReconnect() {
    await auth.fetchUser();
    if (
        auth.isAuthenticated &&
        typeof route.query.redirect === 'string' &&
        route.query.redirect.startsWith('/') &&
        !route.query.redirect.startsWith('//')
    ) {
        router.replace(route.query.redirect);
    } else if (auth.isAuthenticated) {
        router.replace({ name: 'dashboard' });
    }
}

watch(
    () => pwa.isOnline,
    (online, wasOnline) => {
        if (online && !wasOnline && !auth.isAuthenticated) {
            restoreSessionOnReconnect();
        }
    },
);
</script>

<template>
    <div class="relative flex min-h-screen overflow-hidden bg-bg text-fg">
        <!-- Editorial brand panel -->
        <aside
            class="relative hidden w-[46%] max-w-[660px] shrink-0 flex-col justify-between overflow-hidden border-r border-line bg-surface/45 px-12 py-11 lg:flex xl:px-16 xl:py-14"
        >
            <div
                class="glow-warm pointer-events-none absolute -top-32 -right-24 size-[30rem] rounded-full blur-3xl"
                aria-hidden="true"
            ></div>
            <div
                class="glow-cool pointer-events-none absolute -bottom-40 -left-28 size-[28rem] rounded-full blur-3xl"
                aria-hidden="true"
            ></div>
            <div
                class="glow-green pointer-events-none absolute top-1/3 -right-12 size-64 rounded-full blur-3xl"
                aria-hidden="true"
            ></div>

            <RouterLink :to="{ name: 'landing' }" class="group relative flex w-fit items-center gap-3">
                <BrandMark class="size-10 shrink-0 transition duration-300 group-hover:scale-105" />
                <span>
                    <span class="block text-[15px] leading-tight font-medium tracking-[-0.025em]">OJT Duty Hours</span>
                    <span class="mt-0.5 block text-xs text-sub">Internship attendance log</span>
                </span>
            </RouterLink>

            <div class="relative max-w-[34rem] py-10">
                <span
                    class="inline-flex items-center gap-2 rounded-full border border-line bg-card/70 py-1.5 pr-3 pl-3.5 text-xs font-medium text-sub backdrop-blur"
                >
                    <span class="size-1.5 rounded-full bg-accent" aria-hidden="true"></span>
                    Server-timestamped duty log
                    <ArrowUpRight class="size-3.5 text-fg" aria-hidden="true" />
                </span>

                <h1
                    class="mt-6 text-[clamp(2.7rem,4.1vw,4.05rem)] leading-[1.02] font-medium tracking-[-0.055em] text-balance text-fg"
                >
                    Your OJT hours, recorded with confidence.
                </h1>
                <p class="mt-6 max-w-md text-[15px] leading-relaxed text-sub">
                    A calm, dependable log of your internship duty time — built to keep every minute accurate and
                    traceable.
                </p>

                <ul class="mt-10 border-t border-line text-sm">
                    <li class="flex items-start gap-3 border-b border-line py-3.5">
                        <Timer class="mt-0.5 size-4 shrink-0 text-accent" :stroke-width="1.75" aria-hidden="true" />
                        <span class="leading-relaxed text-fg/85">
                            Server-timestamped Time In / Time Out — no manual hour math.
                        </span>
                    </li>
                    <li class="flex items-start gap-3 border-b border-line py-3.5">
                        <ShieldCheck class="mt-0.5 size-4 shrink-0 text-accent" :stroke-width="1.75" aria-hidden="true" />
                        <span class="leading-relaxed text-fg/85">
                            Settings are versioned, so changing your schedule never rewrites past records.
                        </span>
                    </li>
                    <li class="flex items-start gap-3 border-b border-line py-3.5">
                        <Clock class="mt-0.5 size-4 shrink-0 text-accent" :stroke-width="1.75" aria-hidden="true" />
                        <span class="leading-relaxed text-fg/85">
                            Personal records stay clearly marked as unverified until a supervisor approves them.
                        </span>
                    </li>
                </ul>
            </div>

            <div class="relative flex items-end justify-between gap-4 text-xs leading-relaxed text-sub">
                <p class="max-w-[19rem]">Times are stored in UTC and displayed in your configured timezone.</p>
                <span class="hidden shrink-0 items-center gap-1.5 xl:inline-flex">
                    <span class="size-1.5 rounded-full bg-success" aria-hidden="true"></span>
                    Private by default
                </span>
            </div>
        </aside>

        <!-- Form side -->
        <div class="relative flex min-w-0 flex-1 flex-col">
            <div class="relative z-10 flex items-center justify-between gap-3 px-4 pt-4 sm:px-6 sm:pt-6">
                <RouterLink :to="{ name: 'landing' }" class="btn btn-secondary btn-sm">
                    <ArrowLeft class="size-3.5" :stroke-width="1.75" aria-hidden="true" />
                    Back to home
                </RouterLink>
                <button
                    type="button"
                    class="icon-btn size-10"
                    :aria-label="ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                    @click="ui.toggleTheme($event)"
                >
                    <Sun v-if="ui.theme === 'dark'" class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                    <Moon v-else class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                </button>
            </div>

            <div class="flex flex-1 items-center justify-center px-5 pt-6 pb-12 sm:px-8 sm:pt-8">
                <div class="w-full max-w-[430px]">
                    <RouterLink :to="{ name: 'landing' }" class="group mb-8 flex w-fit items-center gap-3 lg:hidden">
                        <BrandMark class="size-10 shrink-0 transition duration-300 group-hover:scale-105" />
                        <span>
                            <span class="block text-[15px] leading-tight font-medium tracking-[-0.025em]">OJT Duty Hours</span>
                            <span class="mt-0.5 block text-xs text-sub">Internship attendance log</span>
                        </span>
                    </RouterLink>

                    <OfflineBanner variant="auth" class="mb-5" />

                    <RouterView />

                    <p class="mt-6 text-center text-xs text-sub">
                        Private, traceable internship records · OJT Duty Hours Tracker
                    </p>
                    <p class="mt-2 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-center text-xs text-sub">
                        <RouterLink :to="{ name: 'privacy-policy' }" class="underline-offset-4 hover:text-fg hover:underline">
                            Privacy Policy
                        </RouterLink>
                        <span aria-hidden="true">·</span>
                        <RouterLink :to="{ name: 'terms-of-service' }" class="underline-offset-4 hover:text-fg hover:underline">
                            Terms of Service
                        </RouterLink>
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
