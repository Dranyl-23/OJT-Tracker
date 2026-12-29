<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import {
    ArrowRight,
    ArrowUpRight,
    CalendarDays,
    Check,
    ClipboardList,
    Clock,
    Coffee,
    FileDown,
    FileText,
    GitBranch,
    Lock,
    Moon,
    Pin,
    ScrollText,
    ShieldCheck,
    Smartphone,
    Star,
    Sun,
    Timer,
} from '@lucide/vue';
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import BrandMark from '@/components/BrandMark.vue';
import GlobalAnnouncementBanner from '@/components/GlobalAnnouncementBanner.vue';
import OfflineBanner from '@/components/OfflineBanner.vue';
import { reviewsApi } from '@/services/endpoints';
import { usePwa } from '@/services/pwa';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';

gsap.registerPlugin(ScrollTrigger);

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ui = useUiStore();
const pwa = usePwa();

const root = ref(null);
const durCount = ref(null);
const scrolled = ref(false);
const activeSection = ref('');
const activeStep = ref(0);
const publicReviews = ref([]);
const reviewsMeta = ref({ count: 0, average_rating: null });

function formatReviewDate(iso) {
    if (!iso) return '';
    try {
        return new Intl.DateTimeFormat('en-US', { month: 'short', year: 'numeric' }).format(new Date(iso));
    } catch {
        return '';
    }
}

const primaryCta = computed(() =>
    auth.isAuthenticated
        ? auth.isAdmin
            ? { to: { name: 'admin' }, label: 'Open Admin Console', shortLabel: 'Admin Console' }
            : { to: { name: 'dashboard' }, label: 'Open your dashboard', shortLabel: 'Dashboard' }
        : { to: { name: 'register' }, label: 'Create your account', shortLabel: 'Get started' },
);
const year = new Date().getFullYear();

/* ---------- Illustrative preview data (marketing visuals only, not user data) ---------- */
const RING_R = 68.5;
const RING_C = 2 * Math.PI * RING_R;
const RING_PCT = 68;
const ringOffset = RING_C * (1 - RING_PCT / 100);

const elapsed = ref(4 * 3600 + 12 * 60 + 36);
const clock = computed(() => {
    const h = String(Math.floor(elapsed.value / 3600)).padStart(2, '0');
    const m = String(Math.floor((elapsed.value % 3600) / 60)).padStart(2, '0');
    const s = String(elapsed.value % 60).padStart(2, '0');
    return `${h}:${m}:${s}`;
});
let tick = null;

const week = [
    { day: 'Mon', h: 8, pct: 100 },
    { day: 'Tue', h: 8, pct: 100 },
    { day: 'Wed', h: 9, pct: 100 },
    { day: 'Thu', h: 7.5, pct: 88 },
    { day: 'Fri', h: 4.2, pct: 52, today: true },
];

const marquee = [
    'Server-timestamped',
    'Versioned policies',
    'Break tracking',
    'Daily activities',
    'Calendar view',
    'CSV & PDF reports',
    'Audit trail',
    'Self-review corrections',
    'Dark & light themes',
];

const stats = [
    { value: 3, from: 0, suffix: '', label: 'steps to log a full duty day' },
    { value: 100, from: 0, suffix: '%', label: 'of duration math done on the server' },
    { value: 2, from: 0, suffix: '', label: 'export formats: CSV and PDF' },
    { value: 0, from: 12, suffix: '', label: 'hours of manual spreadsheet math' },
];

const calendar = (() => {
    // Illustrative month grid: 5 weeks, Monday-first, weekends muted.
    const cells = [];
    for (let i = 0; i < 35; i += 1) {
        const day = i - 1; // month starts on a Tuesday
        const col = i % 7;
        const inMonth = day >= 1 && day <= 30;
        const weekend = col >= 5;
        const attended = inMonth && !weekend && day <= 19 && day !== 8;
        cells.push({ i, day: inMonth ? day : '', weekend, attended, today: day === 19, inMonth });
    }
    return cells;
})();

const steps = [
    {
        n: '01',
        title: 'Set up your OJT policy',
        text: 'Enter your required hours, schedule, break rules and timezone once. Every change is saved as a new version, so history is never rewritten.',
        icon: ClipboardList,
    },
    {
        n: '02',
        title: 'Time In, take breaks, Time Out',
        text: 'Tap once to start duty and once to end it. The server stamps each moment and calculates rendered minutes, breaks and overtime for you.',
        icon: Timer,
    },
    {
        n: '03',
        title: 'Review, report, and finish',
        text: 'Watch the progress ring close in, check your calendar and activities, then export a clean CSV or PDF report whenever it is needed.',
        icon: FileDown,
    },
];

const privacy = [
    { icon: Lock, text: 'Every record is scoped to your account — nobody else can read or edit it.' },
    { icon: ShieldCheck, text: 'Personal records stay clearly marked unverified until a supervisor approves them.' },
    { icon: Clock, text: 'Times are stored in UTC and displayed in your own configured timezone.' },
    { icon: ScrollText, text: 'Corrections and exports are written to an audit trail you can review.' },
];

function onThemeToggle(event) {
    ui.toggleTheme(event);
}

const heroWords = [
    { t: 'Every' },
    { t: 'duty' },
    { t: 'minute,' },
    { t: 'accounted', accent: true },
    { t: 'for.', accent: true },
];
const featuresWords = ['Built', 'for', 'the', 'way', 'internships', 'actually', 'work.'];
const ctaWords = ['Start', 'logging', 'hours', 'you', 'can', 'stand', 'behind.'];
const calendarWeekdays = ['M', 'T', 'W', 'T', 'F', 'S', 'S'];
const activitySamples = ['Set up the dev environment', 'Reviewed API documentation', 'Shipped first pull request'];

/* ---------- Animation ---------- */
let mm = null;
let disposed = false;
const staticTriggers = [];

function onScroll() {
    scrolled.value = window.scrollY > 24;
}

function formatHoursMinutes(totalMinutes) {
    const mins = Math.max(0, Math.round(totalMinutes));
    const h = Math.floor(mins / 60);
    const m = String(mins % 60).padStart(2, '0');
    return `${h}h ${m}m`;
}

function countUp(el, { delay = 0, useScrollTrigger = true } = {}) {
    const to = Number(el.dataset.count);
    const from = Number(el.dataset.from ?? 0);
    const suffix = el.dataset.suffix ?? '';
    const state = { v: from };
    el.textContent = `${Math.round(from).toLocaleString()}${suffix}`;

    const vars = {
        v: to,
        duration: 1.8,
        delay: delay + Number(el.dataset.delay ?? 0),
        ease: 'power2.out',
        onUpdate: () => {
            el.textContent = `${Math.round(state.v).toLocaleString()}${suffix}`;
        },
    };
    if (useScrollTrigger) {
        vars.scrollTrigger = { trigger: el, start: 'top 92%', once: true };
    }
    gsap.to(state, vars);
}

