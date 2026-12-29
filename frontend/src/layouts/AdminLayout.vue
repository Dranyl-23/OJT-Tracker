<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import {
    Activity,
    ArrowLeftRight,
    LayoutDashboard,
    LogOut,
    Menu,
    MessageSquareHeart,
    Moon,
    PanelLeftClose,
    PanelLeftOpen,
    ScrollText,
    Shield,
    Sun,
    Users,
    X,
} from '@lucide/vue';
import BrandMark from '@/components/BrandMark.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import NavMenu from '@/components/NavMenu.vue';
import OfflineBanner from '@/components/OfflineBanner.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import { adminApi } from '@/services/endpoints';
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
const confirmLogoutOpen = ref(false);
const railTooltip = ref(null);
const pendingReviewsCount = ref(0);
const failedJobsCount = ref(0);

const navGroups = computed(() => [
    {
        label: 'Console',
        items: [
            { name: 'admin', label: 'Overview', icon: LayoutDashboard },
            {
                name: 'admin-reviews',
                label: 'Reviews',
                icon: MessageSquareHeart,
                badge: pendingReviewsCount.value,
            },
            { name: 'admin-users', label: 'Users', icon: Users },
        ],
    },
    {
        label: 'Operations',
        items: [
            {
                name: 'admin-system',
                label: 'System & jobs',
                icon: Activity,
                badge: failedJobsCount.value,
            },
            { name: 'admin-audit', label: 'Global audit', icon: ScrollText },
        ],
    },
]);

async function refreshAdminBadges() {
    if (!auth.isAdmin) {
        pendingReviewsCount.value = 0;
        failedJobsCount.value = 0;
        return;
    }
    try {
        const response = await adminApi.overview();
        const data = response.data?.data || {};
        pendingReviewsCount.value = Number(data.reviews?.pending ?? 0);
        failedJobsCount.value = Number(data.system?.failed_jobs ?? 0);
    } catch {
        // Non-fatal; individual views surface their own errors.
    }
}

function handleReviewsChanged(event) {
    const next = event?.detail?.pending;
    if (typeof next === 'number' && Number.isFinite(next)) {
        pendingReviewsCount.value = Math.max(0, next);
    } else {
        refreshAdminBadges();
    }
}

function handleSystemChanged(event) {
    const nextFailed = event?.detail?.failedJobs;
    if (typeof nextFailed === 'number' && Number.isFinite(nextFailed)) {
        failedJobsCount.value = Math.max(0, nextFailed);
    } else {
        refreshAdminBadges();
    }
}

function handleUnauthenticated() {
    auth.clear();
    ojt.clear();
    if (route.meta.requiresAuth) {
        router.replace({ name: 'login', query: { redirect: route.fullPath } });
    }
}

function handleSuspended(event) {
    auth.clear();
    ojt.clear();
    ui.error(event?.detail?.message || 'This account has been suspended. Please contact the administrator.');
    router.replace({ name: 'login' });
}

async function handleUnverified() {
    await auth.fetchUser();
    if (auth.mustVerifyEmail && route.name !== 'verify-email') {
        router.replace({ name: 'verify-email' });
    }
}

async function signOut() {
    if (signingOut.value) return;
    signingOut.value = true;
    try {
        await auth.logout();
        ojt.clear();
        confirmLogoutOpen.value = false;
        router.replace({ name: 'login' });
        ui.success('You have been signed out.');
    } finally {
        signingOut.value = false;
    }
}

function requestSignOut() {
    mobileOpen.value = false;
    confirmLogoutOpen.value = true;
}

function showRailTooltip(label, event) {
    if (!ui.sidebarCollapsed || !label) return;
    const el = event?.currentTarget;
    if (!(el instanceof Element)) return;
    const rect = el.getBoundingClientRect();
    const sidebarRight = el.closest('aside')?.getBoundingClientRect().right ?? rect.right;
    railTooltip.value = {
        label,
        left: Math.max(rect.right + 12, sidebarRight + 10),
        top: rect.top + rect.height / 2,
    };
}

function hideRailTooltip() {
    railTooltip.value = null;
}

function toggleDesktopSidebar() {
    hideRailTooltip();
    ui.toggleSidebar();
}

watch(
    () => route.fullPath,
    () => {
        mobileOpen.value = false;
        hideRailTooltip();
    },
);

watch(
    () => ui.sidebarCollapsed,
    () => {
        hideRailTooltip();
    },
);

