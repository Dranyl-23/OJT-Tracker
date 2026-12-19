<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ChevronDown, Clock } from '@lucide/vue';
import { useAnchoredPanel } from '@/composables/useAnchoredPanel';

let uid = 0;
const HOURS = [12, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11];
const MINUTES = Array.from({ length: 60 }, (_, index) => index);

const props = defineProps({
    modelValue: { type: String, default: '' },
    id: { type: String, default: '' },
    placeholder: { type: String, default: 'Select time' },
    panelTitle: { type: String, default: 'Select time' },
    panelHint: { type: String, default: '12-hour clock' },
    defaultTime: { type: String, default: '08:00' },
    disabled: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
    clearable: { type: Boolean, default: true },
    ariaLabel: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'change']);

const instanceId = ++uid;
const panelId = `ui-timepicker-${instanceId}`;

function pad(value) {
    return String(value).padStart(2, '0');
}

function parseTime(value) {
    const match = /^(\d{1,2}):(\d{2})/.exec(String(value || '').trim());
    if (!match) return null;
    const hour24 = Number(match[1]);
    const minute = Number(match[2]);
    if (hour24 < 0 || hour24 > 23 || minute < 0 || minute > 59) return null;
    return {
        hour: hour24 % 12 === 0 ? 12 : hour24 % 12,
        minute,
        period: hour24 >= 12 ? 'PM' : 'AM',
    };
}

function toValue(hour12, minute, period) {
    const hour24 = (hour12 % 12) + (period === 'PM' ? 12 : 0);
    return `${pad(hour24)}:${pad(minute)}`;
}

const parsedValue = computed(() => parseTime(props.modelValue));
const displayLabel = computed(() =>
    parsedValue.value
        ? `${pad(parsedValue.value.hour)}:${pad(parsedValue.value.minute)} ${parsedValue.value.period}`
        : props.placeholder,
);

const root = ref(null);
const trigger = ref(null);
const panel = ref(null);
const hourList = ref(null);
const minuteList = ref(null);
const open = ref(false);
const draftHour = ref(8);
const draftMinute = ref(0);
const draftPeriod = ref('AM');

const draftPreview = computed(() => `${pad(draftHour.value)}:${pad(draftMinute.value)}`);
const draftValue = computed(() => toValue(draftHour.value, draftMinute.value, draftPeriod.value));

const { panelStyle } = useAnchoredPanel(trigger, panel, open, {
    zIndex: 70,
    maxHeight: 420,
    width: 276,
    matchTriggerWidth: false,
    align: 'start',
});

function centerOption(listEl, selector) {
    if (!listEl) return;
    const node = listEl.querySelector(selector);
    if (!node) return;
    const target = node.offsetTop - listEl.clientHeight / 2 + node.offsetHeight / 2;
    listEl.scrollTop = Math.max(0, target);
}

function ensureOptionVisible(listEl, selector) {
    if (!listEl) return;
    const node = listEl.querySelector(selector);
    if (!node) return;
    const listRect = listEl.getBoundingClientRect();
    const nodeRect = node.getBoundingClientRect();
    if (nodeRect.top < listRect.top) listEl.scrollTop -= listRect.top - nodeRect.top;
    else if (nodeRect.bottom > listRect.bottom) listEl.scrollTop += nodeRect.bottom - listRect.bottom;
}

function syncDraft() {
    const parsed = parseTime(props.modelValue) || parseTime(props.defaultTime) || { hour: 8, minute: 0, period: 'AM' };
    draftHour.value = parsed.hour;
    draftMinute.value = parsed.minute;
    draftPeriod.value = parsed.period;
}

function scrollDraftsIntoView({ center = false } = {}) {
    nextTick(() => {
        if (!open.value) return;
        const hourSelector = `[data-time-option="h-${draftHour.value}"]`;
        const minuteSelector = `[data-time-option="m-${draftMinute.value}"]`;
        if (center) {
            centerOption(hourList.value, hourSelector);
            centerOption(minuteList.value, minuteSelector);
        } else {
            ensureOptionVisible(hourList.value, hourSelector);
            ensureOptionVisible(minuteList.value, minuteSelector);
        }
    });
}

