<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import {
    Archive,
    CalendarDays,
    Clock,
    FileText,
    History,
    Layers,
    LayoutDashboard,
    LogOut,
    Menu,
    Moon,
    NotebookPen,
    PanelLeftClose,
    PanelLeftOpen,
    Settings,
    Shield,
    ShieldCheck,
    Smartphone,
    Sun,
    UserRound,
    X,
} from '@lucide/vue';
import NavMenu from '@/components/NavMenu.vue';
import AvatarPreviewModal from '@/components/AvatarPreviewModal.vue';
import BrandMark from '@/components/BrandMark.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import GlobalAnnouncementBanner from '@/components/GlobalAnnouncementBanner.vue';
import OfflineBanner from '@/components/OfflineBanner.vue';
import UiSelect from '@/components/UiSelect.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import { adminApi } from '@/services/endpoints';
import { useAuthStore } from '@/stores/auth';
import { useOjtStore } from '@/stores/ojt';
import { useUiStore } from '@/stores/ui';
import { usePwa } from '@/services/pwa';
import { minutesToShort } from '@/utils/format';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ojt = useOjtStore();
const ui = useUiStore();
const pwa = usePwa();

const mobileOpen = ref(false);
const signingOut = ref(false);
const confirmLogoutOpen = ref(false);
const avatarPreviewOpen = ref(false);
const railTooltip = ref(null);
const pendingReviewsCount = ref(0);

