<script setup>
import { RouterView } from 'vue-router';
import { Clock, Moon, ShieldCheck, Sun, Timer } from '@lucide/vue';
import { useUiStore } from '@/stores/ui';

const ui = useUiStore();
</script>

<template>
    <div class="flex min-h-screen bg-slate-50 dark:bg-slate-950">
        <aside
            class="relative hidden w-[26rem] shrink-0 flex-col justify-between overflow-hidden bg-slate-900 p-10 text-white lg:flex"
        >
            <div
                class="pointer-events-none absolute -top-32 -right-32 size-96 rounded-full bg-indigo-500/20 blur-3xl"
                aria-hidden="true"
            ></div>
            <div
                class="pointer-events-none absolute -bottom-40 -left-24 size-96 rounded-full bg-emerald-500/10 blur-3xl"
                aria-hidden="true"
            ></div>

            <div class="relative">
                <div class="flex items-center gap-3">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-indigo-500 text-white">
                        <Clock class="size-5" aria-hidden="true" />
                    </span>
                    <div>
                        <p class="text-sm font-semibold tracking-wide">OJT Duty Hours Tracker</p>
                        <p class="text-xs text-slate-400">Internship attendance log</p>
                    </div>
                </div>

                <h1 class="mt-16 text-3xl leading-tight font-bold tracking-tight">
                    Your OJT hours,<br />recorded with confidence.
                </h1>
                <p class="mt-4 max-w-sm text-sm leading-relaxed text-slate-300">
                    A calm, dependable log of your internship duty time — built to keep every minute accurate and
                    traceable.
                </p>

                <ul class="mt-10 space-y-4 text-sm text-slate-300">
                    <li class="flex items-start gap-3">
                        <Timer class="mt-0.5 size-4 shrink-0 text-indigo-300" aria-hidden="true" />
                        <span>Server-timestamped Time In / Time Out — no manual hour math.</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <ShieldCheck class="mt-0.5 size-4 shrink-0 text-indigo-300" aria-hidden="true" />
                        <span>Settings are versioned, so changing your schedule never rewrites past records.</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <Clock class="mt-0.5 size-4 shrink-0 text-indigo-300" aria-hidden="true" />
                        <span>Personal records stay clearly marked as unverified until a supervisor approves them.</span>
                    </li>
                </ul>
            </div>

            <p class="relative text-xs text-slate-500">
                Times are stored in UTC and displayed in your configured timezone.
            </p>
        </aside>

        <div class="relative flex min-w-0 flex-1 flex-col">
            <div class="absolute top-4 right-4 z-10">
                <button
                    type="button"
                    class="rounded-xl p-2 text-slate-500 transition hover:bg-slate-200/70 hover:text-slate-800 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                    :aria-label="ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                    @click="ui.toggleTheme()"
                >
                    <Sun v-if="ui.theme === 'dark'" class="size-5" aria-hidden="true" />
                    <Moon v-else class="size-5" aria-hidden="true" />
                </button>
            </div>

            <div class="flex flex-1 items-center justify-center px-4 py-10 sm:px-8">
                <div class="w-full max-w-md">
                    <div class="mb-8 flex items-center gap-3 lg:hidden">
                        <span class="flex size-10 items-center justify-center rounded-xl bg-indigo-600 text-white">
                            <Clock class="size-5" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="text-sm font-semibold">OJT Duty Hours Tracker</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Internship attendance log</p>
                        </div>
                    </div>
                    <RouterView />
                </div>
            </div>
        </div>
    </div>
</template>
