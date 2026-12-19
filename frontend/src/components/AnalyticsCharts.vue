<script setup>
import { computed, ref, watch } from 'vue';
import { BarChart3, Clock, TrendingUp } from '@lucide/vue';
import { formatDate, minutesToHM, minutesToShort } from '@/utils/format';

const props = defineProps({
    analytics: { type: Object, default: null },
    context: { type: String, default: 'dashboard' },
});

const hoursMode = ref('target'); // 'target' | 'split'
const punctualityMode = ref('weekly'); // 'weekly' | 'sessions'

const weeks = computed(() => props.analytics?.weeks || []);
const split = computed(
    () =>
        props.analytics?.split || {
            rendered_minutes: 0,
            regular_minutes: 0,
            overtime_minutes: 0,
            break_minutes: 0,
            regular_percent: 0,
            overtime_percent: 0,
        },
);
const punctuality = computed(
    () =>
        props.analytics?.punctuality || {
            sessions: 0,
            on_time_sessions: 0,
            late_sessions: 0,
            on_time_percent: 0,
            avg_late_minutes: 0,
            current_streak: 0,
            recent_sessions: [],
        },
);

const hasTargetSchedule = computed(() => Boolean(props.analytics?.has_target_schedule));
const hasAnySessions = computed(() => punctuality.value.sessions > 0);
const showCharts = computed(() => hasAnySessions.value || weeks.value.some((w) => w.target_minutes > 0 || w.rendered_minutes > 0));

const activeWeekIndex = ref(0);
const activeRateIndex = ref(0);
const activeSessionIndex = ref(0);

watch(
    weeks,
    (list) => {
        if (!list.length) {
            activeWeekIndex.value = 0;
            activeRateIndex.value = 0;
            return;
        }
        let lastActive = list.length - 1;
        for (let i = list.length - 1; i >= 0; i--) {
            if (list[i].rendered_minutes > 0) {
                lastActive = i;
                break;
            }
        }
        activeWeekIndex.value = lastActive;

        const rated = list.filter((w) => w.punctuality_percent !== null);
        activeRateIndex.value = Math.max(0, rated.length - 1);
    },
    { immediate: true },
);

watch(
    () => punctuality.value.recent_sessions,
    (list) => {
        activeSessionIndex.value = Math.max(0, list.length - 1);
    },
    { immediate: true },
);

const activeWeek = computed(() => weeks.value[activeWeekIndex.value] || null);

/* ------------------------- Chart 1 geometry (600x225) ------------------------ */
const H_LEFT = 46;
const H_TOP = 16;
const H_W = 540;
const H_H = 175;
const H_BASE = H_TOP + H_H;

const maxMinutes = computed(() => {
    let peak = 240; // 4h floor for clean empty scale
    for (const week of weeks.value) {
        if (hoursMode.value === 'target') {
            peak = Math.max(peak, week.rendered_minutes || 0, week.target_minutes || 0);
        } else {
            peak = Math.max(peak, (week.regular_minutes || 0) + (week.overtime_minutes || 0));
        }
    }
    const peakHours = Math.ceil(peak / 60);
    const stepCandidates = [1, 2, 3, 5, 10, 15, 20, 25, 30];
    const stepHours = stepCandidates.find((step) => step * 4 >= peakHours) || Math.ceil(peakHours / 4);
    return stepHours * 4 * 60;
});

const yTicks = computed(() => {
    const max = maxMinutes.value;
    return [0, 0.25, 0.5, 0.75, 1].map((ratio) => {
        const minutes = Math.round(max * ratio);
        const y = H_BASE - Math.round(H_H * ratio);
        const hours = Math.round(minutes / 60);
        return { y, label: `${hours}h`, isBase: ratio === 0 };
    });
});

function scaleBarH(minutes) {
    if (!minutes || minutes <= 0) return 0;
    return Math.max(4, Math.round((minutes / maxMinutes.value) * H_H));
}

