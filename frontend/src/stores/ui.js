import { defineStore } from 'pinia';

export const useUiStore = defineStore('ui', {
    state: () => ({
        toasts: [],
        nextToastId: 1,
        theme: 'light',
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
        dismiss(id) {
            this.toasts = this.toasts.filter((toast) => toast.id !== id);
        },
    },
});
