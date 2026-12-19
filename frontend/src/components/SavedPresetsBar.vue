<script setup>
import { computed, ref, watch } from 'vue';
import { Bookmark, BookmarkPlus, Calendar, Check, X } from '@lucide/vue';
import { buildDatePresets, loadSavedPresets, removeFilterPreset, saveFilterPreset } from '@/utils/datePresets';
import { useAuthStore } from '@/stores/auth';
import { useOjtStore } from '@/stores/ojt';

const props = defineProps({
    scope: { type: String, required: true },
    currentFilters: { type: Object, required: true },
    hasActiveFilters: { type: Boolean, default: false },
    includeAllDates: { type: Boolean, default: true },
});

const emit = defineEmits(['applyPreset', 'applySaved']);

const auth = useAuthStore();
const ojt = useOjtStore();

const userId = computed(() => auth.user?.id || 'guest');
const datePresets = computed(() => {
    const all = buildDatePresets(ojt.timezone, ojt.policy?.start_date || null);
    return props.includeAllDates ? all : all.filter((item) => item.key !== 'all');
});
const savedPresets = ref(loadSavedPresets(props.scope, userId.value));

const savingOpen = ref(false);
const presetName = ref('');

watch(userId, (nextId) => {
    savedPresets.value = loadSavedPresets(props.scope, nextId);
});

function isDatePresetActive(preset) {
    const from = props.currentFilters.from || '';
    const to = props.currentFilters.to || '';
    return from === preset.from && to === preset.to;
}

function submitSave() {
    if (!presetName.value.trim()) return;
    savedPresets.value = saveFilterPreset(props.scope, userId.value, presetName.value, props.currentFilters);
    presetName.value = '';
    savingOpen.value = false;
}

function removeSaved(id) {
    savedPresets.value = removeFilterPreset(props.scope, userId.value, id);
}
</script>

<template>
    <div class="mt-4 space-y-2.5 border-t border-line pt-3.5">
        <div class="flex flex-wrap items-center gap-1.5">
            <span class="mr-1 inline-flex items-center gap-1 text-[11px] font-medium tracking-[0.08em] text-sub uppercase">
                <Calendar class="size-3" aria-hidden="true" />
                Quick dates
            </span>
            <button
                v-for="preset in datePresets"
                :key="preset.key"
                type="button"
                class="rounded-full border px-2.5 py-1 text-xs font-medium transition"
                :class="
                    isDatePresetActive(preset)
                        ? 'border-fg bg-btn text-btn-fg'
                        : 'border-line bg-surface/50 text-sub hover:bg-surface hover:text-fg'
                "
                @click="emit('applyPreset', { from: preset.from, to: preset.to })"
            >
                {{ preset.label }}
            </button>

            <button
                v-if="hasActiveFilters && !savingOpen"
                type="button"
                class="ml-auto inline-flex items-center gap-1 rounded-full border border-dashed border-line-strong px-2.5 py-1 text-xs font-medium text-fg transition hover:bg-surface"
                @click="savingOpen = true"
            >
                <BookmarkPlus class="size-3.5 text-accent" aria-hidden="true" />
                Save filter view
            </button>
        </div>

        <form v-if="savingOpen" class="flex flex-wrap items-center gap-2" @submit.prevent="submitSave">
            <input
                v-model.trim="presetName"
                type="text"
                maxlength="40"
                class="input min-h-[34px] max-w-xs py-1 text-xs"
                placeholder="Name this filter view (e.g. Late sessions)"
                aria-label="Preset name"
            />
            <button type="submit" class="btn btn-primary btn-sm" :disabled="!presetName.trim()">
                <Check class="size-3.5" aria-hidden="true" />
                Save preset
            </button>
            <button type="button" class="btn btn-ghost btn-sm" @click="savingOpen = false">Cancel</button>
        </form>

        <div v-if="savedPresets.length > 0" class="flex flex-wrap items-center gap-1.5">
            <span class="mr-1 inline-flex items-center gap-1 text-[11px] font-medium tracking-[0.08em] text-sub uppercase">
                <Bookmark class="size-3" aria-hidden="true" />
                Saved
            </span>
            <div
                v-for="item in savedPresets"
                :key="item.id"
                class="inline-flex items-center rounded-full border border-line bg-surface/65 pl-2.5 pr-1 py-0.5 text-xs text-fg"
            >
                <button
                    type="button"
                    class="py-0.5 font-medium transition hover:text-accent"
                    @click="emit('applySaved', item.filters)"
                >
                    {{ item.name }}
                </button>
                <button
                    type="button"
                    class="ml-1 inline-flex size-5 items-center justify-center rounded-full text-sub transition hover:bg-surface hover:text-danger"
                    :aria-label="`Delete saved preset ${item.name}`"
                    @click="removeSaved(item.id)"
                >
                    <X class="size-3" aria-hidden="true" />
                </button>
            </div>
        </div>
    </div>
</template>
