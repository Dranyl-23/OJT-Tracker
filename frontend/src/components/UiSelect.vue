<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Check, ChevronDown, Search, X } from '@lucide/vue';
import { useAnchoredPanel } from '@/composables/useAnchoredPanel';

let uid = 0;

const props = defineProps({
    modelValue: { type: [String, Number, Boolean, null], default: null },
    options: { type: Array, default: () => [] },
    id: { type: String, default: '' },
    placeholder: { type: String, default: 'Select an option' },
    disabled: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
    searchable: { type: Boolean, default: null },
    searchPlaceholder: { type: String, default: 'Search…' },
    emptyText: { type: String, default: 'No options found.' },
    size: { type: String, default: 'md' },
    ariaLabel: { type: String, default: '' },
    panelZIndex: { type: Number, default: 70 },
    minWidth: { type: Number, default: 0 },
});

const emit = defineEmits(['update:modelValue', 'change']);

const instanceId = ++uid;
const listboxId = `ui-select-listbox-${instanceId}`;
const searchId = `ui-select-search-${instanceId}`;

const root = ref(null);
const trigger = ref(null);
const panel = ref(null);
const searchInput = ref(null);
const open = ref(false);
const query = ref('');
const highlighted = ref(-1);

function sameValue(a, b) {
    if (a === b) return true;
    if (a === null || a === undefined || b === null || b === undefined) return false;
    return String(a) === String(b);
}

const normalizedOptions = computed(() =>
    (props.options || []).map((option) => {
        if (option !== null && typeof option === 'object') {
            return {
                value: option.value,
                label: option.label ?? String(option.value ?? ''),
                hint: option.hint ?? option.description ?? '',
                disabled: Boolean(option.disabled),
            };
        }
        return { value: option, label: String(option ?? ''), hint: '', disabled: false };
    }),
);

const filteredOptions = computed(() => {
    const q = query.value.trim().toLowerCase();
    if (!q) return normalizedOptions.value;
    return normalizedOptions.value.filter((option) =>
        `${option.label} ${option.hint} ${String(option.value ?? '')}`.toLowerCase().includes(q),
    );
});

const selectedOption = computed(
    () => normalizedOptions.value.find((option) => sameValue(option.value, props.modelValue)) || null,
);

const isSearchable = computed(() =>
    props.searchable === null ? normalizedOptions.value.length > 10 : props.searchable,
);

const { panelStyle } = useAnchoredPanel(trigger, panel, open, {
    zIndex: props.panelZIndex,
    maxHeight: 320,
    minWidth: props.minWidth,
});

function firstEnabledIndex() {
    return filteredOptions.value.findIndex((option) => !option.disabled);
}

function lastEnabledIndex() {
    const options = filteredOptions.value;
    for (let i = options.length - 1; i >= 0; i--) {
        if (!options[i].disabled) return i;
    }
    return -1;
}

function scrollHighlightedIntoView() {
    nextTick(() => {
        if (!panel.value || highlighted.value < 0) return;
        const listbox = panel.value.querySelector('[role="listbox"]');
        const node = panel.value.querySelector(`[data-option-index="${highlighted.value}"]`);
        if (!listbox || !node) return;
        const listRect = listbox.getBoundingClientRect();
        const nodeRect = node.getBoundingClientRect();
        if (nodeRect.top < listRect.top) {
            listbox.scrollTop -= listRect.top - nodeRect.top;
        } else if (nodeRect.bottom > listRect.bottom) {
            listbox.scrollTop += nodeRect.bottom - listRect.bottom;
        }
    });
}

function moveHighlight(direction) {
    const options = filteredOptions.value;
    if (options.length === 0) {
        highlighted.value = -1;
        return;
    }
    let index = highlighted.value;
    for (let step = 0; step < options.length; step++) {
        index = (index + direction + options.length) % options.length;
        if (!options[index].disabled) {
            highlighted.value = index;
            scrollHighlightedIntoView();
            return;
        }
    }
}

function openPanel() {
    if (props.disabled || open.value) return;
    query.value = '';
    open.value = true;
    const selectedIndex = filteredOptions.value.findIndex((option) => sameValue(option.value, props.modelValue));
    highlighted.value = selectedIndex >= 0 && !filteredOptions.value[selectedIndex].disabled
        ? selectedIndex
        : firstEnabledIndex();
    nextTick(() => {
        if (isSearchable.value) searchInput.value?.focus();
        scrollHighlightedIntoView();
    });
}

function closePanel({ focusTrigger = false } = {}) {
    if (!open.value) return;
    open.value = false;
    query.value = '';
    if (focusTrigger) nextTick(() => trigger.value?.focus());
}

function toggle() {
    if (open.value) closePanel();
    else openPanel();
}

function selectOption(option) {
    if (!option || option.disabled) return;
    emit('update:modelValue', option.value);
    emit('change', option.value);
    closePanel({ focusTrigger: true });
}

function onTriggerKeydown(event) {
    if (props.disabled) return;
    if (!open.value) {
        if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(event.key)) {
            event.preventDefault();
            openPanel();
        }
        return;
    }
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        moveHighlight(1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        moveHighlight(-1);
    } else if (event.key === 'Home') {
        event.preventDefault();
        highlighted.value = firstEnabledIndex();
        scrollHighlightedIntoView();
    } else if (event.key === 'End') {
        event.preventDefault();
        highlighted.value = lastEnabledIndex();
        scrollHighlightedIntoView();
    } else if (event.key === 'Enter') {
        event.preventDefault();
        const option = filteredOptions.value[highlighted.value];
        if (option) selectOption(option);
    } else if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        closePanel({ focusTrigger: true });
    } else if (event.key === 'Tab') {
        closePanel();
    }
}

