const MINUTE = 60;

function pad(value) {
    return String(value).padStart(2, '0');
}

/** "12h 30m" — always shows minutes, used for authoritative hour totals. */
export function minutesToHM(minutes) {
    if (minutes === null || minutes === undefined) return '—';
    const total = Math.max(0, Math.round(minutes));
    const hours = Math.floor(total / 60);
    const rest = total % 60;
    return `${hours}h ${pad(rest)}m`;
}

/** "8h 30m" / "45m" — compact form for dense rows. */
export function minutesToShort(minutes) {
    if (minutes === null || minutes === undefined) return '—';
    const total = Math.max(0, Math.round(minutes));
    const hours = Math.floor(total / 60);
    const rest = total % 60;
    if (hours === 0) return `${rest}m`;
    return rest === 0 ? `${hours}h` : `${hours}h ${rest}m`;
}

/** Decimal hours for form inputs (e.g. 486, 8.5). */
export function minutesToHoursInput(minutes) {
    if (minutes === null || minutes === undefined) return '';
    return String(Math.round((minutes / 60) * 100) / 100);
}

export function hoursToMinutes(hours) {
    const value = Number(hours);
    if (!Number.isFinite(value)) return 0;
    return Math.round(value * MINUTE);
}

/** Dates are business dates (YYYY-MM-DD); parse as local midnight to avoid off-by-one shifts. */
export function parseBusinessDate(dateString) {
    if (!dateString) return null;
    const [y, m, d] = dateString.slice(0, 10).split('-').map(Number);
    return new Date(y, (m || 1) - 1, d || 1);
}

export function formatDate(dateString, options = { month: 'short', day: 'numeric', year: 'numeric' }) {
    const date = parseBusinessDate(dateString);
    if (!date || Number.isNaN(date.getTime())) return '—';
    return new Intl.DateTimeFormat('en-US', options).format(date);
}

export function formatDateLong(dateString) {
    return formatDate(dateString, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
}

export function formatShortDate(dateString) {
    return formatDate(dateString, { month: 'short', day: 'numeric' });
}

function safeTimeZone(timeZone) {
    if (!timeZone) return 'UTC';
    try {
        new Intl.DateTimeFormat('en-US', { timeZone });
        return timeZone;
    } catch {
        return 'UTC';
    }
}

export function formatTime(iso, timeZone, options = { hour: 'numeric', minute: '2-digit' }) {
    if (!iso) return '—';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '—';
    return new Intl.DateTimeFormat('en-US', { ...options, timeZone: safeTimeZone(timeZone) }).format(date);
}

export function formatDateTime(iso, timeZone) {
    return formatTime(iso, timeZone, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}

export function formatElapsed(totalSeconds) {
    const seconds = Math.max(0, Math.floor(totalSeconds));
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;
    return `${pad(h)}:${pad(m)}:${pad(s)}`;
}

export function formatDurationSeconds(totalSeconds) {
    const seconds = Math.max(0, Math.floor(totalSeconds));
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    if (h === 0) return `${m}m`;
    return `${h}h ${pad(m)}m`;
}

export function ageInDays(dateString) {
    const date = parseBusinessDate(dateString);
    if (!date) return null;
    const now = new Date();
    const start = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    return Math.round((now - date) / 86400000);
}

/** Wall-clock parts of an instant rendered in an IANA time zone. */
function zonedParts(date, timeZone) {
    const formatter = new Intl.DateTimeFormat('en-GB', {
        timeZone: safeTimeZone(timeZone),
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hourCycle: 'h23',
    });

    const parts = {};
    for (const part of formatter.formatToParts(date)) {
        parts[part.type] = part.value;
    }

    return {
        year: Number(parts.year),
        month: Number(parts.month),
        day: Number(parts.day),
        hour: Number(parts.hour) % 24,
        minute: Number(parts.minute),
        second: Number(parts.second),
    };
}

function offsetMs(date, timeZone) {
    const p = zonedParts(date, timeZone);
    const asUtc = Date.UTC(p.year, p.month - 1, p.day, p.hour, p.minute, p.second);
    const instant = Math.floor(date.getTime() / 1000) * 1000;
    return asUtc - instant;
}

/**
 * Convert a datetime-local value ("YYYY-MM-DDTHH:mm") interpreted in the given
 * time zone into a UTC ISO string for the API.
 */
export function zonedInputToUtcIso(localValue, timeZone) {
    if (!localValue) return null;
    const [datePart, timePart = '00:00'] = localValue.split('T');
    const [y, m, d] = datePart.split('-').map(Number);
    const [hh, mm, ss = 0] = timePart.split(':').map(Number);
    const guess = Date.UTC(y, m - 1, d, hh, mm, ss);

    let offset = offsetMs(new Date(guess), timeZone);
    let timestamp = guess - offset;
    offset = offsetMs(new Date(timestamp), timeZone);
    timestamp = guess - offset;

    return new Date(timestamp).toISOString();
}

/** Convert a UTC ISO instant into a datetime-local input value in the given time zone. */
export function utcIsoToZonedInput(iso, timeZone) {
    if (!iso) return '';
    const p = zonedParts(new Date(iso), timeZone);
    return `${p.year}-${pad(p.month)}-${pad(p.day)}T${pad(p.hour)}:${pad(p.minute)}`;
}

export function todayInZone(timeZone) {
    const p = zonedParts(new Date(), timeZone);
    return `${p.year}-${pad(p.month)}-${pad(p.day)}`;
}

export function addDaysToDateString(dateString, days) {
    const date = parseBusinessDate(dateString);
    date.setDate(date.getDate() + days);
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function formatNumber(value) {
    return new Intl.NumberFormat('en-US').format(value ?? 0);
}

export function prettyJson(value) {
    if (value === null || value === undefined) return '—';
    try {
        return JSON.stringify(value, null, 2);
    } catch {
        return String(value);
    }
}
