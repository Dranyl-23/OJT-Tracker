<script setup>
import { ref } from 'vue';
import { Info, RefreshCw } from '@lucide/vue';
import AdminUsersPanel from '@/components/AdminUsersPanel.vue';
import PageHeader from '@/components/PageHeader.vue';

const usersPanelRef = ref(null);
const refreshing = ref(false);

async function refresh() {
    if (!usersPanelRef.value?.refresh) return;
    refreshing.value = true;
    try {
        await usersPanelRef.value.refresh();
    } finally {
        refreshing.value = false;
    }
}
</script>

<template>
    <div>
        <PageHeader
            title="Users directory"
            subtitle="Search accounts, assist with blocked email verification or lost 2FA, manage admin privileges, and suspend spam accounts."
        >
            <template #actions>
                <button
                    type="button"
                    class="btn btn-secondary btn-sm"
                    :disabled="refreshing"
                    @click="refresh"
                >
                    <RefreshCw class="size-3.5" :class="refreshing ? 'animate-spin' : ''" aria-hidden="true" />
                    Refresh
                </button>
            </template>
        </PageHeader>

        <AdminUsersPanel ref="usersPanelRef" />

        <p class="mt-4 flex items-start gap-2.5 px-1 text-xs leading-relaxed text-sub">
            <Info class="mt-0.5 size-3.5 shrink-0 text-mute" :stroke-width="1.75" aria-hidden="true" />
            <span>
                Privacy boundary: only aggregate active-term progress and session totals are shown here. Individual
                students' attendance timestamps, breaks, remarks, corrections, and daily activity entries remain private.
            </span>
        </p>
    </div>
</template>