function onPanelKeydown(event) {
    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        closePanel({ focusTrigger: true });
    } else if (event.key === 'ArrowDown') {
        event.preventDefault();
        moveHighlight(1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        moveHighlight(-1);
    } else if (event.key === 'Home') {
        event.preventDefault();
        highlighted.value = firstEnabledIndex();
        scrollHighlightedIntoView();
    } else if (event.key === 'End') {
        event.preventDefault();
        highlighted.value = lastEnabledIndex();
        scrollHighlightedIntoView();
    } else if (event.key === 'Enter') {
        event.preventDefault();
        const option = filteredOptions.value[highlighted.value];
        if (option) selectOption(option);
    } else if (event.key === 'Tab') {
        event.preventDefault();
        closePanel({ focusTrigger: true });
    }
}

function onSearchInput() {
    const index = firstEnabledIndex();
    highlighted.value = index;
    scrollHighlightedIntoView();
}

function clearSearch() {
    query.value = '';
    onSearchInput();
    searchInput.value?.focus();
}

function onDocumentPointerDown(event) {
    if (!open.value) return;
    const target = event.target;
    if (root.value?.contains(target) || panel.value?.contains(target)) return;
    closePanel();
}

watch(
    () => props.disabled,
    (value) => {
        if (value) closePanel();
    },
);

onMounted(() => {
    document.addEventListener('pointerdown', onDocumentPointerDown, true);
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onDocumentPointerDown, true);
});
</script>

<template>
    <div ref="root" class="relative">
        <button
            :id="id || undefined"
            ref="trigger"
            type="button"
            class="ui-control"
            :class="{ 'ui-control-sm': size === 'sm', 'is-invalid': invalid }"
            :disabled="disabled"
            role="combobox"
            aria-haspopup="listbox"
            :aria-expanded="open"
            :aria-controls="listboxId"
            :aria-activedescendant="open && highlighted >= 0 ? `${listboxId}-option-${highlighted}` : undefined"
            :aria-label="ariaLabel || undefined"
            :aria-invalid="invalid || undefined"
            @click="toggle"
            @keydown="onTriggerKeydown"
        >
            <span class="truncate" :class="selectedOption ? 'text-fg' : 'text-mute'">
                {{ selectedOption ? selectedOption.label : placeholder }}
            </span>
            <ChevronDown
                class="size-4 shrink-0 text-sub transition duration-200"
                :class="{ 'rotate-180': open }"
                :stroke-width="1.75"
                aria-hidden="true"
            />
        </button>

        <Teleport to="body">
            <Transition name="ui-pop">
                <div
                    v-if="open"
                    ref="panel"
                    class="ui-popover flex flex-col"
                    :style="panelStyle"
                    data-ui-popover
                    @keydown="onPanelKeydown"
                >
                    <div v-if="isSearchable" class="border-b border-line p-2">
                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-mute"
                                :stroke-width="1.75"
                                aria-hidden="true"
                            />
                            <input
                                :id="searchId"
                                ref="searchInput"
                                v-model="query"
                                type="text"
                                class="input min-h-[38px] rounded-[12px] bg-surface/40 py-1.5 pr-9 pl-8 text-xs"
                                :placeholder="searchPlaceholder"
                                autocomplete="off"
                                spellcheck="false"
                                :aria-label="searchPlaceholder"
                                :aria-controls="listboxId"
                                :aria-activedescendant="highlighted >= 0 ? `${listboxId}-option-${highlighted}` : undefined"
                                @input="onSearchInput"
                            />
                            <button
                                v-if="query"
                                type="button"
                                class="absolute top-1/2 right-2 flex size-6 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full text-sub transition hover:bg-surface hover:text-fg"
                                aria-label="Clear search"
                                @click="clearSearch"
                            >
                                <X class="size-3.5" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <div
                        :id="listboxId"
                        class="ui-scroll min-h-0 flex-1 overflow-y-auto p-1.5"
                        role="listbox"
                        :aria-label="ariaLabel || placeholder"
                    >
                        <p v-if="filteredOptions.length === 0" class="px-3 py-4 text-center text-xs text-sub">
                            {{ emptyText }}
                        </p>
                        <div
                            v-for="(option, index) in filteredOptions"
                            :id="`${listboxId}-option-${index}`"
                            :key="`${String(option.value)}-${index}`"
                            class="ui-option"
                            :class="{
                                'ui-option-highlighted': highlighted === index,
                                'ui-option-selected': sameValue(option.value, modelValue),
                                'pointer-events-none opacity-45': option.disabled,
                            }"
                            role="option"
                            :aria-selected="sameValue(option.value, modelValue)"
                            :aria-disabled="option.disabled || undefined"
                            :data-option-index="index"
                            @mouseenter="!option.disabled && (highlighted = index)"
                            @click="selectOption(option)"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block truncate">{{ option.label }}</span>
                                <span v-if="option.hint" class="mt-0.5 block text-xs leading-snug text-sub">
                                    {{ option.hint }}
                                </span>
                            </span>
                            <Check
                                v-if="sameValue(option.value, modelValue)"
                                class="size-4 shrink-0 text-accent"
                                :stroke-width="2"
                                aria-hidden="true"
                            />
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>

<style scoped>
.ui-pop-enter-active,
.ui-pop-leave-active {
    transition:
        opacity 0.16s ease,
        transform 0.18s cubic-bezier(0.2, 0.8, 0.2, 1);
}

.ui-pop-enter-from,
.ui-pop-leave-to {
    opacity: 0;
    transform: translateY(-4px) scale(0.98);
}
</style>
