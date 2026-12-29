<script setup>
import { computed, ref } from 'vue';
import { TrendingUp, Users } from '@lucide/vue';

const props = defineProps({
    growth: {
        type: Object,
        required: true,
    },
});

const hoveredWeekIndex = ref(null);
const hoveredDayIndex = ref(null);

const weeklySignups = computed(() =>
    Array.isArray(props.growth?.weekly_signups) ? props.growth.weekly_signups : [],
);
const weeklyActive = computed(() =>
    Array.isArray(props.growth?.weekly_active_users) ? props.growth.weekly_active_users : [],
);
const dailySessions = computed(() =>
    Array.isArray(props.growth?.daily_sessions) ? props.growth.daily_sessions : [],
);

// Chart 1: Weekly Signups vs Active Interns (8 weeks, pure SVG viewBox 560x210)
const WEEKLY_W = 560;
const WEEKLY_H = 210;
const WEEKLY_PAD = { top: 18, right: 16, bottom: 32, left: 32 };
const WEEKLY_PLOT_W = WEEKLY_W - WEEKLY_PAD.left - WEEKLY_PAD.right;
const WEEKLY_PLOT_H = WEEKLY_H - WEEKLY_PAD.top - WEEKLY_PAD.bottom;

const weeklyRows = computed(() =>
    weeklySignups.value.map((signup, idx) => ({
        week_start: signup.week_start,
        label: signup.label,
        signups: Number(signup.count || 0),
        active: Number(weeklyActive.value[idx]?.count || 0),
    })),
);

const weeklyMax = computed(() => {
    const raw = weeklyRows.value.reduce((max, row) => Math.max(max, row.signups, row.active), 0);
    return Math.max(4, Math.ceil(raw / 4) * 4);
});

const weeklyTicks = computed(() => {
    const top = weeklyMax.value;
    return [0, Math.round(top / 2), top].map((val) => ({
        val,
        y: Number((WEEKLY_PAD.top + WEEKLY_PLOT_H - (val / top) * WEEKLY_PLOT_H).toFixed(2)),
    }));
});

const weeklyBars = computed(() => {
    const rows = weeklyRows.value;
    if (rows.length === 0) return [];
    const slotW = WEEKLY_PLOT_W / rows.length;
    const barW = Math.min(18, Math.max(8, (slotW - 14) / 2));
    const gap = 4;
    const baseline = WEEKLY_PAD.top + WEEKLY_PLOT_H;
    const top = weeklyMax.value;

    return rows.map((row, i) => {
        const centerX = WEEKLY_PAD.left + slotW * i + slotW / 2;
        const signupH = row.signups > 0 ? Math.max(4, (row.signups / top) * WEEKLY_PLOT_H) : 2;
        const activeH = row.active > 0 ? Math.max(4, (row.active / top) * WEEKLY_PLOT_H) : 2;
        return {
            ...row,
            index: i,
            slotX: Number((WEEKLY_PAD.left + slotW * i).toFixed(2)),
            slotW: Number(slotW.toFixed(2)),
            centerX: Number(centerX.toFixed(2)),
            signupRect: {
                x: Number((centerX - barW - gap / 2).toFixed(2)),
                y: Number((baseline - signupH).toFixed(2)),
                w: Number(barW.toFixed(2)),
                h: Number(signupH.toFixed(2)),
            },
            activeRect: {
                x: Number((centerX + gap / 2).toFixed(2)),
                y: Number((baseline - activeH).toFixed(2)),
                w: Number(barW.toFixed(2)),
                h: Number(activeH.toFixed(2)),
            },
        };
    });
});

const totalSignups8w = computed(() => weeklyRows.value.reduce((sum, r) => sum + r.signups, 0));
const peakActive8w = computed(() => weeklyRows.value.reduce((max, r) => Math.max(max, r.active), 0));
const activeWeekSummary = computed(() => {
    if (hoveredWeekIndex.value === null) return null;
    return weeklyRows.value[hoveredWeekIndex.value] || null;
});

