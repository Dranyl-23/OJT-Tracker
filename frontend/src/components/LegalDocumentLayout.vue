<script setup>
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { ArrowLeft, ArrowRight, Moon, Sun } from '@lucide/vue';
import BrandMark from '@/components/BrandMark.vue';
import OfflineBanner from '@/components/OfflineBanner.vue';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';

defineProps({
    eyebrow: { type: String, required: true },
    title: { type: String, required: true },
    subtitle: { type: String, required: true },
    lastUpdated: { type: String, required: true },
    activeDoc: {
        type: String,
        required: true,
        validator: (value) => value === 'privacy' || value === 'terms',
    },
    highlights: {
        type: Array,
        default: () => [],
    },
    sections: {
        type: Array,
        required: true,
    },
});

const auth = useAuthStore();
const ui = useUiStore();
const year = new Date().getFullYear();

const primaryCta = computed(() =>
    auth.isAuthenticated
        ? { to: { name: 'dashboard' }, label: 'Dashboard' }
        : { to: { name: 'register' }, label: 'Get started' },
);
</script>

<template>
    <div class="relative min-h-screen overflow-x-clip bg-bg text-fg">
        <div class="pointer-events-none fixed inset-0 -z-10 overflow-hidden" aria-hidden="true">
            <div class="glow-warm absolute -top-36 right-[6%] size-[32rem] rounded-full opacity-55 blur-3xl"></div>
            <div class="glow-cool absolute -bottom-40 left-[8%] size-[30rem] rounded-full opacity-45 blur-3xl"></div>
        </div>

        <header class="sticky top-0 z-40 border-b border-line bg-bg/85 backdrop-blur-xl">
            <nav
                class="mx-auto flex max-w-[1120px] items-center justify-between gap-3 px-5 py-3 sm:px-8"
                aria-label="Legal navigation"
            >
                <div class="flex items-center gap-3">
                    <RouterLink
                        :to="{ name: 'landing' }"
                        class="group flex items-center gap-2.5"
                        aria-label="OJT Duty Hours Tracker home"
                    >
                        <BrandMark class="size-9 shrink-0 transition duration-300 group-hover:scale-105" />
                        <span class="hidden text-[15px] font-medium tracking-[-0.025em] sm:block">
                            OJT Duty Hours Tracker
                        </span>
                    </RouterLink>
                    <RouterLink
                        :to="{ name: 'landing' }"
                        class="inline-flex items-center gap-1.5 rounded-full border border-line bg-surface px-3 py-1.5 text-xs font-medium text-sub transition hover:bg-card hover:text-fg"
                    >
                        <ArrowLeft class="size-3.5" :stroke-width="1.8" aria-hidden="true" />
                        <span>Home</span>
                    </RouterLink>
                </div>

                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        class="icon-btn size-10"
                        :aria-label="ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                        @click="ui.toggleTheme($event)"
                    >
                        <Sun v-if="ui.theme === 'dark'" class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                        <Moon v-else class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                    </button>
                    <RouterLink
                        v-if="!auth.isAuthenticated"
                        :to="{ name: 'login' }"
                        class="btn btn-ghost btn-sm !min-h-[40px]"
                    >
                        Sign in
                    </RouterLink>
                    <RouterLink :to="primaryCta.to" class="btn btn-primary btn-sm !min-h-[40px]">
                        {{ primaryCta.label }}
                        <ArrowRight class="size-3.5" :stroke-width="2" aria-hidden="true" />
                    </RouterLink>
                </div>
            </nav>
        </header>

        <main class="mx-auto max-w-[960px] px-5 pt-10 pb-20 sm:px-8 sm:pt-14 sm:pb-24">
            <OfflineBanner variant="public" class="mb-6" />
            <div class="border-b border-line pb-8">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="eyebrow">{{ eyebrow }}</p>
                    <span class="rounded-full border border-line bg-surface px-3 py-1 text-xs font-medium text-sub">
                        Last updated: {{ lastUpdated }}
                    </span>
                </div>

                <h1 class="mt-4 text-[clamp(2rem,4.4vw,3.1rem)] leading-[1.06] font-medium tracking-[-0.045em] text-balance">
                    {{ title }}
                </h1>
                <p class="mt-4 max-w-2xl text-sm leading-relaxed text-sub sm:text-base">
                    {{ subtitle }}
                </p>

                <div class="mt-6 flex flex-wrap items-center gap-2" role="navigation" aria-label="Legal documents">
                    <RouterLink
                        :to="{ name: 'privacy-policy' }"
                        class="rounded-full border px-4 py-1.5 text-xs font-medium transition"
                        :class="
                            activeDoc === 'privacy'
                                ? 'border-fg bg-btn text-btn-fg'
                                : 'border-line bg-card text-sub hover:border-fg/30 hover:text-fg'
                        "
                    >
                        Privacy Policy
                    </RouterLink>
                    <RouterLink
                        :to="{ name: 'terms-of-service' }"
                        class="rounded-full border px-4 py-1.5 text-xs font-medium transition"
                        :class="
                            activeDoc === 'terms'
                                ? 'border-fg bg-btn text-btn-fg'
                                : 'border-line bg-card text-sub hover:border-fg/30 hover:text-fg'
                        "
                    >
                        Terms of Service
                    </RouterLink>
                </div>
            </div>

            <div v-if="highlights.length" class="mt-8 grid gap-3 sm:grid-cols-3">
                <div
                    v-for="item in highlights"
                    :key="item.label"
                    class="rounded-[20px] border border-line bg-card p-5 shadow-[var(--card-shadow)]"
                >
                    <p class="text-[11px] font-medium tracking-[0.12em] uppercase text-sub">{{ item.label }}</p>
                    <p class="mt-2 text-sm leading-relaxed font-medium text-fg">{{ item.value }}</p>
                </div>
            </div>

            <nav
                v-if="sections.length"
                class="mt-8 rounded-[20px] border border-line bg-surface/70 p-4 sm:p-5"
                aria-label="Table of contents"
            >
                <p class="text-[11px] font-medium tracking-[0.12em] uppercase text-sub">On this page</p>
                <ol class="mt-3 grid gap-x-6 gap-y-1.5 text-xs sm:grid-cols-2">
                    <li v-for="(section, idx) in sections" :key="section.id">
                        <a
                            :href="`#${section.id}`"
                            class="inline-flex items-baseline gap-2 text-sub transition hover:text-fg"
                        >
                            <span class="font-mono text-[11px] text-accent">{{ String(idx + 1).padStart(2, '0') }}</span>
                            <span>{{ section.title }}</span>
                        </a>
                    </li>
                </ol>
            </nav>

            <div class="mt-8 space-y-5">
                <section
                    v-for="(section, idx) in sections"
                    :id="section.id"
                    :key="section.id"
                    class="scroll-mt-24 rounded-[24px] border border-line bg-card p-6 shadow-[var(--card-shadow)] sm:p-8"
                >
                    <div class="flex items-baseline gap-3">
                        <span class="font-mono text-xs font-medium text-accent">
                            {{ String(idx + 1).padStart(2, '0') }}
                        </span>
                        <h2 class="text-lg font-medium tracking-[-0.025em] text-fg sm:text-xl">
                            {{ section.title }}
                        </h2>
                    </div>

                    <div class="mt-3 space-y-3 text-sm leading-relaxed text-sub">
                        <p v-for="(paragraph, pIdx) in section.paragraphs || []" :key="pIdx">
                            {{ paragraph }}
                        </p>

                        <ul v-if="section.bullets?.length" class="list-disc space-y-2 pl-5">
                            <li v-for="(bullet, bIdx) in section.bullets" :key="bIdx">
                                <span v-if="bullet.lead" class="font-medium text-fg">{{ bullet.lead }}: </span>
                                <span>{{ bullet.text }}</span>
                            </li>
                        </ul>
                    </div>
                </section>
            </div>
        </main>

        <footer class="border-t border-line px-5 py-8 sm:px-8">
            <div
                class="mx-auto flex max-w-[1120px] flex-col items-center justify-between gap-4 text-xs text-sub sm:flex-row"
            >
                <div class="flex items-center gap-2.5">
                    <BrandMark class="size-7 shrink-0" />
                    <span class="font-medium text-fg">OJT Duty Hours Tracker</span>
                </div>
                <p>Private, traceable internship records · © {{ year }}</p>
                <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2">
                    <RouterLink :to="{ name: 'landing' }" class="hover:text-fg">Home</RouterLink>
                    <RouterLink :to="{ name: 'privacy-policy' }" class="hover:text-fg">Privacy Policy</RouterLink>
                    <RouterLink :to="{ name: 'terms-of-service' }" class="hover:text-fg">Terms of Service</RouterLink>
                    <RouterLink v-if="!auth.isAuthenticated" :to="{ name: 'login' }" class="hover:text-fg">
                        Sign in
                    </RouterLink>
                    <RouterLink v-else :to="{ name: 'dashboard' }" class="hover:text-fg">Dashboard</RouterLink>
                </div>
            </div>
        </footer>
    </div>
</template>
