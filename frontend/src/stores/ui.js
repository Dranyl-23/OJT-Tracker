import { nextTick } from 'vue';
import { defineStore } from 'pinia';

let activeThemeTransition = null;

function resolveTransitionOrigin(event) {
    if (typeof window === 'undefined') return { x: 0, y: 0 };

    const target = event?.currentTarget instanceof Element ? event.currentTarget : null;
    if (target) {
        const rect = target.getBoundingClientRect();
        if (rect.width > 0 && rect.height > 0) {
            return {
                x: rect.left + rect.width / 2,
                y: rect.top + rect.height / 2,
            };
        }
    }

    if (
        typeof event?.clientX === 'number' &&
        typeof event?.clientY === 'number' &&
        (event.clientX > 0 || event.clientY > 0)
    ) {
        return { x: event.clientX, y: event.clientY };
    }

    return {
        x: window.innerWidth / 2,
        y: window.innerHeight / 2,
    };
}

export const useUiStore = defineStore('ui', {
    state: () => ({
        toasts: [],
        nextToastId: 1,
        theme: 'light',
        sidebarCollapsed: false,
        dialog: null,
    }),
    actions: {
        initSidebar() {
            try {
                this.sidebarCollapsed = localStorage.getItem('ojt-sidebar-collapsed') === 'true';
            } catch {
                this.sidebarCollapsed = false;
            }
        },
        setSidebarCollapsed(collapsed) {
            this.sidebarCollapsed = Boolean(collapsed);
            try {
                localStorage.setItem('ojt-sidebar-collapsed', String(this.sidebarCollapsed));
            } catch {
                // Storage may be unavailable (private mode); state still applies for this session.
            }
        },
        toggleSidebar() {
            this.setSidebarCollapsed(!this.sidebarCollapsed);
        },
        initTheme() {
            let stored = null;
            try {
                stored = localStorage.getItem('ojt-theme');
            } catch {
                stored = null;
            }
            const prefersDark = window.matchMedia?.('(prefers-color-scheme: dark)').matches ?? false;
            const theme = stored === 'dark' || stored === 'light' ? stored : prefersDark ? 'dark' : 'light';
            this.applyTheme(theme);
        },
        applyTheme(theme) {
            this.theme = theme;
            document.documentElement.classList.toggle('dark', theme === 'dark');
            document.documentElement.style.colorScheme = theme;
            document.documentElement.style.backgroundColor = theme === 'dark' ? '#000000' : '#f4f1ea';
            document
                .querySelector('meta[name="theme-color"]')
                ?.setAttribute('content', theme === 'dark' ? '#000000' : '#f4f1ea');
            try {
                localStorage.setItem('ojt-theme', theme);
            } catch {
                // Storage may be unavailable (private mode); theme still applies for this session.
            }
        },
        toggleTheme(event) {
            const next = this.theme === 'dark' ? 'light' : 'dark';
            const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

            if (typeof document.startViewTransition !== 'function' || reduceMotion) {
                this.applyTheme(next);
                return;
            }

            if (activeThemeTransition) {
                activeThemeTransition.skipTransition?.();
            }

            const { x, y } = resolveTransitionOrigin(event);
            const endRadius = Math.hypot(
                Math.max(x, window.innerWidth - x),
                Math.max(y, window.innerHeight - y),
            );

            const rootEl = document.documentElement;
            rootEl.classList.add('theme-transitioning');

            let transition;
            try {
                transition = document.startViewTransition(async () => {
                    this.applyTheme(next);
                    await nextTick();
                });
            } catch {
                rootEl.classList.remove('theme-transitioning');
                this.applyTheme(next);
                return;
            }

            activeThemeTransition = transition;

            transition.ready
                .then(() => {
                    rootEl.animate(
                        {
                            clipPath: [
                                `circle(0px at ${x}px ${y}px)`,
                                `circle(${endRadius}px at ${x}px ${y}px)`,
                            ],
                        },
                        {
                            duration: 1050,
                            easing: 'cubic-bezier(0.42, 0, 0.2, 1)',
                            fill: 'both',
                            pseudoElement: '::view-transition-new(root)',
                        },
                    );
                })
                .catch(() => {
                    // Transition may be skipped if toggled rapidly again.
                });

            transition.finished.finally(() => {
                if (activeThemeTransition === transition) {
                    activeThemeTransition = null;
                    rootEl.classList.remove('theme-transitioning');
                }
            });
        },
        notify(message, type = 'success', timeout = 4500) {
            const id = this.nextToastId++;
            this.toasts.push({ id, message, type });
            if (timeout > 0) {
                window.setTimeout(() => this.dismiss(id), timeout);
            }
            return id;
        },
        success(message) {
            return this.notify(message, 'success');
        },
        info(message) {
            return this.notify(message, 'info');
        },
        error(message) {
            return this.notify(message, 'error', 7000);
        },
        notifyDialog(options = {}) {
            this.dialog = {
                tone: options.tone || 'info',
                title: options.title || 'Notification',
                message: options.message || '',
                details: Array.isArray(options.details) ? options.details : [],
                confirmLabel: options.confirmLabel || 'Got it',
                action: options.action || null,
            };
        },
        closeDialog() {
            this.dialog = null;
        },
        dismiss(id) {
            this.toasts = this.toasts.filter((toast) => toast.id !== id);
        },
    },
});