onMounted(() => {
    const moderationResult = typeof route.query.review_moderated === 'string' ? route.query.review_moderated : '';
    if (moderationResult === 'approved') {
        ui.success('Review approved and published on the homepage.');
        router.replace({ name: 'landing' });
    } else if (moderationResult === 'rejected') {
        ui.info('Review hidden from the homepage.');
        router.replace({ name: 'landing' });
    }

    reviewsApi
        .listPublic()
        .then((response) => {
            if (disposed) return;
            publicReviews.value = Array.isArray(response.data?.data) ? response.data.data : [];
            reviewsMeta.value = response.data?.meta || { count: publicReviews.value.length, average_rating: null };
            if (publicReviews.value.length > 0) {
                nextTick(() => {
                    if (!disposed) ScrollTrigger.refresh();
                });
            }
        })
        .catch(() => {
            // Silently keep reviews hidden if offline or unavailable.
        });

    tick = window.setInterval(() => {
        elapsed.value += 1;
    }, 1000);

    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });

    mm = gsap.matchMedia(root.value);

    // Active section tracking works for both standard and reduced-motion preferences.
    ['features', 'how', 'privacy'].forEach((id) => {
        const el = root.value?.querySelector(`#${id}`);
        if (!el) return;
        staticTriggers.push(
            ScrollTrigger.create({
                trigger: el,
                start: 'top 45%',
                end: 'bottom 45%',
                onToggle: (self) => {
                    if (self.isActive) {
                        activeSection.value = id;
                    } else if (activeSection.value === id) {
                        activeSection.value = '';
                    }
                },
            }),
        );
    });

    mm.add('(prefers-reduced-motion: no-preference)', () => {
        const cleanups = [];

        /* ---- Top hairline scroll progress ---- */
        gsap.set('.scroll-progress', { scaleX: 0 });
        gsap.to('.scroll-progress', {
            scaleX: 1,
            ease: 'none',
            scrollTrigger: {
                trigger: root.value,
                start: 'top top',
                end: 'bottom bottom',
                scrub: 0.15,
            },
        });

        /* ---- Hero intro ---- */
        const intro = gsap.timeline({ defaults: { ease: 'power4.out' } });
        intro
            .from('.nav-anim', { y: -28, autoAlpha: 0, duration: 0.9 })
            .fromTo('.hero-pill', { y: 18, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.8 }, '-=0.5')
            .from('.hero-word', { yPercent: 115, rotate: 5, duration: 1.15, stagger: 0.08 }, '-=0.55')
            .from('.hero-sub', { y: 24, autoAlpha: 0, duration: 0.9 }, '-=0.75')
            .fromTo('.hero-cta > *', { y: 22, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.8, stagger: 0.1 }, '-=0.7')
            .from('.hero-mock', { y: 90, autoAlpha: 0, scale: 0.93, duration: 1.4 }, '-=0.7')
            .from(
                '.ring-arc',
                {
                    attr: { 'stroke-dashoffset': RING_C },
                    duration: 1.8,
                    ease: 'power3.inOut',
                },
                '-=0.9',
            )
            .from(
                '.week-bar',
                { scaleY: 0, transformOrigin: 'bottom', duration: 1, stagger: 0.08, ease: 'back.out(1.4)' },
                '-=1.4',
            );

        gsap.utils.toArray('.hero-count').forEach((el) => countUp(el, { delay: 0.9, useScrollTrigger: false }));

        /* ---- Ambient motion ---- */
        gsap.utils.toArray('.glow').forEach((el, i) => {
            gsap.to(el, {
                x: gsap.utils.random(-50, 50),
                y: gsap.utils.random(-40, 40),
                scale: gsap.utils.random(0.9, 1.15),
                duration: gsap.utils.random(7, 11),
                ease: 'sine.inOut',
                repeat: -1,
                yoyo: true,
                delay: i * 0.6,
            });
        });
        gsap.utils.toArray('.float').forEach((el, i) => {
            gsap.to(el, {
                y: i % 2 ? -5 : 5,
                duration: 2.6 + i * 0.35,
                ease: 'sine.inOut',
                repeat: -1,
                yoyo: true,
            });
        });
        gsap.to('.pulse-dot', {
            scale: 2.4,
            autoAlpha: 0,
            duration: 1.6,
            ease: 'power1.out',
            repeat: -1,
        });

        /* ---- Velocity-reactive marquee ---- */
        const marqueeTween = gsap.to('.marquee-track', {
            xPercent: -50,
            duration: 38,
            ease: 'none',
            repeat: -1,
        });
        ScrollTrigger.create({
            trigger: '.marquee-band',
            start: 'top bottom',
            end: 'bottom top',
            onUpdate: (self) => {
                const boost = Math.min(2.4, Math.abs(self.getVelocity()) / 420);
                gsap.to(marqueeTween, {
                    timeScale: 1 + boost,
                    duration: 0.25,
                    overwrite: true,
                    onComplete: () => {
                        gsap.to(marqueeTween, { timeScale: 1, duration: 0.9, ease: 'power2.out' });
                    },
                });
            },
        });

        /* ---- Hero multi-plane scroll parallax ---- */
        gsap.fromTo(
            '.hero-grid',
            { yPercent: 0 },
            {
                yPercent: 16,
                ease: 'none',
                scrollTrigger: { trigger: '.hero', start: 'top top', end: 'bottom top', scrub: true },
            },
        );
        gsap.fromTo(
            '.hero-copy',
            { y: 0, autoAlpha: 1 },
            {
                y: -44,
                autoAlpha: 0.22,
                ease: 'none',
                scrollTrigger: { trigger: '.hero', start: 'top top', end: '65% top', scrub: true },
            },
        );
        gsap.fromTo(
            '.mock-scroll',
            { y: 0, scale: 1 },
            {
                y: -68,
                scale: 0.96,
                ease: 'none',
                scrollTrigger: { trigger: '.hero', start: 'top top', end: 'bottom top', scrub: true },
            },
        );

        /* ---- Ledger stats ---- */
        const statsTl = gsap.timeline({
            scrollTrigger: { trigger: '.stats-band', start: 'top 86%', once: true },
        });
        statsTl
            .from('.stat-item', {
                y: 34,
                autoAlpha: 0,
                duration: 0.85,
                ease: 'power3.out',
                stagger: 0.1,
            })
            .from(
                '.stat-rule',
                {
                    scaleY: 0,
                    transformOrigin: 'top',
                    duration: 0.75,
                    ease: 'power3.out',
                    stagger: 0.1,
                },
                '<0.15',
            );
        gsap.utils.toArray('.stat-count').forEach((el) => countUp(el));

        /* ---- Features section header ---- */
        const featHeadTl = gsap.timeline({
            scrollTrigger: { trigger: '.features-head', start: 'top 85%', once: true },
        });
        featHeadTl
            .from('.features-eyebrow', { y: 18, autoAlpha: 0, duration: 0.65, ease: 'power3.out' })
            .from(
                '.features-word',
                { yPercent: 115, rotate: 4, duration: 0.95, ease: 'power4.out', stagger: 0.05 },
                '-=0.45',
            )
            .from('.features-sub', { y: 20, autoAlpha: 0, duration: 0.75, ease: 'power3.out' }, '-=0.55');

        /* ---- Generic scroll reveals & batched bento cards ---- */
        gsap.utils.toArray('[data-reveal]').forEach((el) => {
            gsap.from(el, {
                y: 40,
                autoAlpha: 0,
                duration: 0.95,
                ease: 'power3.out',
                scrollTrigger: { trigger: el, start: 'top 88%', once: true },
            });
        });

        gsap.set('[data-batch]', { autoAlpha: 0, y: 46, scale: 0.985 });
        ScrollTrigger.batch('[data-batch]', {
            start: 'top 90%',
            once: true,
            onEnter: (batch) =>
                gsap.to(batch, {
                    autoAlpha: 1,
                    y: 0,
                    scale: 1,
                    duration: 0.9,
                    ease: 'power3.out',
                    stagger: 0.1,
                    overwrite: true,
                }),
        });

        /* ---- Bento domain micro-choreographies ---- */
        // 1. Attendance rendered bar + live integer-minute counter
        const minuteState = { m: 0 };
        if (durCount.value) durCount.value.textContent = formatHoursMinutes(0);
        const attendanceTl = gsap.timeline({
            scrollTrigger: { trigger: '.attendance-viz', start: 'top 86%', once: true },
        });
        attendanceTl
            .from('.dur-fill', {
                scaleX: 0,
                transformOrigin: 'left center',
                duration: 1.45,
                ease: 'power3.inOut',
            })
            .to(
                minuteState,
                {
                    m: 482,
                    duration: 1.45,
                    ease: 'power3.inOut',
                    onUpdate: () => {
                        if (durCount.value) {
                            durCount.value.textContent = formatHoursMinutes(minuteState.m);
                        }
                    },
                },
                0,
            );

        // 2. Calendar grid wave + today highlight
        const calTl = gsap.timeline({
            scrollTrigger: { trigger: '.cal-grid', start: 'top 86%', once: true },
        });
        calTl
            .from('.cal-cell', {
                scale: 0.4,
                autoAlpha: 0,
                duration: 0.45,
                ease: 'back.out(1.8)',
                stagger: { each: 0.02, from: 'start', grid: [5, 7] },
            })
            .fromTo(
                '.cal-today',
                { scale: 1 },
                { scale: 1.14, duration: 0.28, yoyo: true, repeat: 1, ease: 'power2.out' },
                '-=0.1',
            );

        // 3. Break deduction segments + legend
        const breakTl = gsap.timeline({
            scrollTrigger: { trigger: '.seg-bar', start: 'top 88%', once: true },
        });
        breakTl
            .from('.seg', {
                scaleX: 0,
                transformOrigin: 'left center',
                duration: 0.75,
                ease: 'power3.out',
                stagger: 0.16,
            })
            .from(
                '.seg-legend > *',
                { y: 10, autoAlpha: 0, duration: 0.45, ease: 'power2.out', stagger: 0.08 },
                '-=0.3',
            );

        // 4. Daily activity checklist stagger
        const activityTl = gsap.timeline({
            scrollTrigger: { trigger: '.activity-list', start: 'top 86%', once: true },
        });
        activityTl
            .from('.activity-item', {
                x: -16,
                autoAlpha: 0,
                duration: 0.55,
                ease: 'power3.out',
                stagger: 0.13,
            })
            .from(
                '.activity-check',
                {
                    scale: 0,
                    duration: 0.45,
                    ease: 'back.out(2.4)',
                    stagger: 0.13,
                },
                '<0.08',
            );

        // 5. Report export tiles entrance
        gsap.from('.report-tile', {
            y: 22,
            scale: 0.94,
            autoAlpha: 0,
            duration: 0.7,
            ease: 'back.out(1.6)',
            stagger: 0.14,
            scrollTrigger: { trigger: '.report-tiles', start: 'top 88%', once: true },
        });

        // 6. Audit log rows + status dots
        const auditTl = gsap.timeline({
            scrollTrigger: { trigger: '.audit-list', start: 'top 86%', once: true },
        });
        auditTl
            .from('.audit-row', {
                x: -22,
                autoAlpha: 0,
                duration: 0.65,
                ease: 'power3.out',
                stagger: 0.13,
            })
            .from(
                '.audit-dot',
                { scale: 0, duration: 0.4, ease: 'back.out(2.4)', stagger: 0.13 },
                '<0.08',
            );

        // 7. Policy version chain: node -> line -> node -> line -> active node -> badge
        const verTl = gsap.timeline({
            scrollTrigger: { trigger: '.ver-chain', start: 'top 86%', once: true },
        });
        const verNodes = gsap.utils.toArray('.ver-node');
        const verLines = gsap.utils.toArray('.ver-line');
        verNodes.forEach((node, idx) => {
            verTl.from(node, {
                scale: 0.4,
                autoAlpha: 0,
                duration: 0.45,
                ease: 'back.out(2)',
            }, idx === 0 ? 0 : '-=0.12');
            if (verLines[idx]) {
                verTl.from(verLines[idx], {
                    scaleX: 0,
                    transformOrigin: 'left center',
                    duration: 0.35,
                    ease: 'power2.out',
                }, '-=0.1');
            }
        });
        verTl.from('.ver-label', { x: -10, autoAlpha: 0, duration: 0.4, ease: 'power2.out' }, '-=0.1');

        /* ---- How it works: scrubbed timeline + step activation ---- */
        gsap.fromTo(
            '.steps-fill',
            { scaleY: 0 },
            {
                scaleY: 1,
                transformOrigin: 'top',
                ease: 'none',
                scrollTrigger: { trigger: '.steps', start: 'top 64%', end: 'bottom 58%', scrub: 0.35 },
            },
        );
        gsap.utils.toArray('.step').forEach((step, idx) => {
            const dot = step.querySelector('.step-dot');
            const card = step.querySelector('.step-card');
            if (!dot || !card) return;
            ScrollTrigger.create({
                trigger: step,
                start: 'top 62%',
                onEnter: () => {
                    dot.classList.add('is-on');
                    card.classList.add('is-active');
                    activeStep.value = idx + 1;
                },
                onLeaveBack: () => {
                    dot.classList.remove('is-on');
                    card.classList.remove('is-active');
                    activeStep.value = idx;
                },
            });
            cleanups.push(() => {
                dot.classList.remove('is-on');
                card.classList.remove('is-active');
            });
        });

        /* ---- Privacy architectural scale + glow parallax ---- */
        gsap.fromTo(
            '.privacy-shell',
            { scale: 0.96, y: 26 },
            {
                scale: 1,
                y: 0,
                ease: 'none',
                scrollTrigger: { trigger: '.privacy-shell', start: 'top 92%', end: 'top 46%', scrub: 0.45 },
            },
        );
        gsap.fromTo(
            '.privacy-glow',
            { yPercent: -18 },
            {
                yPercent: 18,
                ease: 'none',
                scrollTrigger: { trigger: '.privacy-shell', start: 'top bottom', end: 'bottom top', scrub: true },
            },
        );

        /* ---- Final CTA: coordinated reveal + radial bloom ---- */
        gsap.fromTo(
            '.cta-glow',
            { scale: 0.75, autoAlpha: 0.45 },
            {
                scale: 1.12,
                autoAlpha: 1,
                ease: 'none',
                scrollTrigger: { trigger: '.cta-block', start: 'top 92%', end: 'bottom bottom', scrub: 0.5 },
            },
        );
        const ctaTl = gsap.timeline({
            scrollTrigger: { trigger: '.cta-block', start: 'top 78%', once: true },
        });
        ctaTl
            .from('.cta-word', {
                yPercent: 115,
                rotate: 4,
                duration: 1.05,
                ease: 'power4.out',
                stagger: 0.06,
            })
            .from('.cta-sub', { y: 22, autoAlpha: 0, duration: 0.75, ease: 'power3.out' }, '-=0.55')
            .fromTo(
                '.cta-actions > *',
                { y: 20, autoAlpha: 0 },
                { y: 0, autoAlpha: 1, duration: 0.7, ease: 'power3.out', stagger: 0.1 },
                '-=0.5',
            );

        /* ---- Pointer-driven effects (fine pointers only) ---- */
        if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
            const hero = root.value?.querySelector('.hero');
            if (hero) {
                const tiltX = gsap.quickTo('.mock-tilt', 'rotationY', { duration: 0.9, ease: 'power3.out' });
                const tiltY = gsap.quickTo('.mock-tilt', 'rotationX', { duration: 0.9, ease: 'power3.out' });
                gsap.set('.mock-tilt', { transformPerspective: 1400 });
                const onMove = (e) => {
                    const r = hero.getBoundingClientRect();
                    const nx = (e.clientX - r.left) / r.width - 0.5;
                    const ny = (e.clientY - r.top) / r.height - 0.5;
                    tiltX(nx * 7);
                    tiltY(-ny * 7);
                };
                const onLeave = () => {
                    tiltX(0);
                    tiltY(0);
                };
                hero.addEventListener('pointermove', onMove);
                hero.addEventListener('pointerleave', onLeave);
                cleanups.push(() => {
                    hero.removeEventListener('pointermove', onMove);
                    hero.removeEventListener('pointerleave', onLeave);
                });
            }

            // Magnetic buttons
            gsap.utils.toArray('.magnetic').forEach((el) => {
                const qx = gsap.quickTo(el, 'x', { duration: 0.6, ease: 'power3.out' });
                const qy = gsap.quickTo(el, 'y', { duration: 0.6, ease: 'power3.out' });
                const move = (e) => {
                    const r = el.getBoundingClientRect();
                    qx((e.clientX - (r.left + r.width / 2)) * 0.28);
                    qy((e.clientY - (r.top + r.height / 2)) * 0.4);
                };
                const reset = () => {
                    qx(0);
                    qy(0);
                };
                el.addEventListener('pointermove', move);
                el.addEventListener('pointerleave', reset);
                cleanups.push(() => {
                    el.removeEventListener('pointermove', move);
                    el.removeEventListener('pointerleave', reset);
                });
            });

            // Cursor spotlight on feature cards
            const bento = root.value?.querySelector('.bento');
            if (bento) {
                const cards = gsap.utils.toArray('.spot-card');
                const onCardMove = (e) => {
                    cards.forEach((card) => {
                        const r = card.getBoundingClientRect();
                        card.style.setProperty('--mx', `${e.clientX - r.left}px`);
                        card.style.setProperty('--my', `${e.clientY - r.top}px`);
                    });
                };
                bento.addEventListener('pointermove', onCardMove);
                cleanups.push(() => bento.removeEventListener('pointermove', onCardMove));
            }
        }

        return () => cleanups.forEach((fn) => fn());
    });

    // Re-measure trigger positions once the webfont has loaded.
    document.fonts?.ready.then(() => {
        if (!disposed) ScrollTrigger.refresh();
    });
});

