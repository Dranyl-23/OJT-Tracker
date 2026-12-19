const BROWSER_REMINDER_KEY = 'ojt-browser-reminders';
const NOTIFIED_SESSION_PREFIX = 'ojt-notified-overdue-';

export function isBrowserNotificationSupported() {
    return typeof window !== 'undefined' && 'Notification' in window;
}

export function isBrowserReminderEnabled() {
    try {
        return localStorage.getItem(BROWSER_REMINDER_KEY) === 'true';
    } catch {
        return false;
    }
}

export function setBrowserReminderEnabled(enabled) {
    try {
        localStorage.setItem(BROWSER_REMINDER_KEY, enabled ? 'true' : 'false');
    } catch {
        // Storage unavailable; skip persisting preference.
    }
}

export async function enableBrowserNotifications() {
    if (!isBrowserNotificationSupported()) {
        return 'unsupported';
    }

    if (Notification.permission === 'granted') {
        setBrowserReminderEnabled(true);
        return 'granted';
    }

    if (Notification.permission === 'denied') {
        setBrowserReminderEnabled(false);
        return 'denied';
    }

    const permission = await Notification.requestPermission();
    setBrowserReminderEnabled(permission === 'granted');
    return permission;
}

export function isSessionOverdue(record, nowMs = Date.now()) {
    if (!record || record.status !== 'open' || !record.shift_end_at) {
        return false;
    }
    const shiftEndMs = new Date(record.shift_end_at).getTime();
    return Number.isFinite(shiftEndMs) && nowMs > shiftEndMs;
}

export function maybeNotifyOverdueSession(record, formattedShiftEnd, onNavigate) {
    if (!isBrowserNotificationSupported() || !isBrowserReminderEnabled()) return;
    if (Notification.permission !== 'granted') return;
    if (!isSessionOverdue(record)) return;

    const storageKey = `${NOTIFIED_SESSION_PREFIX}${record.id}`;
    try {
        if (sessionStorage.getItem(storageKey)) return;
        sessionStorage.setItem(storageKey, '1');
    } catch {
        // Continue cleanly without sessionStorage deduplication if blocked.
    }

    try {
        const notice = new Notification('Scheduled OJT shift has ended', {
            body: `Your shift ended at ${formattedShiftEnd}. Open Attendance to record your Time Out if you are done for the day.`,
            tag: `ojt-overdue-${record.id}`,
        });
        notice.onclick = () => {
            window.focus();
            if (typeof onNavigate === 'function') onNavigate();
            notice.close();
        };
    } catch {
        // Browser blocked notification instantiation in this context.
    }
}