const weekColumns = computed(() => {
    const list = weeks.value;
    const count = Math.max(1, list.length);
    const slotW = H_W / count;
    const barW = Math.min(26, Math.max(10, Math.floor(slotW * 0.34)));

    return list.map((week, idx) => {
        const slotX = H_LEFT + idx * slotW;
        const centerX = slotX + slotW / 2;

        const targetH = scaleBarH(week.target_minutes);
        const renderedH = scaleBarH(week.rendered_minutes);

        const totalSplit = (week.regular_minutes || 0) + (week.overtime_minutes || 0);
        const splitTotalH = scaleBarH(totalSplit);
        const regularH = totalSplit > 0 ? Math.round(((week.regular_minutes || 0) / totalSplit) * splitTotalH) : 0;
        const overtimeH = Math.max(0, splitTotalH - regularH);

        const targetMet = week.target_minutes > 0 && week.rendered_minutes >= week.target_minutes;
        const singleModeBarW = Math.min(34, Math.max(14, Math.floor(slotW * 0.52)));

        const showLabel = count <= 9 || idx === 0 || idx === count - 1 || idx % 2 === 0 || idx === activeWeekIndex.value;

        return {
            idx,
            week,
            slotX,
            slotW,
            centerX,
            showLabel,
            targetMet,
            pairedTargetX: Math.round(centerX - barW - 2),
            pairedRenderedX: Math.round(centerX + 2),
            pairedBarW: barW,
            singleX: Math.round(centerX - singleModeBarW / 2),
            singleW: singleModeBarW,
            targetH,
            targetY: H_BASE - targetH,
            renderedH,
            renderedY: H_BASE - renderedH,
            regularH,
            regularY: H_BASE - regularH,
            overtimeH,
            overtimeY: H_BASE - regularH - overtimeH,
        };
    });
});

/* ------------------------- Chart 2 geometry (420x185) ------------------------ */
const P_LEFT = 40;
const P_TOP = 16;
const P_W = 364;
const P_H = 135;
const P_BASE = P_TOP + P_H;

const ratedWeeks = computed(() => weeks.value.filter((week) => week.punctuality_percent !== null));

const rateNodes = computed(() => {
    const list = ratedWeeks.value;
    const count = list.length;
    return list.map((week, idx) => {
        const x = count <= 1 ? P_LEFT + P_W / 2 : Math.round(P_LEFT + (idx / (count - 1)) * P_W);
        const pct = Math.max(0, Math.min(100, Number(week.punctuality_percent) || 0));
        const y = P_BASE - Math.round((pct / 100) * P_H);
        const showLabel = count <= 6 || idx === 0 || idx === count - 1 || idx === activeRateIndex.value;
        return { idx, week, x, y, pct, showLabel };
    });
});

const ratePolylinePoints = computed(() => rateNodes.value.map((n) => `${n.x},${n.y}`).join(' '));

const rateAreaPoints = computed(() => {
    if (rateNodes.value.length < 2) return '';
    const first = rateNodes.value[0];
    const last = rateNodes.value[rateNodes.value.length - 1];
    const mid = rateNodes.value.map((n) => `${n.x},${n.y}`).join(' ');
    return `${first.x},${P_BASE} ${mid} ${last.x},${P_BASE}`;
});

const activeRateNode = computed(() => rateNodes.value[activeRateIndex.value] || null);

const recentSessionNodes = computed(() => {
    const list = punctuality.value.recent_sessions || [];
    const count = Math.max(1, list.length);
    const slotW = P_W / count;
    const peakMinutes = Math.max(480, ...list.map((s) => s.rendered_minutes || 0));

    return list.map((session, idx) => {
        const cx = Math.round(P_LEFT + (idx + 0.5) * slotW);
        const h = Math.max(10, Math.round(((session.rendered_minutes || 0) / peakMinutes) * (P_H - 18)));
        const y = P_BASE - h;
        const barW = Math.min(16, Math.max(7, Math.floor(slotW * 0.56)));
        return {
            idx,
            session,
            cx,
            x: Math.round(cx - barW / 2),
            barW,
            y,
            h,
        };
    });
});

