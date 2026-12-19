<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { CalendarDays, ChevronDown, ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from '@lucide/vue';
import UiSelect from '@/components/UiSelect.vue';
import { useAnchoredPanel } from '@/composables/useAnchoredPanel';
import { addDaysToDateString, formatDate, todayInZone } from '@/utils/format';
import { useOjtStore } from '@/stores/ojt';

let uid = 0;
const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

const props = defineProps({
    modelValue: { type: String, default: '' },
    id: { type: String, default: '' },
    withTime: { type: Boolean, default: false },
    min: { type: String, default: '' },
    max: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
    clearable: { type: Boolean, default: false },
    placeholder: { type: String, default: '' },
    ariaLabel: { type: String, default: '' },
    size: { type: String, default: 'md' },
});

const emit = defineEmits(['update:modelValue', 'change']);

const ojt = useOjtStore();
const instanceId = ++uid;
const panelId = `ui-datepicker-${instanceId}`;

const hourOptions = Array.from({ length: 24 }, (_, index) => {
    const value = String(index).padStart(2, '0');
    return { value, label: value };
});
const minuteOptions = Array.from({ length: 60 }, (_, index) => {
    const value = String(index).padStart(2, '0');
    return { value, label: value };
});

const root = ref(null);
const trigger = ref(null);
const panel = ref(null);
const dayGrid = ref(null);
const open = ref(false);
const viewYear = ref(new Date().getFullYear());
const viewMonth = ref(new Date().getMonth());
const focusedDate = ref('');

const tzLabel = computed(() => ojt.timezone || 'Asia/Manila');
const today = computed(() => todayInZone(tzLabel.value));

function pad(value) {
    return String(value).padStart(2, '0');
}

function isValidDate(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value || '')) return false;
    const [year, month, day] = value.split('-').map(Number);
    const date = new Date(year, month - 1, day);
    return date.getFullYear() === year && date.getMonth() === month - 1 && date.getDate() === day;
}

function toIso(year, monthIndex, day) {
    return `${year}-${pad(monthIndex + 1)}-${pad(day)}`;
}

const minDate = computed(() => (props.min ? props.min.slice(0, 10) : ''));
const maxDate = computed(() => (props.max ? props.max.slice(0, 10) : ''));

function isDayDisabled(date) {
    if (!isValidDate(date)) return true;
    if (minDate.value && date < minDate.value) return true;
    if (maxDate.value && date > maxDate.value) return true;
    return false;
}

const datePart = computed(() => (props.modelValue || '').slice(0, 10));
const timePart = computed(() =>
    props.withTime && props.modelValue?.includes('T') ? props.modelValue.slice(11, 16) : '',
);
const selectedDate = computed(() => (isValidDate(datePart.value) ? datePart.value : ''));
const hourValue = computed(() => (timePart.value ? timePart.value.slice(0, 2) : '00'));
const minuteValue = computed(() => (timePart.value ? timePart.value.slice(3, 5) : '00'));

const displayLabel = computed(() => {
    if (!selectedDate.value) {
        return props.placeholder || (props.withTime ? 'Select date & time' : 'Select date');
    }
    const label = formatDate(selectedDate.value, { month: 'short', day: 'numeric', year: 'numeric' });
    return props.withTime ? `${label} · ${hourValue.value}:${minuteValue.value}` : label;
});

const monthLabel = computed(() =>
    new Intl.DateTimeFormat('en-US', { month: 'long', year: 'numeric' }).format(
        new Date(viewYear.value, viewMonth.value, 1),
    ),
);

const cells = computed(() => {
    const firstWeekday = (new Date(viewYear.value, viewMonth.value, 1).getDay() + 6) % 7;
    const totalDays = new Date(viewYear.value, viewMonth.value + 1, 0).getDate();
    const result = [];
    for (let i = 0; i < firstWeekday; i++) result.push(null);
    for (let day = 1; day <= totalDays; day++) {
        const date = toIso(viewYear.value, viewMonth.value, day);
        result.push({
            date,
            day,
            disabled: isDayDisabled(date),
            isToday: date === today.value,
            selected: date === selectedDate.value,
        });
    }
    while (result.length % 7 !== 0) result.push(null);
    return result;
});

const { panelStyle } = useAnchoredPanel(trigger, panel, open, {
    zIndex: 70,
    maxHeight: 480,
    width: 324,
    matchTriggerWidth: false,
    align: 'start',
});

function emitValue(value) {
    emit('update:modelValue', value);
    emit('change', value);
}