onBeforeUnmount(() => {
    disposed = true;
    if (tick) window.clearInterval(tick);
    window.removeEventListener('scroll', onScroll);
    staticTriggers.splice(0).forEach((t) => t.kill());
    mm?.revert();
});
</script>

<template>
    <div ref="root" class="relative overflow-x-clip bg-bg text-fg">
        <!-- Top reading progress hairline -->
        <div
            class="scroll-progress scroll-progress-initial pointer-events-none fixed inset-x-0 top-0 z-[60] h-[2px] origin-left bg-accent"
            aria-hidden="true"
        ></div>

        <!-- ========== Navigation ========== -->
        <header class="nav-anim fixed inset-x-0 top-0 z-50 px-3 pt-3 sm:px-6 sm:pt-4">
            <nav
                class="mx-auto flex max-w-[1440px] items-center justify-between gap-3 rounded-full border py-2 pr-2 pl-3 transition-all duration-500 sm:pl-4"
                :class="
                    scrolled
                        ? 'border-line bg-bg/90 shadow-[var(--float-shadow)] backdrop-blur-xl'
                        : 'border-transparent bg-transparent'
                "
                aria-label="Primary"
            >
                <RouterLink to="/" class="group flex items-center gap-2.5" aria-label="OJT Duty Hours Tracker home">
                    <BrandMark class="size-9 shrink-0 transition duration-300 group-hover:scale-105" />
                    <span class="hidden text-[15px] font-medium tracking-[-0.025em] sm:block">OJT Duty Hours</span>
                </RouterLink>

                <div class="hidden items-center gap-1 md:flex">
                    <a
                        href="#features"
                        class="nav-link !py-2"
                        :class="activeSection === 'features' ? 'bg-surface !text-fg' : ''"
                    >
                        Features
                    </a>
                    <a
                        href="#how"
                        class="nav-link !py-2"
                        :class="activeSection === 'how' ? 'bg-surface !text-fg' : ''"
                    >
                        How it works
                    </a>
                    <a
                        href="#privacy"
                        class="nav-link !py-2"
                        :class="activeSection === 'privacy' ? 'bg-surface !text-fg' : ''"
                    >
                        Privacy
                    </a>
                    <a
                        v-if="publicReviews.length > 0"
                        href="#reviews"
                        class="nav-link !py-2"
                    >
                        Reviews
                    </a>
                </div>

                <div class="flex items-center gap-1.5">
                    <button
                        v-if="pwa.canInstall"
                        type="button"
                        class="btn btn-secondary btn-sm hidden !min-h-[40px] sm:inline-flex"
                        :disabled="pwa.installing"
                        @click="pwa.promptInstall()"
                    >
                        <Smartphone class="size-3.5" aria-hidden="true" />
                        Install app
                    </button>
                    <button
                        type="button"
                        class="icon-btn size-10"
                        :aria-label="ui.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                        @click="onThemeToggle"
                    >
                        <Sun v-if="ui.theme === 'dark'" class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                        <Moon v-else class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                    </button>
                    <RouterLink v-if="!auth.isAuthenticated" :to="{ name: 'login' }" class="btn btn-ghost btn-sm !min-h-[40px]">
                        Sign in
                    </RouterLink>
                    <RouterLink :to="primaryCta.to" class="btn btn-primary btn-sm !min-h-[40px]">
                        {{ primaryCta.shortLabel }}
                        <ArrowRight class="size-3.5" :stroke-width="2" aria-hidden="true" />
                    </RouterLink>
                </div>
            </nav>
        </header>

        <main>
            <!-- ========== Hero ========== -->
            <section class="hero relative isolate px-5 pt-32 pb-16 sm:px-8 sm:pt-40 lg:pb-24">
                <!-- background atmosphere -->
                <div class="pointer-events-none absolute inset-0 -z-10 overflow-hidden" aria-hidden="true">
                    <div
                        class="hero-grid hero-grid-bg absolute inset-0 opacity-60"
                    ></div>
                    <div
                        class="glow glow-warm absolute -top-24 left-[8%] size-[34rem] rounded-full blur-3xl"
                    ></div>
                    <div
                        class="glow glow-cool absolute top-32 -right-24 size-[32rem] rounded-full blur-3xl"
                    ></div>
                    <div
                        class="glow glow-green absolute top-[38rem] left-1/3 size-[26rem] rounded-full blur-3xl"
                    ></div>
                </div>

                <div class="hero-copy mx-auto max-w-[1440px] text-center">
                    <OfflineBanner variant="public" class="mx-auto mb-6 max-w-2xl text-left" />
                    <GlobalAnnouncementBanner scope="public" class="mx-auto mb-6 max-w-2xl text-left" />
                    <a
                        href="#features"
                        class="hero-pill inline-flex items-center gap-2 rounded-full border border-line bg-card/70 py-1.5 pr-3.5 pl-3 text-xs font-medium text-sub backdrop-blur transition-colors hover:border-line-strong hover:text-fg"
                    >
                        <span class="relative flex size-2">
                            <span class="pulse-dot absolute inset-0 rounded-full bg-accent" aria-hidden="true"></span>
                            <span class="relative size-2 rounded-full bg-accent" aria-hidden="true"></span>
                        </span>
                        Internship attendance, reimagined
                        <ArrowUpRight class="size-3.5 text-fg" aria-hidden="true" />
                    </a>

                    <h1
                        class="mx-auto mt-7 max-w-[15ch] text-[clamp(2.9rem,8vw,6.4rem)] leading-[0.98] font-medium tracking-[-0.06em] text-balance sm:max-w-[16ch]"
                    >
                        <template v-for="(w, i) in heroWords" :key="i">
                            <span class="-mb-[0.12em] inline-block overflow-hidden pb-[0.12em] align-top">
                                <span class="hero-word inline-block origin-bottom-left" :class="w.accent ? 'text-accent' : ''">
                                    {{ w.t }}
                                </span>
                            </span><template v-if="i < heroWords.length - 1">{{ ' ' }}</template>
                        </template>
                    </h1>

                    <p class="hero-sub mx-auto mt-7 max-w-[34rem] text-base leading-relaxed text-sub sm:text-lg">
                        OJT Duty Hours Tracker logs your internship time with server-stamped precision, so you can
                        focus on learning — not on spreadsheets and guesswork.
                    </p>

                    <div class="hero-cta mt-9 flex flex-col items-center justify-center gap-3 sm:flex-row">
                        <div class="w-full sm:w-auto">
                            <span class="magnetic block w-full sm:inline-block sm:w-auto">
                                <RouterLink :to="primaryCta.to" class="btn btn-primary btn-lg w-full sm:w-auto">
                                    {{ primaryCta.label }}
                                    <ArrowRight class="size-4" :stroke-width="2" aria-hidden="true" />
                                </RouterLink>
                            </span>
                        </div>
                        <div v-if="!auth.isAuthenticated" class="w-full sm:w-auto">
                            <span class="magnetic block w-full sm:inline-block sm:w-auto">
                                <a href="#features" class="btn btn-secondary btn-lg w-full sm:w-auto">
                                    See what it does
                                </a>
                            </span>
                        </div>
                        <div v-if="!auth.isAuthenticated" class="sm:hidden">
                            <RouterLink :to="{ name: 'login' }" class="text-link text-sm">
                                Already have an account? Sign in
                            </RouterLink>
                        </div>
                    </div>
                </div>

                <!-- Product preview -->
                <div class="hero-mock relative mx-auto mt-14 max-w-[1220px] sm:mt-16" aria-hidden="true">
                    <div class="mock-scroll">
                        <div class="mock-tilt relative">
                            <!-- window -->
                            <div class="relative z-0 overflow-hidden rounded-[28px] border border-line bg-surface-2 shadow-[var(--float-shadow)]">
                                <div class="flex items-center gap-2 border-b border-line bg-card/70 px-5 py-3.5">
                                    <span class="size-2.5 rounded-full bg-danger/70"></span>
                                    <span class="size-2.5 rounded-full bg-warning/70"></span>
                                    <span class="size-2.5 rounded-full bg-success/70"></span>
                                    <span class="mx-auto text-xs text-sub">Dashboard</span>
                                    <span class="w-10"></span>
                                </div>

                                <div class="grid gap-4 p-4 text-left sm:p-6 lg:grid-cols-[1.1fr_1fr]">
                                    <!-- duty status -->
                                    <div class="card card-pad !p-5 sm:!p-6">
                                        <div class="flex items-center justify-between gap-3">
                                            <p class="eyebrow">Current duty status</p>
                                            <span class="badge badge-emerald">
                                                <span class="relative flex size-1.5">
                                                    <span class="pulse-dot absolute inset-0 rounded-full bg-success"></span>
                                                    <span class="relative size-1.5 rounded-full bg-success"></span>
                                                </span>
                                                On duty
                                            </span>
                                        </div>
                                        <p class="mt-5 text-[clamp(2.6rem,5vw,3.6rem)] leading-none font-medium tracking-[-0.05em] tabular-nums">
                                            {{ clock }}
                                        </p>
                                        <p class="mt-2 text-sm text-sub">Since 08:02 AM · Break not started</p>

                                        <div class="mt-6 flex gap-2.5">
                                            <span class="btn btn-secondary btn-sm"><Coffee class="size-3.5" /> Start break</span>
                                            <span class="btn btn-primary btn-sm">Time Out</span>
                                        </div>

                                        <div class="mt-7 flex items-end justify-between gap-2 border-t border-line pt-5">
                                            <div
                                                v-for="d in week"
                                                :key="d.day"
                                                class="flex flex-1 flex-col items-center gap-2"
                                            >
                                                <div class="flex h-20 w-full max-w-9 items-end rounded-[10px] bg-surface/70">
                                                    <div
                                                        class="week-bar w-full rounded-[10px]"
                                                        :class="d.today ? 'bg-accent' : 'bg-btn'"
                                                        :style="{ height: `${d.pct}%` }"
                                                    ></div>
                                                </div>
                                                <span class="text-[11px]" :class="d.today ? 'font-medium text-fg' : 'text-sub'">
                                                    {{ d.day }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- progress -->
                                    <div class="card card-pad !p-5 sm:!p-6">
                                        <p class="eyebrow">Progress toward required hours</p>
                                        <div class="mt-5 flex flex-col items-center gap-6 sm:flex-row sm:items-center">
                                            <div class="relative size-[148px] shrink-0">
                                                <svg width="148" height="148" viewBox="0 0 148 148" class="-rotate-90">
                                                    <circle cx="74" cy="74" :r="RING_R" fill="none" stroke-width="11" class="stroke-surface" />
                                                    <circle
                                                        class="ring-arc stroke-accent"
                                                        cx="74"
                                                        cy="74"
                                                        :r="RING_R"
                                                        fill="none"
                                                        stroke-width="11"
                                                        stroke-linecap="round"
                                                        :stroke-dasharray="RING_C"
                                                        :stroke-dashoffset="ringOffset"
                                                    />
                                                </svg>
                                                <div class="absolute inset-0 flex flex-col items-center justify-center">
                                                    <span
                                                        class="hero-count text-[2rem] leading-none font-medium tracking-[-0.04em] tabular-nums"
                                                        data-count="68"
                                                        data-suffix="%"
                                                        >68%</span
                                                    >
                                                    <span class="mt-1 text-[11px] text-sub">complete</span>
                                                </div>
                                            </div>
                                            <dl class="grid w-full grid-cols-3 gap-3 sm:grid-cols-1">
                                                <div>
                                                    <dt class="stat-label">Required</dt>
                                                    <dd class="stat-value !text-[1.5rem]">
                                                        <span class="hero-count" data-count="600" data-suffix="h">600h</span>
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt class="stat-label">Rendered</dt>
                                                    <dd class="stat-value !text-[1.5rem] !text-accent">
                                                        <span class="hero-count" data-count="408" data-suffix="h">408h</span>
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt class="stat-label">Remaining</dt>
                                                    <dd class="stat-value !text-[1.5rem]">
                                                        <span class="hero-count" data-count="192" data-suffix="h">192h</span>
                                                    </dd>
                                                </div>
                                            </dl>
                                        </div>
                                        <div class="mt-6 flex items-center justify-between gap-3 rounded-[16px] border border-line bg-surface/50 px-4 py-3 text-sm">
                                            <span class="text-sub">Projected completion</span>
                                            <span class="font-medium">Mar 14</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                    <p class="mt-5 text-center text-xs text-mute">Illustrative preview of the dashboard</p>
                </div>
            </section>

            <!-- ========== Marquee ========== -->
            <section class="marquee-band border-y border-line bg-surface/40 py-5" aria-label="Highlights">
                <div class="overflow-hidden">
                    <div class="marquee-track flex w-max">
                        <ul v-for="copy in 2" :key="copy" class="flex shrink-0 items-center" :aria-hidden="copy === 2">
                            <li
                                v-for="item in marquee"
                                :key="item"
                                class="flex items-center gap-10 pr-10 text-sm font-medium whitespace-nowrap text-sub"
                            >
                                {{ item }}
                                <span class="size-1.5 rounded-full bg-accent" aria-hidden="true"></span>
                            </li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- ========== Stats ========== -->
            <section class="stats-band mx-auto max-w-[1440px] px-5 py-20 sm:px-8 sm:py-28">
                <div class="grid grid-cols-2 gap-y-12 lg:grid-cols-4">
                    <div
                        v-for="(s, i) in stats"
                        :key="s.label"
                        class="stat-item relative px-2 text-center lg:px-8"
                    >
                        <span
                            v-if="i > 0"
                            class="stat-rule absolute top-2 bottom-2 left-0 hidden w-px bg-line lg:block"
                            aria-hidden="true"
                        ></span>
                        <p class="text-[clamp(3rem,6vw,4.75rem)] leading-none font-medium tracking-[-0.055em] tabular-nums">
                            <span
                                class="stat-count"
                                :data-count="s.value"
                                :data-from="s.from"
                                :data-suffix="s.suffix"
                                >{{ s.value }}{{ s.suffix }}</span
                            >
                        </p>
                        <p class="mx-auto mt-3 max-w-[14rem] text-sm leading-relaxed text-sub">{{ s.label }}</p>
                    </div>
                </div>
            </section>

            <!-- ========== Features bento ========== -->
            <section id="features" class="mx-auto max-w-[1440px] scroll-mt-24 px-5 pb-20 sm:px-8 sm:pb-28">
                <div class="features-head mx-auto max-w-2xl text-center">
                    <p class="features-eyebrow eyebrow">Everything in one calm place</p>
                    <h2 class="mt-4 text-[clamp(2.1rem,4.6vw,3.6rem)] leading-[1.03] font-medium tracking-[-0.05em] text-balance">
                        <template v-for="(w, i) in featuresWords" :key="i">
                            <span class="-mb-[0.12em] inline-block overflow-hidden pb-[0.12em] align-top">
                                <span class="features-word inline-block origin-bottom-left">{{ w }}</span>
                            </span><template v-if="i < featuresWords.length - 1">{{ ' ' }}</template>
                        </template>
                    </h2>
                    <p class="features-sub mx-auto mt-5 max-w-xl text-base leading-relaxed text-sub">
                        From the first Time In to the final report, every feature exists to keep your hours accurate and
                        your records easy to trust.
                    </p>
                </div>

                <div class="bento mt-14 grid gap-4 sm:mt-16 lg:grid-cols-12">
                    <!-- Time in / out -->
                    <article data-batch class="spot-card group card relative overflow-hidden p-6 sm:p-8 lg:col-span-7">
                        <span
                            class="spot-glow-warm pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100"
                        ></span>
                        <div class="relative">
                            <span class="badge badge-indigo"><Timer class="size-3.5" :stroke-width="2" /> Attendance</span>
                            <h3 class="mt-5 text-2xl font-medium tracking-[-0.035em] sm:text-[1.7rem]">
                                Time In. Time Out. Done.
                            </h3>
                            <p class="mt-3 max-w-md text-sm leading-relaxed text-sub">
                                One tap stamps the server clock. Rendered time is calculated in whole minutes on the
                                backend — no manual math, and any correction leaves a clear audit trail.
                            </p>

                            <div class="attendance-viz mt-8 rounded-[20px] border border-line bg-surface/50 p-5">
                                <div class="flex items-center justify-between gap-4 text-sm">
                                    <div>
                                        <p class="text-xs text-sub">Time In</p>
                                        <p class="font-medium tabular-nums">08:02 AM</p>
                                    </div>
                                    <div class="text-center">
                                        <p class="text-xs text-sub">Rendered</p>
                                        <p ref="durCount" class="font-medium text-success tabular-nums">8h 02m</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-xs text-sub">Time Out</p>
                                        <p class="font-medium tabular-nums">05:04 PM</p>
                                    </div>
                                </div>
                                <div class="mt-4 h-2 overflow-hidden rounded-full bg-surface">
                                    <div class="dur-fill h-full w-full rounded-full bg-gradient-to-r from-accent to-success"></div>
                                </div>
                            </div>
                        </div>
                    </article>

                    <!-- Calendar -->
                    <article data-batch class="spot-card group card relative overflow-hidden p-6 sm:p-8 lg:col-span-5">
                        <span
                            class="spot-glow-cool pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100"
                        ></span>
                        <div class="relative">
                            <span class="badge badge-sky"><CalendarDays class="size-3.5" :stroke-width="2" /> Calendar</span>
                            <h3 class="mt-5 text-2xl font-medium tracking-[-0.035em]">See your month at a glance.</h3>
                            <div class="mt-6 grid grid-cols-7 gap-1.5 text-center text-[10px] font-medium tracking-wider text-mute uppercase" aria-hidden="true">
                                <span v-for="(wd, wi) in calendarWeekdays" :key="wi">{{ wd }}</span>
                            </div>
                            <div class="cal-grid mt-2 grid grid-cols-7 gap-1.5" aria-hidden="true">
                                <span
                                    v-for="c in calendar"
                                    :key="c.i"
                                    class="cal-cell flex aspect-square items-center justify-center rounded-[10px] text-[11px] tabular-nums"
                                    :class="[
                                        !c.inMonth
                                            ? 'opacity-0'
                                            : c.today
                                              ? 'cal-today bg-accent font-medium text-btn-fg dark:text-black'
                                              : c.attended
                                                ? 'bg-success-soft font-medium text-success'
                                                : c.weekend
                                                  ? 'text-mute'
                                                  : 'bg-surface/70 text-sub',
                                    ]"
                                >
                                    {{ c.day }}
                                </span>
                            </div>
                        </div>
                    </article>

                    <!-- Breaks -->
                    <article data-batch class="spot-card group card relative overflow-hidden p-6 sm:p-7 lg:col-span-4">
                        <span
                            class="spot-glow-green-sm pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100"
                        ></span>
                        <div class="relative">
                            <span class="badge badge-amber"><Coffee class="size-3.5" :stroke-width="2" /> Breaks</span>
                            <h3 class="mt-5 text-xl font-medium tracking-[-0.03em]">Breaks that don't break your math.</h3>
                            <p class="mt-2.5 text-sm leading-relaxed text-sub">
                                Start and end breaks with a tap; they're deducted precisely from your rendered time.
                            </p>
                            <div class="seg-bar mt-6 flex h-3 gap-1 overflow-hidden rounded-full" aria-hidden="true">
                                <span class="seg basis-[42%] rounded-full bg-btn"></span>
                                <span class="seg basis-[12%] rounded-full bg-warning"></span>
                                <span class="seg basis-[46%] rounded-full bg-btn"></span>
                            </div>
                            <div class="seg-legend mt-3 flex items-center justify-between text-[11px] text-sub" aria-hidden="true">
                                <span>Morning shift</span>
                                <span class="font-medium text-warning">60m break</span>
                                <span>Afternoon</span>
                            </div>
                        </div>
                    </article>

                    <!-- Activities -->
                    <article data-batch class="spot-card group card relative overflow-hidden p-6 sm:p-7 lg:col-span-4">
                        <span
                            class="spot-glow-warm-sm pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100"
                        ></span>
                        <div class="relative">
                            <span class="badge badge-violet"><ClipboardList class="size-3.5" :stroke-width="2" /> Activities</span>
                            <h3 class="mt-5 text-xl font-medium tracking-[-0.03em]">Capture what you learned.</h3>
                            <p class="mt-2.5 text-sm leading-relaxed text-sub">
                                Log daily tasks and accomplishments beside your hours, ready for your final report.
                            </p>
                            <ul class="activity-list mt-6 space-y-2 text-sm" aria-hidden="true">
                                <li
                                    v-for="t in activitySamples"
                                    :key="t"
                                    class="activity-item flex items-center gap-2.5 text-fg/85"
                                >
                                    <span class="activity-check flex size-5 shrink-0 items-center justify-center rounded-full bg-success-soft text-success">
                                        <Check class="size-3" :stroke-width="3" />
                                    </span>
                                    {{ t }}
                                </li>
                            </ul>
                        </div>
                    </article>

                    <!-- Reports -->
                    <article data-batch class="spot-card group card relative overflow-hidden p-6 sm:p-7 lg:col-span-4">
                        <span
                            class="spot-glow-cool-sm pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100"
                        ></span>
                        <div class="relative">
                            <span class="badge badge-emerald"><FileDown class="size-3.5" :stroke-width="2" /> Reports</span>
                            <h3 class="mt-5 text-xl font-medium tracking-[-0.03em]">Export-ready in seconds.</h3>
                            <p class="mt-2.5 text-sm leading-relaxed text-sub">
                                Choose a date range and download a polished PDF or a spreadsheet-friendly CSV.
                            </p>
                            <div class="report-tiles mt-6 flex gap-3" aria-hidden="true">
                                <div class="report-tile flex flex-1">
                                    <div class="float flex flex-1 items-center gap-2.5 rounded-[16px] border border-line bg-surface/50 px-3.5 py-3">
                                        <FileText class="size-5 text-danger" :stroke-width="1.5" />
                                        <span class="text-sm font-medium">PDF</span>
                                    </div>
                                </div>
                                <div class="report-tile flex flex-1">
                                    <div class="float flex flex-1 items-center gap-2.5 rounded-[16px] border border-line bg-surface/50 px-3.5 py-3">
                                        <FileText class="size-5 text-success" :stroke-width="1.5" />
                                        <span class="text-sm font-medium">CSV</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>

                    <!-- Audit -->
                    <article data-batch class="spot-card group card relative overflow-hidden p-6 sm:p-8 lg:col-span-6">
                        <span
                            class="spot-glow-green pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100"
                        ></span>
                        <div class="relative">
                            <span class="badge badge-slate"><ScrollText class="size-3.5" :stroke-width="2" /> Audit trail</span>
                            <h3 class="mt-5 text-2xl font-medium tracking-[-0.035em]">A history you can trust.</h3>
                            <p class="mt-3 max-w-md text-sm leading-relaxed text-sub">
                                Corrections, exports and changes are recorded automatically — transparent for you and
                                for anyone who reviews your logbook.
                            </p>
                            <ul class="audit-list mt-6 divide-y divide-line rounded-[18px] border border-line bg-surface/40 text-sm" aria-hidden="true">
                                <li class="audit-row flex items-center justify-between gap-3 px-4 py-3">
                                    <span class="flex items-center gap-2.5"><span class="audit-dot size-1.5 rounded-full bg-success"></span>Time out recorded</span>
                                    <span class="text-xs text-sub tabular-nums">05:04 PM</span>
                                </li>
                                <li class="audit-row flex items-center justify-between gap-3 px-4 py-3">
                                    <span class="flex items-center gap-2.5"><span class="audit-dot size-1.5 rounded-full bg-warning"></span>Correction applied</span>
                                    <span class="text-xs text-sub tabular-nums">Yesterday</span>
                                </li>
                                <li class="audit-row flex items-center justify-between gap-3 px-4 py-3">
                                    <span class="flex items-center gap-2.5"><span class="audit-dot size-1.5 rounded-full bg-info"></span>Report exported</span>
                                    <span class="text-xs text-sub tabular-nums">Mon</span>
                                </li>
                            </ul>
                        </div>
                    </article>

                    <!-- Versioned settings -->
                    <article data-batch class="spot-card group card relative overflow-hidden p-6 sm:p-8 lg:col-span-6">
                        <span
                            class="spot-glow-warm pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100"
                        ></span>
                        <div class="relative">
                            <span class="badge badge-indigo"><GitBranch class="size-3.5" :stroke-width="2" /> Versioned settings</span>
                            <h3 class="mt-5 text-2xl font-medium tracking-[-0.035em]">Change plans, keep the past.</h3>
                            <p class="mt-3 max-w-md text-sm leading-relaxed text-sub">
                                Schedule changed mid-internship? Settings are saved as new versions, and every
                                attendance record keeps the rules it was logged under.
                            </p>
                            <div class="ver-chain mt-8 flex items-center" aria-hidden="true">
                                <template v-for="(v, i) in ['v1', 'v2', 'v3']" :key="v">
                                    <span
                                        class="ver-node flex size-12 shrink-0 items-center justify-center rounded-full border text-sm font-medium"
                                        :class="i === 2 ? 'border-transparent bg-btn text-btn-fg' : 'border-line-strong bg-card text-fg'"
                                    >
                                        {{ v }}
                                    </span>
                                    <span v-if="i < 2" class="ver-line mx-2 h-px flex-1 bg-line-strong"></span>
                                </template>
                                <span class="ver-label ml-4 hidden text-xs text-sub sm:block">Current</span>
                            </div>
                        </div>
                    </article>
                </div>
            </section>

            <!-- ========== How it works ========== -->
            <section id="how" class="scroll-mt-24 border-y border-line bg-surface/40 px-5 py-20 sm:px-8 sm:py-28">
                <div class="mx-auto grid max-w-[1440px] gap-14 lg:grid-cols-[0.8fr_1.2fr] lg:gap-20">
                    <div class="lg:sticky lg:top-32 lg:self-start" data-reveal>
                        <div class="flex items-center gap-3">
                            <p class="eyebrow">How it works</p>
                            <span
                                v-if="activeStep > 0"
                                class="badge badge-indigo tabular-nums"
                                aria-hidden="true"
                            >
                                Step 0{{ activeStep }} / 03
                            </span>
                        </div>
                        <h2 class="mt-4 text-[clamp(2.1rem,4.4vw,3.4rem)] leading-[1.03] font-medium tracking-[-0.05em] text-balance">
                            From first day to final report in three steps.
                        </h2>
                        <p class="mt-5 max-w-sm text-base leading-relaxed text-sub">
                            No training required. Set it up once, then it quietly keeps the record for you.
                        </p>
                        <div class="mt-8">
                            <span class="magnetic inline-block">
                                <RouterLink :to="primaryCta.to" class="btn btn-primary btn-lg">
                                    {{ auth.isAuthenticated ? 'Open dashboard' : 'Start now' }}
                                    <ArrowRight class="size-4" :stroke-width="2" aria-hidden="true" />
                                </RouterLink>
                            </span>
                        </div>
                    </div>

                    <div class="steps relative">
                        <span class="absolute top-6 bottom-6 left-[27px] w-px bg-line-strong" aria-hidden="true"></span>
                        <span
                            class="steps-fill absolute top-6 bottom-6 left-[27px] w-px bg-accent"
                            aria-hidden="true"
                        ></span>
                        <ol class="space-y-6">
                            <li v-for="s in steps" :key="s.n" class="step relative flex gap-5 sm:gap-7" data-batch>
                                <span
                                    class="step-dot relative z-10 flex size-14 shrink-0 items-center justify-center rounded-full border border-line-strong bg-card text-sm font-medium transition-colors duration-500 [&.is-on]:border-transparent [&.is-on]:bg-btn [&.is-on]:text-btn-fg"
                                >
                                    {{ s.n }}
                                </span>
                                <div
                                    class="step-card card flex-1 p-6 transition-colors duration-500 sm:p-7 [&.is-active]:border-line-strong"
                                >
                                    <component :is="s.icon" class="size-5 text-accent" :stroke-width="1.75" aria-hidden="true" />
                                    <h3 class="mt-4 text-xl font-medium tracking-[-0.03em]">{{ s.title }}</h3>
                                    <p class="mt-2.5 text-sm leading-relaxed text-sub">{{ s.text }}</p>
                                </div>
                            </li>
                        </ol>
                    </div>
                </div>
            </section>

            <!-- ========== Privacy ========== -->
            <section id="privacy" class="mx-auto max-w-[1440px] scroll-mt-24 px-5 py-20 sm:px-8 sm:py-28">
                <div class="privacy-shell relative overflow-hidden rounded-[32px] bg-btn px-6 py-14 text-btn-fg sm:px-12 sm:py-20">
                    <div
                        class="privacy-glow glow-warm pointer-events-none absolute -top-32 -right-24 size-[28rem] rounded-full blur-3xl"
                        aria-hidden="true"
                    ></div>
                    <div class="relative grid gap-12 lg:grid-cols-2 lg:items-center">
                        <div data-reveal>
                            <p class="text-[11px] font-medium tracking-[0.14em] uppercase opacity-60">Privacy & integrity</p>
                            <h2 class="mt-4 text-[clamp(2.1rem,4.4vw,3.4rem)] leading-[1.03] font-medium tracking-[-0.05em] text-balance">
                                Private by default. Honest by design.
                            </h2>
                            <p class="mt-5 max-w-md text-base leading-relaxed opacity-70">
                                Your hours are yours. The tracker is built so records stay accurate, attributable and
                                clearly labelled for what they are.
                            </p>
                        </div>
                        <ul class="space-y-3">
                            <li
                                v-for="p in privacy"
                                :key="p.text"
                                data-batch
                                class="flex items-start gap-4 rounded-[20px] border border-current/15 bg-current/[0.05] p-5"
                            >
                                <component :is="p.icon" class="mt-0.5 size-5 shrink-0" :stroke-width="1.75" aria-hidden="true" />
                                <span class="text-sm leading-relaxed opacity-90">{{ p.text }}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- ========== Verified intern reviews (hidden when 0 approved reviews exist) ========== -->
            <section
                v-if="publicReviews.length > 0"
                id="reviews"
                class="mx-auto max-w-[1440px] scroll-mt-24 px-5 pb-20 sm:px-8 sm:pb-24"
                aria-labelledby="intern-reviews-heading"
            >
                <div class="mx-auto max-w-2xl text-center">
                    <p class="eyebrow">Verified interns</p>
                    <h2
                        id="intern-reviews-heading"
                        class="mt-4 text-[clamp(2rem,4.2vw,3.2rem)] leading-[1.05] font-medium tracking-[-0.05em] text-balance"
                    >
                        What students say.
                    </h2>
                    <div
                        v-if="reviewsMeta.average_rating"
                        class="mt-4 inline-flex items-center gap-2 rounded-full border border-line bg-card px-4 py-1.5 text-xs font-medium text-fg"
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
                    class="mt-12 grid gap-4"
                    :class="
                        publicReviews.length === 1
                            ? 'mx-auto max-w-xl grid-cols-1'
                            : publicReviews.length === 2
                              ? 'mx-auto max-w-4xl sm:grid-cols-2'
                              : 'sm:grid-cols-2 lg:grid-cols-3'
                    "
                >
                    <article
                        v-for="review in publicReviews"
                        :key="review.id"
                        class="card card-pad flex flex-col justify-between gap-5 transition hover:border-line-strong"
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
                                    class="badge badge-indigo inline-flex items-center gap-1"
                                >
                                    <Pin class="size-3" aria-hidden="true" />
                                    Featured
                                </span>
                            </div>
                            <h3 v-if="review.headline" class="mt-4 text-base font-medium tracking-[-0.02em] text-fg">
                                {{ review.headline }}
                            </h3>
                            <p class="mt-2.5 text-sm leading-relaxed whitespace-pre-line text-sub">
                                “{{ review.body }}”
                            </p>
                        </div>

                        <div class="flex items-end justify-between gap-3 border-t border-line pt-4">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-fg">{{ review.display_name }}</p>
                                <p v-if="review.display_context" class="mt-0.5 truncate text-xs text-sub">
                                    {{ review.display_context }}
                                </p>
                            </div>
                            <span v-if="review.published_at" class="shrink-0 text-[11px] text-mute tabular-nums">
                                {{ formatReviewDate(review.published_at) }}
                            </span>
                        </div>
                    </article>
                </div>
            </section>

            <!-- ========== Final CTA ========== -->
            <section class="cta-block relative isolate px-5 pt-6 pb-24 sm:px-8 sm:pb-32">
                <div class="pointer-events-none absolute inset-0 -z-10 overflow-hidden" aria-hidden="true">
                    <div
                        class="cta-glow glow-warm absolute bottom-0 left-1/2 size-[40rem] -translate-x-1/2 rounded-full blur-3xl"
                    ></div>
                </div>
                <div class="mx-auto max-w-[900px] text-center">
                    <h2 class="text-[clamp(2.6rem,7vw,5.4rem)] leading-[1] font-medium tracking-[-0.06em] text-balance">
                        <template v-for="(w, i) in ctaWords" :key="i">
                            <span class="-mb-[0.12em] inline-block overflow-hidden pb-[0.12em] align-top">
                                <span class="cta-word inline-block origin-bottom-left" :class="i > 3 ? 'text-accent' : ''">
                                    {{ w }}
                                </span>
                            </span><template v-if="i < ctaWords.length - 1">{{ ' ' }}</template>
                        </template>
                    </h2>
                    <p class="cta-sub mx-auto mt-6 max-w-md text-base leading-relaxed text-sub">
                        Create your account in a minute and let every duty hour count.
                    </p>
                    <div class="cta-actions mt-9 flex flex-col items-center justify-center gap-3 sm:flex-row">
                        <div class="w-full sm:w-auto">
                            <span class="magnetic block w-full sm:inline-block sm:w-auto">
                                <RouterLink :to="primaryCta.to" class="btn btn-primary btn-lg w-full sm:w-auto">
                                    {{ primaryCta.label }}
                                    <ArrowRight class="size-4" :stroke-width="2" aria-hidden="true" />
                                </RouterLink>
                            </span>
                        </div>
                        <div v-if="!auth.isAuthenticated" class="w-full sm:w-auto">
                            <span class="magnetic block w-full sm:inline-block sm:w-auto">
                                <RouterLink :to="{ name: 'login' }" class="btn btn-secondary btn-lg w-full sm:w-auto">
                                    I already have an account
                                </RouterLink>
                            </span>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <!-- ========== Footer ========== -->
        <footer class="border-t border-line px-5 py-8 sm:px-8">
            <div class="mx-auto flex max-w-[1440px] flex-col items-center justify-between gap-4 text-xs text-sub sm:flex-row">
                <div class="flex items-center gap-2.5">
                    <BrandMark class="size-7 shrink-0" />
                    <span class="font-medium text-fg">OJT Duty Hours Tracker</span>
                </div>
                <p>Private, traceable internship records · © {{ year }}</p>
                <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2">
                    <RouterLink :to="{ name: 'privacy-policy' }" class="hover:text-fg">Privacy Policy</RouterLink>
                    <RouterLink :to="{ name: 'terms-of-service' }" class="hover:text-fg">Terms of Service</RouterLink>
                    <RouterLink v-if="!auth.isAuthenticated" :to="{ name: 'login' }" class="hover:text-fg">Sign in</RouterLink>
                    <RouterLink v-if="!auth.isAuthenticated" :to="{ name: 'register' }" class="hover:text-fg">Register</RouterLink>
                    <RouterLink v-else :to="{ name: 'dashboard' }" class="hover:text-fg">Dashboard</RouterLink>
                </div>
            </div>
        </footer>
    </div>
</template>