const activeSession = computed(() => punctuality.value.recent_sessions?.[activeSessionIndex.value] || null);
</script>

<template>
    <section class="grid gap-4 sm:gap-5 xl:grid-cols-12" aria-label="Analytics visualizations">
        <!-- Empty guidance when no completed sessions yet -->
        <div v-if="!showCharts" class="card card-pad xl:col-span-12">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-surface/70 text-sub">
                        <BarChart3 class="size-[18px]" :stroke-width="1.75" aria-hidden="true" />
                    </span>
                    <div>
                        <h2 class="card-title">Weekly hours, splits &amp; punctuality charts</h2>
                        <p class="mt-1 text-xs leading-relaxed text-sub">
                            Complete at least one Time In / Time Out session{{ context === 'reports' ? ' inside this date range' : '' }} to
                            visualize weekly rendered vs. target progress, regular/overtime breakdown, and on-time trends.
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <template v-else>
            <!-- Weekly Rendered vs Target + Regular / Overtime Split -->
            <div class="card card-pad xl:col-span-7">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="card-title">Weekly hours &amp; splits</h2>
                            <span class="badge badge-slate">
                                {{ weeks.length }} week{{ weeks.length === 1 ? '' : 's' }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-sub">
                            {{
                                hoursMode === 'target'
                                    ? hasTargetSchedule
                                        ? 'Completed hours compared with your scheduled workdays (holidays excluded).'
                                        : 'Set shift hours in Settings to plot weekly target bars alongside rendered hours.'
                                    : 'Server-calculated regular minutes stacked with overtime per week.'
                            }}
                        </p>
                    </div>

                    <div class="inline-flex shrink-0 rounded-full border border-line bg-surface/60 p-0.5" role="group" aria-label="Chart mode">
                        <button
                            type="button"
                            class="rounded-full px-3 py-1 text-xs font-medium transition"
                            :class="hoursMode === 'target' ? 'bg-btn text-btn-fg' : 'text-sub hover:text-fg'"
                            @click="hoursMode = 'target'"
                        >
                            Rendered vs target
                        </button>
                        <button
                            type="button"
                            class="rounded-full px-3 py-1 text-xs font-medium transition"
                            :class="hoursMode === 'split' ? 'bg-btn text-btn-fg' : 'text-sub hover:text-fg'"
                            @click="hoursMode = 'split'"
                        >
                            Regular / OT split
                        </button>
                    </div>
                </div>

                <!-- Selected week detail pill -->
                <div
                    v-if="activeWeek"
                    class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-[14px] border border-line bg-surface/40 px-3.5 py-2 text-xs"
                >
                    <span class="font-medium text-fg">{{ activeWeek.label }}</span>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sub tabular-nums">
                        <span v-if="hoursMode === 'target'">
                            Rendered <strong class="font-medium text-fg">{{ minutesToHM(activeWeek.rendered_minutes) }}</strong>
                            <template v-if="activeWeek.target_minutes > 0">
                                <span class="text-mute"> / </span>
                                {{ minutesToHM(activeWeek.target_minutes) }} target ({{ activeWeek.attainment_percent.toFixed(1) }}%)
                            </template>
                        </span>
                        <span v-else>
                            Regular <strong class="font-medium text-fg">{{ minutesToHM(activeWeek.regular_minutes) }}</strong>
                            <span class="text-mute"> · </span>
                            OT <strong class="font-medium text-warning">{{ minutesToHM(activeWeek.overtime_minutes) }}</strong>
                        </span>
                        <span class="text-mute">·</span>
                        <span>{{ activeWeek.sessions }} session{{ activeWeek.sessions === 1 ? '' : 's' }}</span>
                    </div>
                </div>

                <!-- SVG Column Chart -->
                <div class="mt-3">
                    <svg viewBox="0 0 600 225" class="h-auto w-full select-none" role="img" aria-label="Weekly duty hours chart">
                        <!-- Gridlines -->
                        <g v-for="tick in yTicks" :key="tick.label">
                            <line
                                x1="46"
                                x2="586"
                                :y1="tick.y"
                                :y2="tick.y"
                                class="stroke-line"
                                :stroke-dasharray="tick.isBase ? undefined : '3 3'"
                                stroke-width="1"
                            />
                            <text
                                x="39"
                                :y="tick.y + 3"
                                text-anchor="end"
                                class="fill-sub text-[10px] tabular-nums"
                            >
                                {{ tick.label }}
                            </text>
                        </g>

                        <!-- Week bars -->
                        <g
                            v-for="col in weekColumns"
                            :key="col.week.week_start"
                            class="cursor-pointer focus:outline-none"
                            tabindex="0"
                            role="button"
                            :aria-label="`${col.week.label}: ${minutesToHM(col.week.rendered_minutes)} rendered`"
                            @mouseenter="activeWeekIndex = col.idx"
                            @focus="activeWeekIndex = col.idx"
                            @click="activeWeekIndex = col.idx"
                        >
                            <!-- Full-height hover/selection backdrop -->
                            <rect
                                :x="col.slotX + 2"
                                :y="H_TOP"
                                :width="Math.max(4, col.slotW - 4)"
                                :height="H_H"
                                rx="8"
                                :class="activeWeekIndex === col.idx ? 'fill-surface/65' : 'fill-transparent'"
                            />

                            <!-- Mode 1: Target vs Rendered -->
                            <template v-if="hoursMode === 'target'">
                                <template v-if="hasTargetSchedule">
                                    <rect
                                        v-if="col.targetH > 0"
                                        :x="col.pairedTargetX"
                                        :y="col.targetY"
                                        :width="col.pairedBarW"
                                        :height="col.targetH"
                                        rx="4"
                                        class="fill-surface stroke-line-strong"
                                        stroke-width="1"
                                    />
                                    <rect
                                        v-if="col.renderedH > 0"
                                        :x="col.pairedRenderedX"
                                        :y="col.renderedY"
                                        :width="col.pairedBarW"
                                        :height="col.renderedH"
                                        rx="4"
                                        :class="col.targetMet ? 'fill-success' : 'fill-accent'"
                                    />
                                </template>
                                <rect
                                    v-else-if="col.renderedH > 0"
                                    :x="col.singleX"
                                    :y="col.renderedY"
                                    :width="col.singleW"
                                    :height="col.renderedH"
                                    rx="4"
                                    class="fill-accent"
                                />
                            </template>

                            <!-- Mode 2: Regular + Overtime Stacked -->
                            <template v-else>
                                <rect
                                    v-if="col.regularH > 0"
                                    :x="col.singleX"
                                    :y="col.regularY"
                                    :width="col.singleW"
                                    :height="col.regularH"
                                    :rx="col.overtimeH > 0 ? 0 : 4"
                                    class="fill-accent"
                                />
                                <rect
                                    v-if="col.overtimeH > 0"
                                    :x="col.singleX"
                                    :y="col.overtimeY"
                                    :width="col.singleW"
                                    :height="col.overtimeH"
                                    rx="4"
                                    class="fill-warning"
                                />
                            </template>

                            <!-- X-axis week label -->
                            <text
                                v-if="col.showLabel"
                                :x="col.centerX"
                                y="212"
                                text-anchor="middle"
                                class="text-[10px]"
                                :class="activeWeekIndex === col.idx ? 'fill-fg font-medium' : 'fill-sub'"
                            >
                                {{ col.week.short_label }}
                            </text>
                        </g>
                    </svg>
                </div>

                <!-- Legend + Overall Regular/Overtime proportional bar -->
                <div class="mt-3 space-y-2.5 border-t border-line pt-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-sub">
                        <div class="flex flex-wrap items-center gap-3">
                            <template v-if="hoursMode === 'target'">
                                <span v-if="hasTargetSchedule" class="inline-flex items-center gap-1.5">
                                    <span class="size-2.5 rounded-xs border border-line-strong bg-surface"></span>
                                    Target
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="size-2.5 rounded-xs bg-accent"></span>
                                    Rendered
                                </span>
                                <span v-if="hasTargetSchedule" class="inline-flex items-center gap-1.5">
                                    <span class="size-2.5 rounded-xs bg-success"></span>
                                    Target met
                                </span>
                            </template>
                            <template v-else>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="size-2.5 rounded-xs bg-accent"></span>
                                    Regular ({{ split.regular_percent.toFixed(1) }}%)
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="size-2.5 rounded-xs bg-warning"></span>
                                    Overtime ({{ split.overtime_percent.toFixed(1) }}%)
                                </span>
                            </template>
                        </div>
                        <span class="tabular-nums">
                            Regular <strong class="font-medium text-fg">{{ minutesToShort(split.regular_minutes) }}</strong>
                            <span class="text-mute"> · </span>
                            OT <strong class="font-medium text-warning">{{ minutesToShort(split.overtime_minutes) }}</strong>
                            <span class="text-mute"> · </span>
                            Breaks {{ minutesToShort(split.break_minutes) }}
                        </span>
                    </div>

                    <svg
                        viewBox="0 0 100 6"
                        preserveAspectRatio="none"
                        class="h-2 w-full overflow-hidden rounded-full bg-surface"
                        aria-hidden="true"
                    >
                        <rect
                            v-if="split.regular_percent > 0"
                            x="0"
                            y="0"
                            :width="split.regular_percent"
                            height="6"
                            class="fill-accent"
                        />
                        <rect
                            v-if="split.overtime_percent > 0"
                            :x="split.regular_percent"
                            y="0"
                            :width="split.overtime_percent"
                            height="6"
                            class="fill-warning"
                        />
                    </svg>
                </div>
            </div>

            <!-- Punctuality Trends -->
            <div class="card card-pad flex flex-col justify-between xl:col-span-5">
                <div>
                    <div class="flex flex-wrap items-start justify-between gap-2.5">
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="card-title">Punctuality trends</h2>
                                <TrendingUp class="size-4 text-mute" :stroke-width="1.75" aria-hidden="true" />
                            </div>
                            <p class="mt-1 text-xs text-sub">
                                {{
                                    punctualityMode === 'weekly'
                                        ? 'On-time arrival percentage across completed weeks.'
                                        : 'Latest completed sessions: arrival timing & duration.'
                                }}
                            </p>
                        </div>

                        <div class="inline-flex shrink-0 rounded-full border border-line bg-surface/60 p-0.5" role="group" aria-label="Punctuality view">
                            <button
                                type="button"
                                class="rounded-full px-2.5 py-1 text-xs font-medium transition"
                                :class="punctualityMode === 'weekly' ? 'bg-btn text-btn-fg' : 'text-sub hover:text-fg'"
                                @click="punctualityMode = 'weekly'"
                            >
                                Weekly
                            </button>
                            <button
                                type="button"
                                class="rounded-full px-2.5 py-1 text-xs font-medium transition"
                                :class="punctualityMode === 'sessions' ? 'bg-btn text-btn-fg' : 'text-sub hover:text-fg'"
                                @click="punctualityMode = 'sessions'"
                            >
                                Sessions
                            </button>
                        </div>
                    </div>

                    <!-- KPI micro tiles -->
                    <div class="mt-4 grid grid-cols-3 gap-2">
                        <div class="rounded-[14px] border border-line bg-surface/35 px-3 py-2.5">
                            <p class="text-[11px] text-sub">On-time rate</p>
                            <p class="mt-1 text-lg font-medium tracking-[-0.03em] text-fg tabular-nums">
                                {{ punctuality.on_time_percent.toFixed(0) }}%
                            </p>
                            <p class="text-[11px] text-mute tabular-nums">
                                {{ punctuality.on_time_sessions }}/{{ punctuality.sessions }}
                            </p>
                        </div>
                        <div class="rounded-[14px] border border-line bg-surface/35 px-3 py-2.5">
                            <p class="text-[11px] text-sub">On-time streak</p>
                            <p class="mt-1 text-lg font-medium tracking-[-0.03em] text-success tabular-nums">
                                {{ punctuality.current_streak }}
                            </p>
                            <p class="text-[11px] text-mute">session{{ punctuality.current_streak === 1 ? '' : 's' }}</p>
                        </div>
                        <div class="rounded-[14px] border border-line bg-surface/35 px-3 py-2.5">
                            <p class="text-[11px] text-sub">Avg late</p>
                            <p
                                class="mt-1 text-lg font-medium tracking-[-0.03em] tabular-nums"
                                :class="punctuality.late_sessions > 0 ? 'text-warning' : 'text-fg'"
                            >
                                {{ punctuality.avg_late_minutes > 0 ? minutesToShort(punctuality.avg_late_minutes) : '0m' }}
                            </p>
                            <p class="text-[11px] text-mute tabular-nums">{{ punctuality.late_sessions }} late</p>
                        </div>
                    </div>

                    <!-- Readout strip -->
                    <div
                        v-if="punctualityMode === 'weekly' && activeRateNode"
                        class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-[12px] border border-line bg-surface/40 px-3 py-2 text-xs"
                    >
                        <span class="font-medium text-fg">{{ activeRateNode.week.label }}</span>
                        <span class="text-sub tabular-nums">
                            <strong class="font-medium text-fg">{{ activeRateNode.pct.toFixed(0) }}%</strong> on time
                            ({{ activeRateNode.week.on_time_sessions }}/{{ activeRateNode.week.sessions }})
                            <template v-if="activeRateNode.week.late_sessions > 0">
                                <span class="text-mute"> · </span>avg {{ minutesToShort(activeRateNode.week.avg_late_minutes) }} late
                            </template>
                        </span>
                    </div>

                    <div
                        v-else-if="punctualityMode === 'sessions' && activeSession"
                        class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-[12px] border border-line bg-surface/40 px-3 py-2 text-xs"
                    >
                        <span class="font-medium text-fg">
                            {{ formatDate(activeSession.date, { month: 'short', day: 'numeric' }) }} · {{ activeSession.time_in }}
                        </span>
                        <span class="tabular-nums">
                            <span :class="activeSession.is_late ? 'font-medium text-warning' : 'font-medium text-success'">
                                {{ activeSession.is_late ? `${minutesToShort(activeSession.late_minutes)} late` : 'On time' }}
                            </span>
                            <span class="text-mute"> · </span>
                            <span class="text-sub">{{ minutesToShort(activeSession.rendered_minutes) }} rendered</span>
                        </span>
                    </div>

                    <!-- SVG Visualization -->
                    <div class="mt-2.5">
                        <!-- Weekly Line/Area -->
                        <svg
                            v-if="punctualityMode === 'weekly'"
                            viewBox="0 0 420 185"
                            class="h-auto w-full select-none"
                            role="img"
                            aria-label="Weekly punctuality rate chart"
                        >
                            <g v-for="pct in [0, 50, 100]" :key="pct">
                                <line
                                    x1="40"
                                    x2="404"
                                    :y1="P_BASE - Math.round((pct / 100) * P_H)"
                                    :y2="P_BASE - Math.round((pct / 100) * P_H)"
                                    class="stroke-line"
                                    :stroke-dasharray="pct === 0 ? undefined : '3 3'"
                                    stroke-width="1"
                                />
                                <text
                                    x="33"
                                    :y="P_BASE - Math.round((pct / 100) * P_H) + 3"
                                    text-anchor="end"
                                    class="fill-sub text-[10px] tabular-nums"
                                >
                                    {{ pct }}%
                                </text>
                            </g>

                            <polygon
                                v-if="rateAreaPoints"
                                :points="rateAreaPoints"
                                class="fill-success/12"
                            />
                            <polyline
                                v-if="rateNodes.length >= 2"
                                :points="ratePolylinePoints"
                                fill="none"
                                class="stroke-success"
                                stroke-width="2.5"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            />

                            <g
                                v-for="node in rateNodes"
                                :key="node.week.week_start"
                                class="cursor-pointer focus:outline-none"
                                tabindex="0"
                                role="button"
                                :aria-label="`${node.week.label}: ${node.pct}% on time`"
                                @mouseenter="activeRateIndex = node.idx"
                                @focus="activeRateIndex = node.idx"
                                @click="activeRateIndex = node.idx"
                            >
                                <circle :cx="node.x" :cy="node.y" r="14" class="fill-transparent" />
                                <circle
                                    v-if="activeRateIndex === node.idx"
                                    :cx="node.x"
                                    :cy="node.y"
                                    r="8"
                                    class="fill-success/20"
                                />
                                <circle
                                    :cx="node.x"
                                    :cy="node.y"
                                    :r="activeRateIndex === node.idx ? 5 : 4"
                                    stroke-width="2"
                                    class="stroke-card"
                                    :class="node.week.late_sessions > 0 ? 'fill-warning' : 'fill-success'"
                                />
                                <text
                                    v-if="node.showLabel"
                                    :x="node.x"
                                    y="173"
                                    text-anchor="middle"
                                    class="text-[10px]"
                                    :class="activeRateIndex === node.idx ? 'fill-fg font-medium' : 'fill-sub'"
                                >
                                    {{ node.week.short_label }}
                                </text>
                            </g>
                        </svg>

                        <!-- Recent Sessions Bars -->
                        <svg
                            v-else
                            viewBox="0 0 420 185"
                            class="h-auto w-full select-none"
                            role="img"
                            aria-label="Recent sessions punctuality timeline"
                        >
                            <line x1="40" x2="404" :y1="P_BASE" :y2="P_BASE" class="stroke-line" stroke-width="1" />
                            <g
                                v-for="item in recentSessionNodes"
                                :key="item.session.id"
                                class="cursor-pointer focus:outline-none"
                                tabindex="0"
                                role="button"
                                :aria-label="`${item.session.date}: ${item.session.is_late ? 'Late' : 'On time'}`"
                                @mouseenter="activeSessionIndex = item.idx"
                                @focus="activeSessionIndex = item.idx"
                                @click="activeSessionIndex = item.idx"
                            >
                                <rect
                                    :x="item.x - 4"
                                    :y="P_TOP"
                                    :width="item.barW + 8"
                                    :height="P_H"
                                    rx="6"
                                    :class="activeSessionIndex === item.idx ? 'fill-surface/75' : 'fill-transparent'"
                                />
                                <rect
                                    :x="item.x"
                                    :y="item.y"
                                    :width="item.barW"
                                    :height="item.h"
                                    rx="4"
                                    :class="item.session.is_late ? 'fill-warning' : 'fill-success'"
                                />
                                <circle
                                    :cx="item.cx"
                                    y="167"
                                    cy="168"
                                    r="3"
                                    :class="item.session.is_late ? 'fill-warning' : 'fill-success'"
                                />
                            </g>
                        </svg>
                    </div>
                </div>

                <div class="mt-2 flex items-center justify-between gap-2 border-t border-line pt-3 text-xs text-sub">
                    <div class="flex items-center gap-3">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="size-2.5 rounded-full bg-success"></span>
                            On time
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="size-2.5 rounded-full bg-warning"></span>
                            Late
                        </span>
                    </div>
                    <span class="inline-flex items-center gap-1 text-[11px] text-mute">
                        <Clock class="size-3" aria-hidden="true" />
                        Hover or tap to inspect
                    </span>
                </div>
            </div>
        </template>
    </section>
</template>
