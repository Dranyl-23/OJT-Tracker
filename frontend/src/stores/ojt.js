import { defineStore } from 'pinia';
import { settingsApi } from '@/services/endpoints';

/** Holds the active OJT policy so any page can show times in the policy's timezone. */
export const useOjtStore = defineStore('ojt', {
    state: () => ({
        policy: null,
        loading: false,
        loaded: false,
    }),
    getters: {
        timezone: (state) => state.policy?.timezone || 'Asia/Manila',
    },
    actions: {
        async fetchPolicy(force = false) {
            if (this.loaded && !force) return this.policy;
            this.loading = true;
            try {
                const response = await settingsApi.get();
                this.policy = response.data.data.active;
                this.loaded = true;
            } catch {
                // Pages handle failures of their own primary data; timezone falls back safely.
            } finally {
                this.loading = false;
            }
            return this.policy;
        },
        setPolicy(policy) {
            this.policy = policy;
            this.loaded = true;
        },
        clear() {
            this.policy = null;
            this.loaded = false;
        },
    },
});
