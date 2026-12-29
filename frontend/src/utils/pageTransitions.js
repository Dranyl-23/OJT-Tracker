import gsap from 'gsap';

const AUTH_ROUTE_NAMES = new Set([
    'login',
    'register',
    'forgot-password',
    'reset-password',
    'verify-email',
    'two-factor',
]);

export function isAuthRoute(name) {
    return typeof name === 'string' && AUTH_ROUTE_NAMES.has(name);
}

export function prefersReducedMotion() {
    return Boolean(window.matchMedia?.('(prefers-reduced-motion: reduce)').matches);
}

/**
 * Top-level shell leave animation (Landing <-> Auth, etc.).
 * Uses GPU-composited transform + opacity only (strict-CSP safe CSSOM writes).
 */
export function runShellLeave(el, { from, to }, done) {
    if (!el || prefersReducedMotion()) {
        done();
        return;
    }

    gsap.killTweensOf(el);

    const fromLandingToAuth = from === 'landing' && isAuthRoute(to);
    const fromAuthToLanding = isAuthRoute(from) && to === 'landing';

    if (fromLandingToAuth) {
        gsap.to(el, {
            opacity: 0,
            y: -16,
            scale: 0.994,
            duration: 0.22,
            ease: 'power2.in',
            force3D: true,
            onComplete: done,
        });
        return;
    }

    if (fromAuthToLanding) {
        const aside = el.querySelector('[data-auth-aside]');
        const stage = el.querySelector('[data-auth-stage]');
        const topbar = el.querySelector('[data-auth-topbar]');
        const hasSplit = Boolean(aside && stage && window.innerWidth >= 1024);

        if (hasSplit) {
            gsap.killTweensOf([aside, stage, topbar].filter(Boolean));
            const tl = gsap.timeline({ onComplete: done });
            tl.to(aside, { x: -20, opacity: 0, duration: 0.22, ease: 'power2.in', force3D: true }, 0)
                .to(stage, { y: 14, opacity: 0, duration: 0.2, ease: 'power2.in', force3D: true }, 0);
            if (topbar) {
                tl.to(topbar, { y: -6, opacity: 0, duration: 0.16, ease: 'power2.in', force3D: true }, 0);
            }
            return;
        }

        gsap.to(el, {
            opacity: 0,
            y: 12,
            duration: 0.2,
            ease: 'power2.in',
            force3D: true,
            onComplete: done,
        });
        return;
    }

    gsap.to(el, {
        opacity: 0,
        duration: 0.14,
        ease: 'power1.in',
        onComplete: done,
    });
}

export function prepareShellEnter(el, { from, to }) {
    if (!el || prefersReducedMotion()) return;
    const enteringAuth = isAuthRoute(to) && from === 'landing';
    const enteringLanding = to === 'landing' && isAuthRoute(from);

    if (enteringAuth || enteringLanding) {
        gsap.set(el, { opacity: 0 });
    }
}

/**
 * Top-level shell enter animation (Landing <-> Auth, etc.).
 * Clears transform/opacity on completion so position:fixed children keep viewport anchoring.
 */
