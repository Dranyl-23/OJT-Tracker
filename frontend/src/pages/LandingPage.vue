<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import {
    Clock,
    FileText,
    Moon,
    NotebookPen,
    Plus,
    Star,
    Sun,
    Timer,
} from '@lucide/vue';
import walkthroughPoster from '@/assets/images/walkthrough-poster.jpg';
import walkthroughVideo from '@/assets/video/Version2.mp4';
import BrandMark from '@/components/BrandMark.vue';
import GlobalAnnouncementBanner from '@/components/GlobalAnnouncementBanner.vue';
import OfflineBanner from '@/components/OfflineBanner.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import { useLandingMotion } from '@/composables/useLandingMotion';
import { reviewsApi } from '@/services/endpoints';
import { usePwa } from '@/services/pwa';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ui = useUiStore();
const pwa = usePwa();

const landingRootRef = ref(null);
const heroFrameRef = ref(null);
const showcaseFrameRef = ref(null);
const progressBarRef = ref(null);
const securityBandRef = ref(null);
const footerBandRef = ref(null);

const motion = useLandingMotion({
    rootRef: landingRootRef,
    heroFrameRef,
    showcaseFrameRef,
    progressRef: progressBarRef,
    darkBandRefs: [securityBandRef, footerBandRef],
});

const publicReviews = ref([]);
const reviewsMeta = ref({ count: 0, average_rating: null });
const activeFeature = ref(0);
const openFaq = ref(0);
const year = new Date().getFullYear();

const walkthroughVideoRef = ref(null);
const activeChapterIndex = ref(0);
let walkthroughObserver = null;
let walkthroughInView = false;
let audioUnlocked = false;
let pendingAudioUnlock = false;

const walkthroughChapters = [
    { num: '01', timeLabel: '0:00', start: 0, label: 'The cutoff problem' },
    { num: '02', timeLabel: '0:10', start: 10.2, label: 'Prior hours carry-over' },
    { num: '03', timeLabel: '0:18', start: 18.3, label: 'Clock & 486h ring' },
    { num: '04', timeLabel: '0:28', start: 28.1, label: '15-day PH DTR PDF' },
    { num: '05', timeLabel: '0:38', start: 38.1, label: 'Supervisor sign-off' },
    { num: '06', timeLabel: '0:47', start: 46.9, label: 'Reviews & free start' },
];

function detachAudioUnlockListeners() {
    if (!pendingAudioUnlock) return;
    pendingAudioUnlock = false;
    window.removeEventListener('click', handleFirstInteraction, true);
    window.removeEventListener('keydown', handleFirstInteraction, true);
}

function attachAudioUnlockListeners() {
    if (pendingAudioUnlock) return;
    pendingAudioUnlock = true;
    window.addEventListener('click', handleFirstInteraction, { capture: true, passive: true });
    window.addEventListener('keydown', handleFirstInteraction, { capture: true, passive: true });
}

function handleFirstInteraction() {
    audioUnlocked = true;
    const el = walkthroughVideoRef.value;
    if (!el || !walkthroughInView || document.hidden) {
        detachAudioUnlockListeners();
        return;
    }
    el.muted = false;
    el.defaultMuted = false;
    el.volume = 1;
    const p = el.play();
    if (p && typeof p.then === 'function') {
        p.then(() => {
            detachAudioUnlockListeners();
        }).catch(() => {
            el.muted = true;
            el.defaultMuted = true;
        });
    } else {
        detachAudioUnlockListeners();
    }
}

async function playWalkthrough(preferUnmuted = true) {
    const el = walkthroughVideoRef.value;
    if (!el) return;

    if (preferUnmuted) {
        el.muted = false;
        el.defaultMuted = false;
        el.volume = 1;
        try {
            await el.play();
            audioUnlocked = true;
            detachAudioUnlockListeners();
            return;
        } catch {
            // Browsers block unmuted autoplay before the first user interaction on the tab;
            // start muted immediately so playback never stalls, then unmute on first interaction.
        }
    }

    el.muted = true;
    el.defaultMuted = true;
    attachAudioUnlockListeners();
    try {
        await el.play();
    } catch {
        // Ignore if playback cannot start while off-screen or backgrounded.
    }
}

function handleVisibilityChange() {
    const el = walkthroughVideoRef.value;
    if (!el) return;
    if (document.hidden) {
        el.pause();
    } else if (walkthroughInView) {
        playWalkthrough(true);
    }
}

function jumpToWalkthrough(event) {
    event?.preventDefault();
    audioUnlocked = true;
    detachAudioUnlockListeners();
    const el = walkthroughVideoRef.value;
    if (el) {
        el.muted = false;
        el.defaultMuted = false;
        el.volume = 1;
        const p = el.play();
        if (p && typeof p.catch === 'function') p.catch(() => {});
    }
    motion.scrollToSelector('#walkthrough');
}

function jumpToChapter(startSeconds) {
    audioUnlocked = true;
    detachAudioUnlockListeners();
    const el = walkthroughVideoRef.value;
    if (!el) return;
    const seekAndPlay = () => {
        el.currentTime = startSeconds;
        playWalkthrough(true);
    };
    if (el.readyState >= 1) {
        seekAndPlay();
    } else {
        el.addEventListener('loadedmetadata', seekAndPlay, { once: true });
        el.load();
    }
}

function onWalkthroughTimeUpdate() {
    const el = walkthroughVideoRef.value;
    if (!el) return;
    const t = el.currentTime || 0;
    let idx = 0;
    for (let i = walkthroughChapters.length - 1; i >= 0; i -= 1) {
        if (t >= walkthroughChapters[i].start - 0.15) {
            idx = i;
            break;
        }
    }
    if (activeChapterIndex.value !== idx) {
        activeChapterIndex.value = idx;
    }
}

const STAGGER_CLASSES = ['', 'st-d1', 'st-d2', 'st-d3', 'st-d4', 'st-d5'];
function staggerClass(idx) {
    return STAGGER_CLASSES[Math.min(idx, STAGGER_CLASSES.length - 1)];
}

function jumpTo(selector, event) {
    event?.preventDefault();
    motion.scrollToSelector(selector);
}

const primaryCta = computed(() =>
    auth.isAuthenticated
        ? auth.isAdmin
            ? { to: { name: 'admin' }, label: 'Open Admin Console', shortLabel: 'Admin Console' }
            : { to: { name: 'dashboard' }, label: 'Open dashboard', shortLabel: 'Dashboard' }
        : { to: { name: 'register' }, label: 'Create account', shortLabel: 'Create account' },
);

// Illustrative live clock for the hero dashboard preview only (not real user data).
const elapsed = ref(4 * 3600 + 12 * 60 + 36);
const clock = computed(() => {
    const h = String(Math.floor(elapsed.value / 3600)).padStart(2, '0');
    const m = String(Math.floor((elapsed.value % 3600) / 60)).padStart(2, '0');
    const s = String(elapsed.value % 60).padStart(2, '0');
    return `${h}:${m}:${s}`;
});
let tickTimer = null;

const previewSessions = [
    { date: 'Dec 29', range: '08:02 AM – 05:04 PM', rendered: '8h 00m', status: 'Verified', tone: 'verified' },
    { date: 'Dec 28', range: '08:00 AM – 05:00 PM', rendered: '8h 00m', status: 'Verified', tone: 'verified' },
    { date: 'Dec 27', range: '08:30 AM – 05:00 PM', rendered: '7h 30m', status: 'Self-corrected', tone: 'corrected' },
];

