import { defineStore } from 'pinia';

export const useUiStore = defineStore('ui', {
    state: () => ({
        toasts: [],
        nextToastId: 1,
        theme: 'light',
        dialog: null,
    }),
    actions: {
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
        toggleTheme() {
            this.applyTheme(this.theme === 'dark' ? 'light' : 'dark');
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