export function runShellEnter(el, { from, to, toHash }, done) {
    if (!toHash) {
        window.scrollTo({ top: 0, behavior: 'instant' });
    }

    if (!el || prefersReducedMotion()) {
        if (el) gsap.set(el, { clearProps: 'transform,opacity' });
        done();
        return;
    }

    gsap.killTweensOf(el);

    const enteringAuth = isAuthRoute(to) && from === 'landing';
    const enteringLanding = to === 'landing' && isAuthRoute(from);

    if (enteringAuth) {
        const aside = el.querySelector('[data-auth-aside]');
        const asideItems = el.querySelectorAll('[data-auth-aside-item]');
        const stage = el.querySelector('[data-auth-stage]');
        const topbar = el.querySelector('[data-auth-topbar]');
        const hasSplit = Boolean(aside && stage && window.innerWidth >= 1024);

        if (hasSplit) {
            const targets = [el, aside, stage, topbar, ...asideItems].filter(Boolean);
            gsap.killTweensOf(targets);
            gsap.set(el, { opacity: 1 });

            const tl = gsap.timeline({
                onComplete: () => {
                    gsap.set(targets, { clearProps: 'transform,opacity' });
                    done();
                },
            });

            tl.fromTo(
                aside,
                { x: -24, opacity: 0 },
                { x: 0, opacity: 1, duration: 0.44, ease: 'power3.out', force3D: true },
                0,
            );

            if (asideItems.length) {
                tl.fromTo(
                    asideItems,
                    { y: 12, opacity: 0 },
                    { y: 0, opacity: 1, duration: 0.38, stagger: 0.04, ease: 'power3.out', force3D: true },
                    0.06,
                );
            }

            if (topbar) {
                tl.fromTo(
                    topbar,
                    { y: -6, opacity: 0 },
                    { y: 0, opacity: 1, duration: 0.32, ease: 'power2.out', force3D: true },
                    0.04,
                );
            }

            tl.fromTo(
                stage,
                { y: 18, opacity: 0 },
                { y: 0, opacity: 1, duration: 0.44, ease: 'power3.out', force3D: true },
                0.05,
            );
            return;
        }

        gsap.fromTo(
            el,
            { opacity: 0, y: 16 },
            {
                opacity: 1,
                y: 0,
                duration: 0.38,
                ease: 'power3.out',
                force3D: true,
                clearProps: 'transform,opacity',
                onComplete: done,
            },
        );
        return;
    }

    if (enteringLanding) {
        gsap.fromTo(
            el,
            { opacity: 0, y: 14 },
            {
                opacity: 1,
                y: 0,
                duration: 0.4,
                ease: 'power3.out',
                force3D: true,
                clearProps: 'transform,opacity',
                onComplete: done,
            },
        );
        return;
    }

    gsap.fromTo(
        el,
        { opacity: 0 },
        {
            opacity: 1,
            duration: 0.16,
            ease: 'power2.out',
            clearProps: 'opacity',
            onComplete: done,
        },
    );
}

/**
 * Unified, glitch-free directional GSAP card swap inside persistent AuthLayout
 * (Login <-> Register <-> Forgot Password).
 * Moves the entire card as one cohesive layer and smoothly interpolates wrapper height
 * so inputs, Google button, Turnstile, and footer links never stagger-flash or snap vertically.
 */
export function runAuthCardLeave(el, { direction, container }, done) {
    if (!el || prefersReducedMotion()) {
        done();
        return;
    }

    if (container) {
        gsap.killTweensOf(container);
        gsap.set(container, { height: container.offsetHeight, overflow: 'hidden' });
    }

    gsap.killTweensOf(el);
    gsap.to(el, {
        opacity: 0,
        x: direction * -18,
        duration: 0.17,
        ease: 'power2.in',
        force3D: true,
        onComplete: done,
    });
}

export function prepareAuthCardEnter(el, direction) {
    if (!el || prefersReducedMotion()) return;
    gsap.set(el, { opacity: 0, x: direction * 20, force3D: true });
}

export function runAuthCardEnter(el, { direction, container }, done) {
    if (!el || prefersReducedMotion()) {
        if (el) gsap.set(el, { clearProps: 'transform,opacity' });
        if (container) gsap.set(container, { clearProps: 'height,overflow' });
        done();
        return;
    }

    gsap.killTweensOf(el);

    const tl = gsap.timeline({
        onComplete: () => {
            gsap.set(el, { clearProps: 'transform,opacity' });
            if (container) gsap.set(container, { clearProps: 'height,overflow' });
            done();
        },
    });

    if (container) {
        const targetHeight = el.offsetHeight;
        if (targetHeight > 0) {
            tl.to(
                container,
                {
                    height: targetHeight,
                    duration: 0.34,
                    ease: 'power3.out',
                },
                0,
            );
        }
    }

    tl.fromTo(
        el,
        { opacity: 0, x: direction * 20 },
        {
            opacity: 1,
            x: 0,
            duration: 0.34,
            ease: 'power3.out',
            force3D: true,
        },
        0,
    );
}