watch(
    () => auth.isAdmin,
    (isAdmin) => {
        if (isAdmin) refreshAdminBadges();
        else {
            pendingReviewsCount.value = 0;
            failedJobsCount.value = 0;
        }
    },
);

onMounted(() => {
    if (!auth.initialized) auth.fetchUser();
    if (auth.isAdmin) refreshAdminBadges();
    window.addEventListener('ojt:unauthenticated', handleUnauthenticated);
    window.addEventListener('ojt:unverified', handleUnverified);
    window.addEventListener('ojt:suspended', handleSuspended);
    window.addEventListener('ojt:admin-reviews-changed', handleReviewsChanged);
    window.addEventListener('ojt:admin-system-changed', handleSystemChanged);
});

onBeforeUnmount(() => {
    window.removeEventListener('ojt:unauthenticated', handleUnauthenticated);
    window.removeEventListener('ojt:unverified', handleUnverified);
    window.removeEventListener('ojt:suspended', handleSuspended);
    window.removeEventListener('ojt:admin-reviews-changed', handleReviewsChanged);
    window.removeEventListener('ojt:admin-system-changed', handleSystemChanged);
});
</script>

<template>
    <div class="relative min-h-screen bg-bg text-fg">
        <!-- Subtle ambient glow -->
        <div class="pointer-events-none fixed inset-0 z-0 overflow-hidden" aria-hidden="true">
            <div class="glow-cool absolute -top-48 right-[-8%] size-[540px] rounded-full opacity-65 blur-3xl"></div>
            <div class="glow-warm absolute bottom-[-22%] left-[22%] size-[500px] rounded-full opacity-55 blur-3xl"></div>
        </div>

        <!-- Desktop Admin sidebar -->
        <aside
            id="admin-desktop-sidebar"
            class="fixed inset-y-0 left-0 z-30 hidden flex-col overflow-hidden border-r border-line bg-bg/85 backdrop-blur-xl transition-[width] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] lg:flex"
            :class="ui.sidebarCollapsed ? 'w-[80px]' : 'w-[268px]'"
        >
            <div
                class="flex border-b border-line/60"
                :class="
                    ui.sidebarCollapsed
                        ? 'flex-col items-center gap-2.5 px-3 pt-5 pb-3.5'
                        : 'items-center justify-between gap-2 px-5 pt-6 pb-4'
                "
            >
                <RouterLink
                    :to="{ name: 'admin' }"
                    class="group flex min-w-0 items-center gap-3"
                    :aria-label="ui.sidebarCollapsed ? 'OJT Tracker Admin Console' : undefined"
                    @pointerenter="showRailTooltip('Admin Console', $event)"
                    @pointerleave="hideRailTooltip"
                    @focus="showRailTooltip('Admin Console', $event)"
                    @blur="hideRailTooltip"
                >
                    <BrandMark class="size-10 shrink-0 transition duration-300 group-hover:scale-105" />
                    <span v-if="!ui.sidebarCollapsed" class="min-w-0">
                        <span class="flex items-center gap-1.5">
                            <span class="truncate text-[15px] leading-tight font-medium tracking-[-0.025em] text-fg">
                                OJT Tracker
                            </span>
                        </span>
                        <span class="mt-0.5 inline-flex items-center gap-1 text-[11px] font-medium text-accent">
                            <Shield class="size-3" :stroke-width="2" aria-hidden="true" />
                            Admin Console
                        </span>
                    </span>
                </RouterLink>
                <button
                    type="button"
                    class="icon-btn shrink-0"
                    :aria-label="ui.sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                    :aria-expanded="!ui.sidebarCollapsed"
                    aria-controls="admin-desktop-sidebar"
                    @click="toggleDesktopSidebar"
                    @pointerenter="showRailTooltip('Expand sidebar', $event)"
                    @pointerleave="hideRailTooltip"
                    @focus="showRailTooltip('Expand sidebar', $event)"
                    @blur="hideRailTooltip"
                >
                    <PanelLeftOpen
                        v-if="ui.sidebarCollapsed"
                        class="size-[17px]"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                    <PanelLeftClose v-else class="size-[17px]" :stroke-width="1.75" aria-hidden="true" />
                </button>
            </div>

            <NavMenu
                :groups="navGroups"
                :collapsed="ui.sidebarCollapsed"
                @tooltip-show="showRailTooltip"
                @tooltip-hide="hideRailTooltip"
            />

            <div class="border-t border-line" :class="ui.sidebarCollapsed ? 'p-3' : 'p-4'">
                <!-- 1-click switch to Student app -->
                <RouterLink
                    :to="{ name: 'dashboard' }"
                    class="btn btn-secondary mb-3"
                    :class="ui.sidebarCollapsed ? 'mx-auto flex size-9 !min-h-0 !p-0' : 'btn-sm w-full justify-between'"
                    :aria-label="ui.sidebarCollapsed ? 'Switch to Student app' : undefined"
                    @pointerenter="showRailTooltip('Switch to Student app', $event)"
                    @pointerleave="hideRailTooltip"
                    @focus="showRailTooltip('Switch to Student app', $event)"
                    @blur="hideRailTooltip"
                >
                    <span v-if="!ui.sidebarCollapsed">Student app</span>
                    <ArrowLeftRight class="size-3.5 shrink-0" aria-hidden="true" />
                </RouterLink>

                <div
                    class="flex items-center"
                    :class="ui.sidebarCollapsed ? 'justify-center py-1' : 'gap-3 px-2 py-1.5'"
                    :tabindex="ui.sidebarCollapsed ? 0 : undefined"
                    @pointerenter="
                        showRailTooltip(
                            auth.user?.name ? `${auth.user.name} · Admin` : 'Admin account',
                            $event,
                        )
                    "
                    @pointerleave="hideRailTooltip"
                    @focus="
                        showRailTooltip(
                            auth.user?.name ? `${auth.user.name} · Admin` : 'Admin account',
                            $event,
                        )
                    "
                    @blur="hideRailTooltip"
                >
                    <UserAvatar :name="auth.user?.name" :src="auth.user?.avatar_url" class="size-9 text-xs" />
                    <div v-if="!ui.sidebarCollapsed" class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-fg">{{ auth.user?.name }}</p>
                        <p class="truncate text-xs text-sub">{{ auth.user?.email }}</p>
                    </div>
                </div>

                <div
                    class="mt-3"
                    :class="ui.sidebarCollapsed ? 'flex flex-col items-center gap-2' : 'grid grid-cols-2 gap-2'"
                >
                    <button
                        type="button"
                        class="btn btn-secondary"
                        :class="ui.sidebarCollapsed ? 'size-9 !min-h-0 !p-0' : 'btn-sm w-full'"
                        :aria-label="ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                        @click="ui.toggleTheme($event)"
                        @pointerenter="
                            showRailTooltip(ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme', $event)
                        "
                        @pointerleave="hideRailTooltip"
                        @focus="
                            showRailTooltip(ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme', $event)
                        "
                        @blur="hideRailTooltip"
                    >
                        <Sun v-if="ui.theme === 'dark'" class="size-4" aria-hidden="true" />
                        <Moon v-else class="size-4" aria-hidden="true" />
                        <span v-if="!ui.sidebarCollapsed">{{ ui.theme === 'dark' ? 'Light' : 'Dark' }}</span>
                    </button>
                    <button
                        type="button"
                        class="btn btn-secondary"
                        :class="ui.sidebarCollapsed ? 'size-9 !min-h-0 !p-0' : 'btn-sm w-full'"
                        :disabled="signingOut"
                        :aria-label="ui.sidebarCollapsed ? 'Sign out' : undefined"
                        @click="requestSignOut"
                        @pointerenter="showRailTooltip('Sign out', $event)"
                        @pointerleave="hideRailTooltip"
                        @focus="showRailTooltip('Sign out', $event)"
                        @blur="hideRailTooltip"
                    >
                        <LogOut class="size-4" aria-hidden="true" />
                        <span v-if="!ui.sidebarCollapsed">Sign out</span>
                    </button>
                </div>
            </div>
        </aside>

        <!-- Collapsed sidebar floating tooltip -->
        <Teleport to="body">
            <div
                v-if="railTooltip && ui.sidebarCollapsed"
                role="tooltip"
                class="pointer-events-none fixed z-50 -translate-y-1/2 rounded-full border border-line bg-btn px-3 py-1.5 text-xs font-medium whitespace-nowrap text-btn-fg shadow-[var(--float-shadow)]"
                :style="{ left: `${railTooltip.left}px`, top: `${railTooltip.top}px` }"
            >
                {{ railTooltip.label }}
            </div>
        </Teleport>

        <!-- Mobile drawer -->
        <Teleport to="body">
            <Transition name="drawer">
                <div v-if="mobileOpen" class="fixed inset-0 z-50 lg:hidden">
                    <div class="absolute inset-0 bg-black/45 backdrop-blur-sm dark:bg-black/70" @click="mobileOpen = false"></div>
                    <div
                        class="safe-bottom relative flex h-full w-[300px] max-w-[86vw] flex-col border-r border-line bg-bg text-fg shadow-[var(--float-shadow)]"
                    >
                        <div class="flex items-center justify-between border-b border-line/60 px-5 py-4">
                            <span class="flex items-center gap-3">
                                <BrandMark class="size-9 shrink-0" />
                                <span class="min-w-0">
                                    <span class="block text-[15px] leading-tight font-medium tracking-[-0.025em]">OJT Tracker</span>
                                    <span class="mt-0.5 inline-flex items-center gap-1 text-[11px] font-medium text-accent">
                                        <Shield class="size-3" :stroke-width="2" aria-hidden="true" />
                                        Admin Console
                                    </span>
                                </span>
                            </span>
                            <button
                                type="button"
                                class="flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-full text-sub transition hover:bg-surface hover:text-fg"
                                aria-label="Close navigation"
                                @click="mobileOpen = false"
                            >
                                <X class="size-5" :stroke-width="1.75" aria-hidden="true" />
                            </button>
                        </div>

                        <NavMenu :groups="navGroups" />

                        <div class="border-t border-line p-4">
                            <RouterLink
                                :to="{ name: 'dashboard' }"
                                class="btn btn-secondary btn-sm mb-3 w-full justify-between"
                                @click="mobileOpen = false"
                            >
                                <span>Student app</span>
                                <ArrowLeftRight class="size-3.5" aria-hidden="true" />
                            </RouterLink>

                            <div class="flex items-center gap-3 px-1">
                                <UserAvatar :name="auth.user?.name" :src="auth.user?.avatar_url" class="size-9 text-xs" />
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium">{{ auth.user?.name }}</p>
                                    <p class="truncate text-xs text-sub">{{ auth.user?.email }}</p>
                                </div>
                            </div>
                            <div class="mt-4 grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    class="btn btn-secondary btn-sm w-full"
                                    :aria-label="ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                                    @click="ui.toggleTheme($event)"
                                >
                                    <Sun v-if="ui.theme === 'dark'" class="size-3.5" aria-hidden="true" />
                                    <Moon v-else class="size-3.5" aria-hidden="true" />
                                    {{ ui.theme === 'dark' ? 'Light' : 'Dark' }}
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-secondary btn-sm w-full"
                                    :disabled="signingOut"
                                    @click="requestSignOut"
                                >
                                    <LogOut class="size-3.5" aria-hidden="true" />
                                    Sign out
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <div
            class="relative z-10 transition-[padding] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]"
            :class="ui.sidebarCollapsed ? 'lg:pl-[80px]' : 'lg:pl-[268px]'"
        >
            <!-- Mobile header -->
            <header
                class="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-line bg-bg/85 px-4 backdrop-blur-xl sm:px-6 lg:hidden"
            >
                <button type="button" class="icon-btn" aria-label="Open admin navigation" @click="mobileOpen = true">
                    <Menu class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                </button>
                <span class="flex items-center gap-2">
                    <BrandMark class="size-7 shrink-0" />
                    <span class="text-sm font-medium tracking-[-0.02em]">Admin Console</span>
                </span>
                <button
                    type="button"
                    class="icon-btn"
                    :aria-label="ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                    @click="ui.toggleTheme($event)"
                >
                    <Sun v-if="ui.theme === 'dark'" class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                    <Moon v-else class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                </button>
            </header>

            <main class="mx-auto w-full max-w-[1680px] px-4 py-5 sm:px-6 lg:px-7 lg:py-6 2xl:px-8">
                <OfflineBanner variant="app" class="mb-4" />
                <RouterView />
            </main>
        </div>

        <ConfirmDialog
            v-model="confirmLogoutOpen"
            title="Sign out?"
            :message="
                auth.user
                    ? `You are signed in as ${auth.user.email}. Your operator session will end.`
                    : 'Your operator session will end.'
            "
            confirm-label="Sign out"
            cancel-label="Stay signed in"
            tone="primary"
            :icon="LogOut"
            :loading="signingOut"
            @confirm="signOut"
        />
    </div>
</template>

<style scoped>
.drawer-enter-active,
.drawer-leave-active {
    transition: opacity 0.22s ease;
}
.drawer-enter-active > div:last-child,
.drawer-leave-active > div:last-child {
    transition: transform 0.26s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.drawer-enter-from,
.drawer-leave-to {
    opacity: 0;
}
.drawer-enter-from > div:last-child,
.drawer-leave-to > div:last-child {
    transform: translateX(-100%);
}
</style>
