import { parseBusinessDate, todayInZone } from './format';

function formatYmd(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function addDays(dateString, deltaDays) {
    const base = parseBusinessDate(dateString);
    if (!base) return '';
    const copy = new Date(base.getFullYear(), base.getMonth(), base.getDate() + deltaDays);
    return formatYmd(copy);
}

/**
 * Built-in quick date range presets anchored to the active policy timezone.
 */
export function buildDatePresets(timezone, policyStartDate = null) {
    const today = todayInZone(timezone);
    const todayDate = parseBusinessDate(today);
    const weekday = todayDate ? todayDate.getDay() : 1; // 0=Sun .. 6=Sat
    const daysSinceMonday = (weekday + 6) % 7;

    const presets = [
        { key: 'all', label: 'All dates', from: '', to: '' },
        { key: 'today', label: 'Today', from: today, to: today },
        { key: 'this_week', label: 'This week', from: addDays(today, -daysSinceMonday), to: today },
        { key: 'last_7', label: 'Last 7 days', from: addDays(today, -6), to: today },
        { key: 'this_month', label: 'This month', from: `${today.slice(0, 7)}-01`, to: today },
        { key: 'last_30', label: 'Last 30 days', from: addDays(today, -29), to: today },
    ];

    if (policyStartDate && policyStartDate <= today) {
        presets.push({ key: 'since_start', label: 'Since start', from: policyStartDate, to: today });
    }

    return presets;
}

/**
 * Philippine OJT / payroll 15-day cutoff ranges anchored to the policy timezone.
 */
export function buildCutoffPresets(timezone) {
    const today = todayInZone(timezone);
    const [yearStr, monthStr, dayStr] = today.split('-');
    const year = Number(yearStr);
    const month = Number(monthStr);
    const day = Number(dayStr);

    if (!year || !month || !day) return [];

    const pad = (n) => String(n).padStart(2, '0');
    const currentYm = `${year}-${pad(month)}`;
    const currentMonthLastDay = new Date(year, month, 0).getDate();

    const firstHalf = {
        key: 'cutoff_first',
        label: `1st–15th (${currentYm})`,
        from: `${currentYm}-01`,
        to: `${currentYm}-15`,
    };
    const secondHalf = {
        key: 'cutoff_second',
        label: `16th–${currentMonthLastDay} (${currentYm})`,
        from: `${currentYm}-16`,
        to: `${currentYm}-${pad(currentMonthLastDay)}`,
    };

    let lastCutoff;
    if (day >= 16) {
        lastCutoff = {
            key: 'cutoff_previous',
            label: 'Previous cutoff',
            from: firstHalf.from,
            to: firstHalf.to,
        };
    } else {
        const prevMonth = month === 1 ? 12 : month - 1;
        const prevYear = month === 1 ? year - 1 : year;
        const prevYm = `${prevYear}-${pad(prevMonth)}`;
        const prevLastDay = new Date(prevYear, prevMonth, 0).getDate();
        lastCutoff = {
            key: 'cutoff_previous',
            label: 'Previous cutoff',
            from: `${prevYm}-16`,
            to: `${prevYm}-${pad(prevLastDay)}`,
        };
    }

    return [firstHalf, secondHalf, lastCutoff];
}

const STORAGE_PREFIX = 'ojt_saved_presets';
const MAX_SAVED_PRESETS = 8;

function storageKey(scope, userId) {
    return `${STORAGE_PREFIX}:${scope}:${userId || 'guest'}`;
}

export function loadSavedPresets(scope, userId) {
    try {
        const raw = window.localStorage.getItem(storageKey(scope, userId));
        if (!raw) return [];
        const parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? parsed.filter((item) => item && item.id && item.name) : [];
    } catch {
        return [];
    }
}

export function saveFilterPreset(scope, userId, name, filterValues) {
    const trimmed = String(name || '').trim().slice(0, 40);
    if (!trimmed) return loadSavedPresets(scope, userId);

    const existing = loadSavedPresets(scope, userId);
    const item = {
        id: `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 6)}`,
        name: trimmed,
        filters: { ...filterValues },
    };

    const next = [item, ...existing.filter((p) => p.name.toLowerCase() !== trimmed.toLowerCase())].slice(0, MAX_SAVED_PRESETS);

    try {
        window.localStorage.setItem(storageKey(scope, userId), JSON.stringify(next));
    } catch {
        // Ignore storage quota restrictions cleanly.
    }

    return next;
}

export function removeFilterPreset(scope, userId, presetId) {
    const next = loadSavedPresets(scope, userId).filter((item) => item.id !== presetId);
    try {
        window.localStorage.setItem(storageKey(scope, userId), JSON.stringify(next));
    } catch {
        // Ignore storage quota restrictions cleanly.
    }
    return next;
}
