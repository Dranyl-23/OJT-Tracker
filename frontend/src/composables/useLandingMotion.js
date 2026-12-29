import Lenis from 'lenis';
import { onBeforeUnmount, onMounted, ref } from 'vue';

function clamp(value, min, max) {
    return Math.min(max, Math.max(min, value));
}

function easeOutCubic(t) {
    const inv = 1 - clamp(t, 0, 1);
    return 1 - inv * inv * inv;
}

function easeInOutCubic(t) {
    const x = clamp(t, 0, 1);
    return x < 0.5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2;
}

/**
 * 60/120fps compositor-only landing scroll choreography powered by Lenis:
 * - Desktop: Lenis smoothWheel with scroll-behavior:auto override so CSS smooth scroll
 *   never fights rAF updates. Synchronously updates GPU transforms inside Lenis's rAF tick.
 * - Mobile / touch: syncTouch:false keeps 100% native OS touch momentum with zero input delay.
 * - Writes ONLY compositor-friendly CSS custom properties (transform / opacity) with
 *   memoization so unchanged frames do zero DOM writes and trigger zero paints or reflows.
 */
export function useLandingMotion({ rootRef, heroFrameRef, showcaseFrameRef, progressRef, darkBandRefs }) {
    const isFloatingHeader = ref(false);
    const isHeaderOnDark = ref(false);
    const reducedMotion = ref(false);

    let lenis = null;
    let rafId = 0;
    let measureRafId = 0;
    let observer = null;
    let resizeObserver = null;

    let metrics = {
        vh: 900,
        vw: 1440,
        maxScroll: 1,
        heroStart: 0,
        heroHeight: 640,
        showcaseTop: 1200,
        showcaseHeight: 560,
        darkRanges: [],
    };

    // Memoized CSSOM writer (skips redundant style mutations per frame)
    const cssVarCache = new WeakMap();
    function setCssVar(el, prop, value) {
        if (!el) return;
        let map = cssVarCache.get(el);
        if (!map) {
            map = Object.create(null);
            cssVarCache.set(el, map);
        }
        if (map[prop] === value) return;
        map[prop] = value;
        el.style.setProperty(prop, value);
    }

    function measure() {
        measureRafId = 0;
        const scrollY = lenis ? lenis.scroll : window.scrollY || window.pageYOffset || 0;
        const vh = window.innerHeight || 900;
        const vw = window.innerWidth || 1440;
        const docMax = Math.max(1, document.documentElement.scrollHeight - vh);

        const heroEl = heroFrameRef?.value;
        const heroRect = heroEl ? heroEl.getBoundingClientRect() : null;
        const showcaseEl = showcaseFrameRef?.value;
        const showcaseRect = showcaseEl ? showcaseEl.getBoundingClientRect() : null;

        const bands = Array.isArray(darkBandRefs?.value)
            ? darkBandRefs.value
            : darkBandRefs
              ? darkBandRefs.map((r) => r?.value).filter(Boolean)
              : [];

        const darkRanges = bands
            .filter(Boolean)
            .map((el) => {
                const r = el.getBoundingClientRect();
                return { top: r.top + scrollY, bottom: r.bottom + scrollY };
            });

        metrics = {
            vh,
            vw,
            maxScroll: docMax,
            heroStart: heroRect ? heroRect.top + scrollY : 360,
            heroHeight: heroRect ? Math.max(280, heroRect.height) : 640,
            showcaseTop: showcaseRect ? showcaseRect.top + scrollY : 1200,
            showcaseHeight: showcaseRect ? Math.max(280, showcaseRect.height) : 560,
            darkRanges,
        };
    }

    function scheduleMeasure() {
        if (measureRafId) return;
        measureRafId = window.requestAnimationFrame(() => {
            measure();
            renderFrame(lenis ? lenis.scroll : window.scrollY || 0, lenis?.limit || metrics.maxScroll);
        });
    }

    function renderFrame(scrollY, limit) {
        const y = typeof scrollY === 'number' ? scrollY : window.scrollY || window.pageYOffset || 0;
        const max = Math.max(1, typeof limit === 'number' && limit > 0 ? limit : metrics.maxScroll);
        const vh = metrics.vh;
        const isMobile = metrics.vw < 768;

        // 1. Hairline top progress bar (scaleX only -> compositor thread)
        const progress = clamp(y / max, 0, 1);
        setCssVar(progressRef?.value, '--st-scroll-progress', progress.toFixed(4));

        // 2. Floating frosted pill header & dark-section contrast flip
        const floating = y > 130;
        if (isFloatingHeader.value !== floating) {
            isFloatingHeader.value = floating;
        }
        const pillMidY = y + 36;
        const overDark = metrics.darkRanges.some((band) => pillMidY >= band.top && pillMidY <= band.bottom);
        if (isHeaderOnDark.value !== overDark) {
            isHeaderOnDark.value = overDark;
        }

        if (reducedMotion.value) return;

        // 3. Hero framed dashboard preview scroll-scrub (pure transform + opacity, zero paint)
        const heroEl = heroFrameRef?.value;
        if (heroEl) {
            const settleSpan = Math.min(420, Math.max(220, vh * 0.45));
            const settleT = easeOutCubic(clamp(y / settleSpan, 0, 1));

            const exitStart = Math.max(settleSpan, metrics.heroStart + metrics.heroHeight * 0.42 - vh * 0.25);
            const exitSpan = Math.max(280, vh * 0.6);
            const exitT = easeInOutCubic(clamp((y - exitStart) / exitSpan, 0, 1));

            const scaleStart = isMobile ? 0.985 : 0.972;
            const scaleDelta = 1 - scaleStart;
            const scale = scaleStart + scaleDelta * settleT - (isMobile ? 0.01 : 0.018) * exitT;
            const translateY = (isMobile ? 10 : 14) * (1 - settleT) - (isMobile ? 6 : 12) * exitT;
            const opacity = 1 - 0.1 * exitT;
            const auraOpacity = 0.58 + 0.42 * settleT - 0.5 * exitT;

            setCssVar(heroEl, '--st-frame-scale', scale.toFixed(4));
            setCssVar(heroEl, '--st-frame-y', `${translateY.toFixed(2)}px`);
            setCssVar(heroEl, '--st-frame-opacity', opacity.toFixed(3));
            setCssVar(heroEl, '--st-aura-opacity', clamp(auraOpacity, 0, 1).toFixed(3));
        }

        // 4. Feature showcase card subtle vertical parallax (desktop & tablet; minimal on mobile)
        const showcaseEl = showcaseFrameRef?.value;
        if (showcaseEl) {
            const centerOffset = (y + vh * 0.5 - (metrics.showcaseTop + metrics.showcaseHeight * 0.5)) / vh;
            const clamped = clamp(centerOffset, -1, 1);
            const sy = clamped * (isMobile ? -8 : -18);
            const sScale = 1 - Math.abs(clamped) * (isMobile ? 0.008 : 0.018);
            setCssVar(showcaseEl, '--st-showcase-y', `${sy.toFixed(2)}px`);
            setCssVar(showcaseEl, '--st-showcase-scale', sScale.toFixed(4));
        }
    }

    function onNativeScroll() {
        // When Lenis is driving scroll on desktop, its own scroll callback updates synchronously
        if (lenis) return;
        if (!rafId) {
            rafId = window.requestAnimationFrame(() => {
                rafId = 0;
                renderFrame(window.scrollY || window.pageYOffset || 0, metrics.maxScroll);
            });
        }
    }

    function scrollToSelector(selector) {
        const target = typeof selector === 'string' ? document.querySelector(selector) : selector;
        if (!target) return;

        if (lenis && !reducedMotion.value) {
            lenis.scrollTo(target, { offset: -76, duration: 0.9 });
            return;
        }

        const rect = target.getBoundingClientRect();
        const dest = Math.max(0, (window.scrollY || 0) + rect.top - 76);
        window.scrollTo({ top: dest, behavior: reducedMotion.value ? 'auto' : 'smooth' });
    }

    function observeReveals() {
        const root = rootRef?.value;
        if (!root) return;
        const targets = root.querySelectorAll('[data-reveal]:not(.is-revealed)');
        if (!targets.length) return;

        if (reducedMotion.value || typeof window.IntersectionObserver === 'undefined') {
            targets.forEach((el) => el.classList.add('is-revealed'));
            return;
        }

        if (!observer) {
            observer = new window.IntersectionObserver(
                (entries) => {
                    for (const entry of entries) {
                        if (entry.isIntersecting) {
                            entry.target.classList.add('is-revealed');
                            observer?.unobserve(entry.target);
                        }
                    }
                },
                // Trigger slightly ahead of entering the viewport so fast scrolls never see blank gaps
                { threshold: 0.01, rootMargin: '0px 0px 60px 0px' },
            );
        }

        targets.forEach((el) => observer.observe(el));
    }

    function refresh() {
        scheduleMeasure();
        observeReveals();
    }

    onMounted(() => {
        reducedMotion.value = Boolean(window.matchMedia?.('(prefers-reduced-motion: reduce)').matches);
        const finePointer = Boolean(window.matchMedia?.('(pointer: fine)').matches);

        measure();
        observeReveals();

        if (!reducedMotion.value && finePointer) {
            lenis = new Lenis({
                lerp: 0.14,
                smoothWheel: true,
                syncTouch: false,
                wheelMultiplier: 1,
                autoRaf: true,
            });
            lenis.on('scroll', ({ scroll, limit }) => {
                renderFrame(scroll, limit);
            });
        } else {
            window.addEventListener('scroll', onNativeScroll, { passive: true });
        }

        renderFrame(lenis ? lenis.scroll : window.scrollY || 0, lenis?.limit || metrics.maxScroll);
        window.addEventListener('resize', scheduleMeasure, { passive: true });

        if (typeof window.ResizeObserver !== 'undefined' && rootRef?.value) {
            resizeObserver = new window.ResizeObserver(scheduleMeasure);
            resizeObserver.observe(rootRef.value);
        }
    });

    onBeforeUnmount(() => {
        window.removeEventListener('scroll', onNativeScroll);
        window.removeEventListener('resize', scheduleMeasure);
        if (lenis) {
            lenis.destroy();
            lenis = null;
        }
        if (rafId) window.cancelAnimationFrame(rafId);
        if (measureRafId) window.cancelAnimationFrame(measureRafId);
        if (observer) observer.disconnect();
        if (resizeObserver) resizeObserver.disconnect();
    });

    return {
        isFloatingHeader,
        isHeaderOnDark,
        reducedMotion,
        refresh,
        scrollToSelector,
    };
}
