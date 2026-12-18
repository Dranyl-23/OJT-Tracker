<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import {
    CalendarDays,
    Clock,
    FileText,
    History,
    LayoutDashboard,
    LogOut,
    Menu,
    Moon,
    NotebookPen,
    Settings,
    ShieldCheck,
    Sun,
    UserRound,
    X,
} from '@lucide/vue';
import NavMenu from '@/components/NavMenu.vue';
import { useAuthStore } from '@/stores/auth';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ojt = useOjtStore();
const ui = useUiStore();

const mobileOpen = ref(false);
const signingOut = ref(false);

const navGroups = [
    {
        label: 'Overview',
        items: [{ name: 'dashboard', label: 'Dashboard', icon: LayoutDashboard }],
    },
    {
        label: 'Duty',
        items: [
            { name: 'attendance', label: 'Attendance', icon: Clock },
            { name: 'history', label: 'History', icon: History },
            { name: 'calendar', label: 'Calendar', icon: CalendarDays },
            { name: 'activities', label: 'Activities', icon: NotebookPen },
        ],
    },
    {
        label: 'Records',
        items: [
            { name: 'reports', label: 'Reports', icon: FileText },
            { name: 'audit', label: 'Audit trail', icon: ShieldCheck },
        ],
    },
    {
        label: 'Account',
        items: [
            { name: 'settings', label: 'OJT settings', icon: Settings },
            { name: 'profile', label: 'Profile', icon: UserRound },
        ],
    },
];

const initials = () => {
    if (!auth.user?.name) return '?';
    return auth.user.name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join('');
};

function handleUnauthenticated() {
    auth.clear();
    ojt.clear();
    if (route.meta.requiresAuth) {
        router.replace({ name: 'login', query: { redirect: route.fullPath } });
    }
}

async function signOut() {
    signingOut.value = true;
    try {
        await auth.logout();
        ojt.clear();
        router.replace({ name: 'login' });
        ui.success('You have been signed out.');
    } finally {
        signingOut.value = false;
    }
}

watch(
    () => route.fullPath,
    () => {
        mobileOpen.value = false;
    },
);

onMounted(() => {
    if (!auth.initialized) auth.fetchUser();
    if (auth.isAuthenticated) ojt.fetchPolicy();
    window.addEventListener('ojt:unauthenticated', handleUnauthenticated);
});

onBeforeUnmount(() => {
    window.removeEventListener('ojt:unauthenticated', handleUnauthenticated);
});
</script>

<template>
    <div class="min-h-screen">
        <!-- Desktop sidebar -->
        <aside
            class="fixed inset-y-0 left-0 z-30 hidden w-64 flex-col border-r border-slate-200 bg-white lg:flex dark:border-slate-800 dark:bg-slate-900"
        >
            <RouterLink :to="{ name: 'dashboard' }" class="flex items-center gap-3 px-5 py-5">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-sm">
                    <Clock class="size-5" aria-hidden="true" />
                </span>
                <span>
                    <span class="block text-sm font-bold tracking-tight text-slate-900 dark:text-white">OJT Tracker</span>
                    <span class="block text-xs text-slate-500 dark:text-slate-400">Duty hours log</span>
                </span>
            </RouterLink>

            <NavMenu :groups="navGroups" />

            <div class="border-t border-slate-200 p-3 dark:border-slate-800">
                <div class="flex items-center gap-3 rounded-xl px-2 py-2">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-xs font-bold text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300">
                        {{ initials() }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ auth.user?.name }}</p>
                        <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ auth.user?.email }}</p>
                    </div>
                </div>
                <div class="mt-1 flex items-center gap-1">
                    <button
                        type="button"
                        class="btn btn-ghost btn-sm flex-1"
                        :aria-label="ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                        @click="ui.toggleTheme()"
                    >
                        <Sun v-if="ui.theme === 'dark'" class="size-4" aria-hidden="true" />
                        <Moon v-else class="size-4" aria-hidden="true" />
                        {{ ui.theme === 'dark' ? 'Light' : 'Dark' }} mode
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm" :disabled="signingOut" @click="signOut">
                        <LogOut class="size-4" aria-hidden="true" />
                        Sign out
                    </button>
                </div>
            </div>
        </aside>

        <!-- Mobile drawer -->
        <Teleport to="body">
            <Transition name="drawer">
                <div v-if="mobileOpen" class="fixed inset-0 z-50 lg:hidden">
                    <div class="absolute inset-0 bg-slate-950/50" @click="mobileOpen = false"></div>
                    <div class="relative flex h-full w-72 max-w-[85vw] flex-col bg-white shadow-2xl dark:bg-slate-900">
                        <div class="flex items-center justify-between px-5 py-4">
                            <span class="flex items-center gap-2.5">
                                <span class="flex size-9 items-center justify-center rounded-xl bg-indigo-600 text-white">
                                    <Clock class="size-4" aria-hidden="true" />
                                </span>
                                <span class="text-sm font-bold">OJT Tracker</span>
                            </span>
                            <button
                                type="button"
                                class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                                aria-label="Close navigation"
                                @click="mobileOpen = false"
                            >
                                <X class="size-5" aria-hidden="true" />
                            </button>
                        </div>
                        <NavMenu :groups="navGroups" />
                        <div class="border-t border-slate-200 p-3 dark:border-slate-800">
                            <p class="truncate px-2 text-sm font-semibold">{{ auth.user?.name }}</p>
                            <p class="truncate px-2 text-xs text-slate-500 dark:text-slate-400">{{ auth.user?.email }}</p>
                            <button type="button" class="btn btn-secondary btn-sm mt-3 w-full" :disabled="signingOut" @click="signOut">
                                <LogOut class="size-4" aria-hidden="true" />
                                Sign out
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <div class="lg:pl-64">
            <!-- Mobile header -->
            <header
                class="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6 lg:hidden dark:border-slate-800 dark:bg-slate-900/90"
            >
                <button
                    type="button"
                    class="rounded-xl p-2 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                    aria-label="Open navigation"
                    @click="mobileOpen = true"
                >
                    <Menu class="size-5" aria-hidden="true" />
                </button>
                <span class="flex items-center gap-2 text-sm font-bold">
                    <span class="flex size-8 items-center justify-center rounded-lg bg-indigo-600 text-white">
                        <Clock class="size-4" aria-hidden="true" />
                    </span>
                    OJT Tracker
                </span>
                <button
                    type="button"
                    class="rounded-xl p-2 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                    :aria-label="ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                    @click="ui.toggleTheme()"
                >
                    <Sun v-if="ui.theme === 'dark'" class="size-5" aria-hidden="true" />
                    <Moon v-else class="size-5" aria-hidden="true" />
                </button>
            </header>

            <main class="mx-auto w-full max-w-6xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                <RouterView />
            </main>
        </div>
    </div>
</template>

<style scoped>
.drawer-enter-active,
.drawer-leave-active {
    transition: opacity 0.2s ease;
}
.drawer-enter-from,
.drawer-leave-to {
    opacity: 0;
}
</style>
