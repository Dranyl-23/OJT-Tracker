import { ensureCsrfCookie } from './api';
import { getRuntimeConfig } from './config';
import { telemetryApi } from './endpoints';

const reportedRecently = new Map();

function shouldThrottle(key) {
    const now = Date.now();
    const prev = reportedRecently.get(key);
    if (prev && now - prev < 30000) {
        return true;
    }
    reportedRecently.set(key, now);
    if (reportedRecently.size > 40) {
        const oldest = reportedRecently.keys().next().value;
        reportedRecently.delete(oldest);
    }
    return false;
}

async function sendClientError(payload) {
    const runtime = await getRuntimeConfig();
    if (!runtime.client_error_reporting) return;

    const message = String(payload.message || '').trim().slice(0, 1000);
    if (!message) return;

    const key = `${payload.source || 'vue'}:${message.slice(0, 120)}`;
    if (shouldThrottle(key)) return;

    try {
        await ensureCsrfCookie();
        await telemetryApi.reportClientError({
            message,
            source: payload.source ? String(payload.source).slice(0, 255) : 'vue',
            stack: payload.stack ? String(payload.stack).slice(0, 4000) : null,
            route: typeof window !== 'undefined' ? window.location.pathname.slice(0, 255) : null,
            component: payload.component ? String(payload.component).slice(0, 120) : null,
            level: 'error',
        });
    } catch {
        // Never allow error telemetry failures to loop or surface to users.
    }
}

export function installErrorMonitor(app) {
    if (typeof window === 'undefined') return;

    app.config.errorHandler = (error, instance, info) => {
        const message = error instanceof Error ? error.message : String(error);
        const component = instance?.$options?.__name || instance?.$options?.name || info || 'VueComponent';
        sendClientError({
            source: 'vue-error-handler',
            component: String(component),
            message,
            stack: error instanceof Error ? error.stack : null,
        });
        console.error(error);
    };

    window.addEventListener('error', (event) => {
        if (!event.message) return;
        sendClientError({
            source: 'window-error',
            message: `${event.message}${event.filename ? ` (${event.filename}:${event.lineno || 0})` : ''}`,
            stack: event.error instanceof Error ? event.error.stack : null,
        });
    });

    window.addEventListener('unhandledrejection', (event) => {
        const reason = event.reason;
        // Skip normal HTTP validation / auth rejections already handled cleanly by Axios callers.
        if (reason?.isAxiosError && reason?.response?.status && reason.response.status < 500) {
            return;
        }
        const message = reason instanceof Error ? reason.message : String(reason || 'Unhandled promise rejection');
        sendClientError({
            source: 'unhandled-rejection',
            message,
            stack: reason instanceof Error ? reason.stack : null,
        });
    });
}