const navGroups = computed(() => {
    const groups = [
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

    if (auth.isAdmin) {
        groups.push({
            label: 'Operator',
            items: [
                {
                    name: 'admin',
                    label: 'Admin console',
                    icon: Shield,
                    badge: pendingReviewsCount.value,
                },
            ],
        });
    }

    return groups;
});

async function refreshAdminPendingCount() {
    if (!auth.isAdmin) {
        pendingReviewsCount.value = 0;
        return;
    }
    try {
        const response = await adminApi.overview();
        pendingReviewsCount.value = Number(response.data?.data?.reviews?.pending ?? 0);
    } catch {
        // Non-fatal: AdminPage fetches fresh counts directly.
    }
}

function handleAdminReviewsChanged(event) {
    const next = event?.detail?.pending;
    if (typeof next === 'number' && Number.isFinite(next)) {
        pendingReviewsCount.value = Math.max(0, next);
    } else {
        refreshAdminPendingCount();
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

function openAvatarPreview() {
    if (!auth.user?.avatar_url) return;
    hideRailTooltip();
    mobileOpen.value = false;
    avatarPreviewOpen.value = true;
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

const termOptions = computed(() =>
    ojt.terms.map((term) => ({
        value: term.id,
        label: term.code ? `${term.name} (${term.code})` : term.name,
        hint: `${term.is_archived ? 'Archived · read-only' : term.is_active ? 'Active term' : 'Open term'}${
            typeof term.rendered_minutes === 'number' ? ` · ${minutesToShort(term.rendered_minutes)}` : ''
        }`,
    })),
);

async function switchTerm(termId) {
    if (!termId || Number(termId) === Number(ojt.selectedTermId)) return;
    await ojt.selectTerm(Number(termId));
}

watch(
    () => auth.isAuthenticated,
    (loggedIn) => {
        if (loggedIn) {
            ojt.fetchTerms();
            ojt.fetchPolicy();
        }
    },
);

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
        if (isAdmin) refreshAdminPendingCount();
        else pendingReviewsCount.value = 0;
    },
);

onMounted(() => {
    if (!auth.initialized) auth.fetchUser();
    if (auth.isAuthenticated) {
        ojt.fetchTerms();
        ojt.fetchPolicy();
    }
    if (auth.isAdmin) {
        refreshAdminPendingCount();
    }
    window.addEventListener('ojt:unauthenticated', handleUnauthenticated);
    window.addEventListener('ojt:unverified', handleUnverified);
    window.addEventListener('ojt:suspended', handleSuspended);
    window.addEventListener('ojt:admin-reviews-changed', handleAdminReviewsChanged);
});

onBeforeUnmount(() => {
    window.removeEventListener('ojt:unauthenticated', handleUnauthenticated);
    window.removeEventListener('ojt:unverified', handleUnverified);
    window.removeEventListener('ojt:suspended', handleSuspended);
    window.removeEventListener('ojt:admin-reviews-changed', handleAdminReviewsChanged);
});
</script>

<template>
    <div class="relative min-h-screen bg-bg text-fg">
        <!-- Quiet ambient color behind the page -->
        <div class="pointer-events-none fixed inset-0 z-0 overflow-hidden" aria-hidden="true">
            <div
                class="glow-warm absolute -top-48 right-[-8%] size-[560px] rounded-full opacity-70 blur-3xl"
            ></div>
            <div
                class="glow-cool absolute bottom-[-22%] left-[22%] size-[520px] rounded-full opacity-60 blur-3xl"
            ></div>
        </div>

        <!-- Desktop sidebar -->
        <aside
            id="desktop-sidebar"
            class="fixed inset-y-0 left-0 z-30 hidden flex-col overflow-hidden border-r border-line bg-bg/80 backdrop-blur-xl transition-[width] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] lg:flex"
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
                    :to="{ name: 'dashboard' }"
                    class="group flex min-w-0 items-center gap-3"
                    :aria-label="ui.sidebarCollapsed ? 'OJT Tracker dashboard' : undefined"
                    @pointerenter="showRailTooltip('OJT Tracker', $event)"
                    @pointerleave="hideRailTooltip"
                    @focus="showRailTooltip('OJT Tracker', $event)"
                    @blur="hideRailTooltip"
                >
                    <BrandMark class="size-10 shrink-0 transition duration-300 group-hover:scale-105" />
                    <span v-if="!ui.sidebarCollapsed" class="min-w-0">
                        <span class="block truncate text-[15px] leading-tight font-medium tracking-[-0.025em] text-fg">
                            OJT Tracker
                        </span>
                        <span class="mt-0.5 block truncate text-xs text-sub">Duty hours log</span>
                    </span>
                </RouterLink>
                <button
                    type="button"
                    class="icon-btn shrink-0"
                    :aria-label="ui.sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                    :aria-expanded="!ui.sidebarCollapsed"
                    aria-controls="desktop-sidebar"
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

            <div v-if="ojt.terms.length" class="border-b border-line/60" :class="ui.sidebarCollapsed ? 'px-3 py-2.5 flex justify-center' : 'px-4 py-3'">
                <RouterLink
                    v-if="ui.sidebarCollapsed"
                    :to="{ name: 'settings' }"
                    class="icon-btn relative"
                    :aria-label="`Term: ${ojt.currentTerm?.name || 'OJT Term'} (${ojt.isViewingArchived ? 'Archived' : 'Active'})`"
                    @pointerenter="
                        showRailTooltip(
                            `${ojt.currentTerm?.name || 'OJT Term'}${ojt.isViewingArchived ? ' · Archived' : ''}`,
                            $event,
                        )
                    "
                    @pointerleave="hideRailTooltip"
                    @focus="
                        showRailTooltip(
                            `${ojt.currentTerm?.name || 'OJT Term'}${ojt.isViewingArchived ? ' · Archived' : ''}`,
                            $event,
                        )
                    "
                    @blur="hideRailTooltip"
                >
                    <Archive v-if="ojt.isViewingArchived" class="size-4 text-warning" aria-hidden="true" />
                    <Layers v-else class="size-4" aria-hidden="true" />
                </RouterLink>
                <div v-else class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2 px-1">
                        <span class="text-[10.5px] font-medium tracking-[0.12em] text-mute uppercase">OJT Term</span>
                        <span
                            v-if="ojt.isViewingArchived"
                            class="rounded-full bg-warning-soft px-2 py-0.5 text-[10px] font-medium text-warning"
                        >
                            Archived
                        </span>
                    </div>
                    <UiSelect
                        :model-value="ojt.currentTerm?.id ?? ''"
                        :options="termOptions"
                        size="sm"
                        placeholder="Select term"
                        @update:model-value="switchTerm"
                    />
                </div>
            </div>

            <NavMenu
                :groups="navGroups"
                :collapsed="ui.sidebarCollapsed"
                @tooltip-show="showRailTooltip"
                @tooltip-hide="hideRailTooltip"
            />

            <div class="border-t border-line" :class="ui.sidebarCollapsed ? 'p-3' : 'p-4'">
                <div
                    class="flex items-center"
                    :class="ui.sidebarCollapsed ? 'justify-center py-1' : 'gap-3 px-2 py-1.5'"
                    :tabindex="ui.sidebarCollapsed && !auth.user?.avatar_url ? 0 : undefined"
                    :aria-label="ui.sidebarCollapsed && !auth.user?.avatar_url && auth.user?.name ? `${auth.user.name} (${auth.user.email})` : undefined"
                    @pointerenter="
                        showRailTooltip(
                            auth.user?.name ? `${auth.user.name}${auth.user?.email ? ` · ${auth.user.email}` : ''}` : 'Account',
                            $event,
                        )
                    "
                    @pointerleave="hideRailTooltip"
                    @focus="
                        showRailTooltip(
                            auth.user?.name ? `${auth.user.name}${auth.user?.email ? ` · ${auth.user.email}` : ''}` : 'Account',
                            $event,
                        )
                    "
                    @blur="hideRailTooltip"
                >
                    <button
                        v-if="auth.user?.avatar_url"
                        type="button"
                        class="shrink-0 cursor-zoom-in rounded-full transition hover:ring-2 hover:ring-fg/25 focus-visible:outline-none"
                        aria-label="View larger profile photo"
                        @click="openAvatarPreview"
                        @focus="
                            showRailTooltip(
                                auth.user?.name ? `${auth.user.name}${auth.user?.email ? ` · ${auth.user.email}` : ''}` : 'Account',
                                $event,
                            )
                        "
                        @blur="hideRailTooltip"
                    >
                        <UserAvatar :name="auth.user?.name" :src="auth.user?.avatar_url" class="size-9 text-xs" />
                    </button>
                    <UserAvatar v-else :name="auth.user?.name" :src="auth.user?.avatar_url" class="size-9 text-xs" />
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
                    <button
                        v-if="pwa.canInstall"
                        type="button"
                        class="btn btn-primary"
                        :class="ui.sidebarCollapsed ? 'size-9 !min-h-0 !p-0' : 'btn-sm col-span-2 w-full'"
                        :disabled="pwa.installing"
                        :aria-label="ui.sidebarCollapsed ? 'Install app' : undefined"
                        @click="pwa.promptInstall()"
                        @pointerenter="showRailTooltip('Install app', $event)"
                        @pointerleave="hideRailTooltip"
                        @focus="showRailTooltip('Install app', $event)"
                        @blur="hideRailTooltip"
                    >
                        <Smartphone class="size-4" aria-hidden="true" />
                        <span v-if="!ui.sidebarCollapsed">Install app</span>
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
                        <div class="flex items-center justify-between px-5 py-5">
                            <span class="flex items-center gap-3">
                                <BrandMark class="size-9 shrink-0" />
                                <span class="text-[15px] font-medium tracking-[-0.025em]">OJT Tracker</span>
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
                        <div v-if="ojt.terms.length" class="border-y border-line/60 px-4 py-3">
                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                <span class="text-[10.5px] font-medium tracking-[0.12em] text-mute uppercase">OJT Term</span>
                                <span
                                    v-if="ojt.isViewingArchived"
                                    class="rounded-full bg-warning-soft px-2 py-0.5 text-[10px] font-medium text-warning"
                                >
                                    Archived
                                </span>
                            </div>
                            <UiSelect
                                :model-value="ojt.currentTerm?.id ?? ''"
                                :options="termOptions"
                                size="sm"
                                placeholder="Select term"
                                @update:model-value="switchTerm"
                            />
                        </div>
                        <NavMenu :groups="navGroups" />
                        <div class="border-t border-line p-4">
                            <div class="flex items-center gap-3 px-1">
                                <button
                                    v-if="auth.user?.avatar_url"
                                    type="button"
                                    class="shrink-0 cursor-zoom-in rounded-full transition hover:ring-2 hover:ring-fg/25 focus-visible:outline-none"
                                    aria-label="View larger profile photo"
                                    @click="openAvatarPreview"
                                >
                                    <UserAvatar :name="auth.user?.name" :src="auth.user?.avatar_url" class="size-9 text-xs" />
                                </button>
                                <UserAvatar v-else :name="auth.user?.name" :src="auth.user?.avatar_url" class="size-9 text-xs" />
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
                                <button
                                    v-if="pwa.canInstall"
                                    type="button"
                                    class="btn btn-primary btn-sm col-span-2 w-full"
                                    :disabled="pwa.installing"
                                    @click="pwa.promptInstall()"
                                >
                                    <Smartphone class="size-3.5" aria-hidden="true" />
                                    Install app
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
                <button type="button" class="icon-btn" aria-label="Open navigation" @click="mobileOpen = true">
                    <Menu class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                </button>
                <span class="flex items-center gap-2.5">
                    <BrandMark class="size-7 shrink-0" />
                    <span class="text-sm font-medium tracking-[-0.02em]">OJT Tracker</span>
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
                <GlobalAnnouncementBanner scope="app" class="mb-4" />
                <div
                    v-if="ojt.isViewingArchived"
                    class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-[18px] border border-warning/30 bg-warning-soft/75 px-4 py-3 text-sm text-fg"
                    role="status"
                >
                    <div class="flex items-center gap-2.5">
                        <Archive class="size-4 shrink-0 text-warning" aria-hidden="true" />
                        <span>
                            Viewing archived term <strong class="font-medium">{{ ojt.currentTerm?.name }}</strong> — all duty records and settings are read-only.
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            v-if="ojt.activeTerm"
                            type="button"
                            class="btn btn-secondary btn-sm"
                            @click="switchTerm(ojt.activeTerm.id)"
                        >
                            Switch to {{ ojt.activeTerm.name }}
                        </button>
                        <RouterLink :to="{ name: 'settings' }" class="btn btn-primary btn-sm">
                            Manage terms
                        </RouterLink>
                    </div>
                </div>
                <RouterView :key="`${String(route.name || route.path)}:${ojt.termSwitchCount}`" />
            </main>
        </div>

        <ConfirmDialog
            v-model="confirmLogoutOpen"
            title="Sign out?"
            :message="
                auth.user
                    ? `You are signed in as ${auth.user.email}. Your session will end and you will need to sign in again to record duty time.`
                    : 'Your session will end and you will need to sign in again.'
            "
            confirm-label="Sign out"
            cancel-label="Stay signed in"
            tone="primary"
            :icon="LogOut"
            :loading="signingOut"
            @confirm="signOut"
        />

        <AvatarPreviewModal
            v-model="avatarPreviewOpen"
            :src="auth.user?.avatar_url"
            :name="auth.user?.name"
            :email="auth.user?.email"
            :manage-to="route.name === 'profile' ? '' : '/profile'"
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