function normalizeFocusedToView() {
    const fallbackDay = focusedDate.value && isValidDate(focusedDate.value)
        ? Number(focusedDate.value.slice(8, 10))
        : 1;
    const maxDay = new Date(viewYear.value, viewMonth.value + 1, 0).getDate();
    const day = Math.min(Math.max(1, fallbackDay), maxDay);
    const currentPrefix = `${viewYear.value}-${pad(viewMonth.value + 1)}`;
    let candidate = `${currentPrefix}-${pad(day)}`;
    if (!isDayDisabled(candidate)) {
        focusedDate.value = candidate;
        return;
    }
    if (today.value.startsWith(currentPrefix) && !isDayDisabled(today.value)) {
        focusedDate.value = today.value;
        return;
    }
    for (let d = 1; d <= maxDay; d++) {
        const value = `${currentPrefix}-${pad(d)}`;
        if (!isDayDisabled(value)) {
            focusedDate.value = value;
            return;
        }
    }
    focusedDate.value = candidate;
}

function focusFocusedDay() {
    nextTick(() => {
        if (!panel.value) return;
        const node = panel.value.querySelector(`[data-date="${focusedDate.value}"]:not([disabled])`);
        if (node) node.focus();
        else dayGrid.value?.focus();
    });
}

function openPanel() {
    if (props.disabled || open.value) return;
    let anchor = selectedDate.value || today.value;
    if (minDate.value && anchor < minDate.value) anchor = minDate.value;
    if (maxDate.value && anchor > maxDate.value) anchor = maxDate.value;
    if (!isValidDate(anchor)) anchor = today.value;
    const [year, month] = anchor.split('-').map(Number);
    viewYear.value = year;
    viewMonth.value = month - 1;
    focusedDate.value = selectedDate.value && isValidDate(selectedDate.value) ? selectedDate.value : anchor;
    open.value = true;
    focusFocusedDay();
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

function shiftMonth(delta) {
    const date = new Date(viewYear.value, viewMonth.value + delta, 1);
    viewYear.value = date.getFullYear();
    viewMonth.value = date.getMonth();
    normalizeFocusedToView();
}

function shiftYear(delta) {
    viewYear.value += delta;
    normalizeFocusedToView();
}

function selectDate(date) {
    if (!date || isDayDisabled(date)) return;
    if (props.withTime) {
        emitValue(`${date}T${hourValue.value}:${minuteValue.value}`);
        focusedDate.value = date;
        return;
    }
    emitValue(date);
    closePanel({ focusTrigger: true });
}

function selectToday() {
    if (isDayDisabled(today.value)) return;
    const [year, month] = today.value.split('-').map(Number);
    viewYear.value = year;
    viewMonth.value = month - 1;
    focusedDate.value = today.value;
    selectDate(today.value);
}

function setHour(hour) {
    if (!selectedDate.value) return;
    emitValue(`${selectedDate.value}T${hour}:${minuteValue.value}`);
}

function setMinute(minute) {
    if (!selectedDate.value) return;
    emitValue(`${selectedDate.value}T${hourValue.value}:${minute}`);
}

function clearValue() {
    if (!props.clearable) return;
    emitValue('');
    closePanel({ focusTrigger: true });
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
        event.stopPropagation();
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

function onGridKeydown(event) {
    const deltas = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
    if (event.key in deltas) {
        if (event.target !== dayGrid.value && event.target?.tagName !== 'BUTTON') return;
        event.preventDefault();
        const base = focusedDate.value || selectedDate.value || today.value;
        const next = addDaysToDateString(base, deltas[event.key]);
        if (!isValidDate(next) || isDayDisabled(next)) return;
        const [year, month] = next.split('-').map(Number);
        viewYear.value = year;
        viewMonth.value = month - 1;
        focusedDate.value = next;
        focusFocusedDay();
        return;
    }
    if ((event.key === 'Enter' || event.key === ' ') && event.target === dayGrid.value) {
        event.preventDefault();
        if (focusedDate.value) selectDate(focusedDate.value);
    }
}

function onDocumentPointerDown(event) {
    if (!open.value) return;
    const target = event.target;
    if (root.value?.contains(target) || panel.value?.contains(target)) return;
    if (target instanceof Element && target.closest('[data-ui-popover]')) return;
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
            aria-haspopup="dialog"
            :aria-expanded="open"
            :aria-controls="panelId"
            :aria-label="ariaLabel || undefined"
            :aria-invalid="invalid || undefined"
            @click="toggle"
            @keydown="onTriggerKeydown"
        >
            <span class="flex min-w-0 items-center gap-2.5">
                <CalendarDays class="size-4 shrink-0 text-mute" :stroke-width="1.75" aria-hidden="true" />
                <span class="truncate" :class="selectedDate ? 'text-fg' : 'text-mute'">{{ displayLabel }}</span>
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
                    :aria-label="withTime ? 'Choose date and time' : 'Choose date'"
                    tabindex="-1"
                    @keydown="onPanelKeydown"
                >
                    <div class="min-h-0 flex-1 overflow-y-auto p-3 ui-scroll">
                        <div class="flex items-center justify-between gap-1">
                            <div class="flex items-center gap-0.5">
                                <button
                                    type="button"
                                    class="flex size-8 cursor-pointer items-center justify-center rounded-full text-sub transition hover:bg-surface hover:text-fg"
                                    aria-label="Previous year"
                                    @click="shiftYear(-1)"
                                >
                                    <ChevronsLeft class="size-4" :stroke-width="1.75" aria-hidden="true" />
                                </button>
                                <button
                                    type="button"
                                    class="flex size-8 cursor-pointer items-center justify-center rounded-full text-sub transition hover:bg-surface hover:text-fg"
                                    aria-label="Previous month"
                                    @click="shiftMonth(-1)"
                                >
                                    <ChevronLeft class="size-4" :stroke-width="1.75" aria-hidden="true" />
                                </button>
                            </div>
                            <p class="text-sm font-medium tracking-[-0.02em] text-fg" aria-live="polite">
                                {{ monthLabel }}
                            </p>
                            <div class="flex items-center gap-0.5">
                                <button
                                    type="button"
                                    class="flex size-8 cursor-pointer items-center justify-center rounded-full text-sub transition hover:bg-surface hover:text-fg"
                                    aria-label="Next month"
                                    @click="shiftMonth(1)"
                                >
                                    <ChevronRight class="size-4" :stroke-width="1.75" aria-hidden="true" />
                                </button>
                                <button
                                    type="button"
                                    class="flex size-8 cursor-pointer items-center justify-center rounded-full text-sub transition hover:bg-surface hover:text-fg"
                                    aria-label="Next year"
                                    @click="shiftYear(1)"
                                >
                                    <ChevronsRight class="size-4" :stroke-width="1.75" aria-hidden="true" />
                                </button>
                            </div>
                        </div>

                        <div
                            class="mt-3 grid grid-cols-7 text-center text-[10px] font-medium tracking-[0.1em] text-sub uppercase"
                        >
                            <span v-for="day in WEEKDAYS" :key="day" class="py-1.5">{{ day }}</span>
                        </div>

                        <div
                            ref="dayGrid"
                            class="mt-1 grid grid-cols-7 gap-0.5"
                            role="grid"
                            aria-label="Calendar days"
                            tabindex="-1"
                            @keydown="onGridKeydown"
                        >
                            <template v-for="(cell, index) in cells" :key="cell ? cell.date : `blank-${index}`">
                                <span v-if="!cell" class="size-9" aria-hidden="true"></span>
                                <button
                                    v-else
                                    type="button"
                                    class="ui-day"
                                    :class="{
                                        'ui-day-selected': cell.selected,
                                        'ui-day-today': cell.isToday,
                                    }"
                                    :disabled="cell.disabled"
                                    :data-date="cell.date"
                                    :aria-label="
                                        formatDate(cell.date, {
                                            weekday: 'long',
                                            month: 'long',
                                            day: 'numeric',
                                            year: 'numeric',
                                        })
                                    "
                                    :aria-pressed="cell.selected"
                                    :aria-current="cell.isToday ? 'date' : undefined"
                                    :tabindex="cell.date === focusedDate ? 0 : -1"
                                    @click="selectDate(cell.date)"
                                >
                                    {{ cell.day }}
                                </button>
                            </template>
                        </div>
                    </div>

                    <div v-if="withTime" class="border-t border-line bg-surface/35 px-4 py-3">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="text-xs font-medium text-fg">Time</p>
                                <p class="mt-0.5 text-[11px] text-sub">24-hour · {{ tzLabel }}</p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <UiSelect
                                    :model-value="hourValue"
                                    :options="hourOptions"
                                    size="sm"
                                    class="w-[76px]"
                                    aria-label="Hour"
                                    :disabled="!selectedDate"
                                    :panel-z-index="75"
                                    :min-width="88"
                                    :searchable="false"
                                    @update:model-value="setHour"
                                />
                                <span class="text-sm font-medium text-sub">:</span>
                                <UiSelect
                                    :model-value="minuteValue"
                                    :options="minuteOptions"
                                    size="sm"
                                    class="w-[76px]"
                                    aria-label="Minute"
                                    :disabled="!selectedDate"
                                    :panel-z-index="75"
                                    :min-width="88"
                                    :searchable="false"
                                    @update:model-value="setMinute"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 border-t border-line px-3 py-2.5">
                        <div class="flex items-center gap-0.5">
                            <button
                                type="button"
                                class="btn btn-ghost btn-sm"
                                :disabled="isDayDisabled(today)"
                                @click="selectToday"
                            >
                                Today
                            </button>
                            <button
                                v-if="clearable && selectedDate"
                                type="button"
                                class="btn btn-ghost btn-sm text-sub hover:text-danger"
                                @click="clearValue"
                            >
                                Clear
                            </button>
                        </div>
                        <button
                            v-if="withTime"
                            type="button"
                            class="btn btn-primary btn-sm"
                            :disabled="!selectedDate"
                            @click="closePanel({ focusTrigger: true })"
                        >
                            Done
                        </button>
                        <span v-else-if="selectedDate" class="pr-1 text-[11px] text-sub tabular-nums">
                            {{ formatDate(selectedDate, { weekday: 'short', month: 'short', day: 'numeric' }) }}
                        </span>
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