// Chart 2: Daily Completed Duty Sessions (14 days, pure SVG area + line viewBox 560x210)
const DAILY_W = 560;
const DAILY_H = 210;
const DAILY_PAD = { top: 18, right: 16, bottom: 32, left: 32 };
const DAILY_PLOT_W = DAILY_W - DAILY_PAD.left - DAILY_PAD.right;
const DAILY_PLOT_H = DAILY_H - DAILY_PAD.top - DAILY_PAD.bottom;

const dailyMax = computed(() => {
    const raw = dailySessions.value.reduce((max, d) => Math.max(max, Number(d.count || 0)), 0);
    return Math.max(4, Math.ceil(raw / 4) * 4);
});

const dailyTicks = computed(() => {
    const top = dailyMax.value;
    return [0, Math.round(top / 2), top].map((val) => ({
        val,
        y: Number((DAILY_PAD.top + DAILY_PLOT_H - (val / top) * DAILY_PLOT_H).toFixed(2)),
    }));
});

const dailyPoints = computed(() => {
    const rows = dailySessions.value;
    if (rows.length === 0) return [];
    const baseline = DAILY_PAD.top + DAILY_PLOT_H;
    const stepX = rows.length > 1 ? DAILY_PLOT_W / (rows.length - 1) : 0;
    const top = dailyMax.value;

    return rows.map((row, idx) => {
        const count = Number(row.count || 0);
        const x = DAILY_PAD.left + idx * stepX;
        const y = baseline - (count / top) * DAILY_PLOT_H;
        return {
            index: idx,
            date: row.date,
            label: row.label,
            count,
            x: Number(x.toFixed(2)),
            y: Number(y.toFixed(2)),
            showLabel: idx === 0 || idx === rows.length - 1 || idx % 3 === 0,
        };
    });
});

const dailyLinePath = computed(() => {
    const pts = dailyPoints.value;
    if (pts.length === 0) return '';
    return pts.map((p, idx) => `${idx === 0 ? 'M' : 'L'} ${p.x} ${p.y}`).join(' ');
});

const dailyAreaPath = computed(() => {
    const pts = dailyPoints.value;
    if (pts.length === 0) return '';
    const baseline = DAILY_PAD.top + DAILY_PLOT_H;
    const first = pts[0];
    const last = pts[pts.length - 1];
    return `${dailyLinePath.value} L ${last.x} ${baseline} L ${first.x} ${baseline} Z`;
});

const totalSessions14d = computed(() => dailySessions.value.reduce((sum, d) => sum + Number(d.count || 0), 0));
const activeDaySummary = computed(() => {
    if (hoveredDayIndex.value === null) return null;
    return dailyPoints.value[hoveredDayIndex.value] || null;
});
</script>

