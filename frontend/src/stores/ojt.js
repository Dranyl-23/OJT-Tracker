import { defineStore } from 'pinia';
import { getSelectedTermId, setSelectedTermId } from '@/services/api';
import { settingsApi, termsApi } from '@/services/endpoints';

/** Holds the active OJT term & policy so any page scopes queries and formats times consistently. */
export const useOjtStore = defineStore('ojt', {
    state: () => ({
        policy: null,
        terms: [],
        activeTermId: null,
        selectedTermId: getSelectedTermId(),
        termSwitchCount: 0,
        loading: false,
        loaded: false,
        termsLoaded: false,
    }),
    getters: {
        timezone: (state) => state.policy?.timezone || 'Asia/Manila',
        currentTerm: (state) => {
            if (state.selectedTermId) {
                const match = state.terms.find((term) => term.id === state.selectedTermId);
                if (match) return match;
            }
            return (
                state.terms.find((term) => term.id === state.activeTermId) ||
                state.terms.find((term) => term.is_active && !term.is_archived) ||
                state.terms[0] ||
                null
            );
        },
        activeTerm: (state) =>
            state.terms.find((term) => term.id === state.activeTermId && !term.is_archived) ||
            state.terms.find((term) => term.is_active && !term.is_archived) ||
            null,
        isViewingArchived() {
            return Boolean(this.currentTerm?.is_archived);
        },
    },
    actions: {
        async fetchTerms(force = false) {
            if (this.termsLoaded && !force) return this.terms;
            try {
                const response = await termsApi.list();
                this.terms = response.data.data || [];
                this.activeTermId = response.data.meta?.active_term_id ?? null;
                this.termsLoaded = true;

                if (this.selectedTermId && !this.terms.some((term) => term.id === this.selectedTermId)) {
                    this.selectedTermId = this.activeTermId || this.terms[0]?.id || null;
                    setSelectedTermId(this.selectedTermId);
                } else if (!this.selectedTermId && (this.activeTermId || this.terms[0]?.id)) {
                    this.selectedTermId = this.activeTermId || this.terms[0].id;
                    setSelectedTermId(this.selectedTermId);
                }
            } catch {
                // Keep existing state safely; active views handle primary errors.
            }
            return this.terms;
        },
        async fetchPolicy(force = false) {
            if (this.loaded && !force) return this.policy;
            this.loading = true;
            try {
                const response = await settingsApi.get();
                this.policy = response.data.data.active;
                if (response.data.data.term) {
                    this.syncTermSnapshot(response.data.data.term);
                }
                this.loaded = true;
            } catch {
                // Pages handle failures of their own primary data; timezone falls back safely.
            } finally {
                this.loading = false;
            }
            return this.policy;
        },
        syncTermSnapshot(term) {
            if (!term?.id) return;
            const index = this.terms.findIndex((item) => item.id === term.id);
            if (index >= 0) {
                this.terms[index] = { ...this.terms[index], ...term };
            } else {
                this.terms.unshift(term);
            }
            if (term.is_active && !term.is_archived) {
                this.activeTermId = term.id;
            }
            if (!this.selectedTermId) {
                this.selectedTermId = term.id;
                setSelectedTermId(term.id);
            }
        },
        async selectTerm(termId) {
            const previous = this.selectedTermId;
            const parsed = termId ? Number(termId) : null;
            this.selectedTermId = parsed;
            setSelectedTermId(parsed);
            if (previous !== parsed) {
                this.termSwitchCount += 1;
            }
            this.loaded = false;
            await this.fetchPolicy(true);
        },
        async createTerm(payload) {
            const response = await termsApi.create(payload);
            const created = response.data.data;
            await this.fetchTerms(true);
            if (created?.id) {
                await this.selectTerm(created.id);
            }
            return created;
        },
        async updateTerm(id, payload) {
            const response = await termsApi.update(id, payload);
            await this.fetchTerms(true);
            return response.data.data;
        },
        async activateTerm(id) {
            const response = await termsApi.activate(id);
            await this.fetchTerms(true);
            await this.selectTerm(id);
            return response.data.data;
        },
        async archiveTerm(id) {
            const response = await termsApi.archive(id);
            await this.fetchTerms(true);
            const nextId = this.activeTermId || id;
            await this.selectTerm(nextId);
            return response.data.data;
        },
        async reopenTerm(id) {
            const response = await termsApi.reopen(id);
            await this.fetchTerms(true);
            await this.selectTerm(id);
            return response.data.data;
        },
        setPolicy(policy) {
            this.policy = policy;
            this.loaded = true;
        },
        clear() {
            this.policy = null;
            this.terms = [];
            this.activeTermId = null;
            this.selectedTermId = null;
            this.termSwitchCount = 0;
            setSelectedTermId(null);
            this.loading = false;
            this.loaded = false;
            this.termsLoaded = false;
        },
    },
});
