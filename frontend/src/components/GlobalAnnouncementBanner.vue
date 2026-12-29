<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { AlertTriangle, CheckCircle2, Megaphone, X } from '@lucide/vue';
import { announcementsApi } from '@/services/endpoints';

const props = defineProps({
    scope: {
        type: String,
        default: 'app',
        validator: (value) => ['public', 'app'].includes(value),
    },
});

const STORAGE_KEY = 'ojt:dismissed_announcements:v1';

const announcements = ref([]);
const dismissedKeys = ref(new Set());

function announcementKey(item) {
    return `${item.id}:${item.updated_at || ''}`;
}

function loadDismissed() {
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (!raw) return new Set();
        const parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? new Set(parsed.map(String)) : new Set();
    } catch {
        return new Set();
    }
}

function saveDismissed(keysSet) {
    try {
        const recent = Array.from(keysSet).slice(-40);
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(recent));
    } catch {
        // Ignore storage quota or private browsing errors.
    }
}

const visibleAnnouncements = computed(() =>
    announcements.value.filter((item) => !dismissedKeys.value.has(announcementKey(item))),
);

function dismiss(item) {
    const next = new Set(dismissedKeys.value);
    next.add(announcementKey(item));
    dismissedKeys.value = next;
    saveDismissed(next);
}

function toneClasses(tone) {
    if (tone === 'warning') {
        return {
            shell: 'border-warning/35 bg-warning-soft/80 text-fg',
            iconWrap: 'bg-warning/15 text-warning',
            icon: AlertTriangle,
        };
    }
    if (tone === 'success') {
        return {
            shell: 'border-success/30 bg-success-soft/80 text-fg',
            iconWrap: 'bg-success/15 text-success',
            icon: CheckCircle2,
        };
    }
    return {
        shell: 'border-line-strong bg-card/90 text-fg',
        iconWrap: 'bg-accent-soft text-accent',
        icon: Megaphone,
    };
}

async function fetchActive() {
    try {
        const response = await announcementsApi.active(props.scope);
        announcements.value = Array.isArray(response.data?.data) ? response.data.data : [];
    } catch {
        // Silent failure: announcements should never block app or landing page rendering.
    }
}

function handleChanged() {
    fetchActive();
}

onMounted(() => {
    dismissedKeys.value = loadDismissed();
    fetchActive();
    window.addEventListener('ojt:announcements-changed', handleChanged);
});

onBeforeUnmount(() => {
    window.removeEventListener('ojt:announcements-changed', handleChanged);
});
</script>

<template>
    <div v-if="visibleAnnouncements.length > 0" class="space-y-2.5" role="region" aria-label="Platform announcements">
        <div
            v-for="item in visibleAnnouncements"
            :key="item.id"
            class="flex items-start justify-between gap-3 rounded-[18px] border px-4 py-3 text-left text-sm shadow-[var(--card-shadow)] backdrop-blur-sm"
            :class="toneClasses(item.tone).shell"
            role="status"
        >
            <div class="flex min-w-0 items-start gap-3">
                <span
                    class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full"
                    :class="toneClasses(item.tone).iconWrap"
                >
                    <component :is="toneClasses(item.tone).icon" class="size-3.5" :stroke-width="2" aria-hidden="true" />
                </span>
                <div class="min-w-0">
                    <p class="text-sm leading-snug font-medium text-fg">{{ item.title }}</p>
                    <p class="mt-0.5 text-xs leading-relaxed whitespace-pre-line text-sub">{{ item.body }}</p>
                </div>
            </div>
            <button
                type="button"
                class="flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-full text-sub transition hover:bg-surface hover:text-fg"
                :aria-label="`Dismiss announcement: ${item.title}`"
                @click="dismiss(item)"
            >
                <X class="size-3.5" aria-hidden="true" />
            </button>
        </div>
    </div>
</template>