const features = [
    {
        id: 'clock',
        num: '01',
        title: 'Server-timestamped Time In & breaks',
        badge: null,
        summary:
            'Tap once to start duty, log breaks, and Time Out. Every duration is calculated in integer minutes on the backend — never by error-prone browser timers or manual spreadsheets.',
    },
    {
        id: 'verify',
        num: '02',
        title: 'Zero-login Supervisor DTR verification',
        badge: 'New',
        summary:
            'Share a revocable, expiring link for any 15-day cutoff. Your host supervisor or OJT adviser opens it on any phone or desktop, reviews your AM/PM DTR and activities, and signs off without creating an account.',
    },
    {
        id: 'pdfs',
        num: '03',
        title: 'One-click PH DTR & Weekly Narrative PDFs',
        badge: null,
        summary:
            'Export print-ready Philippine AM/PM Daily Time Records, Weekly Narrative Journals, combined packets, or UTF-8 CSV sheets — complete with digital supervisor verification stamps.',
    },
    {
        id: 'policies',
        num: '04',
        title: 'Versioned OJT policies & multi-term archiving',
        badge: null,
        summary:
            'Schedule or required hours changed mid-internship? Settings save as immutable versions so past attendance keeps its original rules, and finished practicums archive read-only.',
    },
    {
        id: 'audit',
        num: '05',
        title: 'Daily activity logs & append-only audit trail',
        badge: null,
        summary:
            'Jot down tasks right inside the Time Out modal, request self-review corrections with preserved snapshots, and review every login, punch, sign-off, and export chronologically.',
    },
];

const privacyPillars = [
    {
        num: '01',
        title: 'Private by default',
        body: 'Every duty punch, break, activity entry, and avatar is strictly scoped to your account — no public profiles or shared spreadsheets.',
    },
    {
        num: '02',
        title: 'Tamper-evident sign-off',
        body: 'Supervisor links hash the exact covered records. Editing any verified session afterward automatically resets it to unverified until re-approved.',
    },
    {
        num: '03',
        title: 'Immutable UTC records',
        body: 'All timestamps are stamped and stored in UTC, rendered in your configured timezone, and logged in an append-only audit trail.',
    },
];

const infraCards = [
    {
        title: 'PH DTR & Narrative PDFs',
        desc: '15-day cutoff presets, honest AM/PM columns, trainee & supervisor sign-off blocks, and weekly grouped accomplishments.',
    },
    {
        title: 'Multi-Term Archiving',
        desc: 'Separate Practicum 1 and Practicum 2 cleanly — switching terms isolates totals, projections, calendars, and exports.',
    },
    {
        title: 'Calendar Overrides',
        desc: 'Mark holidays, suspended workdays, and leaves so projected completion dates automatically skip non-duty days.',
    },
    {
        title: 'Installable Offline-Safe PWA',
        desc: 'Install straight to your phone or desktop home screen with clear offline indicators while keeping punches server-authoritative.',
    },
];

const metrics = [
    { value: '100%', label: 'Authoritative duration math computed server-side in integer minutes' },
    { value: '4', label: 'Ready-to-submit export formats: PH DTR, Narrative, Combined PDF, and CSV' },
    { value: '0', label: 'Accounts required for host supervisors or advisers to review & sign off' },
];

const faqs = [
    {
        q: 'Does my host supervisor or OJT adviser need an account to verify my DTR?',
        a: 'No. From Reports, generate a revocable, time-limited verification link for any cutoff range and share it via Messenger, Viber, or email. Your supervisor opens it in any browser, inspects your AM/PM rows and activities, and clicks Approve & Sign Off.',
    },
    {
        q: 'What happens if I edit a session after my supervisor already verified it?',
        a: 'Integrity is automatic. Applying a self-correction to a verified session immediately resets that record back to Unverified and clears its verification stamp so exported PDFs stay 100% honest.',
    },
    {
        q: 'How are breaks, overtime, and late flags calculated?',
        a: 'All math runs server-side using the exact OJT policy version active when you timed in (fixed, manual, or no breaks; optional rounding and daily regular thresholds). Updating settings later creates a new policy version without altering historical rows.',
    },
    {
        q: 'Can I export my Philippine DTR and weekly narrative report together?',
        a: 'Yes. Choose 1st–15th, 16th–End, or any custom range on Reports, then download the PH DTR (AM/PM), Weekly Narrative Journal, Combined DTR + Journal PDF, or spreadsheet CSV in one click.',
    },
    {
        q: 'Can I take my data with me or delete my account when OJT is over?',
        a: 'Yes. Profile includes a one-click full ZIP archive download (JSON, CSVs, and profile photo) as well as permanent self-service account deletion.',
    },
];

function formatReviewDate(iso) {
    if (!iso) return '';
    try {
        return new Intl.DateTimeFormat('en-US', { month: 'short', year: 'numeric' }).format(new Date(iso));
    } catch {
        return '';
    }
}

function toggleFaq(index) {
    openFaq.value = openFaq.value === index ? -1 : index;
}

onMounted(() => {
    const moderated = typeof route.query.review_moderated === 'string' ? route.query.review_moderated : '';
    if (moderated === 'approved') {
        ui.success('Review approved and published to the homepage.');
        router.replace({ path: '/', hash: '#reviews' });
    } else if (moderated === 'rejected') {
        ui.info('Review hidden from the homepage.');
        router.replace({ path: '/' });
    }

    reviewsApi
        .listPublic()
        .then((response) => {
            publicReviews.value = Array.isArray(response.data?.data) ? response.data.data : [];
            reviewsMeta.value = response.data?.meta || { count: publicReviews.value.length, average_rating: null };
            nextTick(() => motion.refresh());
        })
        .catch(() => {
            publicReviews.value = [];
        });

    const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    if (!reduceMotion) {
        tickTimer = window.setInterval(() => {
            elapsed.value += 1;
        }, 1000);
    }

    const videoEl = walkthroughVideoRef.value;
    if (videoEl) {
        if (!reduceMotion && typeof window.IntersectionObserver !== 'undefined') {
            walkthroughObserver = new window.IntersectionObserver(
                (entries) => {
                    for (const entry of entries) {
                        const visibleEnough = entry.isIntersecting && entry.intersectionRatio >= 0.3;
                        if (visibleEnough && !walkthroughInView) {
                            walkthroughInView = true;
                            if (!document.hidden && (videoEl.paused || (audioUnlocked && videoEl.muted))) {
                                playWalkthrough(true);
                            }
                        } else if (!entry.isIntersecting && walkthroughInView) {
                            walkthroughInView = false;
                            videoEl.pause();
                        }
                    }
                },
                { threshold: [0, 0.3] },
            );
            walkthroughObserver.observe(videoEl);
            document.addEventListener('visibilitychange', handleVisibilityChange);
        }
    }
});

onBeforeUnmount(() => {
    if (tickTimer) window.clearInterval(tickTimer);
    if (walkthroughObserver) {
        walkthroughObserver.disconnect();
        walkthroughObserver = null;
    }
    detachAudioUnlockListeners();
    document.removeEventListener('visibilitychange', handleVisibilityChange);
    if (walkthroughVideoRef.value) {
        walkthroughVideoRef.value.pause();
    }
});
</script>

