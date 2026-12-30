<script setup>
import { ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import { Moon, Sun } from '@lucide/vue';
import BrandMark from '@/components/BrandMark.vue';
import OfflineBanner from '@/components/OfflineBanner.vue';
import { usePwa } from '@/services/pwa';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';
import { prepareAuthCardEnter, runAuthCardEnter, runAuthCardLeave } from '@/utils/pageTransitions';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ui = useUiStore();
const pwa = usePwa();

const cardDirection = ref(1);
const cardHostRef = ref(null);

watch(
    () => route.name,
    (toName, fromName) => {
        if (!fromName || toName === fromName) return;
        const toOrder = Number(route.meta?.authOrder ?? 0);
        const fromRecord = router.getRoutes().find((r) => r.name === fromName);
        const fromOrder = Number(fromRecord?.meta?.authOrder ?? 0);
        cardDirection.value = toOrder >= fromOrder ? 1 : -1;
    },
    { flush: 'sync' },
);

function onCardLeave(el, done) {
    runAuthCardLeave(el, { direction: cardDirection.value, container: cardHostRef.value }, done);
}

function onCardBeforeEnter(el) {
    prepareAuthCardEnter(el, cardDirection.value);
}

function onCardEnter(el, done) {
    runAuthCardEnter(el, { direction: cardDirection.value, container: cardHostRef.value }, done);
}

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
        <!-- Dark charcoal Swiss-grid brand panel (near.com-inspired) -->
        <aside
            data-auth-aside
            class="sidebar-shell vp-auth-aside relative hidden w-[44%] max-w-[640px] shrink-0 flex-col justify-between overflow-hidden border-r border-white/11 px-10 py-10 lg:flex xl:px-14 xl:py-12"
        >
            <div
                class="footer-mint-glow pointer-events-none absolute inset-x-0 top-0 h-72"
                aria-hidden="true"
            ></div>

            <RouterLink
                data-auth-aside-item
                :to="{ name: 'landing' }"
                class="group relative flex w-fit items-center gap-3"
            >
                <BrandMark class="size-9 shrink-0 transition duration-200 group-hover:scale-105" />
                <span>
                    <span class="block text-[15px] leading-tight font-medium tracking-[-0.025em] text-white">OJT Duty Hours</span>
                    <span class="mt-0.5 block text-xs text-[#a1a1a1]">Internship attendance log</span>
                </span>
            </RouterLink>

            <div class="vp-auth-aside-body relative max-w-[34rem] py-8">
                <span
                    data-auth-aside-item
                    class="inline-flex items-center rounded-[7px] border border-white/12 bg-white/5 px-3 py-1.5 text-xs font-medium text-[#d4d4d4]"
                >
                    Server-timestamped duty log
                </span>

                <h1
                    data-auth-aside-item
                    class="vp-auth-aside-title mt-5 text-[clamp(2.2rem,3.6vw,3.5rem)] leading-[1.04] font-medium tracking-[-0.04em] text-balance text-white"
                >
                    Your OJT hours, recorded with confidence.
                </h1>
                <p data-auth-aside-item class="vp-auth-aside-copy mt-4 max-w-md text-[15px] leading-relaxed text-[#a1a1a1]">
                    A calm, dependable log of your internship duty time — built to keep every minute accurate,
                    auditable, and ready for supervisor sign-off.
                </p>

                <ul class="vp-auth-aside-list mt-8 border-t border-white/11 text-sm">
                    <li data-auth-aside-item class="flex items-start gap-3.5 border-b border-white/11 py-3.5">
                        <span class="mt-0.5 shrink-0 font-mono text-xs text-[#00ec97]">01</span>
                        <span class="leading-relaxed text-white/85">
                            Server-timestamped Time In / Time Out — zero manual hour math.
                        </span>
                    </li>
                    <li data-auth-aside-item class="flex items-start gap-3.5 border-b border-white/11 py-3.5">
                        <span class="mt-0.5 shrink-0 font-mono text-xs text-[#00ec97]">02</span>
                        <span class="leading-relaxed text-white/85">
                            Zero-login supervisor verification links stamp approved PH DTR PDFs.
                        </span>
                    </li>
                    <li data-auth-aside-item class="flex items-start gap-3.5 border-b border-white/11 py-3.5">
                        <span class="mt-0.5 shrink-0 font-mono text-xs text-[#00ec97]">03</span>
                        <span class="leading-relaxed text-white/85">
                            Versioned OJT policies ensure schedule changes never rewrite history.
                        </span>
                    </li>
                </ul>
            </div>

            <div data-auth-aside-item class="relative flex items-end justify-between gap-4 text-xs leading-relaxed text-[#a1a1a1]">
                <p class="max-w-[19rem]">Times are stored in UTC and displayed in your configured timezone.</p>
                <span class="hidden shrink-0 text-white/80 xl:inline">
                    Private by default
                </span>
            </div>
        </aside>

        <!-- Form side -->
        <div class="app-mint-wash relative flex min-w-0 flex-1 flex-col">
            <div data-auth-topbar class="vp-auth-topbar relative z-10 flex items-center justify-between gap-3 px-4 pt-4 sm:px-6 sm:pt-5">
                <RouterLink :to="{ name: 'landing' }" class="btn btn-secondary btn-sm">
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

            <div class="vp-auth-stage-wrap flex flex-1 items-center justify-center px-5 pt-4 pb-8 sm:px-8 sm:pt-6">
                <div data-auth-stage class="w-full max-w-[430px]">
                    <RouterLink :to="{ name: 'landing' }" class="group mb-5 flex w-fit items-center gap-3 lg:hidden">
                        <BrandMark class="size-10 shrink-0 transition duration-300 group-hover:scale-105" />
                        <span>
                            <span class="block text-[15px] leading-tight font-medium tracking-[-0.025em]">OJT Duty Hours</span>
                            <span class="mt-0.5 block text-xs text-sub">Internship attendance log</span>
                        </span>
                    </RouterLink>

                    <OfflineBanner variant="auth" class="mb-5" />

                    <div ref="cardHostRef" class="relative">
                        <RouterView v-slot="{ Component, route: childRoute }">
                            <Transition
                                :css="false"
                                mode="out-in"
                                @leave="onCardLeave"
                                @before-enter="onCardBeforeEnter"
                                @enter="onCardEnter"
                            >
                                <component :is="Component" :key="childRoute.name" />
                            </Transition>
                        </RouterView>
                    </div>

                    <p class="vp-auth-meta mt-5 text-center text-xs text-sub">
                        OJT Duty Hours Tracker
                        <span class="mx-1.5" aria-hidden="true">·</span>
                        <RouterLink :to="{ name: 'privacy-policy' }" class="underline-offset-4 hover:text-fg hover:underline">
                            Privacy Policy
                        </RouterLink>
                        <span class="mx-1.5" aria-hidden="true">·</span>
                        <RouterLink :to="{ name: 'terms-of-service' }" class="underline-offset-4 hover:text-fg hover:underline">
                            Terms of Service
                        </RouterLink>
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