function emitIfChanged(value) {
    if ((props.modelValue || '') === value) return;
    emit('update:modelValue', value);
    emit('change', value);
}

function chooseHour(hour, fromPointer = false) {
    draftHour.value = hour;
    emitIfChanged(draftValue.value);
    scrollDraftsIntoView();
    if (fromPointer) nextTick(() => hourList.value?.focus({ preventScroll: true }));
}

function chooseMinute(minute, fromPointer = false) {
    draftMinute.value = minute;
    emitIfChanged(draftValue.value);
    scrollDraftsIntoView();
    if (fromPointer) nextTick(() => minuteList.value?.focus({ preventScroll: true }));
}

function choosePeriod(period) {
    draftPeriod.value = period;
    emitIfChanged(draftValue.value);
}

function openPanel() {
    if (props.disabled || open.value) return;
    syncDraft();
    open.value = true;
    nextTick(() => {
        scrollDraftsIntoView({ center: true });
        hourList.value?.focus({ preventScroll: true });
    });
}

function closePanel({ focusTrigger = false } = {}) {
    if (!open.value) return;
    open.value = false;
    if (focusTrigger) nextTick(() => trigger.value?.focus());
}

function toggle() {
    if (open.value) closePanel();
    else openPanel();
}

function confirmDone() {
    if (!props.modelValue) emitIfChanged(draftValue.value);
    closePanel({ focusTrigger: true });
}

function clearValue() {
    emitIfChanged('');
    closePanel({ focusTrigger: true });
}

function stepHour(delta) {
    const index = HOURS.indexOf(draftHour.value);
    chooseHour(HOURS[(index + delta + HOURS.length) % HOURS.length]);
}

function stepMinute(delta) {
    chooseMinute((draftMinute.value + delta + 60) % 60);
}

function onTriggerKeydown(event) {
    if (props.disabled) return;
    if (!open.value) {
        if (['Enter', ' ', 'ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            openPanel();
        }
        return;
    }
    if (event.key === 'Escape') {
        event.preventDefault();
        closePanel({ focusTrigger: true });
    }
}

function onPanelKeydown(event) {
    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        closePanel({ focusTrigger: true });
    }
}

function onHourKeydown(event) {
    if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
        event.preventDefault();
        stepHour(event.key === 'ArrowUp' ? -1 : 1);
    } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        minuteList.value?.focus({ preventScroll: true });
    } else if (event.key === 'Home' || event.key === 'End') {
        event.preventDefault();
        chooseHour(event.key === 'Home' ? 12 : 11);
    } else if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        confirmDone();
    }
}