<template>
    <div ref="landingRootRef" class="relative min-h-screen overflow-x-clip bg-bg text-fg">
        <!-- Hair-thin compositor-driven scroll progress indicator -->
        <div
            ref="progressBarRef"
            class="st-progress-bar pointer-events-none fixed top-0 right-0 left-0 z-60 h-0.5 bg-[#00ec97]"
            aria-hidden="true"
        ></div>

        <!-- ========== Floating Frosted Glass Pill Header (ScreenTune-inspired) ========== -->
        <div class="pointer-events-none fixed top-3.5 right-0 left-0 z-50 flex justify-center px-4">
            <nav
                class="st-floating-pill flex w-full max-w-3xl items-center justify-between gap-3 rounded-full border px-3 py-1.5 sm:px-3.5"
                :class="[
                    motion.isFloatingHeader.value ? 'is-visible' : '',
                    motion.isHeaderOnDark.value ? 'st-floating-pill-dark' : 'st-floating-pill-light',
                ]"
                aria-label="Floating navigation"
                :aria-hidden="!motion.isFloatingHeader.value"
            >
                <RouterLink
                    to="/"
                    class="flex shrink-0 items-center gap-2 pl-1 whitespace-nowrap"
                    :tabindex="motion.isFloatingHeader.value ? 0 : -1"
                    aria-label="OJT Duty Hours Tracker home"
                >
                    <BrandMark class="size-7 shrink-0" />
                    <span class="text-[13.5px] font-medium tracking-[-0.02em]">OJT Tracker</span>
                </RouterLink>

                <div class="hidden items-center gap-0.5 md:flex">
                    <a
                        href="#walkthrough"
                        :tabindex="motion.isFloatingHeader.value ? 0 : -1"
                        class="rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap opacity-75 transition hover:opacity-100"
                        @click="jumpToWalkthrough($event)"
                    >
                        Walkthrough
                    </a>
                    <a
                        href="#features"
                        :tabindex="motion.isFloatingHeader.value ? 0 : -1"
                        class="rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap opacity-75 transition hover:opacity-100"
                        @click="jumpTo('#features', $event)"
                    >
                        Features
                    </a>
                    <a
                        href="#security"
                        :tabindex="motion.isFloatingHeader.value ? 0 : -1"
                        class="rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap opacity-75 transition hover:opacity-100"
                        @click="jumpTo('#security', $event)"
                    >
                        Security
                    </a>
                    <a
                        v-if="publicReviews.length > 0"
                        href="#reviews"
                        :tabindex="motion.isFloatingHeader.value ? 0 : -1"
                        class="rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap opacity-75 transition hover:opacity-100"
                        @click="jumpTo('#reviews', $event)"
                    >
                        Reviews
                    </a>
                    <a
                        href="#faq"
                        :tabindex="motion.isFloatingHeader.value ? 0 : -1"
                        class="rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap opacity-75 transition hover:opacity-100"
                        @click="jumpTo('#faq', $event)"
                    >
                        FAQ
                    </a>
                </div>

                <div class="flex shrink-0 items-center gap-1.5">
                    <button
                        type="button"
                        :tabindex="motion.isFloatingHeader.value ? 0 : -1"
                        class="inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-full border border-current/15 transition hover:bg-current/10"
                        :aria-label="ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                        @click="ui.toggleTheme($event)"
                    >
                        <Sun v-if="ui.theme === 'dark'" class="size-4" :stroke-width="1.75" aria-hidden="true" />
                        <Moon v-else class="size-4" :stroke-width="1.75" aria-hidden="true" />
                    </button>
                    <RouterLink
                        :to="primaryCta.to"
                        :tabindex="motion.isFloatingHeader.value ? 0 : -1"
                        class="inline-flex h-8 shrink-0 items-center justify-center rounded-full px-3.5 text-xs font-medium whitespace-nowrap transition active:scale-[0.97]"
                        :class="
                            motion.isHeaderOnDark.value || ui.theme === 'dark'
                                ? 'bg-[#00ec97] text-black hover:bg-[#31f49c]'
                                : 'bg-[#171717] text-white hover:bg-[#363636]'
                        "
                    >
                        {{ primaryCta.shortLabel }}
                    </RouterLink>
                </div>
            </nav>
        </div>

        <!-- ========== Anchored Top Navigation ========== -->
        <header class="relative z-30 border-b border-line bg-bg">
            <nav
                class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-5 sm:px-8"
                aria-label="Primary"
            >
                <RouterLink to="/" class="group flex shrink-0 items-center gap-2.5 whitespace-nowrap" aria-label="OJT Duty Hours Tracker home">
                    <BrandMark class="size-8 shrink-0 transition duration-200 group-hover:scale-105" />
                    <span class="text-[15px] font-medium tracking-tight text-fg">OJT Tracker</span>
                </RouterLink>

                <div class="hidden items-center gap-1 md:flex">
                    <a href="#walkthrough" class="nav-link py-1.5! text-[13.5px] whitespace-nowrap" @click="jumpToWalkthrough($event)">Walkthrough</a>
                    <a href="#features" class="nav-link py-1.5! text-[13.5px] whitespace-nowrap" @click="jumpTo('#features', $event)">Features</a>
                    <a href="#security" class="nav-link py-1.5! text-[13.5px] whitespace-nowrap" @click="jumpTo('#security', $event)">Security</a>
                    <a v-if="publicReviews.length > 0" href="#reviews" class="nav-link py-1.5! text-[13.5px] whitespace-nowrap" @click="jumpTo('#reviews', $event)">Reviews</a>
                    <a href="#faq" class="nav-link py-1.5! text-[13.5px] whitespace-nowrap" @click="jumpTo('#faq', $event)">FAQ</a>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <button
                        v-if="pwa.canInstall"
                        type="button"
                        class="btn btn-secondary btn-sm hidden sm:inline-flex"
                        :disabled="pwa.installing"
                        @click="pwa.promptInstall()"
                    >
                        Install app
                    </button>
                    <button
                        type="button"
                        class="icon-btn"
                        :aria-label="ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                        @click="ui.toggleTheme($event)"
                    >
                        <Sun v-if="ui.theme === 'dark'" class="size-4.25" :stroke-width="1.75" aria-hidden="true" />
                        <Moon v-else class="size-4.25" :stroke-width="1.75" aria-hidden="true" />
                    </button>
                    <RouterLink v-if="!auth.isAuthenticated" :to="{ name: 'login' }" class="btn btn-ghost btn-sm">
                        Log in
                    </RouterLink>
                    <RouterLink :to="primaryCta.to" class="btn btn-primary btn-sm">
                        {{ primaryCta.shortLabel }}
                    </RouterLink>
                </div>
            </nav>
        </header>

        <main>
            <!-- ========== Hero (Left-Aligned Swiss Grid + Scroll-Scrubbed Dashboard Frame) ========== -->
            <section class="hero-mint-wash border-b border-line">
                <div class="vp-landing-hero mx-auto max-w-7xl border-x border-line px-5 pt-12 sm:px-10 sm:pt-16">
                    <OfflineBanner variant="public" class="mb-6 max-w-2xl" />
                    <GlobalAnnouncementBanner scope="public" class="mb-6 max-w-2xl" />

                    <div class="max-w-3xl">
                        <h1
                            class="text-[clamp(2.35rem,5.2vw,3.95rem)] leading-[1.03] font-medium tracking-[-0.035em] text-balance text-fg"
                        >
                            <span class="st-hero-enter block">Every OJT duty hour,</span>
                            <span class="st-hero-enter-2 block">verified &amp; accounted for.</span>
                        </h1>

                        <p class="st-hero-enter-3 mt-5 max-w-140 text-base leading-relaxed font-normal text-sub sm:text-lg sm:leading-7">
                            Time In, breaks, daily activities, PH DTR PDFs, and zero-login supervisor verification —
                            brought together in one private internship logbook.
                        </p>

                        <div class="st-hero-enter-4 mt-8 flex flex-col items-start gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                            <RouterLink :to="primaryCta.to" class="btn btn-primary btn-lg w-full sm:w-auto">
                                {{ primaryCta.label }}
                            </RouterLink>
                            <a
                                href="#walkthrough"
                                class="btn btn-secondary btn-lg w-full sm:w-auto"
                                @click="jumpToWalkthrough($event)"
                            >
                                Watch walkthrough
                            </a>
                            <p class="text-sm text-sub sm:pl-1">
                                No spreadsheets. Server-stamped. Ready in seconds.
                            </p>
                        </div>
                    </div>

                    <!-- Framed App Preview (composed entrance + rAF scroll-scrubbed aperture settle) -->
                    <div class="st-hero-frame-enter vp-landing-preview relative mt-12 sm:mt-14">
                        <p class="mb-3 text-xs font-medium text-sub">
                            Live preview · Server-calculated minutes &amp; PH DTR export
                        </p>

                        <div ref="heroFrameRef" class="relative">
                            <div
                                class="mint-hero-aura st-hero-aura-scrub pointer-events-none absolute -inset-x-6 -top-8 bottom-0 -z-10"
                                aria-hidden="true"
                            ></div>

                            <div
                                class="st-hero-frame-scrub overflow-hidden rounded-t-[20px] border-x border-t border-line-strong bg-[#171717] shadow-(--float-shadow)"
                                aria-hidden="true"
                            >
                                <div class="grid lg:grid-cols-[240px_1fr]">
                                    <!-- Preview Dark Sidebar -->
                                    <div class="hidden flex-col justify-between border-r border-white/11 bg-[#171717] p-5 text-white lg:flex">
                                        <div>
                                            <div class="flex items-center gap-2.5">
                                                <BrandMark class="size-7 shrink-0" />
                                                <span class="text-sm font-medium tracking-[-0.02em]">OJT Tracker</span>
                                            </div>

                                            <div class="mt-5 flex items-center justify-between rounded-lg border border-white/11 bg-white/4 px-3 py-2 text-xs text-[#a1a1a1]">
                                                <span>OJT Term 1</span>
                                                <span class="rounded border border-white/12 px-1.5 py-0.5 font-mono text-[10px]">600h</span>
                                            </div>

                                            <div class="mt-6 rounded-[10px] border border-white/10 bg-[#202020] p-3.5">
                                                <p class="text-[11px] text-[#a1a1a1]">Rendered hours</p>
                                                <p class="mt-1 text-2xl font-medium tracking-[-0.03em] text-white tabular-nums">
                                                    408h 30m
                                                </p>
                                                <p class="mt-1 text-[11px] text-[#00ec97]">68.1% · 191h 30m left</p>
                                            </div>

                                            <ul class="mt-5 space-y-1 text-xs">
                                                <li class="flex items-center gap-2.5 rounded-lg bg-[#262626] px-3 py-2 font-medium text-white ring-1 ring-white/10">
                                                    <Clock class="size-3.5 text-[#00ec97]" />
                                                    Dashboard
                                                </li>
                                                <li class="flex items-center gap-2.5 px-3 py-2 text-[#a1a1a1]">
                                                    <Timer class="size-3.5" />
                                                    Attendance
                                                </li>
                                                <li class="flex items-center gap-2.5 px-3 py-2 text-[#a1a1a1]">
                                                    <NotebookPen class="size-3.5" />
                                                    Daily activities
                                                </li>
                                                <li class="flex items-center gap-2.5 px-3 py-2 text-[#a1a1a1]">
                                                    <FileText class="size-3.5" />
                                                    Reports &amp; DTR
                                                </li>
                                            </ul>
                                        </div>

                                        <div class="mt-6 border-t border-white/11 pt-4 text-[11px] text-[#a1a1a1]">
                                            <span>Asia/Manila · Policy v2</span>
                                        </div>
                                    </div>

                                    <!-- Preview Crisp White Canvas -->
                                    <div class="bg-white p-5 text-[#171717] sm:p-7">
                                        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-black/10 pb-5">
                                            <div>
                                                <p class="text-xl font-medium tracking-[-0.03em]">Good afternoon</p>
                                                <p class="mt-1 text-xs text-[#666666]">
                                                    On duty since 08:02 AM · Projected finish Mar 14
                                                </p>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <span class="rounded-[7px] bg-[#ecfdf5] px-2.5 py-1 text-xs font-medium text-[#047857]">
                                                    On duty
                                                </span>
                                                <span class="rounded-lg border border-black/15 px-3 py-1.5 text-xs font-medium text-[#171717]">
                                                    Start break
                                                </span>
                                                <span class="rounded-lg bg-[#171717] px-3 py-1.5 text-xs font-medium text-white">
                                                    Time Out
                                                </span>
                                            </div>
                                        </div>

                                        <div class="mt-5 grid gap-5 md:grid-cols-[1fr_1.35fr]">
                                            <!-- Live duty card -->
                                            <div class="rounded-xl border border-black/11 bg-[#fafafa] p-4">
                                                <p class="text-[11px] font-medium tracking-[0.08em] text-[#666666] uppercase">
                                                    Live elapsed session
                                                </p>
                                                <p class="mt-2 text-3xl font-medium tracking-[-0.04em] text-[#171717] tabular-nums sm:text-4xl">
                                                    {{ clock }}
                                                </p>
                                                <p class="mt-2 text-xs text-[#666666]">
                                                    60m fixed break deducted automatically on Time Out
                                                </p>
                                            </div>

                                            <!-- Multi-segment breakdown bar (near.com portfolio strip aesthetic) -->
                                            <div class="rounded-xl border border-black/11 bg-white p-4">
                                                <div class="flex items-center justify-between gap-2">
                                                    <p class="text-xs font-medium text-[#171717]">Term progress breakdown</p>
                                                    <span class="font-mono text-xs font-medium text-[#047857] tabular-nums">
                                                        408.5 / 600 hrs
                                                    </span>
                                                </div>
                                                <div class="mt-3 flex h-2.5 gap-1 overflow-hidden rounded-full bg-black/5">
                                                    <span class="basis-[66%] rounded-full bg-[#00ec97]"></span>
                                                    <span class="basis-[14%] rounded-full bg-[#00a5ef]"></span>
                                                    <span class="basis-[11%] rounded-full bg-[#8d54ff]"></span>
                                                    <span class="basis-[9%] rounded-full bg-[#f99c00]"></span>
                                                </div>
                                                <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-[#666666]">
                                                    <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-[#00ec97]"></span>Regular 372h</span>
                                                    <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-[#00a5ef]"></span>Overtime 36.5h</span>
                                                    <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-[#8d54ff]"></span>52 activities</span>
                                                    <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-[#f99c00]"></span>Breaks 48h</span>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Recent records preview -->
                                        <div class="mt-5 overflow-hidden rounded-xl border border-black/11">
                                            <div class="flex items-center justify-between border-b border-black/10 bg-[#fafafa] px-4 py-2.5 text-[11px] font-medium tracking-[0.08em] text-[#666666] uppercase">
                                                <span>Recent duty sessions</span>
                                                <span>Ref VER-2026-8F3A</span>
                                            </div>
                                            <ul class="divide-y divide-black/10 text-xs">
                                                <li
                                                    v-for="row in previewSessions"
                                                    :key="row.date"
                                                    class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5"
                                                >
                                                    <div class="flex items-center gap-3">
                                                        <span class="font-medium text-[#171717]">{{ row.date }}</span>
                                                        <span class="text-[#666666] tabular-nums">{{ row.range }}</span>
                                                    </div>
                                                    <div class="flex items-center gap-2.5">
                                                        <span class="font-medium text-[#171717] tabular-nums">{{ row.rendered }}</span>
                                                        <span
                                                            class="rounded-[5px] px-2 py-0.5 text-[10.5px] font-medium"
                                                            :class="
                                                                row.tone === 'verified'
                                                                    ? 'bg-[#ecfdf5] text-[#047857]'
                                                                    : 'bg-[#f0f9ff] text-[#0369a1]'
                                                            "
                                                        >
                                                            {{ row.status }}
                                                        </span>
                                                    </div>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Crosshair architectural spacer -->
            <div class="border-b border-line" aria-hidden="true">
                <div class="swiss-crosshair mx-auto h-10 max-w-7xl border-x border-line"></div>
            </div>

            <!-- ========== Product Walkthrough Video Showcase ========== -->
            <section id="walkthrough" class="scroll-mt-20 border-b border-line" aria-labelledby="walkthrough-heading">
                <div class="mx-auto max-w-7xl border-x border-line">
                    <div class="st-view-lift flex flex-col gap-4 border-b border-line px-5 py-14 sm:flex-row sm:items-end sm:justify-between sm:px-10 sm:py-16">
                        <div>
                            <p data-reveal class="st-reveal-line eyebrow">Product walkthrough</p>
                            <h2
                                id="walkthrough-heading"
                                data-reveal
                                class="st-reveal-line st-d1 mt-3 max-w-2xl text-[clamp(1.85rem,3.6vw,2.65rem)] leading-[1.06] font-medium tracking-[-0.03em] text-balance text-fg"
                            >
                                See the workflow in 56 seconds.
                            </h2>
                        </div>
                        <p data-reveal class="st-reveal-line st-d2 max-w-sm text-sm leading-relaxed text-sub">
                            From carrying over prior hours to exporting a 15-day PH DTR PDF and collecting zero-login supervisor sign-off.
                        </p>
                    </div>

                    <!-- Framed 16:9 Video Stage -->
                    <div class="bg-surface-2 px-5 py-8 sm:px-10 sm:py-12">
                        <div data-reveal class="st-reveal-card vp-walkthrough-stage relative mx-auto max-w-5xl">
                            <div
                                class="mint-hero-aura pointer-events-none absolute -inset-x-6 -inset-y-4 -z-10 opacity-75"
                                aria-hidden="true"
                            ></div>

                            <div class="relative aspect-video overflow-hidden rounded-2xl border border-line-strong bg-[#111513] shadow-(--float-shadow)">
                                <video
                                    ref="walkthroughVideoRef"
                                    class="pointer-events-none block size-full object-cover select-none"
                                    :src="walkthroughVideo"
                                    :poster="walkthroughPoster"
                                    loop
                                    playsinline
                                    disablepictureinpicture
                                    preload="metadata"
                                    aria-label="OJT Duty Hours Tracker 56-second narrated and captioned walkthrough video"
                                    @timeupdate="onWalkthroughTimeUpdate"
                                >
                                    Your browser does not support embedded MP4 playback.
                                </video>
                            </div>
                        </div>
                    </div>

                    <!-- Interactive 6-Chapter Swiss Hairline Jump Strip -->
                    <div class="grid gap-px border-t border-line bg-line sm:grid-cols-2 lg:grid-cols-6">
                        <button
                            v-for="(chapter, idx) in walkthroughChapters"
                            :key="chapter.num"
                            type="button"
                            class="group relative flex cursor-pointer flex-col justify-between gap-2 px-5 py-4 text-left transition-colors"
                            :class="
                                activeChapterIndex === idx
                                    ? 'bg-surface-2'
                                    : 'bg-card hover:bg-surface-2/70'
                            "
                            @click="jumpToChapter(chapter.start)"
                        >
                            <span
                                class="pointer-events-none absolute inset-x-0 top-0 h-0.5 bg-[#00ec97] transition-opacity"
                                :class="activeChapterIndex === idx ? 'opacity-100' : 'opacity-0 group-hover:opacity-40'"
                                aria-hidden="true"
                            ></span>
                            <div class="flex items-center justify-between gap-2">
                                <span
                                    class="font-mono text-[11px] tabular-nums transition-colors"
                                    :class="activeChapterIndex === idx ? 'font-semibold text-accent' : 'text-mute'"
                                >
                                    {{ chapter.num }}
                                </span>
                                <span class="font-mono text-[11px] text-mute tabular-nums">
                                    {{ chapter.timeLabel }}
                                </span>
                            </div>
                            <p
                                class="text-[13px] leading-snug font-medium tracking-[-0.015em] transition-colors"
                                :class="activeChapterIndex === idx ? 'text-fg' : 'text-sub group-hover:text-fg'"
                            >
                                {{ chapter.label }}
                            </p>
                        </button>
                    </div>
                </div>
            </section>

            <!-- Crosshair architectural spacer -->
            <div class="border-b border-line" aria-hidden="true">
                <div class="swiss-crosshair mx-auto h-10 max-w-7xl border-x border-line"></div>
            </div>

            <!-- ========== Interactive Feature Accordion + Mint Gradient Showcase ========== -->
            <section id="features" class="scroll-mt-20 border-b border-line">
                <div class="mx-auto max-w-7xl border-x border-line">
                    <div class="border-b border-line px-5 py-14 sm:px-10 sm:py-16">
                        <p data-reveal class="st-reveal-line eyebrow">Built for real internships</p>
                        <h2
                            data-reveal
                            class="st-reveal-line st-d1 mt-3 max-w-2xl text-[clamp(1.85rem,3.6vw,2.65rem)] leading-[1.06] font-medium tracking-[-0.03em] text-balance text-fg"
                        >
                            Everything an intern needs.<br />Nothing in the way.
                        </h2>
                    </div>

                    <div class="grid lg:grid-cols-12">
                        <!-- Left interactive accordion -->
                        <div class="divide-y divide-line lg:col-span-6 lg:border-r lg:border-line">
                            <div
                                v-for="(feat, idx) in features"
                                :key="feat.id"
                                data-reveal
                                class="st-reveal-card transition-colors"
                                :class="[staggerClass(idx), activeFeature === idx ? 'bg-surface-2' : 'bg-card hover:bg-surface-2/60']"
                            >
                                <button
                                    type="button"
                                    class="flex w-full cursor-pointer items-center justify-between gap-4 px-5 py-5 text-left sm:px-8 sm:py-6"
                                    :aria-expanded="activeFeature === idx"
                                    @click="activeFeature = idx"
                                >
                                    <span class="flex min-w-0 items-center gap-3.5">
                                        <span
                                            class="shrink-0 font-mono text-xs tabular-nums transition-colors"
                                            :class="activeFeature === idx ? 'font-semibold text-accent' : 'text-mute'"
                                        >
                                            {{ feat.num }}
                                        </span>
                                        <span class="text-[15px] font-medium tracking-[-0.015em] text-fg">
                                            {{ feat.title }}
                                        </span>
                                        <span
                                            v-if="feat.badge"
                                            class="rounded-[5px] bg-[#00ec97] px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-black uppercase"
                                        >
                                            {{ feat.badge }}
                                        </span>
                                    </span>
                                    <Plus
                                        class="size-4 shrink-0 text-sub transition-transform duration-200"
                                        :class="activeFeature === idx ? 'rotate-45 text-fg' : ''"
                                        aria-hidden="true"
                                    />
                                </button>
                                <div v-if="activeFeature === idx" class="px-5 pb-6 pl-12 sm:px-8 sm:pb-6 sm:pl-15.5">
                                    <p class="text-sm leading-relaxed text-sub">
                                        {{ feat.summary }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Right Mint Gradient Showcase Panel (scroll-linked depth + optical card swap) -->
                        <div ref="showcaseFrameRef" class="mint-gradient-band flex items-center justify-center overflow-hidden p-6 sm:p-10 lg:col-span-6">
                            <div class="st-showcase-scrub w-full max-w-md">
                                <Transition name="st-card-swap" mode="out-in">
                                    <div
                                        :key="activeFeature"
                                        class="w-full rounded-2xl border border-black/15 bg-[#171717] p-6 text-white shadow-[0_28px_60px_-24px_rgba(0,0,0,0.45)]"
                                    >
                                <!-- Showcase 0: Server Time Clock -->
                                <template v-if="activeFeature === 0">
                                    <div class="flex items-center justify-between text-xs text-[#a1a1a1]">
                                        <span class="font-medium text-white">Authoritative shift math</span>
                                        <span class="rounded-[5px] bg-[#00ec97]/15 px-2 py-0.5 font-mono text-[11px] text-[#00ec97]">UTC stamped</span>
                                    </div>
                                    <div class="mt-5 grid grid-cols-2 gap-3">
                                        <div class="rounded-[10px] border border-white/10 bg-[#222222] p-3.5">
                                            <p class="text-[11px] text-[#a1a1a1]">Time In</p>
                                            <p class="mt-1 font-mono text-lg font-medium tabular-nums">08:02 AM</p>
                                        </div>
                                        <div class="rounded-[10px] border border-white/10 bg-[#222222] p-3.5">
                                            <p class="text-[11px] text-[#a1a1a1]">Time Out</p>
                                            <p class="mt-1 font-mono text-lg font-medium tabular-nums">05:04 PM</p>
                                        </div>
                                    </div>
                                    <div class="mt-3 rounded-[10px] border border-white/10 bg-[#222222] p-4">
                                        <div class="flex items-center justify-between text-xs text-[#a1a1a1]">
                                            <span>Gross 542m − Break 60m</span>
                                            <span class="text-[#00ec97]">Policy v2</span>
                                        </div>
                                        <p class="mt-2 text-2xl font-medium tracking-[-0.03em] text-white tabular-nums">
                                            8h 02m rendered
                                        </p>
                                    </div>
                                </template>

                                <!-- Showcase 1: Supervisor Verification -->
                                <template v-else-if="activeFeature === 1">
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="font-medium text-[#00ec97]">Digitally Verified</span>
                                        <span class="font-mono text-[11px] text-[#a1a1a1]">VER-2026-8F3A</span>
                                    </div>
                                    <p class="mt-4 text-base font-medium text-white">1st Half Cutoff (Dec 1 – Dec 15)</p>
                                    <p class="mt-1 text-xs text-[#a1a1a1]">11 completed sessions · 88h 00m rendered</p>
                                    <div class="mt-4 rounded-[10px] border border-[#00ec97]/30 bg-[#00ec97]/10 p-3.5 text-xs">
                                        <p class="font-medium text-white">Engr. Maria Santos · IT Supervisor</p>
                                        <p class="mt-1 text-[#d4d4d4]">“Consistent attendance and strong weekly deliverables.”</p>
                                    </div>
                                    <div class="mt-4 flex items-center justify-between border-t border-white/10 pt-3 text-[11px] text-[#a1a1a1]">
                                        <span>SHA-256 snapshot locked</span>
                                        <span class="text-[#00ec97]">Zero login required</span>
                                    </div>
                                </template>

                                <!-- Showcase 2: PH DTR & Narrative PDFs -->
                                <template v-else-if="activeFeature === 2">
                                    <div class="flex items-center justify-between text-xs text-[#a1a1a1]">
                                        <span class="font-medium text-white">Export templates</span>
                                        <span class="font-mono text-[11px] text-[#00ec97]">A4 print-ready</span>
                                    </div>
                                    <div class="mt-4 space-y-2.5">
                                        <div class="flex items-center justify-between rounded-[10px] border border-[#00ec97]/35 bg-[#222222] px-3.5 py-3 text-xs">
                                            <span class="font-medium text-white">PH DTR (AM / PM + Sign-Off)</span>
                                            <span class="rounded bg-[#00ec97] px-1.5 py-0.5 font-mono text-[10px] font-semibold text-black">PDF</span>
                                        </div>
                                        <div class="flex items-center justify-between rounded-[10px] border border-white/10 bg-[#222222] px-3.5 py-3 text-xs">
                                            <span class="text-[#d4d4d4]">Weekly Narrative Journal</span>
                                            <span class="rounded bg-white/10 px-1.5 py-0.5 font-mono text-[10px] text-white">PDF</span>
                                        </div>
                                        <div class="flex items-center justify-between rounded-[10px] border border-white/10 bg-[#222222] px-3.5 py-3 text-xs">
                                            <span class="text-[#d4d4d4]">Combined DTR + Journal Packet</span>
                                            <span class="rounded bg-white/10 px-1.5 py-0.5 font-mono text-[10px] text-white">PDF</span>
                                        </div>
                                        <div class="flex items-center justify-between rounded-[10px] border border-white/10 bg-[#222222] px-3.5 py-3 text-xs">
                                            <span class="text-[#d4d4d4]">Spreadsheet Session Ledger</span>
                                            <span class="rounded bg-white/10 px-1.5 py-0.5 font-mono text-[10px] text-white">CSV</span>
                                        </div>
                                    </div>
                                </template>

                                <!-- Showcase 3: Versioned Policies -->
                                <template v-else-if="activeFeature === 3">
                                    <div class="flex items-center justify-between text-xs text-[#a1a1a1]">
                                        <span class="font-medium text-white">Immutable policy versions</span>
                                        <span class="font-mono text-[11px] text-[#00ec97]">OJT Term 1</span>
                                    </div>
                                    <div class="mt-6 flex items-center gap-2">
                                        <span class="flex size-10 items-center justify-center rounded-lg border border-white/15 bg-[#222222] font-mono text-xs text-[#a1a1a1]">v1</span>
                                        <span class="h-px flex-1 bg-white/15"></span>
                                        <span class="flex size-10 items-center justify-center rounded-lg border border-white/15 bg-[#222222] font-mono text-xs text-[#a1a1a1]">v2</span>
                                        <span class="h-px flex-1 bg-[#00ec97]"></span>
                                        <span class="flex size-10 items-center justify-center rounded-lg bg-[#00ec97] font-mono text-xs font-semibold text-black">v3</span>
                                    </div>
                                    <div class="mt-5 rounded-[10px] border border-white/10 bg-[#222222] p-3.5 text-xs text-[#d4d4d4]">
                                        <p class="font-medium text-white">Active · 486h target · Mon–Fri</p>
                                        <p class="mt-1 text-[#a1a1a1]">Every historical attendance record stays permanently linked to the exact policy version it was clocked under.</p>
                                    </div>
                                </template>

                                <!-- Showcase 4: Audit Trail & Activities -->
                                <template v-else>
                                    <div class="flex items-center justify-between text-xs text-[#a1a1a1]">
                                        <span class="font-medium text-white">Append-only audit log</span>
                                        <span class="font-mono text-[11px] text-[#00ec97]">Tamper-evident</span>
                                    </div>
                                    <ul class="mt-4 divide-y divide-white/10 rounded-[10px] border border-white/10 bg-[#222222] text-xs">
                                        <li class="flex items-center justify-between px-3.5 py-2.5">
                                            <span class="flex items-center gap-2 text-white"><span class="size-1.5 rounded-full bg-[#00ec97]"></span>verification.approved</span>
                                            <span class="font-mono text-[11px] text-[#a1a1a1]">Just now</span>
                                        </li>
                                        <li class="flex items-center justify-between px-3.5 py-2.5">
                                            <span class="flex items-center gap-2 text-white"><span class="size-1.5 rounded-full bg-[#38bdf8]"></span>activity.created</span>
                                            <span class="font-mono text-[11px] text-[#a1a1a1]">05:04 PM</span>
                                        </li>
                                        <li class="flex items-center justify-between px-3.5 py-2.5">
                                            <span class="flex items-center gap-2 text-white"><span class="size-1.5 rounded-full bg-[#fbbf24]"></span>correction.applied</span>
                                            <span class="font-mono text-[11px] text-[#a1a1a1]">Yesterday</span>
                                        </li>
                                        <li class="flex items-center justify-between px-3.5 py-2.5">
                                            <span class="flex items-center gap-2 text-white"><span class="size-1.5 rounded-full bg-[#a1a1a1]"></span>reports.exported</span>
                                            <span class="font-mono text-[11px] text-[#a1a1a1]">Mon</span>
                                        </li>
                                    </ul>
                                </template>
                                    </div>
                                </Transition>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Crosshair architectural spacer -->
            <div class="border-b border-line" aria-hidden="true">
                <div class="swiss-crosshair mx-auto h-10 max-w-7xl border-x border-line"></div>
            </div>

            <!-- ========== Dark Charcoal Technical & Security Band (near.com #262626 + ScreenTune rounded sheet rim) ========== -->
            <section
                id="security"
                ref="securityBandRef"
                class="st-chapter-sheet-dark scroll-mt-20 rounded-t-3xl bg-[#262626] text-white sm:rounded-t-[36px]"
            >
                <div class="mx-auto max-w-7xl border-x border-white/11">
                    <div class="border-b border-white/11 px-5 py-16 sm:px-10 sm:py-24">
                        <p data-reveal class="st-reveal-line text-[11px] font-medium tracking-[0.14em] text-[#00ec97] uppercase">
                            Privacy &amp; verification integrity
                        </p>
                        <h2
                            data-reveal
                            class="st-reveal-line st-d1 mt-3 max-w-2xl text-[clamp(1.95rem,3.8vw,2.8rem)] leading-[1.06] font-medium tracking-[-0.03em] text-balance text-white"
                        >
                            Private by default.<br />Tamper-evident by design.
                        </h2>
                        <p data-reveal class="st-reveal-line st-d2 mt-4 max-w-xl text-base leading-relaxed text-[#a1a1a1]">
                            Built so interns, host supervisors, and school OJT coordinators can trust every single rendered minute.
                        </p>
                    </div>

                    <!-- 3-column 1px hairline grid -->
                    <div class="grid gap-px bg-white/11 md:grid-cols-3">
                        <article
                            v-for="(pillar, idx) in privacyPillars"
                            :key="pillar.title"
                            data-reveal
                            class="st-reveal-card bg-[#262626] p-6 sm:p-8"
                            :class="staggerClass(idx)"
                        >
                            <span class="font-mono text-xs font-medium text-[#00ec97]">{{ pillar.num }}</span>
                            <h3 class="mt-6 text-lg font-medium tracking-[-0.02em] text-white">{{ pillar.title }}</h3>
                            <p class="mt-2.5 text-sm leading-relaxed text-[#a1a1a1]">{{ pillar.body }}</p>
                        </article>
                    </div>

                    <!-- Dark crosshair band -->
                    <div class="swiss-crosshair-dark h-10 border-y border-white/11" aria-hidden="true"></div>

                    <!-- 4-column capabilities grid -->
                    <div class="grid gap-px bg-white/11 sm:grid-cols-2 lg:grid-cols-4">
                        <article
                            v-for="(item, idx) in infraCards"
                            :key="item.title"
                            data-reveal
                            class="st-reveal-card bg-[#262626] p-6 transition-colors hover:bg-white/3 sm:p-7"
                            :class="staggerClass(idx)"
                        >
                            <h3 class="text-base font-medium tracking-[-0.02em] text-white">{{ item.title }}</h3>
                            <p class="mt-2.5 text-xs leading-relaxed text-[#a1a1a1]">{{ item.desc }}</p>
                        </article>
                    </div>

                    <!-- 3-column architectural metrics strip (native CSS view() scroll parallax) -->
                    <div class="st-view-lift grid gap-px border-t border-white/11 bg-white/11 sm:grid-cols-3">
                        <div
                            v-for="(m, idx) in metrics"
                            :key="m.label"
                            data-reveal
                            class="st-reveal-card bg-[#262626] px-6 py-8 sm:px-8 sm:py-10"
                            :class="staggerClass(idx)"
                        >
                            <p class="text-[clamp(2.25rem,4.5vw,3.4rem)] leading-none font-medium tracking-[-0.04em] text-white tabular-nums">
                                {{ m.value }}
                            </p>
                            <p class="mt-3 max-w-xs text-sm leading-relaxed text-[#a1a1a1]">{{ m.label }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ========== Verified Intern Reviews (hidden when 0 approved reviews exist) ========== -->
            <section
                v-if="publicReviews.length > 0"
                id="reviews"
                class="scroll-mt-20 border-b border-line"
                aria-labelledby="intern-reviews-heading"
            >
                <div class="mx-auto max-w-7xl border-x border-line">
                    <div class="st-view-lift flex flex-col gap-4 border-b border-line px-5 py-14 sm:flex-row sm:items-end sm:justify-between sm:px-10 sm:py-16">
                        <div>
                            <p data-reveal class="st-reveal-line eyebrow">Verified interns</p>
                            <h2
                                id="intern-reviews-heading"
                                data-reveal
                                class="st-reveal-line st-d1 mt-3 text-[clamp(1.85rem,3.6vw,2.65rem)] leading-[1.06] font-medium tracking-[-0.03em] text-fg"
                            >
                                What students say.
                            </h2>
                        </div>
                        <div
                            v-if="reviewsMeta.average_rating"
                            data-reveal
                            class="st-reveal-card st-d2 inline-flex w-fit items-center gap-2 rounded-lg border border-line bg-surface-2 px-3.5 py-2 text-xs font-medium text-fg"
                        >
                            <Star class="size-3.5 fill-current text-accent" aria-hidden="true" />
                            <span class="tabular-nums">{{ Number(reviewsMeta.average_rating).toFixed(1) }} / 5</span>
                            <span class="text-mute">·</span>
                            <span class="text-sub">
                                {{ reviewsMeta.count }} verified {{ reviewsMeta.count === 1 ? 'review' : 'reviews' }}
                            </span>
                        </div>
                    </div>

                    <div
                        class="grid gap-px bg-line"
                        :class="
                            publicReviews.length === 1
                                ? 'grid-cols-1'
                                : publicReviews.length === 2
                                  ? 'sm:grid-cols-2'
                                  : 'sm:grid-cols-2 lg:grid-cols-3'
                        "
                    >
                        <article
                            v-for="(review, idx) in publicReviews"
                            :key="review.id"
                            data-reveal
                            class="st-reveal-card flex flex-col justify-between gap-5 bg-card p-6 sm:p-7"
                            :class="staggerClass(idx)"
                        >
                            <div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-1 text-accent" :aria-label="`${review.rating} out of 5 stars`">
                                        <Star
                                            v-for="n in 5"
                                            :key="n"
                                            class="size-4"
                                            :class="n <= review.rating ? 'fill-current text-accent' : 'text-line-strong'"
                                            :stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                    </div>
                                    <span
                                        v-if="review.is_featured"
                                        class="badge badge-emerald"
                                    >
                                        Featured
                                    </span>
                                </div>
                                <h3 v-if="review.headline" class="mt-4 text-base font-medium tracking-[-0.02em] text-fg">
                                    {{ review.headline }}
                                </h3>
                                <p class="mt-2 text-sm leading-relaxed whitespace-pre-line text-sub">
                                    “{{ review.body }}”
                                </p>
                            </div>

                            <div class="flex items-center justify-between gap-3 border-t border-line pt-4">
                                <div class="flex min-w-0 items-center gap-3">
                                    <UserAvatar
                                        :src="review.avatar_url"
                                        :name="review.display_name"
                                        class="size-10 text-xs"
                                    />
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-medium text-fg">{{ review.display_name }}</p>
                                        <p v-if="review.display_context" class="mt-0.5 truncate text-xs text-sub">
                                            {{ review.display_context }}
                                        </p>
                                    </div>
                                </div>
                                <span v-if="review.published_at" class="shrink-0 text-[11px] text-mute tabular-nums">
                                    {{ formatReviewDate(review.published_at) }}
                                </span>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <!-- Crosshair spacer -->
            <div class="border-b border-line" aria-hidden="true">
                <div class="swiss-crosshair mx-auto h-10 max-w-7xl border-x border-line"></div>
            </div>

            <!-- ========== FAQ Accordion (Light Swiss Grid fading smoothly into Mint CTA) ========== -->
            <section id="faq" class="section-mint-fade scroll-mt-20 border-b border-line">
                <div class="mx-auto max-w-7xl border-x border-line">
                    <div class="st-view-lift flex flex-col gap-4 border-b border-line px-5 py-14 sm:flex-row sm:items-end sm:justify-between sm:px-10 sm:py-16">
                        <div>
                            <p data-reveal class="st-reveal-line eyebrow">Frequently asked</p>
                            <h2
                                data-reveal
                                class="st-reveal-line st-d1 mt-3 text-[clamp(1.85rem,3.6vw,2.65rem)] leading-[1.06] font-medium tracking-[-0.03em] text-fg"
                            >
                                Straight answers.
                            </h2>
                        </div>
                        <RouterLink :to="primaryCta.to" class="btn btn-secondary btn-sm w-fit">
                            {{ auth.isAuthenticated ? 'Open workspace' : 'Start free account' }}
                        </RouterLink>
                    </div>

                    <div class="divide-y divide-line">
                        <div
                            v-for="(item, idx) in faqs"
                            :key="item.q"
                            data-reveal
                            class="st-reveal-card"
                            :class="staggerClass(idx)"
                        >
                            <button
                                type="button"
                                class="flex w-full cursor-pointer items-center justify-between gap-4 px-5 py-5 text-left transition hover:bg-surface-2/70 sm:px-10 sm:py-6"
                                :aria-expanded="openFaq === idx"
                                @click="toggleFaq(idx)"
                            >
                                <span class="text-[15px] font-medium tracking-[-0.015em] text-fg sm:text-base">
                                    {{ item.q }}
                                </span>
                                <Plus
                                    class="size-4 shrink-0 text-sub transition-transform duration-200"
                                    :class="openFaq === idx ? 'rotate-45 text-fg' : ''"
                                    aria-hidden="true"
                                />
                            </button>
                            <div v-if="openFaq === idx" class="px-5 pb-6 sm:px-10 sm:pb-7">
                                <p class="max-w-3xl text-sm leading-relaxed text-sub">
                                    {{ item.a }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ========== Signature Mint Gradient Bottom CTA Band ========== -->
            <section class="mint-cta-band border-b border-black/15 text-black">
                <div class="mx-auto flex max-w-7xl flex-col items-start justify-between gap-8 border-x border-black/15 px-5 py-16 sm:px-10 sm:py-24 lg:flex-row lg:items-center">
                    <div>
                        <h2
                            data-reveal
                            class="st-reveal-line text-[clamp(2rem,4.5vw,3.3rem)] leading-[1.03] font-medium tracking-[-0.035em] text-black"
                        >
                            Your OJT logbook is<br class="hidden sm:inline" /> seconds away.
                        </h2>
                        <p data-reveal class="st-reveal-line st-d1 mt-3 max-w-md text-sm leading-relaxed text-black/75 sm:text-base">
                            Create your private account in under a minute and let every duty minute count.
                        </p>
                    </div>
                    <div data-reveal class="st-reveal-card st-d2 flex flex-wrap items-center gap-3">
                        <RouterLink
                            :to="primaryCta.to"
                            class="inline-flex min-h-12 items-center justify-center rounded-xl bg-[#171717] px-6 py-3 text-[15px] font-medium text-white transition hover:bg-[#363636] active:scale-[0.97]"
                        >
                            {{ primaryCta.label }}
                        </RouterLink>
                        <RouterLink
                            v-if="!auth.isAuthenticated"
                            :to="{ name: 'login' }"
                            class="inline-flex min-h-12 items-center justify-center rounded-xl border border-black/25 bg-black/5 px-5 py-3 text-[15px] font-medium text-black transition hover:bg-black/10"
                        >
                            Sign in
                        </RouterLink>
                    </div>
                </div>
            </section>
        </main>

        <!-- ========== Dark Charcoal Footer + Oversized Watermark ========== -->
        <footer ref="footerBandRef" class="st-chapter-sheet-dark relative overflow-hidden bg-[#171717] text-white">
            <div class="footer-mint-glow pointer-events-none absolute inset-x-0 top-0 h-56" aria-hidden="true"></div>

            <div class="relative mx-auto max-w-7xl border-x border-white/11 px-5 pt-14 pb-8 sm:px-10 sm:pt-16">
                <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="sm:col-span-2 lg:col-span-1">
                        <RouterLink to="/" class="flex w-fit items-center gap-2.5">
                            <BrandMark class="size-8 shrink-0" />
                            <span class="text-[15px] font-medium tracking-[-0.02em] text-white">OJT Tracker</span>
                        </RouterLink>
                        <p class="mt-3 max-w-xs text-xs leading-relaxed text-[#a1a1a1]">
                            Private, server-timestamped internship duty tracking with zero-login supervisor DTR verification.
                        </p>
                    </div>

                    <div>
                        <p class="text-[11px] font-medium tracking-[0.12em] text-[#a1a1a1] uppercase">Product</p>
                        <ul class="mt-3 space-y-2.5 text-sm text-[#d4d4d4]">
                            <li><a href="#walkthrough" class="transition hover:text-white" @click="jumpToWalkthrough($event)">Walkthrough</a></li>
                            <li><a href="#features" class="transition hover:text-white" @click="jumpTo('#features', $event)">Features</a></li>
                            <li><a href="#security" class="transition hover:text-white" @click="jumpTo('#security', $event)">Security &amp; privacy</a></li>
                            <li v-if="publicReviews.length > 0"><a href="#reviews" class="transition hover:text-white" @click="jumpTo('#reviews', $event)">Verified reviews</a></li>
                            <li><a href="#faq" class="transition hover:text-white" @click="jumpTo('#faq', $event)">FAQ</a></li>
                        </ul>
                    </div>

                    <div>
                        <p class="text-[11px] font-medium tracking-[0.12em] text-[#a1a1a1] uppercase">Account</p>
                        <ul class="mt-3 space-y-2.5 text-sm text-[#d4d4d4]">
                            <li>
                                <RouterLink :to="primaryCta.to" class="transition hover:text-white">
                                    {{ primaryCta.label }}
                                </RouterLink>
                            </li>
                            <li v-if="!auth.isAuthenticated">
                                <RouterLink :to="{ name: 'login' }" class="transition hover:text-white">Sign in</RouterLink>
                            </li>
                        </ul>
                    </div>

                    <div>
                        <p class="text-[11px] font-medium tracking-[0.12em] text-[#a1a1a1] uppercase">Legal</p>
                        <ul class="mt-3 space-y-2.5 text-sm text-[#d4d4d4]">
                            <li>
                                <RouterLink :to="{ name: 'privacy-policy' }" class="transition hover:text-white">
                                    Privacy Policy
                                </RouterLink>
                            </li>
                            <li>
                                <RouterLink :to="{ name: 'terms-of-service' }" class="transition hover:text-white">
                                    Terms of Service
                                </RouterLink>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="mt-12 flex flex-wrap items-center justify-between gap-3 border-t border-white/11 pt-6 text-xs text-[#737373]">
                    <span>© {{ year }} OJT Duty Hours Tracker</span>
                    <span class="text-[#a1a1a1]">Server-authoritative integer minute math</span>
                </div>

                <!-- Architectural low-contrast watermark -->
                <p
                    data-reveal
                    class="st-reveal-watermark pointer-events-none mt-6 -mb-4 overflow-hidden text-center text-[clamp(3.2rem,14vw,11rem)] leading-[0.86] font-medium tracking-[-0.06em] whitespace-nowrap text-white/4.5 select-none"
                    aria-hidden="true"
                >
                    ojt tracker
                </p>
            </div>
        </footer>
    </div>
</template>
