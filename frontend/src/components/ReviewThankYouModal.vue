<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { ArrowRight, Heart, Pencil, Sparkles, Star, X } from '@lucide/vue';
import gsap from 'gsap';
import { useModalStack } from '@/composables/useModalStack';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    review: { type: Object, default: null },
    isUpdate: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'edit']);

const panelRef = ref(null);
const canvasRef = ref(null);
const previewCardRef = ref(null);

const { id, zIndex, push, remove } = useModalStack();
const titleId = `review-thank-you-title-${id}`;

const burstCount = ref(0);
const badgeBouncing = ref(false);
const activeJumpStar = ref(0);

let previouslyFocused = null;
let rafId = null;
let particles = [];
let launchTimers = [];
let resizeHandler = null;
let tiltCleanups = [];

const PALETTE_LIGHT = ['#b34e1f', '#e06c38', '#f59e0b', '#15803d', '#fb923c', '#161513'];
const PALETTE_DARK = ['#e06c38', '#fb923c', '#fbbf24', '#34d399', '#f4f1ea', '#f97316'];

const thankYouName = computed(() => {
    const raw = String(props.review?.display_name || '').trim();
    return raw || 'friend';
});

const ratingValue = computed(() => {
    const n = Number(props.review?.rating || 5);
    return Math.min(5, Math.max(1, Number.isFinite(n) ? n : 5));
});

