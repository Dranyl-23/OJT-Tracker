<script setup>
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { CircleAlert, CircleCheck, Info, TriangleAlert } from '@lucide/vue';
import UiModal from '@/components/UiModal.vue';
import { useUiStore } from '@/stores/ui';

const ui = useUiStore();

const open = computed({
    get: () => Boolean(ui.dialog),
    set: (value) => {
        if (!value) ui.closeDialog();
    },
});

const TONES = {
    success: { icon: CircleCheck, badge: 'bg-success-soft text-success' },
    error: { icon: CircleAlert, badge: 'bg-danger-soft text-danger' },
    warning: { icon: TriangleAlert, badge: 'bg-warning-soft text-warning' },
    info: { icon: Info, badge: 'bg-info-soft text-info' },
};

const meta = computed(() => TONES[ui.dialog?.tone] || TONES.info);
</script>

<template>
    <UiModal v-model="open" :title="ui.dialog?.title || 'Notification'" size="sm">
        <div v-if="ui.dialog" class="flex items-start gap-4">
            <span
                class="flex size-10 shrink-0 items-center justify-center rounded-full"
                :class="meta.badge"
                aria-hidden="true"
            >
                <component :is="meta.icon" class="size-[18px]" :stroke-width="1.75" />
            </span>
            <div class="min-w-0 flex-1 pt-0.5">
                <p class="text-sm leading-relaxed whitespace-pre-line text-sub">{{ ui.dialog.message }}</p>
                <ul
                    v-if="ui.dialog.details?.length"
                    class="mt-3 space-y-1.5 border-t border-line pt-3 text-xs leading-relaxed text-sub"
                >
                    <li
                        v-for="(detail, index) in ui.dialog.details"
                        :key="index"
                        class="flex items-start gap-2"
                    >
                        <span class="mt-[7px] size-1 shrink-0 rounded-full bg-mute" aria-hidden="true"></span>
                        <span>{{ detail }}</span>
                    </li>
                </ul>
            </div>
        </div>
        <template #footer>
            <template v-if="ui.dialog?.action">
                <button type="button" class="btn btn-secondary" @click="ui.closeDialog()">Close</button>
                <RouterLink
                    :to="ui.dialog.action.to"
                    class="btn btn-primary"
                    data-autofocus
                    @click="ui.closeDialog()"
                >
                    {{ ui.dialog.action.label }}
                </RouterLink>
            </template>
            <button
                v-else
                type="button"
                class="btn btn-primary"
                data-autofocus
                @click="ui.closeDialog()"
            >
                {{ ui.dialog?.confirmLabel || 'Got it' }}
            </button>
        </template>
    </UiModal>
</template>