function onMinuteKeydown(event) {
    if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
        event.preventDefault();
        stepMinute(event.key === 'ArrowUp' ? -1 : 1);
    } else if (event.key === 'PageUp' || event.key === 'PageDown') {
        event.preventDefault();
        stepMinute(event.key === 'PageUp' ? -5 : 5);
    } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        hourList.value?.focus({ preventScroll: true });
    } else if (event.key === 'Home' || event.key === 'End') {
        event.preventDefault();
        chooseMinute(event.key === 'Home' ? 0 : 59);
    } else if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        confirmDone();
    }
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
            :class="{ 'is-invalid': invalid }"
            :disabled="disabled"
            aria-haspopup="dialog"
            :aria-expanded="open"
            :aria-controls="panelId"
            :aria-label="ariaLabel || undefined"
            :aria-invalid="invalid || undefined"
            @click="toggle"
            @keydown="onTriggerKeydown"
        >
            <span class="flex min-w-0 items-center gap-2.5">
                <Clock class="size-4 shrink-0 text-mute" :stroke-width="1.75" aria-hidden="true" />
                <span class="truncate" :class="parsedValue ? 'text-fg' : 'text-mute'">{{ displayLabel }}</span>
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
                    :id="panelId"
                    ref="panel"
                    class="ui-popover flex flex-col"
                    :style="panelStyle"
                    data-ui-popover
                    role="dialog"
                    :aria-label="`Choose ${panelTitle.toLowerCase()}`"
                    tabindex="-1"
                    @keydown="onPanelKeydown"
                >
                    <div class="flex items-center justify-between gap-3 border-b border-line bg-surface/35 px-4 py-3">
                        <div class="min-w-0">
                            <p class="truncate text-[13px] font-medium tracking-[-0.01em] text-fg">{{ panelTitle }}</p>
                            <p class="mt-0.5 truncate text-[11px] text-sub">{{ panelHint }}</p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="text-[1.35rem] leading-none font-medium tracking-[-0.04em] text-fg tabular-nums">
                                {{ draftPreview }}
                            </p>
                            <p class="mt-1 text-[10px] font-medium tracking-[0.12em] text-mute uppercase">
                                {{ draftPeriod }}
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2 p-3">
                        <div>
                            <p class="mb-1.5 px-1 text-[10px] font-medium tracking-[0.12em] text-sub uppercase" aria-hidden="true">
                                Hour
                            </p>
                            <div
                                ref="hourList"
                                role="listbox"
                                aria-label="Hour"
                                tabindex="0"
                                :aria-activedescendant="`${panelId}-hour-${draftHour}`"
                                class="ui-scroll h-[176px] overflow-y-auto rounded-[14px] border border-line bg-surface/25 p-1 focus-visible:ring-2 focus-visible:ring-fg/30 focus-visible:outline-none"
                                @keydown="onHourKeydown"
                            >
                                <div
                                    v-for="hour in HOURS"
                                    :id="`${panelId}-hour-${hour}`"
                                    :key="hour"
                                    role="option"
                                    :aria-selected="draftHour === hour"
                                    :data-time-option="`h-${hour}`"
                                    class="ui-time-option"
                                    :class="{ 'is-selected': draftHour === hour }"
                                    @click="chooseHour(hour, true)"
                                >
                                    {{ pad(hour) }}
                                </div>
                            </div>
                        </div>

                        <div>
                            <p class="mb-1.5 px-1 text-[10px] font-medium tracking-[0.12em] text-sub uppercase" aria-hidden="true">
                                Minute
                            </p>
                            <div
                                ref="minuteList"
                                role="listbox"
                                aria-label="Minute"
                                tabindex="0"
                                :aria-activedescendant="`${panelId}-minute-${draftMinute}`"
                                class="ui-scroll h-[176px] overflow-y-auto rounded-[14px] border border-line bg-surface/25 p-1 focus-visible:ring-2 focus-visible:ring-fg/30 focus-visible:outline-none"
                                @keydown="onMinuteKeydown"
                            >
                                <div
                                    v-for="minute in MINUTES"
                                    :id="`${panelId}-minute-${minute}`"
                                    :key="minute"
                                    role="option"
                                    :aria-selected="draftMinute === minute"
                                    :data-time-option="`m-${minute}`"
                                    class="ui-time-option"
                                    :class="{ 'is-selected': draftMinute === minute }"
                                    @click="chooseMinute(minute, true)"
                                >
                                    {{ pad(minute) }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 border-t border-line px-3.5 py-3">
                        <div
                            class="flex items-center gap-0.5 rounded-full border border-line bg-surface/40 p-1"
                            role="radiogroup"
                            aria-label="Period"
                        >
                            <label class="ui-time-period" :class="{ 'is-active': draftPeriod === 'AM' }">
                                <input
                                    type="radio"
                                    class="sr-only"
                                    :name="`ui-time-period-${instanceId}`"
                                    value="AM"
                                    :checked="draftPeriod === 'AM'"
                                    @change="choosePeriod('AM')"
                                />
                                <span>AM</span>
                            </label>
                            <label class="ui-time-period" :class="{ 'is-active': draftPeriod === 'PM' }">
                                <input
                                    type="radio"
                                    class="sr-only"
                                    :name="`ui-time-period-${instanceId}`"
                                    value="PM"
                                    :checked="draftPeriod === 'PM'"
                                    @change="choosePeriod('PM')"
                                />
                                <span>PM</span>
                            </label>
                        </div>

                        <div class="flex items-center gap-1">
                            <button
                                v-if="clearable && modelValue"
                                type="button"
                                class="btn btn-ghost btn-sm px-2.5 text-sub hover:text-danger"
                                @click="clearValue"
                            >
                                Clear
                            </button>
                            <button type="button" class="btn btn-primary btn-sm" @click="confirmDone">
                                Done
                            </button>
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