function prefersReducedMotion() {
    return typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function getPalette() {
    if (typeof document !== 'undefined' && document.documentElement.classList.contains('dark')) {
        return PALETTE_DARK;
    }
    return PALETTE_LIGHT;
}

function resizeCanvas() {
    const canvas = canvasRef.value;
    if (!canvas) return;
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.floor(window.innerWidth * dpr);
    canvas.height = Math.floor(window.innerHeight * dpr);
    const ctx = canvas.getContext('2d');
    if (ctx) ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
}

function drawFourPointStar(ctx, size) {
    ctx.beginPath();
    const inner = size * 0.42;
    for (let i = 0; i < 8; i += 1) {
        const r = i % 2 === 0 ? size : inner;
        const angle = (i * Math.PI) / 4;
        const x = Math.cos(angle) * r;
        const y = Math.sin(angle) * r;
        if (i === 0) ctx.moveTo(x, y);
        else ctx.lineTo(x, y);
    }
    ctx.closePath();
    ctx.fill();
}

function spawnParticles({ x, y, count = 34, spread = Math.PI * 2, baseAngle = -Math.PI / 2, minSpeed = 4, maxSpeed = 11 }) {
    if (prefersReducedMotion()) return;
    const colors = getPalette();
    const shapes = ['ribbon', 'ribbon', 'star', 'dot'];

    for (let i = 0; i < count; i += 1) {
        const angle = baseAngle + (Math.random() - 0.5) * spread;
        const speed = minSpeed + Math.random() * (maxSpeed - minSpeed);
        particles.push({
            x,
            y,
            vx: Math.cos(angle) * speed,
            vy: Math.sin(angle) * speed - (Math.random() * 2.2),
            gravity: 0.22 + Math.random() * 0.12,
            drag: 0.982 + Math.random() * 0.01,
            size: 4 + Math.random() * 5.5,
            color: colors[Math.floor(Math.random() * colors.length)],
            shape: shapes[Math.floor(Math.random() * shapes.length)],
            rotation: Math.random() * Math.PI * 2,
            vRot: (Math.random() - 0.5) * 0.24,
            tilt: Math.random() * Math.PI,
            vTilt: 0.08 + Math.random() * 0.12,
            alpha: 1,
            decay: 0.008 + Math.random() * 0.007,
        });
    }

    if (particles.length > 360) {
        particles = particles.slice(-360);
    }

    startLoop();
}

function startLoop() {
    if (rafId !== null) return;
    const step = () => {
        const canvas = canvasRef.value;
        if (!canvas) {
            rafId = null;
            return;
        }
        const ctx = canvas.getContext('2d');
        if (!ctx) {
            rafId = null;
            return;
        }

        ctx.clearRect(0, 0, window.innerWidth, window.innerHeight);

        const next = [];
        for (let i = 0; i < particles.length; i += 1) {
            const p = particles[i];
            p.vx *= p.drag;
            p.vy = p.vy * p.drag + p.gravity;
            p.x += p.vx + Math.sin(p.tilt) * 0.6;
            p.y += p.vy;
            p.rotation += p.vRot;
            p.tilt += p.vTilt;
            p.alpha -= p.decay;

            if (p.alpha <= 0.02 || p.y > window.innerHeight + 40) continue;
            next.push(p);

            ctx.save();
            ctx.globalAlpha = Math.max(0, Math.min(1, p.alpha));
            ctx.translate(p.x, p.y);
            ctx.rotate(p.rotation);
            ctx.fillStyle = p.color;

            if (p.shape === 'ribbon') {
                const scaleY = Math.cos(p.tilt);
                ctx.scale(1, Math.abs(scaleY) < 0.2 ? 0.2 : scaleY);
                ctx.fillRect(-p.size * 0.65, -p.size * 0.35, p.size * 1.3, p.size * 0.7);
            } else if (p.shape === 'star') {
                drawFourPointStar(ctx, p.size * 0.75);
            } else {
                ctx.beginPath();
                ctx.arc(0, 0, p.size * 0.42, 0, Math.PI * 2);
                ctx.fill();
            }
            ctx.restore();
        }

        particles = next;
        if (particles.length > 0) {
            rafId = window.requestAnimationFrame(step);
        } else {
            ctx.clearRect(0, 0, window.innerWidth, window.innerHeight);
            rafId = null;
        }
    };

    rafId = window.requestAnimationFrame(step);
}

function stopLoop() {
    if (rafId !== null) {
        window.cancelAnimationFrame(rafId);
        rafId = null;
    }
    for (const t of launchTimers) window.clearTimeout(t);
    launchTimers = [];
    particles = [];
    const canvas = canvasRef.value;
    if (canvas) {
        const ctx = canvas.getContext('2d');
        ctx?.clearRect(0, 0, window.innerWidth, window.innerHeight);
    }
}

function launchOpeningSalvo() {
    if (prefersReducedMotion()) return;
    const w = window.innerWidth;
    const h = window.innerHeight;

    // Dual side cannons angled inward & upward
    spawnParticles({ x: w * 0.14, y: h * 0.72, count: 42, baseAngle: -Math.PI / 3, spread: 0.75, minSpeed: 8, maxSpeed: 16 });
    spawnParticles({ x: w * 0.86, y: h * 0.72, count: 42, baseAngle: (-2 * Math.PI) / 3, spread: 0.75, minSpeed: 8, maxSpeed: 16 });

    // Center celebratory burst right behind the medallion
    launchTimers.push(
        window.setTimeout(() => {
            spawnParticles({ x: w * 0.5, y: h * 0.34, count: 46, baseAngle: -Math.PI / 2, spread: Math.PI * 1.5, minSpeed: 4, maxSpeed: 11 });
        }, 210),
    );
}

function pulseBadge() {
    badgeBouncing.value = false;
    nextTick(() => {
        badgeBouncing.value = true;
        launchTimers.push(
            window.setTimeout(() => {
                badgeBouncing.value = false;
            }, 520),
        );
    });
}

function triggerCelebrateButton(event) {
    burstCount.value += 1;
    pulseBadge();
    const rect = event?.currentTarget?.getBoundingClientRect?.();
    if (rect) {
        spawnParticles({
            x: rect.left + rect.width / 2,
            y: rect.top + rect.height / 2,
            count: 32,
            baseAngle: -Math.PI / 2,
            spread: Math.PI * 1.25,
            minSpeed: 5,
            maxSpeed: 13,
        });
    }
    launchOpeningSalvo();
}

function triggerAtEvent(event, count = 28) {
    if (!event) return;
    const target = event.target;
    if (target instanceof Element && target.closest('a, button[data-no-burst]')) return;
    burstCount.value += 1;
    const rect = event.currentTarget instanceof Element ? event.currentTarget.getBoundingClientRect() : null;
    const x = typeof event.clientX === 'number' && event.clientX > 0
        ? event.clientX
        : rect
          ? rect.left + rect.width / 2
          : window.innerWidth / 2;
    const y = typeof event.clientY === 'number' && event.clientY > 0
        ? event.clientY
        : rect
          ? rect.top + rect.height / 2
          : window.innerHeight / 2;
    spawnParticles({ x, y, count, spread: Math.PI * 2, minSpeed: 3.5, maxSpeed: 10.5 });
}

function onMedallionClick(event) {
    event.stopPropagation();
    burstCount.value += 1;
    pulseBadge();
    const rect = event.currentTarget.getBoundingClientRect();
    spawnParticles({
        x: rect.left + rect.width / 2,
        y: rect.top + rect.height / 2,
        count: 42,
        spread: Math.PI * 2,
        minSpeed: 4,
        maxSpeed: 12,
    });
}

function onStarClick(starIndex, event) {
    event.stopPropagation();
    burstCount.value += 1;
    activeJumpStar.value = 0;
    nextTick(() => {
        activeJumpStar.value = starIndex;
        launchTimers.push(
            window.setTimeout(() => {
                if (activeJumpStar.value === starIndex) activeJumpStar.value = 0;
            }, 460),
        );
    });
    const rect = event.currentTarget.getBoundingClientRect();
    spawnParticles({
        x: rect.left + rect.width / 2,
        y: rect.top + rect.height / 2,
        count: 20,
        baseAngle: -Math.PI / 2,
        spread: Math.PI * 1.6,
        minSpeed: 3,
        maxSpeed: 9,
    });
}

function attachPreviewTilt() {
    detachPreviewTilt();
    if (prefersReducedMotion()) return;
    if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;
    const card = previewCardRef.value;
    if (!card) return;

    gsap.set(card, { transformPerspective: 900, transformStyle: 'preserve-3d' });
    const rotY = gsap.quickTo(card, 'rotationY', { duration: 0.45, ease: 'power3.out' });
    const rotX = gsap.quickTo(card, 'rotationX', { duration: 0.45, ease: 'power3.out' });

    const onMove = (e) => {
        const r = card.getBoundingClientRect();
        const nx = (e.clientX - r.left) / r.width - 0.5;
        const ny = (e.clientY - r.top) / r.height - 0.5;
        rotY(nx * 10);
        rotX(-ny * 8);
        card.style.setProperty('--rx', `${e.clientX - r.left}px`);
        card.style.setProperty('--ry', `${e.clientY - r.top}px`);
    };
    const onLeave = () => {
        rotY(0);
        rotX(0);
    };

    card.addEventListener('pointermove', onMove);
    card.addEventListener('pointerleave', onLeave);
    tiltCleanups.push(() => {
        card.removeEventListener('pointermove', onMove);
        card.removeEventListener('pointerleave', onLeave);
        gsap.set(card, { clearProps: 'transform' });
    });
}

function detachPreviewTilt() {
    tiltCleanups.splice(0).forEach((fn) => fn());
}

function close() {
    emit('update:modelValue', false);
}

function editReview() {
    close();
    emit('edit');
}

function openModal() {
    burstCount.value = 0;
    previouslyFocused = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    push({ panelRef, close });

    nextTick(() => {
        panelRef.value?.focus?.();
        resizeCanvas();
        resizeHandler = () => resizeCanvas();
        window.addEventListener('resize', resizeHandler, { passive: true });
        attachPreviewTilt();
        launchOpeningSalvo();
    });
}

function releaseModal() {
    stopLoop();
    detachPreviewTilt();
    if (resizeHandler) {
        window.removeEventListener('resize', resizeHandler);
        resizeHandler = null;
    }
    const wasTop = remove();
    if (wasTop && previouslyFocused && previouslyFocused.isConnected && previouslyFocused !== document.body) {
        const target = previouslyFocused;
        nextTick(() => target.focus?.());
    }
    previouslyFocused = null;
}

watch(
    () => props.modelValue,
    (open) => {
        if (open) openModal();
        else releaseModal();
    },
);

onBeforeUnmount(() => {
    if (props.modelValue) releaseModal();
    else stopLoop();
});
</script>

<template>
    <Teleport to="body">
        <Transition name="celebrate-modal">
            <div
                v-if="modelValue && review"
                class="fixed inset-0 flex items-center justify-center p-4 sm:p-6"
                :style="{ zIndex }"
                role="dialog"
                aria-modal="true"
                :aria-labelledby="titleId"
                data-review-thank-you-modal
            >
                <!-- Backdrop -->
                <div
                    class="absolute inset-0 bg-black/55 backdrop-blur-md dark:bg-black/75"
                    @click="close"
                ></div>

                <!-- Interactive full-viewport physics confetti canvas -->
                <canvas
                    ref="canvasRef"
                    class="pointer-events-none fixed inset-0 z-20 size-full"
                    aria-hidden="true"
                ></canvas>

                <!-- Celebration Card -->
                <div
                    ref="panelRef"
                    tabindex="-1"
                    class="celebrate-panel relative z-10 flex max-h-[92dvh] w-full max-w-xl flex-col overflow-hidden rounded-[30px] border border-line-strong/80 bg-card shadow-[var(--float-shadow)] focus:outline-none"
                    @click="triggerAtEvent($event, 26)"
                >
                    <!-- Soft ambient editorial bloom -->
                    <div
                        class="celebrate-halo pointer-events-none absolute -top-24 left-1/2 size-80 rounded-full blur-3xl"
                        aria-hidden="true"
                    ></div>

                    <!-- Top bar -->
                    <div class="relative z-10 flex items-center justify-between gap-3 px-5 pt-5 sm:px-7 sm:pt-6">
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-accent/30 bg-accent-soft/85 px-3 py-1 text-[11px] font-medium text-accent">
                            <Sparkles class="size-3.5" aria-hidden="true" />
                            {{ isUpdate ? 'Review updated' : 'Thank you for sharing' }}
                        </span>
                        <button
                            type="button"
                            data-no-burst
                            class="flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-full border border-line bg-surface/60 text-sub transition hover:bg-surface hover:text-fg"
                            aria-label="Close thank-you dialog"
                            @click.stop="close"
                        >
                            <X class="size-4" aria-hidden="true" />
                        </button>
                    </div>

                    <!-- Scrollable body -->
                    <div class="relative z-10 overflow-y-auto px-5 pt-4 pb-6 text-center sm:px-7">
                        <!-- Interactive centerpiece medallion -->
                        <div class="relative mx-auto flex size-24 items-center justify-center">
                            <span class="seal-ring seal-ring-1 pointer-events-none absolute inset-0 rounded-full" aria-hidden="true"></span>
                            <span class="seal-ring seal-ring-2 pointer-events-none absolute inset-0 rounded-full" aria-hidden="true"></span>

                            <button
                                type="button"
                                class="seal-medallion relative z-10 flex size-[78px] cursor-pointer items-center justify-center rounded-full border border-accent/40 bg-card shadow-[var(--float-shadow)] transition hover:scale-105 active:scale-95"
                                :class="badgeBouncing ? 'is-bouncing' : ''"
                                aria-label="Celebrate with confetti burst"
                                @click="onMedallionClick"
                            >
                                <svg viewBox="0 0 64 64" class="size-12 text-accent" fill="none" aria-hidden="true">
                                    <circle
                                        cx="32"
                                        cy="32"
                                        r="27"
                                        stroke="currentColor"
                                        stroke-width="2.6"
                                        stroke-linecap="round"
                                        class="seal-svg-circle"
                                    />
                                    <path
                                        d="M21 33.5L28.5 41L44 24.5"
                                        stroke="currentColor"
                                        stroke-width="3.3"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        class="seal-svg-check"
                                    />
                                </svg>
                                <span class="seal-heart absolute -top-1 -right-1 flex size-7 items-center justify-center rounded-full border-2 border-card bg-accent text-white shadow-sm">
                                    <Heart class="size-3.5 fill-current" aria-hidden="true" />
                                </span>
                            </button>
                        </div>

                        <!-- Interactive cascading stars -->
                        <div
                            class="mt-5 flex items-center justify-center gap-2"
                            :aria-label="`Rated ${ratingValue} out of 5 stars`"
                        >
                            <button
                                v-for="n in 5"
                                :key="n"
                                type="button"
                                class="interactive-star inline-flex size-9 cursor-pointer items-center justify-center rounded-full border transition hover:scale-115 active:scale-90"
                                :class="[
                                    `star-stagger-${n}`,
                                    activeJumpStar === n ? 'is-jumping' : '',
                                    n <= ratingValue
                                        ? 'border-accent/40 bg-accent-soft text-accent'
                                        : 'border-line bg-surface/60 text-line-strong',
                                ]"
                                :aria-label="`Pop star ${n}`"
                                @click="onStarClick(n, $event)"
                            >
                                <Star
                                    class="size-4"
                                    :class="n <= ratingValue ? 'fill-current' : ''"
                                    :stroke-width="1.8"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>

                        <!-- Appreciation headline -->
                        <h2
                            :id="titleId"
                            class="copy-rise-1 mt-5 text-2xl font-medium tracking-[-0.04em] text-fg sm:text-[1.9rem]"
                        >
                            {{ isUpdate ? `Thanks for updating, ${thankYouName}!` : `Thank you so much, ${thankYouName}!` }}
                        </h2>

                        <p class="copy-rise-2 mx-auto mt-2.5 max-w-md text-sm leading-relaxed text-sub">
                            Your feedback means a lot and helps future OJT interns trust the tracker. It's queued for quick
                            approval before appearing on the public homepage.
                        </p>

                        <!-- Interactive 3D-tilt live homepage preview card -->
                        <div
                            ref="previewCardRef"
                            class="tilt-preview-card copy-rise-3 group relative mx-auto mt-5 max-w-md overflow-hidden rounded-[20px] border border-line bg-surface/55 p-4 text-left shadow-sm transition-colors hover:border-line-strong"
                        >
                            <span
                                class="tilt-sheen pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100"
                                aria-hidden="true"
                            ></span>

                            <div class="relative z-10">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[10px] font-medium tracking-[0.12em] text-mute uppercase">
                                        Homepage preview
                                    </span>
                                    <span class="badge badge-amber">Pending approval</span>
                                </div>

                                <p v-if="review.headline" class="mt-2.5 text-sm font-medium text-fg">
                                    {{ review.headline }}
                                </p>
                                <p class="mt-1.5 text-xs leading-relaxed whitespace-pre-line text-sub">
                                    “{{ review.body }}”
                                </p>

                                <div class="mt-3 flex items-center justify-between gap-2 border-t border-line pt-2.5 text-xs">
                                    <span class="font-medium text-fg">{{ review.display_name }}</span>
                                    <span v-if="review.display_context" class="truncate text-sub">
                                        {{ review.display_context }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Playful interactive hint -->
                        <p class="copy-rise-3 mt-4 text-[11px] font-medium text-mute">
                            <template v-if="burstCount === 0">
                                Tip: tap the badge, stars, or anywhere on this card to pop more confetti
                            </template>
                            <template v-else>
                                Celebration bursts popped: <span class="text-accent tabular-nums">{{ burstCount }}</span> · keep tapping!
                            </template>
                        </p>
                    </div>

                    <!-- Footer actions -->
                    <div
                        class="relative z-10 flex flex-col-reverse gap-2 border-t border-line bg-surface/35 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-7"
                    >
                        <button
                            type="button"
                            data-no-burst
                            class="btn btn-secondary btn-sm w-full sm:w-auto"
                            @click.stop="triggerCelebrateButton"
                        >
                            <Sparkles class="size-3.5 text-accent" aria-hidden="true" />
                            Celebrate again
                        </button>

                        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
                            <button
                                type="button"
                                data-no-burst
                                class="btn btn-ghost btn-sm w-full sm:w-auto"
                                @click.stop="editReview"
                            >
                                <Pencil class="size-3.5" aria-hidden="true" />
                                Edit review
                            </button>
                            <RouterLink
                                :to="{ name: 'dashboard' }"
                                class="btn btn-primary btn-sm w-full sm:w-auto"
                                @click="close"
                            >
                                Back to dashboard
                                <ArrowRight class="size-3.5" aria-hidden="true" />
                            </RouterLink>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.celebrate-modal-enter-active {
    transition: opacity 0.25s ease;
}
.celebrate-modal-leave-active {
    transition: opacity 0.2s ease;
}
.celebrate-modal-enter-active .celebrate-panel {
    transition: transform 0.42s cubic-bezier(0.34, 1.56, 0.64, 1), opacity 0.28s ease;
}
.celebrate-modal-leave-active .celebrate-panel {
    transition: transform 0.2s ease, opacity 0.2s ease;
}
.celebrate-modal-enter-from,
.celebrate-modal-leave-to {
    opacity: 0;
}
.celebrate-modal-enter-from .celebrate-panel {
    opacity: 0;
    transform: translateY(20px) scale(0.92);
}
.celebrate-modal-leave-to .celebrate-panel {
    opacity: 0;
    transform: translateY(10px) scale(0.96);
}

.celebrate-halo {
    background: radial-gradient(circle, var(--accent-soft) 0%, transparent 70%);
    transform: translateX(-50%);
    animation: halo-breathe 4s ease-in-out infinite;
}

.seal-ring {
    border: 2px solid var(--accent);
    opacity: 0;
}
.seal-ring-1 {
    animation: seal-ripple 1.15s cubic-bezier(0.16, 1, 0.3, 1) 0.14s forwards;
}
.seal-ring-2 {
    border-color: var(--success);
    animation: seal-ripple 1.35s cubic-bezier(0.16, 1, 0.3, 1) 0.32s forwards;
}

.seal-medallion {
    animation: medallion-in 0.64s cubic-bezier(0.34, 1.56, 0.64, 1) 0.08s both;
}
.seal-medallion.is-bouncing {
    animation: medallion-bounce 0.48s cubic-bezier(0.34, 1.56, 0.64, 1);
}

.seal-svg-circle {
    stroke-dasharray: 170;
    stroke-dashoffset: 170;
    transform-origin: center;
    transform: rotate(-90deg);
    animation: draw-stroke 0.72s cubic-bezier(0.22, 1, 0.36, 1) 0.18s forwards;
}
.seal-svg-check {
    stroke-dasharray: 42;
    stroke-dashoffset: 42;
    animation: draw-stroke 0.44s cubic-bezier(0.22, 1, 0.36, 1) 0.56s forwards;
}

.seal-heart {
    animation:
        heart-in 0.52s cubic-bezier(0.34, 1.56, 0.64, 1) 0.7s both,
        heart-pulse 1.9s ease-in-out 1.4s infinite;
}

.interactive-star {
    animation: star-cascade 0.52s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
.star-stagger-1 { animation-delay: 0.34s; }
.star-stagger-2 { animation-delay: 0.42s; }
.star-stagger-3 { animation-delay: 0.5s; }
.star-stagger-4 { animation-delay: 0.58s; }
.star-stagger-5 { animation-delay: 0.66s; }

.interactive-star.is-jumping {
    animation: star-jump 0.44s cubic-bezier(0.34, 1.56, 0.64, 1);
}

.copy-rise-1 { animation: copy-rise 0.52s cubic-bezier(0.22, 1, 0.36, 1) 0.42s both; }
.copy-rise-2 { animation: copy-rise 0.54s cubic-bezier(0.22, 1, 0.36, 1) 0.52s both; }
.copy-rise-3 { animation: copy-rise 0.56s cubic-bezier(0.22, 1, 0.36, 1) 0.64s both; }

.tilt-sheen {
    background: radial-gradient(
        260px circle at var(--rx, 50%) var(--ry, 50%),
        var(--accent-soft),
        transparent 68%
    );
}

@keyframes halo-breathe {
    0%, 100% { opacity: 0.55; transform: translateX(-50%) scale(1); }
    50% { opacity: 0.85; transform: translateX(-50%) scale(1.08); }
}

@keyframes seal-ripple {
    0% { transform: scale(0.75); opacity: 0.75; }
    100% { transform: scale(2.05); opacity: 0; }
}

@keyframes medallion-in {
    0% { transform: scale(0.42) rotate(-14deg); opacity: 0; }
    100% { transform: scale(1) rotate(0deg); opacity: 1; }
}

@keyframes medallion-bounce {
    0% { transform: scale(1); }
    35% { transform: scale(1.16) rotate(-6deg); }
    65% { transform: scale(0.95) rotate(4deg); }
    100% { transform: scale(1) rotate(0deg); }
}

@keyframes draw-stroke {
    to { stroke-dashoffset: 0; }
}

@keyframes heart-in {
    0% { transform: scale(0); opacity: 0; }
    100% { transform: scale(1); opacity: 1; }
}

@keyframes heart-pulse {
    0%, 100% { transform: scale(1); }
    16% { transform: scale(1.18); }
    32% { transform: scale(0.98); }
    48% { transform: scale(1.12); }
    64% { transform: scale(1); }
}

@keyframes star-cascade {
    0% { transform: translateY(12px) scale(0.3) rotate(-20deg); opacity: 0; }
    100% { transform: translateY(0) scale(1) rotate(0deg); opacity: 1; }
}

@keyframes star-jump {
    0% { transform: translateY(0) scale(1); }
    40% { transform: translateY(-10px) scale(1.24) rotate(-10deg); }
    75% { transform: translateY(2px) scale(0.96) rotate(4deg); }
    100% { transform: translateY(0) scale(1) rotate(0deg); }
}

@keyframes copy-rise {
    0% { transform: translateY(14px); opacity: 0; }
    100% { transform: translateY(0); opacity: 1; }
}

@media (prefers-reduced-motion: reduce) {
    .celebrate-halo,
    .seal-ring,
    .seal-medallion,
    .seal-svg-circle,
    .seal-svg-check,
    .seal-heart,
    .interactive-star,
    .copy-rise-1,
    .copy-rise-2,
    .copy-rise-3 {
        animation: none !important;
        transition: none !important;
    }
    .seal-svg-circle,
    .seal-svg-check {
        stroke-dashoffset: 0;
    }
    .seal-ring {
        opacity: 0;
    }
}
</style>