<template>
    <div class="grid gap-4 xl:grid-cols-2">
        <!-- Weekly signups & active interns -->
        <section class="card card-pad" aria-labelledby="weekly-growth-heading">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2">
                        <Users class="size-4 text-accent" :stroke-width="1.75" aria-hidden="true" />
                        <h2 id="weekly-growth-heading" class="card-title">Weekly growth (8 weeks)</h2>
                    </div>
                    <p class="mt-1 text-xs text-sub">
                        <template v-if="activeWeekSummary">
                            Week of <strong class="font-medium text-fg">{{ activeWeekSummary.label }}</strong> ·
                            <strong class="font-medium text-fg tabular-nums">{{ activeWeekSummary.signups }}</strong>
                            new {{ activeWeekSummary.signups === 1 ? 'signup' : 'signups' }} ·
                            <strong class="font-medium text-fg tabular-nums">{{ activeWeekSummary.active }}</strong>
                            active {{ activeWeekSummary.active === 1 ? 'intern' : 'interns' }}
                        </template>
                        <template v-else>
                            <strong class="font-medium text-fg tabular-nums">{{ totalSignups8w }}</strong> new signups ·
                            peak <strong class="font-medium text-fg tabular-nums">{{ peakActive8w }}</strong> active interns/week
                        </template>
                    </p>
                </div>
                <div class="flex items-center gap-3 text-[11px] text-sub">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="size-2.5 rounded-[3px] bg-accent" aria-hidden="true"></span>
                        New signups
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="size-2.5 rounded-[3px] bg-success" aria-hidden="true"></span>
                        Active interns
                    </span>
                </div>
            </div>

            <div class="mt-4">
                <svg
                    :viewBox="`0 0 ${WEEKLY_W} ${WEEKLY_H}`"
                    class="h-[205px] w-full overflow-visible"
                    role="img"
                    :aria-label="`Weekly signups and active interns over the last 8 weeks: ${totalSignups8w} signups total`"
                    @mouseleave="hoveredWeekIndex = null"
                >
                    <!-- Horizontal gridlines & Y ticks -->
                    <g v-for="tick in weeklyTicks" :key="tick.val">
                        <line
                            :x1="WEEKLY_PAD.left"
                            :x2="WEEKLY_W - WEEKLY_PAD.right"
                            :y1="tick.y"
                            :y2="tick.y"
                            class="stroke-line"
                            stroke-width="1"
                            :stroke-dasharray="tick.val === 0 ? '' : '3 4'"
                        />
                        <text
                            :x="WEEKLY_PAD.left - 8"
                            :y="tick.y + 3.5"
                            text-anchor="end"
                            class="fill-mute text-[10px] tabular-nums"
                        >
                            {{ tick.val }}
                        </text>
                    </g>

                    <!-- Paired bar slots -->
                    <g
                        v-for="bar in weeklyBars"
                        :key="bar.week_start"
                        class="cursor-pointer outline-none"
                        tabindex="0"
                        :aria-label="`Week of ${bar.label}: ${bar.signups} signups, ${bar.active} active interns`"
                        @mouseenter="hoveredWeekIndex = bar.index"
                        @focus="hoveredWeekIndex = bar.index"
                        @blur="hoveredWeekIndex = null"
                    >
                        <rect
                            :x="bar.slotX + 2"
                            :y="WEEKLY_PAD.top"
                            :width="Math.max(0, bar.slotW - 4)"
                            :height="WEEKLY_PLOT_H"
                            rx="8"
                            class="transition-opacity"
                            :class="hoveredWeekIndex === bar.index ? 'fill-surface opacity-70' : 'fill-transparent opacity-0'"
                        />
                        <rect
                            :x="bar.signupRect.x"
                            :y="bar.signupRect.y"
                            :width="bar.signupRect.w"
                            :height="bar.signupRect.h"
                            rx="4"
                            class="transition-opacity"
                            :class="
                                bar.signups > 0
                                    ? hoveredWeekIndex === null || hoveredWeekIndex === bar.index
                                        ? 'fill-accent opacity-100'
                                        : 'fill-accent opacity-45'
                                    : 'fill-line opacity-60'
                            "
                        />
                        <rect
                            :x="bar.activeRect.x"
                            :y="bar.activeRect.y"
                            :width="bar.activeRect.w"
                            :height="bar.activeRect.h"
                            rx="4"
                            class="transition-opacity"
                            :class="
                                bar.active > 0
                                    ? hoveredWeekIndex === null || hoveredWeekIndex === bar.index
                                        ? 'fill-success opacity-100'
                                        : 'fill-success opacity-45'
                                    : 'fill-line opacity-60'
                            "
                        />
                        <text
                            :x="bar.centerX"
                            :y="WEEKLY_H - 10"
                            text-anchor="middle"
                            class="text-[10px]"
                            :class="hoveredWeekIndex === bar.index ? 'fill-fg font-medium' : 'fill-mute'"
                        >
                            {{ bar.label }}
                        </text>
                    </g>
                </svg>
            </div>
        </section>

        <!-- Daily completed duty sessions (14 days) -->
        <section class="card card-pad" aria-labelledby="daily-sessions-heading">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2">
                        <TrendingUp class="size-4 text-accent" :stroke-width="1.75" aria-hidden="true" />
                        <h2 id="daily-sessions-heading" class="card-title">Completed sessions (14 days)</h2>
                    </div>
                    <p class="mt-1 text-xs text-sub">
                        <template v-if="activeDaySummary">
                            <strong class="font-medium text-fg">{{ activeDaySummary.label }}</strong> ({{ activeDaySummary.date }}) ·
                            <strong class="font-medium text-fg tabular-nums">{{ activeDaySummary.count }}</strong>
                            completed {{ activeDaySummary.count === 1 ? 'session' : 'sessions' }}
                        </template>
                        <template v-else>
                            <strong class="font-medium text-fg tabular-nums">{{ totalSessions14d }}</strong>
                            completed {{ totalSessions14d === 1 ? 'session' : 'sessions' }} logged across the last 14 days
                        </template>
                    </p>
                </div>
                <span class="badge badge-slate tabular-nums">UTC daily buckets</span>
            </div>

            <div class="mt-4">
                <svg
                    :viewBox="`0 0 ${DAILY_W} ${DAILY_H}`"
                    class="h-[205px] w-full overflow-visible"
                    role="img"
                    :aria-label="`Daily completed duty sessions over the last 14 days: ${totalSessions14d} total`"
                    @mouseleave="hoveredDayIndex = null"
                >
                    <defs>
                        <linearGradient id="adminSessionsArea" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="currentColor" stop-opacity="0.24" />
                            <stop offset="100%" stop-color="currentColor" stop-opacity="0.01" />
                        </linearGradient>
                    </defs>

                    <!-- Gridlines & Y ticks -->
                    <g v-for="tick in dailyTicks" :key="tick.val">
                        <line
                            :x1="DAILY_PAD.left"
                            :x2="DAILY_W - DAILY_PAD.right"
                            :y1="tick.y"
                            :y2="tick.y"
                            class="stroke-line"
                            stroke-width="1"
                            :stroke-dasharray="tick.val === 0 ? '' : '3 4'"
                        />
                        <text
                            :x="DAILY_PAD.left - 8"
                            :y="tick.y + 3.5"
                            text-anchor="end"
                            class="fill-mute text-[10px] tabular-nums"
                        >
                            {{ tick.val }}
                        </text>
                    </g>

                    <!-- Area fill & stroke -->
                    <path
                        v-if="dailyAreaPath"
                        :d="dailyAreaPath"
                        fill="url(#adminSessionsArea)"
                        class="text-accent"
                    />
                    <path
                        v-if="dailyLinePath"
                        :d="dailyLinePath"
                        fill="none"
                        class="stroke-accent"
                        stroke-width="2.25"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />

                    <!-- Interactive day points -->
                    <g
                        v-for="pt in dailyPoints"
                        :key="pt.date"
                        class="cursor-pointer outline-none"
                        tabindex="0"
                        :aria-label="`${pt.label}: ${pt.count} completed sessions`"
                        @mouseenter="hoveredDayIndex = pt.index"
                        @focus="hoveredDayIndex = pt.index"
                        @blur="hoveredDayIndex = null"
                    >
                        <line
                            v-if="hoveredDayIndex === pt.index"
                            :x1="pt.x"
                            :x2="pt.x"
                            :y1="DAILY_PAD.top"
                            :y2="DAILY_PAD.top + DAILY_PLOT_H"
                            class="stroke-line-strong"
                            stroke-width="1"
                            stroke-dasharray="2 3"
                        />
                        <circle
                            :cx="pt.x"
                            :cy="pt.y"
                            :r="hoveredDayIndex === pt.index ? 5 : 3"
                            class="fill-card stroke-accent transition-all"
                            stroke-width="2"
                        />
                        <!-- Generous invisible hit area -->
                        <rect
                            :x="pt.x - 16"
                            :y="DAILY_PAD.top"
                            width="32"
                            :height="DAILY_PLOT_H"
                            fill="transparent"
                        />
                        <text
                            v-if="pt.showLabel || hoveredDayIndex === pt.index"
                            :x="pt.x"
                            :y="DAILY_H - 10"
                            text-anchor="middle"
                            class="text-[10px]"
                            :class="hoveredDayIndex === pt.index ? 'fill-fg font-medium' : 'fill-mute'"
                        >
                            {{ pt.label }}
                        </text>
                    </g>
                </svg>
            </div>
        </section>
    </div>
</template>
