import { defineStore } from 'pinia';
import { authApi } from '@/services/endpoints';
import { ensureCsrfCookie, setSelectedTermId } from '@/services/api';

export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: null,
        initialized: false,
        loading: false,
        twoFactorPending: false,
    }),
    getters: {
        isAuthenticated: (state) => state.user !== null,
        isAdmin: (state) => Boolean(state.user?.is_admin || state.user?.role === 'admin'),
        mustVerifyEmail: (state) => Boolean(state.user && state.user.verification_required && !state.user.email_verified),
        firstName: (state) => (state.user?.name ? state.user.name.split(' ')[0] : ''),
    },
    actions: {
        async fetchUser() {
            if (this.loading) return;
            this.loading = true;
            try {
                const response = await authApi.me();
                this.user = response.data.data;
                this.twoFactorPending = false;
            } catch (error) {
                if (error?.response?.status === 401) this.user = null;
            } finally {
                this.initialized = true;
                this.loading = false;
            }
        },
        async login(credentials) {
            setSelectedTermId(null);
            await ensureCsrfCookie();
            const response = await authApi.login(credentials);
            if (response.data?.two_factor) {
                this.twoFactorPending = true;
                return { two_factor: true };
            }
            this.twoFactorPending = false;
            this.user = response.data.data;
            this.initialized = true;
            return { two_factor: false, user: this.user };
        },
        async verifyTwoFactor(payload) {
            setSelectedTermId(null);
            await ensureCsrfCookie();
            const response = await authApi.twoFactorChallenge(payload);
            this.twoFactorPending = false;
            this.user = response.data.data;
            this.initialized = true;
            return { user: this.user, redirect: response.data?.redirect || null };
        },
        async register(payload) {
            setSelectedTermId(null);
            await ensureCsrfCookie();
            const response = await authApi.register(payload);
            this.user = response.data.data;
            this.initialized = true;
            return this.user;
        },
        async forgotPassword(payload) {
            await ensureCsrfCookie();
            return authApi.forgotPassword(payload);
        },
        async resetPassword(payload) {
            await ensureCsrfCookie();
            return authApi.resetPassword(payload);
        },
        async resendVerification() {
            await ensureCsrfCookie();
            return authApi.resendVerification();
        },
        async logout() {
            try {
                await ensureCsrfCookie();
                await authApi.logout();
            } catch {
                // Even if the session already expired, clear local state.
            }
            this.user = null;
            setSelectedTermId(null);
        },
        setUser(user) {
            this.user = user;
        },
        clear() {
            this.user = null;
            setSelectedTermId(null);
        },
    },
});
